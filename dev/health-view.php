<?php
/* Health tab — included by index.php. First paint from PHP, then live updates from health.php every 3 s. */
$H = health_snapshot(true);
$fmtUp = function (float $s): string { $d = intdiv((int)$s, 86400); $hh = intdiv((int)$s % 86400, 3600); $m = intdiv((int)$s % 3600, 60); return ($d ? "{$d}d " : '') . "{$hh}h {$m}m"; };
?>
<section class="card hero">
  <div><span class="lbl">Device</span><b><?= $h($H['model']) ?></b><small><?= $h($H['os']) ?> · kernel <?= $h($H['kernel']) ?></small></div>
  <div><span class="lbl">Host / IP</span><b><?= $h($H['hostname']) ?></b><small><?= $h($H['ips']) ?></small></div>
  <div><span class="lbl">Uptime</span><b id="h-up"><?= $h($fmtUp($H['uptime'])) ?></b><small>PHP <?= $h($H['php']) ?></small></div>
  <div><span class="lbl">Updated</span><b id="h-time"><?= $h(substr($H['time'], 11)) ?></b><small><label class="live"><input type="checkbox" id="h-live" checked> live (3 s)</label></small></div>
</section>

<div id="h-alert"></div>

<section class="hgrid">
  <div class="card m"><span class="lbl">CPU</span><div class="big"><span id="h-cpu"><?= $H['cpu']['total'] ?></span><small>%</small></div>
    <div class="cores" id="h-cores"></div><small class="mut" id="h-mhz"><?= $H['cpu']['count'] ?> cores<?= $H['cpu']['mhz'] ? ' · ' . $H['cpu']['mhz'] . ' MHz' : '' ?></small><svg class="spark" id="s-cpu" viewBox="0 0 120 30" preserveAspectRatio="none"></svg></div>
  <div class="card m"><span class="lbl">Temperature</span><div class="big"><span id="h-temp"><?= $H['temp'] ?? '—' ?></span><small>°C</small></div>
    <div class="bar"><div id="b-temp"></div></div><small class="mut">throttles at 80–85 °C</small><svg class="spark" id="s-temp" viewBox="0 0 120 30" preserveAspectRatio="none"></svg></div>
  <div class="card m"><span class="lbl">Memory (RAM)</span><div class="big"><span id="h-mem"><?= $H['mem']['used_pct'] ?></span><small>%</small></div>
    <div class="bar"><div id="b-mem"></div></div><small class="mut" id="h-memtxt"></small><svg class="spark" id="s-mem" viewBox="0 0 120 30" preserveAspectRatio="none"></svg></div>
  <div class="card m"><span class="lbl">Load average</span><div class="big"><span id="h-load"><?= number_format($H['load'][0], 2) ?></span><small id="h-load2">/ <?= $H['cpu']['count'] ?> cores</small></div>
    <div class="bar"><div id="b-load"></div></div><small class="mut" id="h-loadtxt"></small><svg class="spark" id="s-load" viewBox="0 0 120 30" preserveAspectRatio="none"></svg></div>
</section>

<section class="hgrid two">
  <div class="card"><h3>Disks</h3><div id="h-disks"></div><div id="h-swap" class="mut"></div></div>
  <div class="card"><h3>Network</h3><table class="mini" id="h-net"><tr><th>Interface</th><th>Download</th><th>Upload</th><th>Total ↓ / ↑</th></tr></table></div>
</section>

<section class="hgrid two">
  <div class="card"><h3>Services</h3><div id="h-svc" class="svcs"></div><div id="h-thr" class="mut" style="margin-top:10px"></div></div>
  <div class="card"><h3>Top processes</h3>
    <table class="mini"><tr><th>PID</th><th>User</th><th>CPU %</th><th>RAM %</th><th>Running</th><th>Command</th></tr>
    <?php foreach ($H['procs'] as $p): ?><tr><td><?= $h($p['pid']) ?></td><td><?= $h($p['user']) ?></td><td><?= $h($p['cpu']) ?></td><td><?= $h($p['mem']) ?></td><td><?= $h($p['time']) ?></td><td><code><?= $h($p['cmd']) ?></code></td></tr><?php endforeach; ?>
    <?php if (!$H['procs']) echo '<tr><td colspan="6" class="mut">Not available (shell commands disabled for PHP).</td></tr>'; ?>
    </table><small class="mut">at page load · <a href="?tab=health">refresh</a></small></div>
</section>

