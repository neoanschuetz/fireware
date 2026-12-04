<?php
// Erinnerungen per Aufruf von außen, für Webspace ohne Cronjob: ein Cron-Dienst (z. B. cron-job.org) ruft jeden Morgen
// /cron.php?key=<Schlüssel> auf. Den Schlüssel erzeugt der Admin unter Admin › Einstellungen; ohne Schlüssel ist die Seite aus.
require __DIR__ . '/../erinnerungen.php';
header('Content-Type: text/plain; charset=utf-8');
$key = gw_settings()['cron_key'];
if ($key === '') { http_response_code(404); exit("Nicht gefunden\n"); }
if (!is_string($_GET['key'] ?? null) || !hash_equals($key, $_GET['key'])) { http_response_code(403); exit("Falscher Schlüssel\n"); }
gw_setting_save('cron_last', date('Y-m-d H:i'));
foreach (reminders_run() as $app => $n) echo "$n Empfänger benachrichtigt ($app)\n";
echo pwlink_expire() . " Konten mit abgelaufener Einladung gelöscht\n";
