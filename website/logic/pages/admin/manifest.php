<?php
// Web-App-Manifest: damit lässt sich FIREWARE ohne App Store auf den Home-Bildschirm legen (startet in der Auswahl der Anwendungen)
header('Content-Type: application/manifest+json');
echo json_encode([
    'name' => 'FF Mariakirchen FIREWARE',
    'short_name' => 'FIREWARE',
    'description' => 'Verwaltung der Feuerwehr Mariakirchen: Inventur, Jugendfeuerwehr und mehr',
    'lang' => 'de',
    'start_url' => './',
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
