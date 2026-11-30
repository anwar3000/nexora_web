<?php
/* GET /api/health — quick check that PHP, the shared data and the database work (no private data). */
require __DIR__ . '/lib.php';
$db = false;
try { db()->query('SELECT 1'); $db = true; } catch (Throwable $e) {}
$dep = is_file(__DIR__ . '/deployed.json') ? json_decode((string)file_get_contents(__DIR__ . '/deployed.json'), true) : null;
json_out(['ok' => $db && company() !== [], 'site' => site_key(), 'version' => trim((string)@file_get_contents(__DIR__ . '/VERSION')) ?: null, 'deployed' => $dep, 'db' => $db, 'data' => company() !== [], 'smtp' => cfg()['smtp_host'] !== '', 'time' => date('c')]);
