<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Vorstand';
require_once __DIR__ . '/../../inhalte.php';
$description ??= ct_description('verein/vorstand.php') ?: null;
require __DIR__ . '/../../header.php';
echo ct_page('verein/vorstand.php');
require __DIR__ . '/../../footer.php';
