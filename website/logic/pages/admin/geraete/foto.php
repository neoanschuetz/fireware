<?php
// Liefert ein hochgeladenes Foto aus (?mangel=… oder ?ort=…, früher ?seite=…), nur für Angemeldete
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$place = (int) ($_GET['ort'] ?? $_GET['seite'] ?? 0);
// Mängelfotos wie die Mängelliste: mit Recht „Inventur“, sonst nur das eigene (die Nummern sind fortlaufend)
if (isset($_GET['mangel']) && !gw_full()) {
    $q = db()->prepare('SELECT reported_by FROM gw_defects WHERE id = ?');
    $q->execute([(int) $_GET['mangel']]);
    if ((int) $q->fetchColumn() !== (int) $user['id']) { http_response_code(404); exit('Kein Foto'); }
}
$name = isset($_GET['mangel']) ? 'mangel-' . (int) $_GET['mangel'] : (gw_locations()[$place]['photo'] ?? '');
$file = $name !== '' ? gw_photo_path($name) : null;
if (!$file) { http_response_code(404); exit('Kein Foto'); }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
readfile($file);
