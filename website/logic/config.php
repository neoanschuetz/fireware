<?php
require_once __DIR__ . '/fehlerlog.php';
// Einstellungen der Website. Zugangsdaten stehen nicht hier, sondern in logic/.env (Vorlage: .env.example), die nur auf dem
// Server bzw. lokal liegt und nie in Git kommt; lokal überschreibt logic/.env.local einzelne Werte. Umgebungsvariablen des Servers gelten, wenn ein Wert in .env fehlt.
// Wird mehrfach eingebunden (db.php, mail.php, …): deshalb keine benannten Funktionen hier.
return (function (): array {
    // .env.local (nur auf dem eigenen Rechner, nie hochladen) gilt vor .env: so bleiben in .env die Daten des Servers stehen.
    // Ein dort leerer Wert hebt den aus .env auf (z. B. SITE_URL= lokal).
    $env = [];
    foreach (['.env', '.env.local'] as $file) {
        foreach (is_file(__DIR__ . "/$file") ? file(__DIR__ . "/$file", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$/', $line, $m)) $env[$m[1]] = preg_match('/^"(.*)"$/', $m[2], $q) ? stripcslashes($q[1]) : $m[2];
        }
    }
    $get = fn(string $key, string $default = '') => ($env[$key] ?? '') !== '' ? $env[$key] : ((string) getenv($key) !== '' ? (string) getenv($key) : $default);
    return [
        'db' => ['host' => $get('DB_HOST', 'localhost'), 'port' => (int) $get('DB_PORT', '3306'), 'name' => $get('DB_NAME', 'ff_m'), 'user' => $get('DB_USER', 'ff_m'), 'pass' => $get('DB_PASS')],
        // Adresse der Website ohne / am Ende: für QR-Codes, Links in E-Mails und den Cronjob. Ohne Wert die echte Adresse, nie die
        // aus dem Aufruf (sonst bestimmt ein gefälschter Host-Header die Links in Mails); nur lokal (mit .env.local) aus dem Aufruf.
        // Ohne Schema (SITE_URL=ff-mariakirchen.de) gilt https://, sonst wären alle Links relativ und die Adresse stünde doppelt da.
        'url' => preg_replace('~^(?!https?://)(?=.)~i', 'https://', rtrim($get('SITE_URL', is_file(__DIR__ . '/.env.local') ? '' : 'https://www.ff-mariakirchen.de'), '/')),
        // E-Mail (Anmeldecodes, Erinnerungen, Mängel): über SMTP, ohne MAIL_HOST über PHP mail(), mit MAIL_FILE=1 nur ins Log (0 oder leer = senden)
        'mail' => in_array(strtolower($get('MAIL_FILE')), ['1', 'true', 'ja', 'yes'], true) && is_file(__DIR__ . '/.env.local') ? ['file' => true] : array_filter(['host' => $get('MAIL_HOST'), 'port' => (int) $get('MAIL_PORT', '465'),
            'secure' => $get('MAIL_SECURE', 'ssl'), 'user' => $get('MAIL_USER'), 'pass' => $get('MAIL_PASS'), 'from' => $get('MAIL_FROM', 'verwaltung@ff-mariakirchen.de')], fn($v) => $v !== ''),
        // Zweiter Faktor bei der Anmeldung mit Passwort; TWO_FACTOR=aus nur zum Testen (die Anmeldeseite zeigt dann einen Hinweis)
        'two_factor' => !in_array(strtolower($get('TWO_FACTOR')), ['0', 'aus', 'false', 'nein', 'no', 'off'], true),
        // NOINDEX=1 auf Test-Domains: Suchmaschinen sollen sie nicht aufnehmen (sonst stünde die Website doppelt im Index)
        'noindex' => in_array(strtolower($get('NOINDEX')), ['1', 'true', 'ja', 'yes'], true),
        // Schlüssel für /deploy.php (Sichern und Migrieren beim Ausrollen über GitHub); leer = Seite aus
        'deploy_token' => $get('DEPLOY_TOKEN'),
        // Schlüssel zum Verschlüsseln von Geheimnissen in der Datenbank (Authenticator-Schlüssel); leer = Klartext wie früher
        'secret_key' => $get('SECRET_KEY'),
        'env' => is_file(__DIR__ . '/.env'),
    ];
})();
