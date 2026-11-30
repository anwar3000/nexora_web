<?php
/* LLCT Dev console — http://192.168.10.250/dev  (office LAN only)
   Health: live CPU / temperature / RAM / load / disk / network / services / processes of the Raspberry Pi
   Deploy: upload a site's .zip → review every change → Deploy (automatic backup) → roll back any time
   Every deploy / restore / delete asks for confirmation. Version shown at the bottom. */
declare(strict_types=1);
require __DIR__ . '/lib.php';
lan_only();
dev_session();
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:");
$csrf = $_SESSION['csrf'];

$D = dcfg(); $TG = $D['targets'];
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$self = strtok($_SERVER['REQUEST_URI'], '?');
$go = function (array $q = []) use ($self) {
    $url = $self . ($q ? '?' . http_build_query($q) : '');
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') { header('Content-Type: application/json'); echo json_encode(['go' => $url]); exit; }
    header('Location: ' . $url); exit;
};
$flash = function (string $type, string $msg) { $_SESSION['flash'] = [$type, $msg]; };
function bytes($n) { $u = ['B', 'KB', 'MB', 'GB']; $i = 0; while ($n >= 1024 && $i < 3) { $n /= 1024; $i++; } return round($n, $i ? 1 : 0) . ' ' . $u[$i]; }
function ini_bytes($v) { $v = trim((string)$v); $n = (float)$v; switch (strtolower(substr($v, -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; } return (int)$n; }

/* ---------- login ---------- */
$hash = cfg()['dev_password_hash'] ?? '';
if (isset($_GET['logout'])) { session_destroy(); $go(); }
if (!dev_logged_in()) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        usleep(600000);
        if (password_verify((string)($_POST['password'] ?? ''), $hash)) { session_regenerate_id(true); $_SESSION['dev_ok'] = 1; $go(); }
        $err = 'Wrong password.';
        dlog(['site' => '-', 'action' => 'login-failed', 'ok' => 0]);
    }
    head('Dev console — sign in');
    echo '<form method="post" class="login card"><div class="brand">LLCT <b>Dev</b></div><p class="mut">Raspberry Pi health and website deploys · office network only</p>'
       . ($err ? '<p class="err">' . $h($err) . '</p>' : '')
       . '<input type="password" name="password" placeholder="Password" autofocus required><button class="btn">Sign in</button></form></body></html>';
    exit;
}

