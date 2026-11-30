<?php
/* /api/admin/ — one inbox for the enquiries from ALL LLCT websites.
   Password: set admin_password_hash in /etc/llct/config.php. Every delete asks for confirmation. */
require dirname(__DIR__) . '/lib.php';

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || str_contains($_SERVER['HTTP_CF_VISITOR'] ?? '', 'https');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => $https, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/']);
session_name('llct_admin');
session_start();
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'");

$C = company(); $SITES = $C['sites'] ?? [];
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];
$self = strtok($_SERVER['REQUEST_URI'], '?');

/* ---------- login ---------- */
$hash = cfg()['admin_password_hash'];
if (isset($_GET['logout'])) { session_destroy(); header('Location: ' . $self); exit; }
if (empty($_SESSION['ok'])) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        usleep(400000);
        if ($hash !== '' && password_verify((string)($_POST['password'] ?? ''), $hash)) { session_regenerate_id(true); $_SESSION['ok'] = 1; header('Location: ' . $self); exit; }
        $err = $hash === '' ? 'No admin password set yet — see pi/README.md (admin_password_hash).' : 'Wrong password.';
    }
    page_head('Sign in');
    echo '<form method="post" class="login"><h1>Enquiries</h1><p class="mut">All LLCT websites</p>'
       . ($err ? '<p class="err">' . $h($err) . '</p>' : '')
       . '<input type="password" name="password" placeholder="Password" autofocus required><button>Sign in</button></form></body></html>';
    exit;
}

$db = db();

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Bad request'); }
    $id = (int)($_POST['id'] ?? 0);
    switch ($_POST['do'] ?? '') {
        case 'status':
            $st = in_array($_POST['status'] ?? '', ['new', 'in progress', 'done', 'spam'], true) ? $_POST['status'] : 'new';
            $db->prepare('UPDATE enquiries SET status = ?, note = ? WHERE id = ?')->execute([$st, mb_substr((string)($_POST['note'] ?? ''), 0, 1000), $id]);
            break;
        case 'delete':   // the browser has already asked "Are you sure?"
            $db->prepare('DELETE FROM enquiries WHERE id = ?')->execute([$id]);
            break;
    }
    header('Location: ' . $self . '?' . http_build_query(array_intersect_key($_GET, array_flip(['site', 'status', 'q']))));
    exit;
}

/* ---------- list ---------- */
$where = []; $args = [];
$fs = $_GET['site'] ?? ''; $fst = $_GET['status'] ?? ''; $q = trim((string)($_GET['q'] ?? ''));
if ($fs !== '') { $where[] = 'site = ?'; $args[] = $fs; }
if ($fst !== '') { $where[] = 'status = ?'; $args[] = $fst; }
if ($q !== '') { $where[] = '(name LIKE ? OR company LIKE ? OR phone LIKE ? OR email LIKE ? OR message LIKE ?)'; array_push($args, ...array_fill(0, 5, "%$q%")); }
$sql = 'SELECT * FROM enquiries' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 500';
$st = $db->prepare($sql); $st->execute($args); $rows = $st->fetchAll();

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="llct-enquiries-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['id', 'created', 'site', 'name', 'company', 'phone', 'email', 'interest', 'sites', 'message', 'status', 'note', 'page', 'ip']);
    foreach ($rows as $r) fputcsv($o, [$r['id'], $r['created'], $r['site'], $r['name'], $r['company'], $r['phone'], $r['email'], $r['interest'], $r['sites'], $r['message'], $r['status'], $r['note'], $r['page'], $r['ip']]);
    exit;
}
$counts = $db->query("SELECT site, COUNT(*) n, SUM(status='new') nw FROM enquiries GROUP BY site")->fetchAll(PDO::FETCH_UNIQUE);

page_head('Enquiries');
?>
<header><h1>Enquiries <span class="mut">· all LLCT websites</span></h1><a href="?logout=1">Sign out</a></header>
<div class="tiles">
<?php foreach ($SITES as $k => $s): $c = $counts[$k] ?? ['n' => 0, 'nw' => 0]; ?>
  <a class="tile<?= $fs === $k ? ' on' : '' ?>" href="?site=<?= $h($k) ?>"><b><?= $h($s['domain']) ?></b><span><?= (int)$c['n'] ?> total · <em><?= (int)$c['nw'] ?> new</em></span></a>
<?php endforeach; ?>
</div>
<form class="filters" method="get">
  <select name="site"><option value="">All sites</option><?php foreach ($SITES as $k => $s) echo '<option value="' . $h($k) . '"' . ($fs === $k ? ' selected' : '') . '>' . $h($s['domain']) . '</option>'; ?></select>
  <select name="status"><option value="">Any status</option><?php foreach (['new', 'in progress', 'done', 'spam'] as $x) echo '<option' . ($fst === $x ? ' selected' : '') . '>' . $x . '</option>'; ?></select>
  <input name="q" value="<?= $h($q) ?>" placeholder="Search name, phone, e-mail, message">
  <button>Filter</button>
  <a class="btn2" href="?<?= $h(http_build_query(['site' => $fs, 'status' => $fst, 'q' => $q, 'csv' => 1])) ?>">Export CSV</a>
