<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Bürgerinfo';
require_once __DIR__ . '/../../inhalte.php';
$description ??= ct_description('feuerwehr/buergerinfo.php') ?: null;
require __DIR__ . '/../../header.php';
echo ct_page('feuerwehr/buergerinfo.php');
require __DIR__ . '/../../footer.php';