cleanup_staging();

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Bad request (session expired) — go back and reload.'); }
    $do = $_POST['do'] ?? '';
    try {
        if ($do === 'upload') {
            $site = (string)($_POST['site'] ?? '');
            $mode = ($_POST['mode'] ?? 'update') === 'replace' ? 'replace' : 'update';
            if (!isset($TG[$site])) throw new RuntimeException('Choose a website.');
            if (!empty($TG[$site]['update_only'])) $mode = 'update';
            $f = $_FILES['zip'] ?? null;
            if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Choose a .zip file.');
            if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new RuntimeException('The file is bigger than the upload limit.');
            if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed (code ' . (int)$f['error'] . ').');
            if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'zip') throw new RuntimeException('Only .zip files can be deployed.');
            $meta = stage_zip($f['tmp_name'], $f['name'], $site);
            $go(['tab' => 'deploy', 'stage' => $meta['id'], 'mode' => $mode]);
        }
        if ($do === 'deploy') {
            $meta = stage_meta((string)($_POST['id'] ?? '')); if (!$meta) throw new RuntimeException('This upload has expired — upload it again.');
            $mode = ($_POST['mode'] ?? '') === 'replace' && empty($TG[$meta['site']]['update_only']) ? 'replace' : 'update';
            $r = apply_stage($meta, $mode);
            $flash('ok', "Deployed {$meta['filename']} to {$TG[$meta['site']]['label']}" . ($meta['version'] ? " — v{$meta['version']}" : '') . ': '
                . count($r['added']) . ' added, ' . count($r['changed']) . ' changed, ' . count($r['removed']) . ' removed.' . ($r['backup'] ? " Backup: {$r['backup']}" : ''));
            $go(['tab' => 'deploy']);
        }
        if ($do === 'cancel') { discard_stage((string)($_POST['id'] ?? '')); $flash('info', 'Upload discarded — nothing was changed.'); $go(['tab' => 'deploy']); }
        if ($do === 'restore') {
            $site = (string)($_POST['site'] ?? ''); $p = backup_path($site, (string)($_POST['name'] ?? ''));
            if (!$p) throw new RuntimeException('Backup not found.');
            $meta = stage_zip($p, basename($p), $site);
            $meta['restore'] = true;
            $r = apply_stage($meta, 'replace');
            $flash('ok', "Restored {$TG[$site]['label']} from " . basename($p) . '. (The version before the restore was backed up too.)');
            $go(['tab' => 'deploy']);
        }
        if ($do === 'delete_backup') {
            $site = (string)($_POST['site'] ?? ''); $p = backup_path($site, (string)($_POST['name'] ?? ''));
            if (!$p) throw new RuntimeException('Backup not found.');
            unlink($p); dlog(['site' => $site, 'action' => 'delete-backup', 'filename' => basename($p)]);
            $flash('info', 'Deleted backup ' . basename($p) . '.'); $go(['tab' => 'deploy']);
        }
    } catch (Throwable $e) {
        dlog(['site' => $_POST['site'] ?? '-', 'action' => $do . '-failed', 'filename' => $_FILES['zip']['name'] ?? null, 'ok' => 0, 'note' => mb_substr($e->getMessage(), 0, 300)]);
        $flash('err', $e->getMessage()); $go(['tab' => 'deploy']);
    }
}

/* download a backup */
if (isset($_GET['download'], $_GET['site']) && hash_equals($csrf, (string)($_GET['t'] ?? ''))) {
    $p = backup_path((string)$_GET['site'], (string)$_GET['download']);
    if ($p) { header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . basename($p) . '"'); header('Content-Length: ' . filesize($p)); readfile($p); exit; }
}

$fl = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
$maxUp = min(ini_bytes(ini_get('upload_max_filesize')), ini_bytes(ini_get('post_max_size')));
$tab = $_GET['tab'] ?? (isset($_GET['stage']) ? 'deploy' : (isset($_GET['history']) ? 'history' : 'health'));
head('Dev console — ' . ucfirst($tab));
?>
<header class="top"><div class="brand">LLCT <b>Dev</b> <span class="mut host"><?= $h(gethostname()) ?></span></div>
<nav><a href="?tab=health"<?= $tab === 'health' ? ' class="on"' : '' ?>>Health</a><a href="?tab=deploy"<?= $tab === 'deploy' ? ' class="on"' : '' ?>>Deploy</a><a href="?tab=history"<?= $tab === 'history' ? ' class="on"' : '' ?>>History</a><?= $hash !== '' ? '<a href="?logout=1">Sign out</a>' : '' ?></nav></header>
<?php if ($fl): ?><div class="flash <?= $h($fl[0]) ?>"><?= $h($fl[1]) ?></div><?php endif; ?>
<?php if (!empty($GLOBALS['LLCT_CONF_ERROR'])): ?><div class="flash err"><b>Settings file problem:</b> <?= $h($GLOBALS['LLCT_CONF_ERROR']) ?></div><?php endif; ?>
<?php if (!class_exists('ZipArchive')): ?><div class="flash err">PHP zip extension missing — deploys won't work until you run <code>sudo apt install php-zip && sudo systemctl restart apache2</code></div><?php endif; ?>
<?php if (!in_array('sqlite', PDO::getAvailableDrivers(), true)): ?><div class="flash err">PHP SQLite missing — run <code>sudo apt install php-sqlite3 && sudo systemctl restart apache2</code></div><?php endif; ?>

