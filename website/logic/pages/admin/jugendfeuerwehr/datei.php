<?php
// Liefert eine Datei einer Übung aus, auch einer internen
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../jugendfeuerwehr.php';
auth_require('../../login.php', 'uebungen');
jf_send((int) ($_GET['id'] ?? 0), true);
