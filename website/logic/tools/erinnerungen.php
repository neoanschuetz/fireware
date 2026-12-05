<?php
// Täglicher Cronjob auf dem Server: verschickt alle Erinnerungen (logic/erinnerungen.php).
//   php logic/tools/erinnerungen.php
// Ohne Cronjob auf dem Server: Cron-Dienst von außen ruft /cron.php auf (Adresse unter Admin › Einstellungen).
// Für die Links in der E-Mail muss in logic/.env SITE_URL stehen (z. B. https://www.ff-mariakirchen.de), sonst fehlt die Adresse.
if (PHP_SAPI !== 'cli') exit;
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../pages/admin/geraete/index.php';
require __DIR__ . '/../erinnerungen.php';
foreach (reminders_run() as $app => $n) echo "$n Empfänger benachrichtigt ($app)\n";
echo pwlink_expire() . " Konten mit abgelaufener Einladung gelöscht\n";
auth_attempts_cleanup();
