<?php
/* GET /api/health — quick check that PHP, the shared data and the database work (no private data). */
require __DIR__ . '/lib.php';
$db = false;
try { db()->query('SELECT 1'); $db = true; } catch (Throwable $e) {}
json_out(['ok' => $db && company() !== [], 'site' => site_key(), 'db' => $db, 'data' => company() !== [], 'smtp' => cfg()['smtp_host'] !== '', 'time' => date('c')]);
