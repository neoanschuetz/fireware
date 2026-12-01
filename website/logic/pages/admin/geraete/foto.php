<?php
// Liefert ein hochgeladenes Foto aus (?mangel=… oder ?ort=…, früher ?seite=…), nur für Angemeldete
require __DIR__ . '/../../../geraete.php';
gw_page();
$place = (int) ($_GET['ort'] ?? $_GET['seite'] ?? 0);
$name = isset($_GET['mangel']) ? 'mangel-' . (int) $_GET['mangel'] : (gw_locations()[$place]['photo'] ?? '');
$file = $name !== '' ? gw_photo_path($name) : null;
if (!$file) { http_response_code(404); exit('Kein Foto'); }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
readfile($file);
