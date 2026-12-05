<?php
// Bild aus einem Album mit Rollen-Beschränkung (logic/galerie.php): ?bild=<name> oder <name>-klein. Jeder sieht es, sobald es auf
// der Website verwendet wird; sonst nur, wer angemeldet ist und das Album sehen darf. Bilder freier Alben kommen direkt aus assets/galerie/.
require __DIR__ . '/../galerie.php';
$want = (string) ($_GET['bild'] ?? '');
$small = str_ends_with($want, '-klein');
$img = preg_match('/^[a-z0-9-]+$/', $want) ? gl_image($small ? substr($want, 0, -6) : $want) : null;
$ok = $img && (!gl_protected($img) || gl_public_use($img['name']));
if ($img && !$ok) {
    require __DIR__ . '/../auth.php';
    $ok = auth_user() !== null && access_allowed('album', (int) $img['album_id']);
}
$file = $img ? gl_path($img, $small) : '';
if (!$ok || !is_file($file)) { http_response_code(404); exit('Dieses Bild gibt es nicht.'); }
header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($file));
if (!function_exists('auth_user')) header('Cache-Control: public, max-age=86400'); // öffentlich verwendet: darf zwischengespeichert werden
readfile($file);