<section class="card"><h3>Websites on <?= $h($H['hostname']) ?></h3>
  <table class="mini"><tr><th>Site</th><th>Folder</th><th>Live version</th><th>Deployed</th><th>Visitors <small>(today / total)</small></th><th>Size</th><th>Status</th></tr>
  <?php foreach ($H['sites'] as $s): $v = $s['version'] ?? []; ?>
    <tr><td><b><?= $h($s['label']) ?></b><?php $pp = ['nexora' => 4041, 'ae' => 4042, 'o2iot' => 4043, 'net' => 4044][$s['key']] ?? null; if ($pp && $s['exists']): ?><br><a href="http://<?= $h(explode(':', $_SERVER['HTTP_HOST'])[0]) ?>:<?= $pp ?>/" target="_blank" rel="noopener"><small>preview :<?= $pp ?> ↗</small></a><?php endif; ?></td><td><code><?= $h($s['path']) ?></code></td><td><?= !empty($v['version']) ? 'v' . $h($v['version']) : '—' ?></td>
    <td><small><?= $h($v['deployed'] ?? ($v['built'] ?? '')) ?><?= !empty($v['via']) ? '<br>' . $h($v['via']) : (!empty($v['commit']) ? '<br>git ' . $h($v['commit']) : '') ?></small></td>
    <td><?php $vv = in_array($s['key'], ['nexora', 'ae', 'o2iot', 'net'], true) ? site_visits($s['key']) : null; echo $vv ? number_format($vv['today']) . ' / <b>' . number_format($vv['visitors']) . '</b><br><small class="mut">' . number_format($vv['views']) . ' page views</small>' : '—'; ?></td>
    <td><?= $s['size'] !== null ? bytes($s['size']) : '—' ?></td>
    <td><span class="pill <?= $s['exists'] ? ($s['writable'] ? 'ok' : 'warn') : 'off' ?>"><?= $s['exists'] ? ($s['writable'] ? 'ok' : 'not writable') : 'missing' ?></span></td></tr>
  <?php endforeach; ?></table>
  <p style="margin:12px 0 0"><a class="btn" href="?tab=deploy">Deploy an update</a></p>
</section>

