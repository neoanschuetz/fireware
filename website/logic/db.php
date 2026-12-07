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

// Adressen wie ?q[]=x: keine Seite erwartet Listen in der Adresse (Listen kommen nur per POST). Statt Warnungen oder TypeError
// gilt so ein Wert als leer. db.php lädt (fast) jede Seite als Erstes, auch über auth.php.
foreach ($_GET as $k => $v) if (is_array($v)) { $_GET[$k] = ''; if (!isset($_POST[$k])) $_REQUEST[$k] = ''; }

// Datum (JJJJ-MM-TT) und Uhrzeit (HH:MM) aus Formularen: nur wirklich gültige Werte, sonst null. Ein Muster allein ließe
// 2026-02-30 oder 24:61 durch; die Datenbank bricht dann ab oder speichert 0000-00-00.
function fw_date(mixed $v): ?string {
    return is_string($v) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null;
}
function fw_time(mixed $v): ?string {
    return is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
}

// Zelle für CSV-Exporte: beginnt sie wie eine Formel (= + - @, Tab, CR), kommt ein ' davor, damit Excel sie nicht ausführt; Zahlen bleiben Zahlen
function fw_csv_cell(mixed $v): mixed {
    return is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && !preg_match('/^-?\d+([.,]\d+)?$/', $v) ? "'$v" : $v;
}

// Zugriffsprotokoll (Tabelle audit_log, ohne Klardaten): wer wann was angemeldet, exportiert oder geändert hat. Ansehen: pages/admin/protokoll.php.
// Ein Fehler (z. B. Migration 0007 noch nicht eingespielt) stört die Seite nicht. Einträge älter als 12 Monate werden ab und zu gelöscht.
function fw_audit(string $action, string $target = '', ?int $id = null, ?int $userId = null): void {
    try {
        $userId ??= function_exists('auth_user') ? (auth_user()['id'] ?? null) : null;
        db()->prepare('INSERT INTO audit_log (user_id, action, target, target_id) VALUES (?, ?, ?, ?)')->execute([$userId, $action, mb_substr($target, 0, 60), $id]);
        if (random_int(1, 50) === 1) db()->exec('DELETE FROM audit_log WHERE created_at < NOW() - INTERVAL 12 MONTH');
    } catch (Throwable) {}
}
// Die aufgerufene Seite ab pages/admin/ (z. B. kasse/export.php), für fw_audit
function fw_audit_page(): string {
    $file = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    $base = realpath(__DIR__ . '/pages/admin') ?: '';
    return $base && str_starts_with($file, "$base/") ? substr($file, strlen($base) + 1) : basename($file);
}

// Importmap für three.js (pages/admin/spiel/mtw.php, Explorer der Inventur): immer genau dieser Text, denn die Content-Security-Policy
// (.htaccess) erlaubt dieses eine Inline-Skript über seinen SHA-256-Hash. Wer ihn ändert, muss den Hash dort neu eintragen:
// printf '%s' '<Text>' | openssl dgst -sha256 -binary | base64
const FW_IMPORTMAP = '{"imports":{"three":"/logic/vendor/three.module.min.js","three/addons/":"/logic/vendor/"}}';
function fw_importmap(): string { return '<script type="importmap">' . FW_IMPORTMAP . '</script>'; }