<?php
/* ---------- preview a staged upload ---------- */
if (isset($_GET['stage'])):
    $meta = stage_meta((string)$_GET['stage']);
    if (!$meta): ?><div class="flash err">This upload has expired or was already deployed. <a href="<?= $h($self) ?>">Back</a></div><?php
    else:
        $mode = ($_GET['mode'] ?? '') === 'replace' ? 'replace' : 'update';
        $d = diff_stage($meta, $mode); $T = $TG[$meta['site']]; $st = site_status($meta['site']);
        $cv = $st['version']['version'] ?? null;
        $list = function (string $title, array $items, string $cls) use ($h) {
            if (!$items) return;
            echo '<details class="chg ' . $cls . '"' . (count($items) <= 25 ? ' open' : '') . '><summary>' . $title . ' <b>' . count($items) . '</b></summary><ul>';
            foreach (array_slice($items, 0, 400) as $i) echo '<li>' . $h($i) . '</li>';
            if (count($items) > 400) echo '<li>… and ' . (count($items) - 400) . ' more</li>';
            echo '</ul></details>';
        };
?>
<section class="card">
  <h2>Review before deploying</h2>
  <div class="facts">
    <div><span>Website</span><b><?= $h($T['label']) ?></b><small><?= $h($T['path']) ?></small></div>
    <div><span>File</span><b><?= $h($meta['filename']) ?></b><small><?= (int)$meta['files'] ?> files<?= $meta['stripped'] ? ' · top folder “' . $h(rtrim($meta['stripped'], '/')) . '” removed' : '' ?></small></div>
    <div><span>Version</span><b><?= $cv ? 'v' . $h($cv) : '—' ?> → <?= $meta['version'] ? 'v' . $h($meta['version']) : 'unknown' ?></b><small><?= $meta['version'] && $cv && version_compare($meta['version'], $cv, '<') ? '<span class="err">Older than the live version</span>' : '&nbsp;' ?></small></div>
    <div><span>Mode</span><b><?= $mode === 'replace' ? 'Replace (exact copy)' : 'Update (add / overwrite only)' ?></b><small><?= $mode === 'replace' ? 'files not in the zip are removed' : 'nothing is removed' ?></small></div>
  </div>
  <?php if (!$st['writable']): ?><p class="flash err">The web folder is not writable by the web server — run <code>sudo chown -R www-data:www-data <?= $h($T['path']) ?></code> on the Pi.</p><?php endif; ?>
  <?php if (!$d['added'] && !$d['changed'] && !$d['removed']): ?><p class="flash info">No differences — the live site already matches this zip.</p><?php endif; ?>
  <?php $list('New files', $d['added'], 'add'); $list('Changed files', $d['changed'], 'chgd'); $list('Will be removed', $d['removed'], 'del');
        if ($mode === 'update' && $d['kept']) $list('Not in the zip — kept as they are', $d['kept'], 'keep');
        if ($T['protect']) echo '<p class="mut">Always kept, never removed: ' . $h(implode(', ', $T['protect'])) . '</p>'; ?>
  <div class="row">
    <form method="post" onsubmit="return confirm(<?= $h(json_encode('Deploy ' . $meta['filename'] . ' to ' . $T['label'] . '?' . "\n\n" . count($d['added']) . ' new, ' . count($d['changed']) . ' changed, ' . count($d['removed']) . " removed.\nA backup of the current site is made first.")) ?>)">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="do" value="deploy"><input type="hidden" name="id" value="<?= $h($meta['id']) ?>"><input type="hidden" name="mode" value="<?= $mode ?>">
      <button class="btn big">Deploy to <?= $h($T['label']) ?></button>
    </form>
    <?php if (empty($T['update_only'])): ?><?php if ($mode === 'update'): ?><a class="btn ghost" href="?tab=deploy&amp;stage=<?= $h($meta['id']) ?>&amp;mode=replace">Preview as Replace</a><?php else: ?><a class="btn ghost" href="?tab=deploy&amp;stage=<?= $h($meta['id']) ?>&amp;mode=update">Preview as Update</a><?php endif; ?><?php endif; ?>
    <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?= $h($meta['id']) ?>"><button class="btn ghost">Cancel</button></form>
  </div>
