<?php
// Jede Fahrzeugseite: /fahrzeuge/<slug>.php führt hierher (.htaccess, router.php), das Fahrzeug kommt aus FIREWARE › Fahrzeuge
$id = preg_replace('~[^a-z0-9-]~', '', (string) ($_GET['id'] ?? ''));
require __DIR__ . '/../../vehicle.php';
