<?php
// Liefert das hochgeladene 3D-Modell eines Standorts aus (?ort=…), nur für Angemeldete
require __DIR__ . '/../../../geraete.php';
gw_page();
$file = gw_glb_path(gw_locations()[(int) ($_GET['ort'] ?? 0)]['model'] ?? null);
if (!$file) { http_response_code(404); exit('Kein 3D-Modell'); }
header('Content-Type: model/gltf-binary');
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=86400');
readfile($file);