</section>
<?php endif;

/* ---------- history ---------- */
elseif ($tab === 'history'):
    $rows = ddb()->query('SELECT * FROM deploys ORDER BY id DESC LIMIT 300')->fetchAll(); ?>
<section class="card"><h2>History</h2>
<table><tr><th>When (UTC)</th><th>Site</th><th>Action</th><th>File</th><th>Version</th><th>+ / ~ / −</th><th>Backup</th><th>IP</th></tr>
<?php foreach ($rows as $r): ?><tr class="<?= $r['ok'] ? '' : 'bad' ?>"><td><?= $h($r['created']) ?></td><td><?= $h($TG[$r['site']]['label'] ?? $r['site']) ?></td><td><?= $h($r['action']) ?><?= $r['mode'] ? ' · ' . $h($r['mode']) : '' ?><?= $r['note'] ? '<br><small class="err">' . $h($r['note']) . '</small>' : '' ?></td>
<td><?= $h($r['filename']) ?></td><td><?= $r['version'] ? 'v' . $h($r['version']) : '' ?></td><td><?= (int)$r['added'] ?> / <?= (int)$r['changed'] ?> / <?= (int)$r['removed'] ?></td><td><small><?= $h($r['backup']) ?></small></td><td><small><?= $h($r['ip']) ?></small></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="mut">Nothing deployed yet.</td></tr><?php endif; ?>
</table></section>

<?php
/* ---------- health ---------- */
elseif ($tab === 'health'): include __DIR__ . '/health-view.php';

/* ---------- deploy dashboard ---------- */
else: ?>
<section class="card">
  <h2>Upload a website update</h2>
  <form method="post" enctype="multipart/form-data" class="up" id="upform">
    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="do" value="upload">
    <label>Website<select name="site" id="site" required><option value="">Choose…</option>
      <?php foreach ($TG as $k => $t) echo '<option value="' . $h($k) . '">' . $h($t['label']) . '</option>'; ?></select></label>
    <label>Zip file<input type="file" name="zip" id="zip" accept=".zip,application/zip" required></label>
    <fieldset><legend>Mode</legend>
      <label class="radio"><input type="radio" name="mode" value="update" checked> <b>Update</b> — add and overwrite files, remove nothing</label>
      <label class="radio"><input type="radio" name="mode" value="replace"> <b>Replace</b> — make the site an exact copy of the zip (protected folders kept)</label>
    </fieldset>
    <button class="btn big" id="upbtn">Upload &amp; check</button>
    <p class="mut">Nothing changes on the live site until you review and press <b>Deploy</b>. Max upload: <?= bytes($maxUp) ?>.</p>
    <div class="prog" hidden><div></div><span></span></div>
  </form>
</section>

