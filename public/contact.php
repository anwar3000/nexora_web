<?php
/* NEXORA contact form handler — nexoracctv.com
   Set the address that receives enquiries: */
$TO   = 'info@llct.net, anwar@llct.net, shafi@llct.net';
$FROM = 'no-reply@nexoracctv.com';   // must be an address on this domain for good delivery

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'method']); exit; }

function f($k, $max = 200) { $v = isset($_POST[$k]) ? trim((string)$_POST[$k]) : ''; $v = str_replace(["\r", "\0"], '', $v); return mb_substr($v, 0, $max); }
function one($v) { return trim(preg_replace('/[\r\n]+/', ' ', $v)); }   // header-safe

// spam traps: honeypot, too fast (< 3 s), too many links
if (f('website') !== '') { echo json_encode(['ok'=>true]); exit; }
$ts = (int)f('ts', 20);
if ($ts && time() - $ts < 3) { echo json_encode(['ok'=>true]); exit; }

$name = one(f('name', 100)); $company = one(f('company', 120)); $phone = one(f('phone', 40));
$email = one(f('email', 120)); $interest = one(f('interest', 60)); $sites = one(f('sites', 30));
$message = f('message', 3000);

if ($name === '' || $phone === '') { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Please enter your name and phone.']); exit; }
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Please check the e-mail address.']); exit; }
if (preg_match_all('#https?://#i', $message) > 3) { echo json_encode(['ok'=>true]); exit; }

// simple per-IP rate limit: 5 messages / hour
$ip = $_SERVER['REMOTE_ADDR'] ?? '0';
$rl = sys_get_temp_dir() . '/nx_cf_' . md5($ip);
$hits = array_filter(@json_decode(@file_get_contents($rl), true) ?: [], function ($t) { return $t > time() - 3600; });
if (count($hits) >= 5) { http_response_code(429); echo json_encode(['ok'=>false,'error'=>'Too many messages, please try WhatsApp.']); exit; }
$hits[] = time(); @file_put_contents($rl, json_encode(array_values($hits)));

$body  = "New enquiry from nexoracctv.com\n\n";
$body .= "Name:      $name\nCompany:   $company\nPhone:     $phone\nE-mail:    $email\n";
$body .= "Interest:  $interest\nSites:     $sites\n\nMessage:\n$message\n\n";
$body .= "--\nIP: $ip\nTime: " . gmdate('Y-m-d H:i') . " UTC\n";

$subject = '=?UTF-8?B?' . base64_encode("NEXORA enquiry: $interest — $name") . '?=';
$headers = "From: NEXORA Website <$FROM>\r\n";
if ($email !== '') $headers .= "Reply-To: $email\r\n";
$headers .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";

// keep a copy on the server too (outside the web root if possible)
@file_put_contents(__DIR__ . '/../nexora-enquiries.log', date('c') . ' | ' . str_replace("\n", ' | ', $body) . "\n", FILE_APPEND | LOCK_EX);

$ok = @mail($TO, $subject, $body, $headers, '-f' . $FROM);
echo json_encode(['ok' => (bool)$ok, 'error' => $ok ? null : 'mail']);
