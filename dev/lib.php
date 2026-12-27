<?php
/* LLCT Dev console — shared code (config, access control, deploy engine, health readings).
   Lives at /var/www/html/dev, reachable ONLY on the office LAN: http://192.168.10.250/dev
   Settings: /etc/llct/config.php  (dev_password_hash, dev_allow_ips, deploy_*). */
declare(strict_types=1);

const LLCT_CONF = '/etc/llct/config.php';
const DEV_ROOT = __DIR__;

/* PHP 7.4 compatibility (Raspberry Pi OS Bullseye ships PHP 7.4; these exist natively from PHP 8) */
if (!function_exists('str_contains'))    { function str_contains($h, $n): bool    { return $n === '' || strpos((string)$h, (string)$n) !== false; } }
if (!function_exists('str_starts_with')) { function str_starts_with($h, $n): bool { return $n === '' || strncmp((string)$h, (string)$n, strlen((string)$n)) === 0; } }
if (!function_exists('str_ends_with'))   { function str_ends_with($h, $n): bool   { return $n === '' || substr((string)$h, -strlen((string)$n)) === (string)$n; } }

/* Show fatal errors on screen instead of a blank white page (this console is LAN-only, so that is safe). */
ini_set('display_errors', '0');
register_shutdown_function(function () {
    $e = error_get_last();
    if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) return;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    echo '<div style="font:15px/1.5 system-ui,sans-serif;max-width:860px;margin:40px auto;padding:20px 24px;border:1px solid #fecaca;background:#fff7f7;border-radius:12px;color:#7f1d1d">'
       . '<h2 style="margin:0 0 8px">Dev console — PHP error</h2><p style="margin:0 0 8px"><b>' . htmlspecialchars($e['message']) . '</b></p>'
       . '<p style="margin:0;color:#64748b">' . htmlspecialchars($e['file']) . ' line ' . (int)$e['line'] . ' · PHP ' . PHP_VERSION . '</p>'
       . '<p style="margin:10px 0 0;color:#64748b">Send this message to support, or check: <code>sudo tail -n 20 /var/log/apache2/error.log</code></p></div>';
});

function cfg(): array {
    static $c = null;
    if ($c === null) {
        $c = ['dev_allow_ips' => ['192.168.10.0/24'], 'dev_password_hash' => ''];
        if (is_file(LLCT_CONF)) {
            if (!is_readable(LLCT_CONF)) { $GLOBALS['LLCT_CONF_ERROR'] = LLCT_CONF . ' is not readable by the web server — run: sudo chgrp www-data ' . LLCT_CONF . ' && sudo chmod 640 ' . LLCT_CONF; }
            else {
                try { $o = include LLCT_CONF; if (is_array($o)) $c = array_merge($c, $o); else $GLOBALS['LLCT_CONF_ERROR'] = LLCT_CONF . ' must end with  return [ ... ];'; }
                catch (\Throwable $e) { $GLOBALS['LLCT_CONF_ERROR'] = 'Mistake in ' . LLCT_CONF . ' line ' . $e->getLine() . ': ' . $e->getMessage() . ' — check the quotes and commas (use single quotes around the password hash).'; }
            }
        }
        if (getenv('LLCT_DEV_ALLOW')) $c['dev_allow_ips'] = explode(',', getenv('LLCT_DEV_ALLOW'));   // local tests
    }
    return $c;
}

function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }   // LAN only — never trust forwarded headers here

function ip_in(string $ip, string $cidr): bool {
    if (!str_contains($cidr, '/')) return $ip === $cidr;
    [$net, $bits] = explode('/', $cidr, 2);
    $a = @inet_pton($ip); $b = @inet_pton($net);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $bits = (int)$bits; $bytes = intdiv($bits, 8); $rem = $bits % 8;
    if (strncmp($a, $b, $bytes) !== 0) return false;
    if ($rem === 0) return true;
    $mask = chr((0xff << (8 - $rem)) & 0xff);
    return (($a[$bytes] & $mask) === ($b[$bytes] & $mask));
}