<script>
(function(){
  var first = <?= json_encode($H, JSON_UNESCAPED_SLASHES) ?>, last = null, hist = {cpu:[],temp:[],mem:[],load:[]}, N = 60;
  var $ = function(id){ return document.getElementById(id); };
  function fmtB(n){ var u=['B','KB','MB','GB','TB'],i=0; while(n>=1024&&i<4){n/=1024;i++;} return (i?n.toFixed(1):Math.round(n))+' '+u[i]; }
  function rate(n){ return fmtB(Math.max(0,n))+'/s'; }
  function up(s){ var d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60); return (d?d+'d ':'')+h+'h '+m+'m'; }
  function lvl(v,w,c){ return v>=c?'crit':(v>=w?'warn':'ok'); }
  function bar(id,pct,cls){ var b=$(id); if(!b) return; b.style.width=Math.min(100,Math.max(0,pct))+'%'; b.className=cls; }
  function spark(id,arr,max){ var s=$(id); if(!s||arr.length<2) return; var mx=max||Math.max.apply(null,arr.concat([1])), step=120/(N-1), off=N-arr.length;
    var pts=arr.map(function(v,i){ return ((off+i)*step).toFixed(1)+','+(29-(v/mx)*28).toFixed(1); }).join(' ');
    s.innerHTML='<polyline points="'+pts+'" fill="none" stroke="currentColor" stroke-width="1.5" vector-effect="non-scaling-stroke"/>'; }
  function push(k,v){ if(v==null) return; hist[k].push(v); if(hist[k].length>N) hist[k].shift(); }
  function render(h){
    $('h-time').textContent=h.time.slice(11); $('h-up').textContent=up(h.uptime);
    var c=h.cpu.total; $('h-cpu').textContent=c.toFixed(0); $('h-cpu').parentNode.className='big '+lvl(c,70,90);
    $('h-cores').innerHTML=h.cpu.cores.map(function(v,i){ return '<span title="core '+i+': '+v+'%"><i style="height:'+Math.max(4,v)+'%" class="'+lvl(v,70,90)+'"></i></span>'; }).join('');
    if(h.cpu.mhz) $('h-mhz').textContent=h.cpu.count+' cores · '+h.cpu.mhz+' MHz';
    var t=h.temp; $('h-temp').textContent=t==null?'—':t.toFixed(1); $('h-temp').parentNode.className='big '+(t==null?'':lvl(t,70,80)); bar('b-temp',t==null?0:t/90*100,t==null?'':lvl(t,70,80));
    var m=h.mem; $('h-mem').textContent=m.used_pct.toFixed(0); $('h-mem').parentNode.className='big '+lvl(m.used_pct,80,92); bar('b-mem',m.used_pct,lvl(m.used_pct,80,92));
    $('h-memtxt').textContent=fmtB(m.total-m.avail)+' used of '+fmtB(m.total);
    var l=h.load, lp=l[0]/h.cpu.count*100; $('h-load').textContent=l[0].toFixed(2); $('h-load').parentNode.className='big '+lvl(lp,80,120); bar('b-load',lp,lvl(lp,80,120));
    $('h-loadtxt').textContent='1 min '+l[0].toFixed(2)+' · 5 min '+l[1].toFixed(2)+' · 15 min '+l[2].toFixed(2);
    $('h-disks').innerHTML=h.disks.map(function(d){ var cl=lvl(d.used_pct,80,90); return '<div class="disk"><div class="dl"><b>'+d.label+'</b><span>'+fmtB(d.total-d.free)+' / '+fmtB(d.total)+' · '+fmtB(d.free)+' free</span></div><div class="bar"><div class="'+cl+'" style="width:'+d.used_pct+'%"></div></div></div>'; }).join('');
    $('h-swap').textContent=m.swap_total?('Swap: '+fmtB(m.swap_used)+' of '+fmtB(m.swap_total)+' used'):'Swap: off';
    var rows='<tr><th>Interface</th><th>Download</th><th>Upload</th><th>Total ↓ / ↑</th></tr>';
    Object.keys(h.net).forEach(function(k){ var n=h.net[k], p=last&&last.net[k], dt=last?(h.ts-last.ts):0;
      rows+='<tr><td><b>'+k+'</b></td><td>'+(p&&dt>0?rate((n.rx-p.rx)/dt):'…')+'</td><td>'+(p&&dt>0?rate((n.tx-p.tx)/dt):'…')+'</td><td class="mut">'+fmtB(n.rx)+' / '+fmtB(n.tx)+'</td></tr>'; });
    $('h-net').innerHTML=rows;
    $('h-svc').innerHTML=h.services.length?h.services.map(function(s){ return '<span class="svc '+(s.state==='active'?'ok':(s.state==='inactive'||s.state==='unknown'?'off':'crit'))+'"><i></i>'+s.label+' <small>'+s.state+'</small></span>'; }).join(''):'<span class="mut">Not available (shell commands disabled for PHP).</span>';
    var a=[];
    if(h.throttle){ $('h-thr').innerHTML='Power / throttling: '+(h.throttle.now.length?'<b class="err">'+h.throttle.now.join(', ')+'</b>':'<b style="color:#15803d">OK</b>')+(h.throttle.since_boot.length?' · since boot: '+h.throttle.since_boot.join(', '):'')+' <span class="mut">('+h.throttle.raw+')</span>';
      if(h.throttle.now.indexOf('Under-voltage')>=0) a.push('Under-voltage right now — check the Pi power supply (use the official 5 V adapter).'); }
    else $('h-thr').textContent='Power / throttling: not available (needs vcgencmd + www-data in the video group).';
    if(t!=null&&t>=80) a.push('CPU temperature is '+t.toFixed(0)+' °C — the Pi is slowing itself down. Improve cooling.');
    if(m.used_pct>=92) a.push('Memory almost full ('+m.used_pct.toFixed(0)+'%).');
    h.disks.forEach(function(d){ if(d.used_pct>=90) a.push(d.label+' is '+d.used_pct.toFixed(0)+'% full.'); });
    h.services.forEach(function(s){ if(s.state==='failed') a.push(s.label+' has FAILED — websites may be down.'); });
    $('h-alert').innerHTML=a.map(function(x){ return '<div class="flash err">'+x+'</div>'; }).join('');
    push('cpu',c); push('temp',t); push('mem',m.used_pct); push('load',l[0]);
    spark('s-cpu',hist.cpu,100); spark('s-temp',hist.temp,90); spark('s-mem',hist.mem,100); spark('s-load',hist.load);
    last=h;
  }
  render(first);
  function tick(){ if(!$('h-live').checked||document.hidden) return; fetch('health.php',{cache:'no-store'}).then(function(r){ if(r.status===401) location.reload(); return r.json(); }).then(render).catch(function(){}); }
  setInterval(tick,3000);
})();
</script>
