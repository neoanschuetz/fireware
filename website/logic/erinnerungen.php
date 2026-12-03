<?php
// Täglicher Lauf aller Erinnerungen: Prüfungen (logic/geraete.php), Mitgliederkartei (logic/mitglieder.php), Unterschriften (logic/dokumente.php)
// und HU der Fahrzeuge (logic/fahrzeuge.php). Aufgerufen von tools/erinnerungen.php (Cronjob auf dem Server) und pages/cron.php (Cron-Dienst von außen).
require_once __DIR__ . '/geraete.php';
require_once __DIR__ . '/dokumente.php';
require_once __DIR__ . '/fahrzeuge.php';

// Zahl der benachrichtigten Empfänger je Anwendung. Jede Fälligkeit wird nur einmal gemeldet, ein zweiter Lauf am selben Tag schickt nichts doppelt.
function reminders_run(): array {
    return ['Inventur' => gw_reminders(true), 'Mitglieder' => mb_reminders(), 'Dokumente' => doc_reminders(), 'Fahrzeuge' => fz_reminders(true)];
}
