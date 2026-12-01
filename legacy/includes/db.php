<?php
/**
 * Datenbankverbindung
 */

require_once __DIR__ . '/../config.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    // Keine sensiblen Datenbank-Fehler an den User ausgeben
    error_log("Database connection error: " . $e->getMessage());
    die("Es ist ein Fehler aufgetreten. Bitte versuchen Sie es später erneut.");
}
