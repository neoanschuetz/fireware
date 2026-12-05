<?php
// Interne Serverfehler (Ausnahmen, Fatal Errors, Warnungen) landen in logic/data/logs/fehler.log, mit Adresse und Benutzer.
// Der Webspace hat keine Kommandozeile: Datei per SFTP holen. logic/data/ ist von außen gesperrt und wird beim Ausrollen nicht angefasst.
// Eingebunden von config.php, also von fast jeder Seite. Alle 15 Tage (oder ab 2 MB) wird die Datei zu fehler.log.1 (nur eine alte
// Generation), so ist nichts älter als 30 Tage. Ohne Werte der Adresse (Einmalschlüssel ?k=…) und ohne Argumente in Stacktraces.
if (defined('FW_ERROR_LOG')) return;
define('FW_ERROR_LOG', __DIR__ . '/data/logs/fehler.log');

(function (): void {
    $dir = dirname(FW_ERROR_LOG);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return; // ohne Schreibrecht: PHP-Standard (Server-Log)
    // logic/data/ zusätzlich zur Regel in der .htaccess sperren (die Datei kommt nicht mit dem Ausrollen, logic/data/ bleibt auf dem Server)
    if (!is_file(dirname($dir) . '/.htaccess')) @file_put_contents(dirname($dir) . '/.htaccess', "Require all denied\n");
    // Änderungszeit von fehler.log.1 = letzter Wechsel; fehlt die Datei, beginnt die Frist jetzt
    $old = FW_ERROR_LOG . '.1';
    $since = @filemtime($old);
    if ($since === false) @touch($old);
    elseif ($since < time() - 15 * 86400 || @filesize(FW_ERROR_LOG) > 2 * 1024 * 1024) {
        if (!@rename(FW_ERROR_LOG, $old)) @file_put_contents($old, '');
        @touch($old);
    }
    ini_set('zend.exception_ignore_args', '1');
    ini_set('log_errors', '1');
    ini_set('error_log', FW_ERROR_LOG);
    if (PHP_SAPI === 'cli') return;
    header_remove('X-Powered-By'); // PHP-Version nicht verraten (expose_php lässt sich auf dem Webspace nicht abschalten)

    $where = function (): string {
        $user = isset($_SESSION) && is_array($_SESSION) ? ($_SESSION['user'] ?? null) : null;
        // Werte der Adresse ausblenden (Passwort-Links, Kalender-Schlüssel); reine Zahlen (Nummern) bleiben
        $uri = preg_replace('/=(?!\d+(&|$))[^&]*/', '=***', (string) ($_SERVER['REQUEST_URI'] ?? ''));
        return ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . $uri . ($user ? " (Benutzer $user)" : '');
    };
    set_exception_handler(function (Throwable $e) use ($where): void {
        error_log('Ausnahme bei ' . $where() . ': ' . $e . "\n");
        // Eingaben, die die Datenbank ablehnt (zu lang, Zahl zu groß, ungültiges Datum, Verweis auf etwas, das es nicht gibt): eine Seite
        // hat sie nicht selbst geprüft. Dann ist es ein Eingabefehler, kein Serverfehler; mit „Zurück“ sind die Eingaben meist noch da.
        $input = $e instanceof PDOException && in_array($e->errorInfo[1] ?? 0, [1264, 1292, 1366, 1406, 1452], true);
        if (!headers_sent()) http_response_code($input ? 422 : 500);
        echo $input ? 'Eine Eingabe ist zu lang oder ungültig (z. B. Datum, Zahl, Auswahl). Bitte zurückgehen, korrigieren und noch einmal speichern.'
            : 'Interner Fehler. Er wurde protokolliert.';
    });
    register_shutdown_function(function () use ($where): void {
        $e = error_get_last();
        if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true))
            error_log("Fatal bei {$where()}: {$e['message']} in {$e['file']}:{$e['line']}\n");
    });
})();
