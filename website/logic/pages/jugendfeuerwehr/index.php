<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Jugendfeuerwehr';
$description = 'Jugendfeuerwehr Mariakirchen: Gruppenstunden, Übungen und Lernvideos – dazu fertige Jugendfeuerwehr-Übungen zum Herunterladen für andere Jugendwarte.';
require_once __DIR__ . '/../../inhalte.php';
$description ??= ct_description('jugendfeuerwehr/index.php') ?: null;
require __DIR__ . '/../../header.php';
echo ct_page('jugendfeuerwehr/index.php');
require __DIR__ . '/../../footer.php';