<section class="grid">
<?php foreach ($TG as $k => $t): $st = site_status($k); $v = $st['version'] ?? null; $bk = backups($k); ?>
  <div class="card site">
    <div class="sh"><b><?= $h($t['label']) ?></b><span class="pill <?= $st['exists'] ? ($st['writable'] ? 'ok' : 'warn') : 'off' ?>"><?= $st['exists'] ? ($st['writable'] ? 'ready' : 'not writable') : 'empty' ?></span></div>
    <div class="ver"><?= !empty($v['version']) ? 'v' . $h($v['version']) : 'no version' ?></div>
    <small class="mut"><?= !empty($v['deployed']) ? 'deployed ' . $h($v['deployed']) : (!empty($v['built']) ? 'built ' . $h($v['built']) : '&nbsp;') ?><?= !empty($v['via']) ? '<br>' . $h($v['via']) : (!empty($v['commit']) ? '<br>git ' . $h($v['commit']) : '') ?></small>
    <small class="mut path"><?= $h($t['path']) ?></small>
    <details><summary>Backups (<?= count($bk) ?>)</summary>
      <?php if (!$bk) echo '<p class="mut">A backup is made automatically before every deploy.</p>'; ?>
      <?php foreach ($bk as $b): ?>
      <div class="bk"><span><?= $h($b['name']) ?><small><?= bytes($b['size']) ?> · <?= date('d M Y H:i', $b['time']) ?></small></span>
        <a class="btn ghost sm" href="?tab=deploy&amp;download=<?= $h($b['name']) ?>&amp;site=<?= $h($k) ?>&amp;t=<?= $csrf ?>">Download</a>
        <form method="post" onsubmit="return confirm(<?= $h(json_encode('Restore ' . $t['label'] . ' to ' . $b['name'] . "?\n\nThe live site will be replaced by this backup (protected folders are kept). The current version is backed up first.")) ?>)">
          <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="do" value="restore"><input type="hidden" name="site" value="<?= $h($k) ?>"><input type="hidden" name="name" value="<?= $h($b['name']) ?>"><button class="btn ghost sm">Restore</button></form>
        <form method="post" onsubmit="return confirm(<?= $h(json_encode('Delete backup ' . $b['name'] . "?\n\nThis cannot be undone.")) ?>)">
          <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="do" value="delete_backup"><input type="hidden" name="site" value="<?= $h($k) ?>"><input type="hidden" name="name" value="<?= $h($b['name']) ?>"><button class="btn danger sm">Delete</button></form>
      </div>
      <?php endforeach; ?>
    </details>
  </div>
