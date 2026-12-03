<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Datenschutz';
require_once __DIR__ . '/../inhalte.php';
$description = 'Datenschutzerklärung der Freiwilligen Feuerwehr Mariakirchen: welche Daten beim Besuch der Website anfallen und welche Rechte Sie haben.';
$description ??= ct_description('datenschutz.php') ?: null;
require __DIR__ . '/../header.php';
echo ct_page('datenschutz.php');
require __DIR__ . '/../footer.php';
