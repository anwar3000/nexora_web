<?php
/* POST /api/contact — one contact-form handler for every LLCT site.
   Saves the enquiry in the shared database (so all sites' enquiries are in one inbox: /api/admin/),
   then e-mails the recipients set for that site in core/data/company.json (sites.<key>.enquiryTo). */
require __DIR__ . '/lib.php';

cors();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { header('Access-Control-Allow-Methods: POST'); header('Access-Control-Allow-Headers: Content-Type, Accept'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);

function f(string $k, int $max = 200): string {
    $v = isset($_POST[$k]) ? trim((string)$_POST[$k]) : '';
    return mb_substr(str_replace(["\r", "\0"], '', $v), 0, $max);
}

// spam traps: honeypot, too fast (< 3 s), too many links → pretend success
if (f('website') !== '') json_out(['ok' => true]);
$ts = (int)f('ts', 20);
if ($ts && time() - $ts < 3) json_out(['ok' => true]);

$name = one_line(f('name', 100)); $company = one_line(f('company', 120)); $phone = one_line(f('phone', 40));
$email = one_line(f('email', 120)); $interest = one_line(f('interest', 60)); $sitesN = one_line(f('sites', 30));
$message = f('message', 3000); $page = one_line(f('page', 200));

if ($name === '' || $phone === '') json_out(['ok' => false, 'error' => 'Please enter your name and phone.'], 422);
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['ok' => false, 'error' => 'Please check the e-mail address.'], 422);
if (preg_match_all('#https?://#i', $message) > 3) json_out(['ok' => true]);

$db = db(); $ip = client_ip(); $now = time();
$db->prepare('DELETE FROM ratelimit WHERE t < ?')->execute([$now - 3600]);
$q = $db->prepare('SELECT COUNT(*) FROM ratelimit WHERE ip = ?'); $q->execute([$ip]);
if ((int)$q->fetchColumn() >= (int)cfg()['rate_per_hour']) json_out(['ok' => false, 'error' => 'Too many messages, please try WhatsApp.'], 429);
$db->prepare('INSERT INTO ratelimit (ip, t) VALUES (?, ?)')->execute([$ip, $now]);

$site = site_key();
$db->prepare('INSERT INTO enquiries (site, page, name, company, phone, email, interest, sites, message, ip) VALUES (?,?,?,?,?,?,?,?,?,?)')
   ->execute([$site, $page, $name, $company, $phone, $email, $interest, $sitesN, $message, $ip]);
$id = (int)$db->lastInsertId();

$S = company()['sites'][$site] ?? ['domain' => $_SERVER['HTTP_HOST'] ?? 'website', 'name' => 'Website', 'enquiryTo' => company()['contact']['emails'] ?? []];
$body  = "New enquiry #$id from {$S['domain']}\n\n";
$body .= "Name:      $name\nCompany:   $company\nPhone:     $phone\nE-mail:    $email\n";
$body .= "Interest:  $interest\nSites:     $sitesN\nPage:      $page\n\nMessage:\n$message\n\n";
$body .= "--\nIP: $ip\nTime: " . date('Y-m-d H:i T') . "\nAll enquiries: https://{$S['domain']}/api/admin/\n";

$ok = send_mail($S['enquiryTo'], "{$S['name']} enquiry: " . ($interest ?: 'General') . " — $name", $body, $email);
if ($ok) $db->prepare('UPDATE enquiries SET mailed = 1 WHERE id = ?')->execute([$id]);

// The enquiry is saved either way, so the visitor always gets a success message.
json_out(['ok' => true, 'id' => $id, 'mailed' => $ok]);
