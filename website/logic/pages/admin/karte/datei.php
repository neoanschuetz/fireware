<?php
// Dokument eines Kartenobjekts (?id=…, Tabelle map_files), nur mit Recht „Karte“ und wenn die Ebene des Objekts sichtbar ist.
// Öffnet im Browser (PDF, Bild). Eine ID gehört immer zu genau dieser Datei (neue Datei = neue ID); darum darf sie der Service Worker
// (sw.php) aus dem Speicher des Geräts liefern, sobald die Einsatzansicht sie für ohne Netz gespeichert hat.
require __DIR__ . '/../../../karte.php';
auth_require('../../login.php', 'karte');
$f = km_file((int) ($_GET['id'] ?? 0));
$path = $f ? km_file_dir() . '/' . basename($f['disk_name']) : '';
if (!$f || !is_file($path)) { http_response_code(404); exit('Dieses Dokument gibt es nicht.'); }
$ext = strtolower(pathinfo($f['file_name'], PATHINFO_EXTENSION));
header('Content-Type: ' . (KM_FILE_TYPES[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . preg_replace('~[^A-Za-z0-9._ -]~u', '_', $f['file_name']) . "\"; filename*=UTF-8''" . rawurlencode($f['file_name']));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
