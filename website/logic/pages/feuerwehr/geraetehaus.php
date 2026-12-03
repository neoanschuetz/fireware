<?php
// Textseite: der ganze Inhalt ist Markdown aus FIREWARE › Inhalte (Standardtext in logic/inhalte.php)
$title = 'Gerätehaus und Ausrüstung';
require_once __DIR__ . '/../../inhalte.php';
$description ??= ct_description('feuerwehr/geraetehaus.php') ?: null;
require __DIR__ . '/../../header.php';
echo ct_page('feuerwehr/geraetehaus.php');
require __DIR__ . '/../../footer.php';
