<?php
// Liefert eine Datei einer öffentlichen Übung aus
require __DIR__ . '/../../../jugendfeuerwehr.php';
jf_send((int) ($_GET['id'] ?? 0), false);
