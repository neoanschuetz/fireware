<?php
// Foto eines Kartenobjekts (?id=…), nur mit Recht „Karte“ und wenn die Ebene sichtbar ist (km_objects)
require __DIR__ . '/../../../karte.php';
auth_require('../../login.php', 'karte');
$o = km_objects()[(int) ($_GET['id'] ?? 0)] ?? null;
$file = $o && $o['photo'] ? gw_photo_path($o['photo']) : null;
if (!$file) { http_response_code(404); exit('Kein Foto'); }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
readfile($file);
