<?php
/* Serves a status photo stored in the database. Public, like the dashboard. */
require __DIR__ . '/lib.php';
$r = one('SELECT mime, data, created_at FROM pp_photos WHERE id=?', [(int)($_GET['id'] ?? 0)]);
if (!$r) { http_response_code(404); exit; }
header('Content-Type: ' . $r['mime']);
header('Cache-Control: public, max-age=31536000, immutable');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', strtotime($r['created_at'])) . ' GMT');
echo base64_decode($r['data']);
