<?php
// Web-App-Manifest: damit lässt sich FIREWARE ohne App Store auf den Home-Bildschirm legen (startet in der Auswahl der Anwendungen).
// ?k=Schlüssel eines Gerätekontos (aus geraet.php): die App startet mit dessen PIN-Anmeldung und heißt wie das Gerät.
header('Content-Type: application/manifest+json');
$device = null;
if (is_string($_GET['k'] ?? null) && preg_match('/^[a-f0-9]{32}$/', $_GET['k'])) {
    require __DIR__ . '/../../db.php';
    $q = db()->prepare('SELECT name FROM users WHERE device_key = ?');
    $q->execute([$_GET['k']]);
    $device = $q->fetchColumn() ?: null;
}
echo json_encode([
    'name' => $device ? "FIREWARE $device" : 'FF Mariakirchen FIREWARE',
    'short_name' => $device ?: 'FIREWARE',
    'description' => 'Verwaltung der Feuerwehr Mariakirchen: Inventur, Jugendfeuerwehr und mehr',
    'lang' => 'de',
    'start_url' => $device ? 'geraet.php?k=' . $_GET['k'] : './',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#191e28',
    'theme_color' => '#191e28',
    'icons' => [
        ['src' => '../assets/app/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '../assets/app/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '../assets/app/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [['name' => 'Scannen', 'url' => './geraete/scan.php']],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
