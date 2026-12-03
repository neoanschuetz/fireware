<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Veranstaltungen';
require_once __DIR__ . '/../../inhalte.php';
$description ??= ct_description('verein/veranstaltungen.php') ?: null;
require __DIR__ . '/../../header.php';
echo ct_page('verein/veranstaltungen.php', ['termine' => function () use ($h) {
    // Platzhalter {termine}: die kommenden öffentlichen Vereinstermine aus FIREWARE › Termine
    require_once __DIR__ . '/../../termine.php';
    $dates = tm_public(['verein']);
    if (!$dates) return '<p>Aktuell sind keine Termine eingetragen.</p>';
    $out = '<ul class="log">';
    foreach ($dates as $d) $out .= '<li><time datetime="' . $h($d['date']) . '">' . day($d['date'], true) . '</time><div><strong>' . $h($d['title']) . '</strong>'
        . ($d['time'] ? ', ' . substr($d['time'], 0, 5) . ' Uhr' : '') . ($d['place'] !== '' ? ', ' . $h($d['place']) : '') . ($d['note'] !== '' ? '<p>' . $h($d['note']) . '</p>' : '') . '</div></li>';
    return $out . '</ul>';
}]);
require __DIR__ . '/../../footer.php';
