<?php
// Interne Serverfehler (Ausnahmen, Fatal Errors, Warnungen) landen in logic/data/logs/fehler.log, mit Adresse und Benutzer.
// Der Webspace hat keine Kommandozeile: Datei per SFTP holen. logic/data/ ist von außen gesperrt und wird beim Ausrollen nicht angefasst.
// Eingebunden von config.php, also von fast jeder Seite; ab 2 MB wird die Datei zu fehler.log.1 (nur eine alte Generation).
if (defined('FW_ERROR_LOG')) return;
define('FW_ERROR_LOG', __DIR__ . '/data/logs/fehler.log');

(function (): void {
    $dir = dirname(FW_ERROR_LOG);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return; // ohne Schreibrecht: PHP-Standard (Server-Log)
    if (@filesize(FW_ERROR_LOG) > 2 * 1024 * 1024) @rename(FW_ERROR_LOG, FW_ERROR_LOG . '.1');
    ini_set('log_errors', '1');
    ini_set('error_log', FW_ERROR_LOG);
    if (PHP_SAPI === 'cli') return;

    $where = function (): string {
        $user = isset($_SESSION) && is_array($_SESSION) ? ($_SESSION['user'] ?? null) : null;
        return ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? '') . ($user ? " (Benutzer $user)" : '');
    };
    set_exception_handler(function (Throwable $e) use ($where): void {
        error_log('Ausnahme bei ' . $where() . ': ' . $e . "\n");
        if (!headers_sent()) http_response_code(500);
        echo 'Interner Fehler. Er wurde protokolliert.';
    });
    register_shutdown_function(function () use ($where): void {
        $e = error_get_last();
        if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true))
            error_log("Fatal bei {$where()}: {$e['message']} in {$e['file']}:{$e['line']}\n");
    });
})();