/* Hard stop for anyone outside the office network (Apache also blocks this — belt and braces). */
function lan_only(): void {
    $ip = client_ip();
    // requests that came through Cloudflare carry these headers — refuse them outright
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) || !empty($_SERVER['HTTP_CF_RAY'])) { http_response_code(403); exit('LAN only'); }
    foreach ((array)cfg()['dev_allow_ips'] as $c) if (ip_in($ip, trim($c))) return;
    http_response_code(403); exit('LAN only — this console is available on the office network only.');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $path = getenv('LLCT_DEV_DB') ?: (cfg()['dev_db'] ?? '/var/lib/llct/dev.db');
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0770, true);
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=3000;');
    return $pdo;
}

function dev_version(): string { return trim((string)@file_get_contents(DEV_ROOT . '/VERSION')) ?: 'dev'; }

/* session + optional password (LAN restriction always applies) */
function dev_session(): void {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/']);
    session_name('llct_dev');
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
function dev_logged_in(): bool { return cfg()['dev_password_hash'] === '' || !empty($_SESSION['dev_ok']); }

function dcfg(): array {
    $c = cfg();
    $web = getenv('LLCT_WEB') ?: ($c['deploy_web_root'] ?? '/var/www/html');
    $var = getenv('LLCT_VAR') ?: ($c['deploy_var'] ?? '/var/lib/llct');
    $targets = $c['deploy_targets'] ?? [
        'nexora' => ['label' => 'nexoracctv.com', 'path' => "$web/nexora", 'static' => true,  'protect' => []],
        'ae'     => ['label' => 'llct.ae',        'path' => "$web/ae",     'static' => true,  'protect' => []],
        'o2iot'  => ['label' => 'o2iot.ae',       'path' => "$web/o2iot",  'static' => true,  'protect' => ['assets/images/', 'assets/files/']],
        'net'    => ['label' => 'llct.net (WordPress)', 'path' => "$web/net", 'static' => false,
                     'protect' => ['wp-config.php', 'wp-content/uploads/', 'wp-content/mu-plugins/llct-shared.php', '.htaccess']],
        'shared' => ['label' => 'Shared API + data', 'path' => "$web/shared", 'static' => false, 'protect' => ['api/deployed.json']],
        'dev'    => ['label' => 'This Dev console', 'path' => "$web/dev", 'static' => false, 'protect' => [], 'update_only' => true],
    ];
    return [
        'targets' => $targets,
        'staging' => "$var/staging",
        'backups' => "$var/backups",
        'lock'    => "$var/deploy.lock",
        'keep_backups' => (int)($c['deploy_keep_backups'] ?? 10),
        'max_files' => 30000,
        'max_bytes' => 2 * 1024 * 1024 * 1024,     // 2 GB uncompressed (zip-bomb guard)
    ];
}

const ALWAYS_PROTECT = ['.well-known/'];
const SCRIPT_EXT = ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'pht', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp'];

function ddb(): PDO {
    $db = db();
    $db->exec('CREATE TABLE IF NOT EXISTS deploys (
        id INTEGER PRIMARY KEY AUTOINCREMENT, created TEXT NOT NULL DEFAULT (datetime(\'now\')),
        site TEXT NOT NULL, action TEXT NOT NULL, mode TEXT, filename TEXT, version TEXT,
        added INTEGER, changed INTEGER, removed INTEGER, backup TEXT, ip TEXT, ok INTEGER, note TEXT)');
    return $db;
}

function dlog(array $r): void {
    ddb()->prepare('INSERT INTO deploys (site, action, mode, filename, version, added, changed, removed, backup, ip, ok, note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$r['site'], $r['action'], $r['mode'] ?? null, $r['filename'] ?? null, $r['version'] ?? null, $r['added'] ?? 0, $r['changed'] ?? 0,
                   $r['removed'] ?? 0, $r['backup'] ?? null, client_ip(), $r['ok'] ?? 1, $r['note'] ?? null]);
}

function is_protected(string $rel, array $protect): bool {
    foreach (array_merge(ALWAYS_PROTECT, $protect) as $p) {
        if (str_ends_with($p, '/') ? str_starts_with($rel . '/', $p) || str_starts_with($rel, $p) : $rel === $p) return true;
    }
    return false;
}

function ignored_entry(string $name): bool {   // junk that zips from a Mac / Windows carry
    return str_starts_with($name, '__MACOSX/') || preg_match('#(^|/)(\.DS_Store|Thumbs\.db|desktop\.ini|\._[^/]*)$#i', $name) === 1;
}

/* Validate a zip and extract it into a fresh staging folder. Returns staging info or throws. */
function stage_zip(string $zipPath, string $origName, string $site): array {
    $D = dcfg(); $T = $D['targets'][$site] ?? null;
    if (!$T) throw new RuntimeException('Unknown site.');
    if (!class_exists('ZipArchive')) throw new RuntimeException('PHP zip extension is missing (sudo apt install php-zip).');
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) throw new RuntimeException('This is not a valid .zip file.');

    $names = []; $total = 0; $blocked = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $st = $z->statIndex($i); $n = $st['name'];
        if (ignored_entry($n)) continue;
        if ($n === '' || str_contains($n, "\0") || str_contains($n, '\\') || $n[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $n) || preg_match('#^[A-Za-z]:#', $n))
            throw new RuntimeException('Unsafe path inside the zip: ' . htmlspecialchars($n));
        $z->getExternalAttributesIndex($i, $os, $attr);
        if ($os === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) throw new RuntimeException('Symbolic links are not allowed: ' . htmlspecialchars($n));
        $total += $st['size'];
        if (!str_ends_with($n, '/')) {
            $names[] = $n;
            if ($T['static'] && in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), SCRIPT_EXT, true)) $blocked[] = $n;
        }
    }
    if (!$names) throw new RuntimeException('The zip is empty.');
    if (count($names) > $D['max_files']) throw new RuntimeException('Too many files in the zip.');
    if ($total > $D['max_bytes']) throw new RuntimeException('The zip is too large when unpacked.');
    if ($blocked) throw new RuntimeException($T['label'] . ' is a static site — script files are not allowed: ' . htmlspecialchars(implode(', ', array_slice($blocked, 0, 5))) . (count($blocked) > 5 ? ' …' : ''));

    // a zip made by "Compress folder" has one top folder (e.g. o2iot-website/) — deploy its contents
    $tops = array_unique(array_map(function ($n) { return explode('/', $n)[0]; }, $names));
    $strip = (count($tops) === 1 && str_contains($names[0], '/')) ? $tops[0] . '/' : '';

    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $dir = $D['staging'] . "/$id";
    if (!@mkdir("$dir/files", 0770, true)) throw new RuntimeException('Cannot create the staging folder ' . $D['staging']);
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = $z->getNameIndex($i);
        if (ignored_entry($n) || str_ends_with($n, '/')) continue;
        $rel = $strip ? substr($n, strlen($strip)) : $n;
        if ($rel === '') continue;
        $dst = "$dir/files/$rel";
        if (!is_dir(dirname($dst))) mkdir(dirname($dst), 0775, true);
        $in = $z->getStream($n); $out = fopen($dst, 'wb');
        if (!$in || !$out) throw new RuntimeException('Could not unpack ' . htmlspecialchars($n));
        stream_copy_to_stream($in, $out); fclose($in); fclose($out);
    }
    $z->close();

    $ver = null; $vf = "$dir/files/version.json";
    if (is_file($vf)) { $j = json_decode((string)file_get_contents($vf), true); $ver = $j['version'] ?? null; }
    elseif (is_file("$dir/files/api/VERSION")) $ver = trim((string)file_get_contents("$dir/files/api/VERSION"));
    $meta = ['id' => $id, 'site' => $site, 'filename' => basename($origName), 'version' => $ver, 'stripped' => $strip, 'created' => time(), 'files' => count($names)];
    file_put_contents("$dir/meta.json", json_encode($meta));
    return $meta;
}

