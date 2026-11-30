<?php
/* GET health.php → live readings as JSON (the Health page polls this every 3 seconds). */
require __DIR__ . '/lib.php';
lan_only(); dev_session();
if (!dev_logged_in()) { http_response_code(401); exit; }
session_write_close();
header('Content-Type: application/json'); header('Cache-Control: no-store');
echo json_encode(health_snapshot(isset($_GET['full'])), JSON_UNESCAPED_SLASHES);
