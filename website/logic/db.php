<?php
// Verbindung zur Datenbank. Zugangsdaten stehen in logic/.env (Vorlage: .env.example), gelesen über config.php.
function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    $config = require __DIR__ . '/config.php';
    if (!$config['env'] && getenv('DB_PASS') === false) throw new RuntimeException('logic/.env fehlt (Vorlage: logic/.env.example)');
    $c = $config['db'];
    $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5, // nicht erreichbare Datenbank: nach 5 Sekunden Fehler statt endlos warten
    ]);
    // Fehlende Migrationen (logic/migrations/) einspielen, bevor irgendetwas die Datenbank benutzt
    if (!defined('FW_NO_AUTO_MIGRATE')) { require_once __DIR__ . '/migrate.php'; db_migrate($pdo); }
    return $pdo;
}