function list_files(string $root, array $protect = [], bool $skipProtected = false): array {
    $out = [];
    if (!is_dir($root)) return $out;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($it as $f) {
        if (!$f->isFile() || $f->isLink()) continue;
        $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
        if ($skipProtected && is_protected($rel, $protect)) continue;
        $out[$rel] = $f->getSize();
    }
    ksort($out);
    return $out;
}

/* What would change: added / changed / removed (removed only in replace mode; protected files are never removed). */
function diff_stage(array $meta, string $mode): array {
    $D = dcfg(); $T = $D['targets'][$meta['site']];
    $src = $D['staging'] . "/{$meta['id']}/files";
    $new = list_files($src); $cur = list_files($T['path']);
    $added = $changed = $removed = $kept = [];
    foreach ($new as $rel => $size) {
        if (!isset($cur[$rel])) $added[] = $rel;
        elseif ($cur[$rel] !== $size || md5_file("$src/$rel") !== md5_file("{$T['path']}/$rel")) $changed[] = $rel;
    }
    foreach ($cur as $rel => $size) {
        if (isset($new[$rel])) continue;
        if ($mode === 'replace' && !is_protected($rel, $T['protect'])) $removed[] = $rel; else $kept[] = $rel;
    }
    return compact('added', 'changed', 'removed', 'kept');
}

