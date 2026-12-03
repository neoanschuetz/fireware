<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Mannschaft';
require_once __DIR__ . '/../../inhalte.php';
$description ??= ct_description('feuerwehr/mannschaft.php') ?: null;
require __DIR__ . '/../../header.php';
echo ct_page('feuerwehr/mannschaft.php');
require __DIR__ . '/../../footer.php';
