<?php
// Täglicher Cronjob: verschickt Erinnerungen an bald fällige Prüfungen (gw_reminders, logic/geraete.php) und aus der Mitgliederkartei (mb_reminders, logic/mitglieder.php).
//   php logic/tools/erinnerungen.php
// Für die Links in der E-Mail muss in logic/.env SITE_URL stehen (z. B. https://www.ff-mariakirchen.de), sonst fehlt die Adresse.
if (PHP_SAPI !== 'cli') exit;
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../pages/admin/geraete/index.php';
require __DIR__ . '/../geraete.php';
require __DIR__ . '/../dokumente.php';
echo gw_reminders(true) . " Empfänger benachrichtigt (Inventur)\n";
echo mb_reminders() . " Empfänger benachrichtigt (Mitglieder)\n";
echo doc_reminders() . " Empfänger benachrichtigt (Dokumente)\n";
