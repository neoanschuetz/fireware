<?php
// Für das Ausrollen per GitHub (.github/workflows/deploy.yml), weil der Webspace nur SFTP hat und keine Kommandozeile:
//   POST /deploy.php?aktion=sichern     Datenbank sichern (vor dem Hochladen; logic/backup.php)
//   POST /deploy.php?aktion=migrieren   fehlende Migrationen einspielen (nach dem Hochladen; logic/migrate.php)
// Nur mit Header „X-Deploy-Token: <DEPLOY_TOKEN>“ aus logic/.env (eigener Header: Authorization reicht PHP-FPM oft nicht durch); ohne DEPLOY_TOKEN ist die Seite aus (404).
// Antwort: Text; Status 200 = erledigt, sonst Fehler (der Job wird dann rot).
define('FW_NO_AUTO_MIGRATE', true); // sichern darf nie vorher migrieren
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../migrate.php';
require_once __DIR__ . '/../backup.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$token = (require __DIR__ . '/../config.php')['deploy_token'];
if ($token === '') { http_response_code(404); exit("Nicht gefunden\n"); }
if (!is_string($_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? null) || !hash_equals($token, $_SERVER['HTTP_X_DEPLOY_TOKEN'])) { http_response_code(403); exit("Falscher Schlüssel\n"); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit("Nur POST\n"); }

ignore_user_abort(true); // bricht die Verbindung ab, läuft die Sicherung/Migration trotzdem zu Ende
try {
    switch ($_GET['aktion'] ?? '') {
        case 'sichern':
            $file = db_backup(db(), (string) ($_GET['anlass'] ?? 'vor-ausrollen'));
            echo 'Gesichert: logic/data/backups/' . basename($file) . ' (' . round(filesize($file) / 1024) . " KB)\n";
            break;
        case 'migrieren':
            $applied = db_migrations_applied(db());
            $done = db_migrate(db());
            foreach (db_migration_files() as $name => $file) echo (in_array($name, $done, true) ? '  NEU       ' : (in_array($name, $applied, true) ? '  erledigt  ' : '  ?         ')) . "$name\n";
            echo $done ? count($done) . " Migration(en) eingespielt.\n" : "Datenbank ist auf dem neuesten Stand.\n";
            break;
        default:
            http_response_code(400);
            echo "aktion=sichern oder aktion=migrieren\n";
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Fehler: ' . $e->getMessage() . "\n";
}
