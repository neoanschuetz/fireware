<?php
// Die Sammelprüfung ist im Bericht aufgegangen (pruefung.php: „Alle offenen in Ordnung“, Geräte hinzufügen); freigeben geht unter
// „Fällige Prüfungen“. Diese Adresse bleibt für ältere Links und Mails.
require __DIR__ . '/../../../geraete.php';
gw_page('geraete');
header('Location: ' . (isset($_GET['vorlage']) ? 'pruefung.php?vorlage=' . (int) $_GET['vorlage'] : 'faellig.php?gruppe=freigeben'), true, 301);