function backup_site(string $site): ?string {
    $D = dcfg(); $T = $D['targets'][$site];
    if (!is_dir($T['path'])) return null;
    $files = list_files($T['path'], $T['protect'], true);   // big protected folders (photos, uploads) are not backed up — they are never touched
    if (!$files) return null;
    @mkdir($D['backups'] . "/$site", 0770, true);
    $ver = '';
    if (is_file("{$T['path']}/version.json")) { $j = json_decode((string)file_get_contents("{$T['path']}/version.json"), true); if (!empty($j['version'])) $ver = '-v' . preg_replace('/[^0-9A-Za-z.]/', '', $j['version']); }
    $name = "$site-" . date('Ymd-His') . "$ver.zip";
    $z = new ZipArchive();
    if ($z->open($D['backups'] . "/$site/$name", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Could not create the backup.');
    foreach ($files as $rel => $_) $z->addFile("{$T['path']}/$rel", $rel);
    $z->close();
    // keep the newest N backups
    $all = glob($D['backups'] . "/$site/*.zip") ?: []; rsort($all);
    foreach (array_slice($all, $D['keep_backups']) as $old) @unlink($old);
    return $name;
}

function apply_stage(array $meta, string $mode): array {
    $D = dcfg(); $T = $D['targets'][$meta['site']];
    $src = $D['staging'] . "/{$meta['id']}/files"; $dst = $T['path'];
    $lock = fopen($D['lock'], 'c'); if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another deploy is running — try again in a minute.');
    try {
        $diff = diff_stage($meta, $mode);
        $backup = backup_site($meta['site']);
        if (!is_dir($dst)) mkdir($dst, 0775, true);
        foreach (array_merge($diff['added'], $diff['changed']) as $rel) {
            $to = "$dst/$rel"; if (!is_dir(dirname($to))) mkdir(dirname($to), 0775, true);
            $tmp = dirname($to) . '/.deploy-' . bin2hex(random_bytes(4));
            if (!copy("$src/$rel", $tmp) || !rename($tmp, $to)) { @unlink($tmp); throw new RuntimeException("Could not write $rel — check folder permissions (www-data)."); }
            @chmod($to, 0664);
        }
        foreach ($diff['removed'] as $rel) @unlink("$dst/$rel");
        if ($diff['removed']) remove_empty_dirs($dst);
        // stamp version.json for static sites
        $vf = "$dst/version.json";
        if (is_file($vf)) { $j = json_decode((string)file_get_contents($vf), true) ?: []; $j['deployed'] = date('Y-m-d H:i:s T'); $j['via'] = 'upload: ' . $meta['filename']; file_put_contents($vf, json_encode($j) . "\n"); }
        if ($meta['site'] === 'shared' && is_dir("$dst/api")) file_put_contents("$dst/api/deployed.json", json_encode(['version' => $meta['version'], 'deployed' => date('Y-m-d H:i:s T'), 'via' => 'upload: ' . $meta['filename']]));
        dlog(['site' => $meta['site'], 'action' => $meta['restore'] ?? false ? 'restore' : 'deploy', 'mode' => $mode, 'filename' => $meta['filename'], 'version' => $meta['version'],
              'added' => count($diff['added']), 'changed' => count($diff['changed']), 'removed' => count($diff['removed']), 'backup' => $backup]);
        @unlink(sys_get_temp_dir() . '/llct-du-' . md5($dst));   // refresh the size shown on the Health page
        discard_stage($meta['id']);
        return $diff + ['backup' => $backup];
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

function remove_empty_dirs(string $root): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) if ($f->isDir() && !$f->isLink() && !(new FilesystemIterator($f->getPathname()))->valid()) @rmdir($f->getPathname());
}

function rrmdir(string $d): void {
    if (!is_dir($d)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($d);
}

function stage_meta(string $id): ?array {
    if (!preg_match('/^[0-9]{8}-[0-9]{6}-[0-9a-f]{6}$/', $id)) return null;
    $f = dcfg()['staging'] . "/$id/meta.json";
    return is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
}

function discard_stage(string $id): void { if (stage_meta($id)) rrmdir(dcfg()['staging'] . "/$id"); }

function cleanup_staging(): void {   // staged uploads older than 1 day
    foreach (glob(dcfg()['staging'] . '/*', GLOB_ONLYDIR) ?: [] as $d) if (filemtime($d) < time() - 86400) rrmdir($d);
}

function site_status(string $site): array {
    $T = dcfg()['targets'][$site]; $p = $T['path']; $v = null;
    if (is_file("$p/version.json")) $v = json_decode((string)file_get_contents("$p/version.json"), true);
    elseif ($site === 'shared' && is_file("$p/api/deployed.json")) $v = json_decode((string)file_get_contents("$p/api/deployed.json"), true);
    elseif ($site === 'shared' && is_file("$p/api/VERSION")) $v = ['version' => trim((string)file_get_contents("$p/api/VERSION"))];
    return ['exists' => is_dir($p), 'writable' => is_dir($p) ? is_writable($p) : is_writable(dirname($p)), 'version' => $v];
}

function backups(string $site): array {
    $out = [];
    foreach (glob(dcfg()['backups'] . "/$site/*.zip") ?: [] as $f) $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
    usort($out, function ($a, $b) { return $b['time'] <=> $a['time']; });
    return $out;
}

function backup_path(string $site, string $name): ?string {
    if (!isset(dcfg()['targets'][$site]) || !preg_match('/^[a-z0-9]+-[0-9]{8}-[0-9]{6}(-v[0-9A-Za-z.]+)?\.zip$/', $name)) return null;
    $p = dcfg()['backups'] . "/$site/$name";
    return is_file($p) ? $p : null;
}

/* ======================= Raspberry Pi health ======================= */
function sh(string $cmd): ?string {   // shell helper; returns null where exec is disabled
    if (!function_exists('shell_exec') || in_array('shell_exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) return null;
    $o = @shell_exec($cmd . ' 2>/dev/null'); return $o === null || $o === false ? null : trim($o);
}
function rf(string $f): ?string { return is_readable($f) ? trim((string)@file_get_contents($f)) : null; }

function cpu_times(): array {
    $out = [];
    foreach (file('/proc/stat') ?: [] as $l) {
        if (!preg_match('/^(cpu\d*)\s+(.*)$/', $l, $m)) continue;
        $v = array_map('intval', preg_split('/\s+/', trim($m[2])));
        $idle = ($v[3] ?? 0) + ($v[4] ?? 0); $tot = array_sum(array_slice($v, 0, 8));
        $out[$m[1]] = [$tot, $idle];
    }
    return $out;
}

function health_snapshot(bool $full = false): array {
    $a = cpu_times(); usleep(250000); $b = cpu_times();
    $cpu = []; foreach ($b as $k => [$t, $i]) { $dt = $t - ($a[$k][0] ?? 0); $di = $i - ($a[$k][1] ?? 0); $cpu[$k] = $dt > 0 ? round(100 * (1 - $di / $dt), 1) : 0.0; }
    $cores = max(1, count($cpu) - 1);

    $mi = []; foreach (file('/proc/meminfo') ?: [] as $l) if (preg_match('/^(\w+):\s+(\d+)/', $l, $m)) $mi[$m[1]] = (int)$m[2] * 1024;
    $memTotal = $mi['MemTotal'] ?? 0; $memAvail = $mi['MemAvailable'] ?? 0;

    $temp = rf('/sys/class/thermal/thermal_zone0/temp'); $temp = $temp !== null ? round((int)$temp / 1000, 1) : null;
    $freq = rf('/sys/devices/system/cpu/cpu0/cpufreq/scaling_cur_freq'); $freq = $freq !== null ? round((int)$freq / 1000) : null;
    $up = (float)explode(' ', (string)rf('/proc/uptime'))[0];

    $net = [];
    foreach (array_slice(file('/proc/net/dev') ?: [], 2) as $l) {
        [$if, $rest] = array_map('trim', explode(':', $l, 2)); if ($if === 'lo') continue;
        $v = preg_split('/\s+/', trim($rest)); $net[$if] = ['rx' => (int)$v[0], 'tx' => (int)$v[8]];
    }

    $disks = [];
    foreach (['/' => 'System (SD / SSD)', '/var/www' => 'Web folders'] as $p => $label) {
        if (!is_dir($p)) continue; $t = @disk_total_space($p); $f = @disk_free_space($p);
        if ($t) $disks[] = ['path' => $p, 'label' => $label, 'total' => $t, 'free' => $f, 'used_pct' => round(100 * (1 - $f / $t), 1)];
    }

    // throttling / under-voltage (www-data must be in the "video" group for vcgencmd — setup.sh does that)
    $thr = null; $t = sh('vcgencmd get_throttled');
    if ($t && preg_match('/0x([0-9a-f]+)/i', $t, $m)) {
        $v = hexdec($m[1]);
        $thr = ['raw' => '0x' . $m[1], 'now' => array_values(array_filter([$v & 1 ? 'Under-voltage' : null, $v & 2 ? 'Frequency capped' : null, $v & 4 ? 'Throttled' : null, $v & 8 ? 'Temperature limit' : null])),
                'since_boot' => array_values(array_filter([$v & 0x10000 ? 'Under-voltage' : null, $v & 0x20000 ? 'Frequency capped' : null, $v & 0x40000 ? 'Throttled' : null, $v & 0x80000 ? 'Temperature limit' : null]))];
    }

    $svc = [];
    // which services to watch — set 'dev_services' in /etc/llct/config.php to change (e.g. add your Pi Cloud or Immich service)
    $names = cfg()['dev_services'] ?? ['apache2' => 'Apache (websites)', 'cloudflared' => 'Cloudflare Tunnel', 'mariadb' => 'MariaDB (WordPress)', 'cron' => 'Cron'];
    $names = array_filter($names, function ($k) { return (bool)preg_match('/^[A-Za-z0-9@._-]+$/', (string)$k); }, ARRAY_FILTER_USE_KEY);
    $st = sh('systemctl is-active ' . implode(' ', array_keys($names)));
    if ($st !== null) { $lines = explode("\n", $st); $i = 0; foreach ($names as $k => $l) $svc[] = ['name' => $k, 'label' => $l, 'state' => trim($lines[$i++] ?? 'unknown')]; }

    $h = [
        'time' => date('Y-m-d H:i:s'), 'ts' => microtime(true),
        'cpu' => ['total' => $cpu['cpu'] ?? 0, 'cores' => array_values(array_diff_key($cpu, ['cpu' => 1])), 'count' => $cores, 'mhz' => $freq],
        'load' => sys_getloadavg() ?: [0, 0, 0], 'temp' => $temp,
        'mem' => ['total' => $memTotal, 'avail' => $memAvail, 'used_pct' => $memTotal ? round(100 * (1 - $memAvail / $memTotal), 1) : 0,
                  'swap_total' => $mi['SwapTotal'] ?? 0, 'swap_used' => ($mi['SwapTotal'] ?? 0) - ($mi['SwapFree'] ?? 0)],
        'uptime' => $up, 'net' => $net, 'disks' => $disks, 'throttle' => $thr, 'services' => $svc,
    ];
    if ($full) {
        $h['model'] = rtrim((string)rf('/proc/device-tree/model'), "\0")
            ?: trim(((string)rf('/sys/class/dmi/id/sys_vendor')) . ' ' . ((string)rf('/sys/class/dmi/id/product_name')))
            ?: php_uname('m');
        $os = []; foreach (file('/etc/os-release') ?: [] as $l) if (preg_match('/^(\w+)="?([^"]*)"?/', trim($l), $m)) $os[$m[1]] = $m[2];
        $h['os'] = $os['PRETTY_NAME'] ?? php_uname('s'); $h['kernel'] = php_uname('r'); $h['hostname'] = gethostname();
        $h['ips'] = sh('hostname -I') ?? ($_SERVER['SERVER_ADDR'] ?? '');
        $h['php'] = PHP_VERSION; $h['apache'] = $_SERVER['SERVER_SOFTWARE'] ?? '';
        $ps = sh('ps -eo pid,user,%cpu,%mem,etime,comm --sort=-%cpu | head -9');
        $h['procs'] = [];
        if ($ps) foreach (array_slice(explode("\n", $ps), 1) as $l) { $c = preg_split('/\s+/', trim($l), 6); if (count($c) === 6) $h['procs'][] = array_combine(['pid', 'user', 'cpu', 'mem', 'time', 'cmd'], $c); }
        $h['sites'] = [];
        foreach (dcfg()['targets'] as $k => $t) { $s = site_status($k); $h['sites'][] = ['key' => $k, 'label' => $t['label'], 'path' => $t['path'], 'exists' => $s['exists'], 'writable' => $s['writable'], 'version' => $s['version'], 'size' => folder_size($t['path'])]; }
    }
    return $h;
}

function folder_size(string $p): ?int {   // cached 5 minutes — du on a WordPress folder can take a moment
    if (!is_dir($p)) return null;
    $cache = sys_get_temp_dir() . '/llct-du-' . md5($p);
    if (is_file($cache) && filemtime($cache) > time() - 300) return (int)file_get_contents($cache);
    $o = sh('du -sb ' . escapeshellarg($p)); $n = $o !== null ? (int)$o : null;
    if ($n === null) { $n = 0; foreach (list_files($p) as $sz) $n += $sz; }
    @file_put_contents($cache, (string)$n);
    return $n;
}

/* Visitor numbers from the shared API database (written by /api/visits) — read-only */
function site_visits(string $site): ?array {
    static $pdo = false;
    if ($pdo === false) {
        $pdo = null; $f = getenv('LLCT_DB') ?: (cfg()['db'] ?? '/var/lib/llct/llct.db');
        if (is_readable($f)) { try { $pdo = new PDO('sqlite:' . $f, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } catch (Throwable $e) { $pdo = null; } }
    }
    if (!$pdo) return null;
    try {
        $q = $pdo->prepare('SELECT COUNT(*) v, COALESCE(SUM(views),0) p, SUM(day = ?) t FROM visits WHERE site = ?');
        $q->execute([date('Y-m-d'), $site]); $r = $q->fetch(PDO::FETCH_ASSOC);
        return ['visitors' => (int)$r['v'], 'today' => (int)$r['t'], 'views' => (int)$r['p']];
    } catch (Throwable $e) { return null; }   // table not created yet
}
