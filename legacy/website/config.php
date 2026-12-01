<?php
/**
 * Konfigurationsdatei für Feuerwehr-Website
 *
 * ⚠️ SICHERHEITSHINWEISE - BITTE LESEN! ⚠️
 *
 * Diese Datei enthält HOCHSENSIBLE Zugangsdaten!
 *
 * WICHTIG:
 * - Diese Datei NIEMALS in ein öffentliches Git-Repository hochladen!
 * - Passwörter regelmäßig ändern
 * - Diese Datei ist durch .htaccess geschützt (nicht über Web abrufbar)
 * - Bei Verdacht auf Kompromittierung SOFORT alle Passwörter ändern
 * - Backup dieser Datei an sicherem Ort aufbewahren
 *
 * Die .htaccess-Datei schützt diese Datei vor Web-Zugriff.
 * Falls .htaccess nicht funktioniert, diese Datei außerhalb des Web-Roots verschieben!
 */

// Fehlerberichterstattung
// WICHTIG: Für Produktion auf 0 setzen, für Entwicklung auf E_ALL
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');

// .env-Datei laden
// Diese Funktion liest die .env-Datei und lädt alle Variablen
function loadEnv($path = __DIR__ . '/.env') {
    if (!file_exists($path)) {
        die('FEHLER: .env-Datei nicht gefunden! Bitte .env.example zu .env kopieren und ausfüllen.');
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Kommentare und leere Zeilen überspringen
        if (strpos(trim($line), '#') === 0 || empty(trim($line))) {
            continue;
        }

        // Variable parsen (KEY=VALUE)
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Entferne Quotes falls vorhanden
            $value = trim($value, '"\'');

            // Als PHP-Umgebungsvariable setzen
            putenv("$key=$value");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

// .env laden
loadEnv();

// Datenbank-Konfiguration (aus .env)
// ✅ SICHER: Passwörter nicht mehr im Code!
define('DB_HOST', getenv('DB_HOST'));
define('DB_NAME', getenv('DB_NAME'));
define('DB_USER', getenv('DB_USER'));
define('DB_PASS', getenv('DB_PASS'));
define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');


// E-Mail-Konfiguration
define('ADMIN_EMAIL', 'info@ff-mariakirchen.de'); // E-Mail für Benachrichtigungen
define('FROM_EMAIL', 'festschrift@ff-mariakirchen.de'); // Absender-E-Mail
define('SITE_NAME', 'Feuerwehr Mariakirchen');

// SMTP-Konfiguration (aus .env)
// ✅ SICHER: SMTP-Passwörter nicht mehr im Code!
define('SMTP_HOST', getenv('SMTP_HOST'));
define('SMTP_PORT', getenv('SMTP_PORT') ?: 465);
define('SMTP_USERNAME', getenv('SMTP_USERNAME'));
define('SMTP_PASSWORD', getenv('SMTP_PASSWORD'));
define('SMTP_ENCRYPTION', getenv('SMTP_ENCRYPTION') ?: 'ssl');

// Google reCAPTCHA v3 Konfiguration (aus .env)
define('RECAPTCHA_SITE_KEY', getenv('RECAPTCHA_SITE_KEY'));
define('RECAPTCHA_SECRET_KEY', getenv('RECAPTCHA_SECRET_KEY'));

// Sicherheit
define('CSRF_TOKEN_NAME', 'csrf_token');
session_start();

// Zeitzone
date_default_timezone_set('Europe/Berlin');

// Website-URLs
define('BASE_URL', 'https://ff-mariakirchen.de'); // Lokale Entwicklung

// CSRF Token generieren wenn nicht vorhanden
if (empty($_SESSION[CSRF_TOKEN_NAME])) {
    $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
}

// Funktion zum Abrufen des CSRF Tokens
function getCsrfToken() {
    return $_SESSION[CSRF_TOKEN_NAME];
}

// Funktion zum Validieren des CSRF Tokens
function validateCsrfToken($token) {
    return hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

// Funktion zum Verifizieren des reCAPTCHA v3 Tokens
function verifyRecaptcha($token, $action = null) {
    if (empty(RECAPTCHA_SECRET_KEY) || empty($token)) {
        return ['success' => false, 'error' => 'reCAPTCHA nicht konfiguriert'];
    }

    $url = 'https://www.google.com/recaptcha/api/siteverify';
    $data = [
        'secret' => RECAPTCHA_SECRET_KEY,
        'response' => $token
    ];

    $options = [
        'http' => [
            'header' => "Content-type: application/x-www-form-urlencoded\r\n",
            'method' => 'POST',
            'content' => http_build_query($data)
        ]
    ];

    $context = stream_context_create($options);
    $result = file_get_contents($url, false, $context);

    if ($result === false) {
        return ['success' => false, 'error' => 'Verbindung zu reCAPTCHA fehlgeschlagen'];
    }

    $response = json_decode($result, true);

    // Prüfe ob erfolgreich und Score >= 0.5 (0.0 = Bot, 1.0 = Mensch)
    if ($response['success'] && $response['score'] >= 0.5) {
        // Optional: Prüfe auch die Action
        if ($action !== null && isset($response['action']) && $response['action'] !== $action) {
            return ['success' => false, 'error' => 'Ungültige reCAPTCHA Aktion', 'score' => $response['score']];
        }
        return ['success' => true, 'score' => $response['score']];
    }

    return ['success' => false, 'error' => 'reCAPTCHA Verifizierung fehlgeschlagen', 'score' => $response['score'] ?? 0];
}
