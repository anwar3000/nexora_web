<?php
/* Shared API library for all LLCT websites on the Raspberry Pi.
   Deployed to /var/www/html/shared/api and mapped to /api on every site (see pi/apache/llct-shared.conf).
   Secrets live OUTSIDE the repo in /etc/llct/config.php (copy pi/config.sample.php there). */

declare(strict_types=1);

const LLCT_DATA = __DIR__ . '/../data/company.json';
const LLCT_CONF = '/etc/llct/config.php';

/* PHP 7.4 compatibility (Raspberry Pi OS Bullseye ships PHP 7.4; these exist natively from PHP 8) */
if (!function_exists('str_contains'))    { function str_contains($h, $n): bool    { return $n === '' || strpos((string)$h, (string)$n) !== false; } }
if (!function_exists('str_starts_with')) { function str_starts_with($h, $n): bool { return $n === '' || strncmp((string)$h, (string)$n, strlen((string)$n)) === 0; } }
if (!function_exists('str_ends_with'))   { function str_ends_with($h, $n): bool   { return $n === '' || substr((string)$h, -strlen((string)$n)) === (string)$n; } }

function cfg(): array {
    static $c = null;
    if ($c === null) {
        $c = [
            'db'          => '/var/lib/llct/llct.db',
            'smtp_host'   => '', 'smtp_port' => 587, 'smtp_secure' => 'tls',   // tls (587) | ssl (465) | none
            'smtp_user'   => '', 'smtp_pass' => '',
            'mail_from'   => 'website@llct.ae', 'mail_from_name' => 'LLCT Websites',
            'admin_password_hash' => '',   // php -r 'echo password_hash("yourpass", PASSWORD_DEFAULT), "\n";'
            'rate_per_hour' => 5,
        ];
        if (is_file(LLCT_CONF) && is_readable(LLCT_CONF)) {
            try { $o = include LLCT_CONF; if (is_array($o)) $c = array_merge($c, $o); }
            catch (\Throwable $e) { error_log('llct: mistake in ' . LLCT_CONF . ' line ' . $e->getLine() . ': ' . $e->getMessage()); }
        }
        if (getenv('LLCT_DB')) $c['db'] = getenv('LLCT_DB');   // used by local tests
    }
    return $c;
}

function company(): array {
    static $d = null;
    if ($d === null) $d = json_decode((string)file_get_contents(LLCT_DATA), true) ?: [];
    return $d;
}

/* Which site is calling? Decided by the Host header (nexoracctv.com, llct.ae, llct.net, o2iot.ae, incl. www.) */
function site_key(): string {
    $env = getenv('LLCT_SITE') ?: ($_SERVER['LLCT_SITE'] ?? ($_SERVER['REDIRECT_LLCT_SITE'] ?? ''));
    if ($env !== '' && isset(company()['sites'][$env])) return $env;   // LAN preview ports
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/^www\./', '', $host);
    foreach (company()['sites'] ?? [] as $k => $s) if ($s['domain'] === $host) return $k;
    return 'unknown';
}

/* Real visitor IP behind Cloudflare Tunnel */
function client_ip(): string {
    return $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $path = cfg()['db'];
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0770, true);
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=3000;');
    $pdo->exec('CREATE TABLE IF NOT EXISTS enquiries (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        created TEXT NOT NULL DEFAULT (datetime(\'now\')),
        site TEXT NOT NULL, page TEXT, name TEXT NOT NULL, company TEXT, phone TEXT, email TEXT,
        interest TEXT, sites TEXT, message TEXT, ip TEXT, mailed INTEGER NOT NULL DEFAULT 0,
        status TEXT NOT NULL DEFAULT \'new\', note TEXT)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS ix_enq_created ON enquiries(created)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS ratelimit (ip TEXT NOT NULL, t INTEGER NOT NULL)');
    return $pdo;
}

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* Allow the four LLCT sites to call each other's API from the browser */
function cors(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $h = strtolower((string)parse_url($origin, PHP_URL_HOST));
    $h = preg_replace('/^www\./', '', $h);
    foreach (company()['sites'] ?? [] as $s) {
        if ($s['domain'] === $h) { header('Access-Control-Allow-Origin: ' . $origin); header('Vary: Origin'); break; }
    }
}

function one_line(string $v): string { return trim((string)preg_replace('/[\r\n]+/', ' ', $v)); }

/* ---------- minimal SMTP client (STARTTLS / SSL, AUTH LOGIN) ---------- */
function send_mail(array $to, string $subject, string $body, string $replyTo = ''): bool {
    $c = cfg();
    $subjEnc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $fromHdr = '=?UTF-8?B?' . base64_encode($c['mail_from_name']) . '?= <' . $c['mail_from'] . '>';
    $headers = "From: $fromHdr\r\n" . ($replyTo ? 'Reply-To: ' . one_line($replyTo) . "\r\n" : '')
             . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n";
    $b64 = chunk_split(base64_encode($body));

    if ($c['smtp_host'] === '') {   // no SMTP configured → try the local mail() (needs msmtp/postfix)
        return @mail(implode(', ', $to), $subjEnc, $b64, $headers, '-f' . $c['mail_from']);
    }
    $remote = ($c['smtp_secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['smtp_host'] . ':' . (int)$c['smtp_port'];
    $s = @stream_socket_client($remote, $errno, $err, 15);
    if (!$s) { error_log("llct smtp connect: $err"); return false; }
    stream_set_timeout($s, 15);
    $read = function () use ($s) { $r = ''; while (($l = fgets($s, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $r; };
    $cmd = function (string $line, array $ok) use ($s, $read) { fwrite($s, $line . "\r\n"); $r = $read(); if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException(trim($r)); return $r; };
    try {
        $read();
        $ehlo = gethostname() ?: 'localhost';
        $cmd("EHLO $ehlo", [250]);
        if ($c['smtp_secure'] === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('starttls failed');
            $cmd("EHLO $ehlo", [250]);
        }
        if ($c['smtp_user'] !== '') {
            $cmd('AUTH LOGIN', [334]); $cmd(base64_encode($c['smtp_user']), [334]); $cmd(base64_encode($c['smtp_pass']), [235]);
        }
        $cmd('MAIL FROM:<' . $c['mail_from'] . '>', [250]);
        foreach ($to as $r) $cmd('RCPT TO:<' . trim($r) . '>', [250, 251]);
        $cmd('DATA', [354]);
        $msg = 'To: ' . implode(', ', $to) . "\r\nSubject: $subjEnc\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(8)) . '@' . substr(strrchr($c['mail_from'], '@'), 1) . ">\r\n" . $headers . "\r\n" . $b64;
        $msg = preg_replace('/^\./m', '..', $msg);
        $cmd($msg . "\r\n.", [250]);
        $cmd('QUIT', [221]);
        fclose($s);
        return true;
    } catch (Throwable $e) {
        error_log('llct smtp: ' . $e->getMessage());
        @fclose($s);
        return false;
    }
}
