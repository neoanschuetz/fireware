<?php
// Frühere Adresse der Fahrzeugansicht; Standorte stehen jetzt im Explorer (liste.php)
require __DIR__ . '/../../../geraete.php';
gw_page();
header('Location: ' . gw_explore((int) ($_GET['ort'] ?? $_GET['id'] ?? 0) ?: null, isset($_GET['geraet']) ? (int) $_GET['geraet'] : null), true, 301);
