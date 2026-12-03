<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Kontakt';
require_once __DIR__ . '/../../inhalte.php';
$description ??= ct_description('kontakt/index.php') ?: null;
require __DIR__ . '/../../header.php';
echo ct_page('kontakt/index.php');
require __DIR__ . '/../../footer.php';
