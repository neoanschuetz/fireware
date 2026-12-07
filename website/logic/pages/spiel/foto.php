<?php
// Foto eines Standorts im Sortierspiel (pages/spiel/index.php): ?code=…&ort=… für ein Spiel mit Code, ?eigenes&ort=… für die eigenen
// Einstellungen eines Angemeldeten (Recht „Sortierspiel“). Nur Standorte aktiver Spiele, die zum Spiel gehören; sonst „nicht gefunden“.
require_once __DIR__ . '/../../sortierspiel.php';
$place = (int) ($_GET['ort'] ?? 0);
$places = [];
if (fw_area_on('inventur')) {
    if (isset($_GET['code'])) $places = ($g = sp_game((string) $_GET['code'])) && $g['active'] ? sp_places($g['places']) : [];
    elseif (isset($_GET['eigenes']) && auth_user() && auth_can('spiel')) $places = $_SESSION['sp_custom']['places'] ?? [];
}
$file = $places && sp_place_in($place, $places) && !empty(gw_locations()[$place]['photo']) ? gw_photo_path(gw_locations()[$place]['photo']) : null;
if (!$file) { http_response_code(404); exit('Kein Foto'); }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
readfile($file);
