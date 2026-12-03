<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Impressum';
require_once __DIR__ . '/../inhalte.php';
$description = 'Impressum der Freiwilligen Feuerwehr Mariakirchen e.V., Kreuzstraße 1, 94424 Mariakirchen.';
$description ??= ct_description('impressum.php') ?: null;
require __DIR__ . '/../header.php';
echo ct_page('impressum.php', ['bildnachweis' => function () use ($h, $vehicles) {
    // Bildquellen der Fahrzeugfotos und aller Bilder der Galerie, die eine haben
    require_once __DIR__ . '/../galerie.php';
    $credits = array_unique(array_filter(array_merge(array_merge(...array_values(array_column($vehicles, 'credit')) ?: [[]]), array_column(gl_images(), 'credit'))));
    return $credits ? '<p>Fotos: ' . $h(implode(', ', $credits)) . '</p>' : '';
}]);
require __DIR__ . '/../footer.php';
