<?php
// Verbindung zur Datenbank. Zugangsdaten stehen in config.php (Vorlage: config.example.php).
function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    $file = __DIR__ . '/config.php';
    if (!is_file($file)) throw new RuntimeException('logic/config.php fehlt (Vorlage: logic/config.example.php)');
    $c = (require $file)['db'];
    $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
