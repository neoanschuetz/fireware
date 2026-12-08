<?php
require __DIR__ . '/../../auth.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && auth_token_ok()) { auth_forget(); auth_logout(); }
header('Location: ../login.php?abgemeldet', true, 303); // ?abgemeldet: logic/seite.js löscht die Offline-Karte im Browser
