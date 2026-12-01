<?php
/* /api/visits — simple, privacy-friendly visitor counter for every LLCT site.
   POST  → counts this visitor (once per day per site) and returns the totals
   GET   → returns the totals only
   Counts only real visitors coming through Cloudflare (office previews and bots are not counted).
   Stores a daily-salted hash — never the IP address. */
require __DIR__ . '/lib.php';

header('Cache-Control: no-store');
$site = site_key();
$db = db();
$db->exec('CREATE TABLE IF NOT EXISTS visits (site TEXT NOT NULL, day TEXT NOT NULL, h TEXT NOT NULL, views INTEGER NOT NULL DEFAULT 1, PRIMARY KEY (site, day, h))');

$day = date('Y-m-d');
$ua  = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$viaCloudflare = !empty($_SERVER['HTTP_CF_CONNECTING_IP']);
$bot = $ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|preview|curl|wget|python|monitor|headless|lighthouse/i', $ua);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $viaCloudflare && !$bot && $site !== 'unknown') {
    $salt = hash('sha256', $day . '|' . (cfg()['admin_password_hash'] ?: __FILE__));   // changes every day
    $h = substr(hash('sha256', $salt . '|' . client_ip() . '|' . $ua), 0, 32);
    $db->prepare('INSERT INTO visits (site, day, h) VALUES (?, ?, ?) ON CONFLICT(site, day, h) DO UPDATE SET views = views + 1')
       ->execute([$site, $day, $h]);
}

$q = $db->prepare('SELECT COUNT(*) AS visitors, COALESCE(SUM(views),0) AS views, SUM(day = ?) AS today FROM visits WHERE site = ?');
$q->execute([$day, $site]);
$r = $q->fetch();
json_out(['ok' => true, 'site' => $site, 'visitors' => (int)$r['visitors'], 'today' => (int)$r['today'], 'views' => (int)$r['views']]);