<?php endforeach; ?>
</section>
<script>
(function(){
  var f=document.getElementById('upform'), z=document.getElementById('zip'), s=document.getElementById('site'), max=<?= (int)$maxUp ?>;
  z.addEventListener('change',function(){var n=(z.files[0]||{}).name||'';var m=n.toLowerCase();
    if(!s.value){ if(m.indexOf('nexora')===0)s.value='nexora'; else if(m.indexOf('ae')===0||m.indexOf('llct-ae')===0)s.value='ae'; else if(m.indexOf('o2iot')===0)s.value='o2iot'; else if(m.indexOf('shared')===0)s.value='shared'; else if(m.indexOf('net')===0||m.indexOf('llct-net')===0)s.value='net'; else if(m.indexOf('dev')===0)s.value='dev'; }});
  f.addEventListener('submit',function(e){
    var file=z.files[0]; if(!file) return;
    if(max && file.size>max){e.preventDefault();alert('This file is '+(file.size/1048576).toFixed(1)+' MB — the upload limit is '+(max/1048576).toFixed(0)+' MB.');return;}
    if(document.querySelector('input[name=mode]:checked').value==='replace' && !confirm('Replace mode: files on the live site that are not in the zip will be removed (after a backup).\n\nYou will still see the full list and confirm before anything changes. Continue?')){e.preventDefault();return;}
    if(!window.FormData||!window.XMLHttpRequest) return;
    e.preventDefault();
    var p=f.querySelector('.prog'), bar=p.querySelector('div'), t=p.querySelector('span'), b=document.getElementById('upbtn');
    p.hidden=false; b.disabled=true;
    var x=new XMLHttpRequest(); x.open('POST', location.pathname); x.setRequestHeader('X-Requested-With','XMLHttpRequest');
    x.upload.onprogress=function(ev){ if(ev.lengthComputable){var pc=Math.round(ev.loaded/ev.total*100); bar.style.width=pc+'%'; t.textContent=pc<100?'Uploading '+pc+'%':'Checking the zip…';}};
    x.onload=function(){ var u=location.pathname+'?tab=deploy'; try{ u=JSON.parse(x.responseText).go||u; }catch(err){ if(x.status===413) alert('The file is too large for the server.'); } location.href=u; };
    x.onerror=function(){ b.disabled=false; t.textContent='Upload failed — check the connection and try again.'; };
    x.send(new FormData(f));
  });
})();
</script>
<?php endif; ?>
<footer class="foot">LLCT Dev console · v<?= $h(dev_version()) ?> · <?= $h(client_ip()) ?></footer>
</body></html>
<?php
function head(string $t): void { ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= htmlspecialchars($t) ?></title><link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%230b5cd5'/%3E%3Cpath d='M9 22V10h5a6 6 0 0 1 0 12z' fill='%23fff'/%3E%3C/svg%3E">
<style>
*{box-sizing:border-box}body{margin:0 auto;max-width:1180px;padding:18px;font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#0f172a;background:#f1f5f9}
a{color:#0b5cd5}.mut{color:#64748b}.err{color:#b91c1c}code{background:#0f172a0d;padding:1px 5px;border-radius:5px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px}.top nav{display:flex;gap:4px}
.top nav a{padding:7px 14px;border-radius:9px;text-decoration:none;color:#334155;font-weight:600}.top nav a.on{background:#0b5cd5;color:#fff}.top nav a:hover:not(.on){background:#e2e8f0}.host{font-size:.85rem;margin-left:6px}
.brand{font-size:1.25rem;letter-spacing:-.01em}.brand b{color:#0b5cd5}
.card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px;margin-bottom:14px;box-shadow:0 1px 2px #0f172a0a}
h2{margin:0 0 14px;font-size:1.15rem}
.btn{display:inline-flex;align-items:center;gap:6px;background:#0b5cd5;color:#fff;border:1px solid #0b5cd5;border-radius:9px;padding:9px 16px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
.btn:hover{filter:brightness(1.07)}.btn:disabled{opacity:.6;cursor:wait}.btn.big{padding:12px 22px}.btn.sm{padding:4px 10px;font-size:.85rem}
.btn.ghost{background:#fff;color:#0f172a;border-color:#cbd5e1}.btn.danger{background:#fff;color:#b91c1c;border-color:#fecaca}
input,select{font:inherit;padding:9px 11px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;width:100%}
.up{display:grid;grid-template-columns:1fr 1.4fr;gap:14px;align-items:end}.up label{display:grid;gap:5px;font-weight:600;font-size:.9rem}
.up fieldset,.up .mut,.up .prog{grid-column:1/-1}.up fieldset{border:1px solid #e2e8f0;border-radius:10px;padding:8px 14px;margin:0}
.up legend{font-weight:600;font-size:.9rem;padding:0 4px}.radio{display:flex!important;gap:8px;align-items:center;font-weight:400!important;padding:4px 0}.radio input{width:auto}
.up .btn{justify-self:start}
.prog{position:relative;height:28px;background:#e2e8f0;border-radius:8px;overflow:hidden}.prog div{height:100%;width:0;background:#0b5cd5;transition:width .2s}
.prog span{position:absolute;inset:0;display:grid;place-items:center;font-size:.85rem;font-weight:600;color:#0f172a}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px}.site{display:flex;flex-direction:column;gap:4px;margin:0}
.sh{display:flex;justify-content:space-between;align-items:center}.ver{font-size:1.6rem;font-weight:700;letter-spacing:-.02em}
.path{font-family:ui-monospace,monospace;font-size:.78rem}
.pill{font-size:.72rem;font-weight:700;border-radius:20px;padding:2px 9px;text-transform:uppercase;letter-spacing:.04em}
.pill.ok{background:#dcfce7;color:#166534}.pill.warn{background:#fef3c7;color:#92400e}.pill.off{background:#f1f5f9;color:#64748b}
details summary{cursor:pointer;font-weight:600;margin-top:8px}
.bk{display:flex;flex-wrap:wrap;gap:6px;align-items:center;border-top:1px solid #f1f5f9;padding:8px 0}.bk span{flex:1 1 100%;font-size:.82rem;word-break:break-all}.bk small{display:block;color:#64748b}
.facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-bottom:14px}
.facts div{background:#f8fafc;border-radius:10px;padding:12px}.facts span{display:block;font-size:.75rem;text-transform:uppercase;letter-spacing:.06em;color:#64748b}.facts b{display:block;word-break:break-all}.facts small{color:#64748b}
.chg{border:1px solid #e2e8f0;border-radius:10px;padding:8px 14px;margin:8px 0}.chg ul{margin:8px 0 4px;padding-left:18px;max-height:260px;overflow:auto;font-family:ui-monospace,monospace;font-size:.82rem}
.chg.add summary b{color:#15803d}.chg.chgd summary b{color:#b45309}.chg.del summary b{color:#b91c1c}.chg.del{border-color:#fecaca;background:#fff7f7}
.row{display:flex;flex-wrap:wrap;gap:10px;margin-top:16px;align-items:center}.row form{margin:0}
.flash{padding:12px 16px;border-radius:10px;margin-bottom:14px}.flash.ok{background:#dcfce7;color:#14532d}.flash.err{background:#fee2e2;color:#7f1d1d}.flash.info{background:#e0f2fe;color:#0c4a6e}
table{width:100%;border-collapse:collapse;font-size:.88rem}th,td{text-align:left;padding:8px;border-bottom:1px solid #f1f5f9;vertical-align:top}th{font-size:.75rem;text-transform:uppercase;color:#64748b}
tr.bad td{background:#fff7f7}
.login{max-width:360px;margin:12vh auto;display:grid;gap:12px}
.foot{text-align:center;color:#94a3b8;font-size:.8rem;margin:20px 0}
/* health */
.hero{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}.hero b{display:block;font-size:1.05rem}.hero small{color:#64748b}
.lbl{display:block;font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#64748b;margin-bottom:2px}
.hgrid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:14px}.hgrid.two{grid-template-columns:1fr 1fr}.hgrid .card{margin:0}
@media(max-width:960px){.hgrid{grid-template-columns:1fr 1fr}}@media(max-width:600px){.hgrid,.hgrid.two{grid-template-columns:1fr}}
.m{display:flex;flex-direction:column;gap:6px;color:#0b5cd5}.m .mut,.m .lbl{color:#64748b}
.big{font-size:2.4rem;font-weight:800;line-height:1;color:#0f172a;letter-spacing:-.03em}.big small{font-size:1rem;color:#64748b;margin-left:3px;font-weight:600}
.big.warn span{color:#b45309}.big.crit span{color:#b91c1c}
.bar{height:8px;background:#e2e8f0;border-radius:6px;overflow:hidden}.bar div{height:100%;width:0;background:#16a34a;transition:width .5s}.bar div.warn{background:#f59e0b}.bar div.crit{background:#dc2626}
.cores{display:flex;gap:4px;height:34px;align-items:flex-end}.cores span{flex:1;height:100%;background:#e2e8f0;border-radius:4px;display:flex;align-items:flex-end;overflow:hidden}
.cores i{display:block;width:100%;background:#16a34a;transition:height .5s}.cores i.warn{background:#f59e0b}.cores i.crit{background:#dc2626}
.spark{width:100%;height:34px;margin-top:auto}
h3{margin:0 0 12px;font-size:1rem}
.mini{font-size:.85rem}.mini td,.mini th{padding:6px 8px}.mini code{font-size:.8rem}
.disk{margin-bottom:12px}.dl{display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;font-size:.88rem;margin-bottom:5px}.dl span{color:#64748b}
.svcs{display:flex;flex-wrap:wrap;gap:8px}.svc{display:inline-flex;align-items:center;gap:7px;border:1px solid #e2e8f0;border-radius:20px;padding:5px 12px;font-size:.88rem;font-weight:600}
.svc i{width:9px;height:9px;border-radius:50%;background:#94a3b8}.svc.ok i{background:#16a34a;box-shadow:0 0 6px #16a34a}.svc.crit i{background:#dc2626}.svc small{color:#64748b;font-weight:400}
.live{display:inline-flex;gap:5px;align-items:center;cursor:pointer}.live input{width:auto}
@media(max-width:700px){.up{grid-template-columns:1fr}}
</style></head><body>
<?php }