</form>
<?php if (!$rows): ?><p class="empty">No enquiries yet.</p><?php endif; ?>
<?php foreach ($rows as $r): $act = '?' . http_build_query(['site' => $fs, 'status' => $fst, 'q' => $q]); ?>
<article class="enq st-<?= $h(str_replace(' ', '-', $r['status'])) ?>">
  <div class="top">
    <span class="tag"><?= $h($SITES[$r['site']]['domain'] ?? $r['site']) ?></span>
    <b><?= $h($r['name']) ?></b><?= $r['company'] ? ' · ' . $h($r['company']) : '' ?>
    <span class="mut">#<?= (int)$r['id'] ?> · <?= $h($r['created']) ?> UTC<?= $r['mailed'] ? '' : ' · <span class="err">e-mail not sent</span>' ?></span>
  </div>
  <div class="meta">
    <?php if ($r['phone']): $wa = preg_replace('/\D/', '', $r['phone']); if (str_starts_with($wa, '0')) $wa = '971' . substr($wa, 1); ?>
      <a href="tel:<?= $h($r['phone']) ?>"><?= $h($r['phone']) ?></a> · <a href="https://wa.me/<?= $h($wa) ?>" target="_blank" rel="noopener">WhatsApp</a>
    <?php endif; ?>
    <?php if ($r['email']): ?> · <a href="mailto:<?= $h($r['email']) ?>"><?= $h($r['email']) ?></a><?php endif; ?>
    <?php if ($r['interest']): ?> · <?= $h($r['interest']) ?><?php endif; ?>
    <?php if ($r['sites']): ?> · Sites: <?= $h($r['sites']) ?><?php endif; ?>
  </div>
  <?php if ($r['message']): ?><p class="msg"><?= nl2br($h($r['message'])) ?></p><?php endif; ?>
  <div class="acts">
    <form method="post" action="<?= $h($act) ?>" class="row">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="do" value="status"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <select name="status"><?php foreach (['new', 'in progress', 'done', 'spam'] as $x) echo '<option' . ($r['status'] === $x ? ' selected' : '') . '>' . $x . '</option>'; ?></select>
      <input name="note" value="<?= $h($r['note']) ?>" placeholder="Note (who is following up…)">
      <button>Save</button>
    </form>
    <form method="post" action="<?= $h($act) ?>" onsubmit="return confirm('Delete enquiry #<?= (int)$r['id'] ?> from <?= $h(addslashes($r['name'])) ?>?\n\nThis cannot be undone.');">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <button class="del">Delete</button>
    </form>
  </div>
</article>
<?php endforeach; ?>
</body></html>
<?php
function page_head(string $t): void { ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= htmlspecialchars($t) ?> — LLCT</title>
<style>
*{box-sizing:border-box}body{font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;margin:0 auto;max-width:1100px;padding:20px;color:#0f172a;background:#f6f8fb}
a{color:#0b63ce}h1{font-size:1.4rem;margin:0}.mut{color:#64748b;font-weight:400;font-size:.9em}.err{color:#c0262d}
header{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px}
.tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:14px}
.tile{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px;text-decoration:none;color:inherit;display:flex;flex-direction:column}.tile.on{border-color:#0b63ce;box-shadow:0 0 0 2px #0b63ce22}.tile span{color:#64748b;font-size:.88rem}.tile em{color:#0b63ce;font-style:normal;font-weight:600}
.filters{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}.filters input{flex:1;min-width:200px}
input,select,button{font:inherit;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff}button,.btn2{background:#0b63ce;color:#fff;border-color:#0b63ce;cursor:pointer;text-decoration:none;padding:8px 14px;border-radius:8px}.btn2{background:#fff;color:#0b63ce}
.enq{background:#fff;border:1px solid #e2e8f0;border-left:4px solid #0b63ce;border-radius:10px;padding:14px 16px;margin-bottom:10px}
.enq.st-done{border-left-color:#16a34a;opacity:.8}.enq.st-in-progress{border-left-color:#f59e0b}.enq.st-spam{border-left-color:#94a3b8;opacity:.6}
.top{display:flex;flex-wrap:wrap;gap:8px;align-items:baseline}.tag{background:#e8f1fd;color:#0b63ce;border-radius:20px;padding:1px 10px;font-size:.8rem;font-weight:600}
.meta{margin:4px 0;color:#334155}.msg{white-space:normal;background:#f8fafc;border-radius:8px;padding:10px 12px;margin:8px 0}
.acts{display:flex;gap:8px;flex-wrap:wrap;justify-content:space-between}.row{display:flex;gap:6px;flex:1;flex-wrap:wrap}.row input{flex:1;min-width:160px}
.del{background:#fff;color:#c0262d;border-color:#f1c4c6}.empty{color:#64748b;text-align:center;padding:40px}
.login{max-width:320px;margin:12vh auto;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:28px;display:flex;flex-direction:column;gap:10px}
</style></head><body>
<?php }
