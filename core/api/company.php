<?php
/* GET /api/company — the shared company data (core/data/company.json) as JSON, for any LLCT site or app.
   Optional filters:  ?section=contact|people|products|sites|company   &site=nexora|ae|net|o2iot  (products only)
   Example (WordPress / other sites):  fetch('https://llct.ae/api/company?section=products') */
require __DIR__ . '/lib.php';

cors();
header('Cache-Control: public, max-age=300');
$d = company();
unset($d['_note']);
foreach ($d['sites'] ?? [] as $k => $s) unset($d['sites'][$k]['enquiryTo']);   // don't publish routing

$section = $_GET['section'] ?? '';
if ($section !== '') {
    if (!array_key_exists($section, $d)) json_out(['ok' => false, 'error' => 'unknown section'], 404);
    $out = $d[$section];
    if ($section === 'products' && !empty($_GET['site'])) $out = array_values(array_filter($out, function ($p) { return $p['site'] === $_GET['site']; }));
    json_out(['ok' => true, $section => $out]);
}
json_out(['ok' => true] + $d);
