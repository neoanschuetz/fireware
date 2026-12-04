<?php
// Anmeldung für FIREWARE, den Verwaltungsbereich: Benutzer (E-Mail, Passwort-Hash, Rolle) und Rollen stehen in der Datenbank.
// Jede Seite, die das einbindet, ist privat: nicht in Suchmaschinen, nicht im Browser-Cache.
require_once __DIR__ . '/db.php';

const AUTH_IDLE = 2 * 3600;     // nach so vielen Sekunden ohne Aufruf ist man abgemeldet
const AUTH_TRIES = 5;           // so viele Fehlversuche je Gerät ...
const AUTH_LOCK = 15;           // ... sperren die Anmeldung so viele Minuten
const AUTH_KEEP_DAYS = 30;      // „angemeldet bleiben“: so lange gilt der Schlüssel im Cookie (ab der Anmeldung, nicht verlängert)
const AUTH_KEEP_COOKIE = 'ffm_keep';

session_name('ffm');
session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off']);
session_cache_limiter('');
session_start();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (isset($_SESSION['user']) && time() - ($_SESSION['seen'] ?? 0) > AUTH_IDLE) auth_logout();
if (isset($_SESSION['user'])) $_SESSION['seen'] = time();
// Abgelaufene oder fehlende Sitzung, aber „angemeldet bleiben“ gewählt: mit dem Schlüssel aus dem Cookie wieder anmelden
if (!isset($_SESSION['user']) && isset($_COOKIE[AUTH_KEEP_COOKIE])) auth_restore();
// Ein Formular im Fenster (dialog.js) folgt der Weiterleitung nach dem Speichern selbst und lädt die Zielseite dann noch einmal:
// die Meldung („gespeichert“) bleibt dafür bis zu diesem zweiten Aufruf stehen
if (isset($_SERVER['HTTP_X_DIALOG'], $_SESSION['flash']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $keep = $_SESSION['flash'];
    register_shutdown_function(function () use ($keep) { $_SESSION['flash'] = $keep; });
}

// Der angemeldete Benutzer mit Rolle und Berechtigungen, frisch aus der Datenbank (Rollenwechsel gilt sofort)
function auth_user(): ?array {
    static $user = false;
    if ($user !== false) return $user;
    if (!isset($_SESSION['user'])) return $user = null;
    $q = db()->prepare('SELECT u.id, u.email, u.name, r.id AS role_id, r.name AS role, r.permissions, r.read_permissions FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
    $q->execute([$_SESSION['user']]);
    $user = $q->fetch() ?: null;
    if ($user === null) { auth_logout(); return null; } // inzwischen gelöscht
    // permissions = darf schreiben (und lesen), readable = darf mindestens lesen
    $user['permissions'] = $user['permissions'] === '' ? [] : explode(',', $user['permissions']);
    $user['readable'] = array_values(array_unique(array_merge($user['permissions'], $user['read_permissions'] === '' ? [] : explode(',', $user['read_permissions']))));
    // Abgeschaltete Bereiche (Admin › Bereiche): ihre Rechte gelten für niemanden
    if ($off = fw_rights_off()) {
        $user['permissions'] = array_values(array_diff($user['permissions'], $off));
        $user['readable'] = array_values(array_diff($user['readable'], $off));
    }
    return $user;
}

// Lesen (ansehen, exportieren) genügt; mit einer Liste: mindestens eins davon
function auth_can(string|array $permission): bool {
    return (bool) array_intersect((array) $permission, auth_user()['readable'] ?? []);
}

// Schreiben (anlegen, ändern, löschen); mit einer Liste: mindestens eins davon
function auth_can_write(string|array $permission): bool {
    return (bool) array_intersect((array) $permission, auth_user()['permissions'] ?? []);
}

// Jede Speicher-Aktion (POST) einer Seite braucht Schreiben auf eins ihrer Rechte; Ansehen genügt Lesen. So schützt eine Seite,
// die ihr Recht hier prüft, auch Aktionen, deren Knopf für Lese-Rollen nur versehentlich noch sichtbar wäre.
function auth_require_write(string|array $permission): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_can_write($permission)) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
}

// Schutz gegen fremde Formulare, die im Namen des Angemeldeten abschicken
function auth_token(): string {
    return $_SESSION['token'] ??= bin2hex(random_bytes(32));
}

function auth_token_ok(): bool {
    return is_string($_POST['token'] ?? null) && hash_equals(auth_token(), $_POST['token']);
}

// Gibt den Fehlertext zurück oder null bei Erfolg
// $keep: „angemeldet bleiben“ angekreuzt; gilt, sobald die Anmeldung vollständig ist (auth_start)
function auth_login(string $email, string $password, bool $keep = false): ?string {
    $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $db = db();
    $db->prepare('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL ? MINUTE')->execute([AUTH_LOCK]);
    $q = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_hash = ?');
    $q->execute([$ip]);
    if ($q->fetchColumn() >= AUTH_TRIES) return 'Zu viele Fehlversuche. Bitte in einer Viertelstunde noch einmal versuchen.';

    $q = $db->prepare('SELECT id, password_hash FROM users WHERE email = ?');
    $q->execute([$email]);
    $user = $q->fetch();
    // Auch bei unbekannter Adresse wird gerechnet, damit die Antwortzeit nicht verrät, ob es sie gibt
    $ok = password_verify($password, $user['password_hash'] ?? '$2y$12$' . str_repeat('x', 53)) && $user;
    if (!$ok) {
        $db->prepare('INSERT INTO login_attempts (ip_hash) VALUES (?)')->execute([$ip]);
        return 'E-Mail oder Passwort stimmt nicht.';
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    $db->prepare('DELETE FROM login_attempts WHERE ip_hash = ?')->execute([$ip]);
    // Zum Testen ohne zweiten Faktor (TWO_FACTOR=aus in logic/.env): Passwort reicht
    if (!auth_two_factor()) { $_SESSION['keep_wanted'] = $keep; auth_start($user['id']); return null; }
    // Das Passwort allein reicht nicht: angemeldet ist man erst nach dem zweiten Faktor (auth_second)
    session_regenerate_id(true);
    $_SESSION = ['pending' => [$user['id'], time(), 0], 'token' => bin2hex(random_bytes(32)), 'back' => $_SESSION['back'] ?? null, 'keep_wanted' => $keep];
    if (!auth_pending()['totp_secret']) auth_send_code();
    return null;
}

// ---------- Zweiter Faktor ----------

function auth_two_factor(): bool {
    static $on;
    return $on ??= (bool) ((require __DIR__ . '/config.php')['two_factor'] ?? true);
}
// Pflicht für jede Anmeldung mit Passwort: Code aus der Authenticator-App, wenn eingerichtet, sonst Code per E-Mail.
// Eine Anmeldung mit Passkey braucht keinen, sie verlangt selbst Gerät und Fingerabdruck/PIN (logic/passkey.php).
const AUTH_SECOND_TIME = 600;   // so viele Sekunden hat man nach dem Passwort für den zweiten Schritt
const AUTH_SECOND_TRIES = 5;

// Der Benutzer, der sein Passwort richtig eingegeben hat und noch den zweiten Faktor braucht
function auth_pending(): ?array {
    [$id, $time, $tries] = $_SESSION['pending'] ?? [0, 0, 0];
    if (!$id || time() - $time > AUTH_SECOND_TIME || $tries >= AUTH_SECOND_TRIES) return null;
    $q = db()->prepare('SELECT id, email, totp_secret, totp_last FROM users WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function auth_send_code(): bool {
    $user = auth_pending();
    if (!$user) return false;
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION['mailcode'] = [password_hash($code, PASSWORD_DEFAULT), time()];
    require_once __DIR__ . '/mail.php';
    return send_mail([$user['email']], "Anmeldecode: $code", "Dein Code für die Anmeldung bei der Feuerwehr Mariakirchen:\n\n$code\n\n"
        . 'Er gilt ' . intdiv(AUTH_SECOND_TIME, 60) . " Minuten. Wenn du dich gerade nicht anmelden wolltest, hat jemand dein Passwort: bitte sofort ändern.");
}

// Gibt den Fehlertext zurück oder null, wenn die Anmeldung damit vollständig ist
function auth_second(string $code, bool $byMail): ?string {
    $user = auth_pending();
    if (!$user) { unset($_SESSION['pending']); return 'Die Zeit ist abgelaufen. Bitte noch einmal mit Passwort anmelden.'; }
    $_SESSION['pending'][2]++;
    $code = preg_replace('/\D/', '', $code);
    if ($byMail || !$user['totp_secret']) {
        [$hash, $time] = $_SESSION['mailcode'] ?? ['', 0];
        $ok = $hash && time() - $time <= AUTH_SECOND_TIME && password_verify($code, $hash);
    } else {
        $step = totp_verify($user['totp_secret'], $code, (int) $user['totp_last']);
        $ok = $step !== null;
        if ($ok) db()->prepare('UPDATE users SET totp_last = ? WHERE id = ?')->execute([$step, $user['id']]);
    }
    if (!$ok) return $_SESSION['pending'][2] >= AUTH_SECOND_TRIES ? 'Zu viele falsche Codes. Bitte noch einmal mit Passwort anmelden.' : 'Der Code stimmt nicht.';
    unset($_SESSION['mailcode']);
    auth_start($user['id']);
    return null;
}

// TOTP nach RFC 6238 (30 Sekunden, 6 Ziffern, SHA-1), wie Google/Microsoft Authenticator, 2FAS, Aegis …
function totp_new_secret(): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s = '';
    for ($i = 0; $i < 32; $i++) $s .= $alphabet[random_int(0, 31)];
    return $s;
}

function totp_code(string $secret, int $step): string {
    $bits = '';
    foreach (str_split(strtoupper($secret)) as $ch) $bits .= str_pad(decbin(strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $ch)), 5, '0', STR_PAD_LEFT);
    $key = implode('', array_map(fn($b) => chr(bindec($b)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    $hash = hash_hmac('sha1', pack('J', $step), $key, true);
    $o = ord($hash[19]) & 0xF;
    $n = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}

// Erlaubt einen Zeitschritt Abweichung der Uhr; ein schon benutzter Code gilt nicht noch einmal. Gibt den Zeitschritt zurück.
function totp_verify(string $secret, string $code, int $last = 0): ?int {
    $now = intdiv(time(), 30);
    foreach ([$now, $now - 1, $now + 1] as $step) {
        if ($step > $last && hash_equals(totp_code($secret, $step), $code)) return $step;
    }
    return null;
}

// Nach erfolgreicher Anmeldung (Passwort oder Passkey). Hat man „angemeldet bleiben“ angekreuzt ($_SESSION['keep_wanted']),
// bekommt dieses Gerät einen Schlüssel für AUTH_KEEP_DAYS Tage.
function auth_start(int $id): void {
    $keep = !empty($_SESSION['keep_wanted']);
    db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$id]);
    session_regenerate_id(true);
    $_SESSION = ['user' => $id, 'seen' => time(), 'token' => bin2hex(random_bytes(32)), 'back' => $_SESSION['back'] ?? null];
    if ($keep) auth_remember($id);
}

// ---------- „30 Tage angemeldet bleiben“ ----------
// Das Cookie enthält selector:validator; die Datenbank (auth_remember) kennt nur den Hash des validator, ein gestohlener
// Datenbankauszug reicht also nicht. Der Schlüssel ersetzt Passwort und zweiten Faktor nur auf diesem einen Gerät.
// Abmelden löscht ihn, ein neues Passwort meldet alle anderen Geräte ab, der Admin kann einen Benutzer überall abmelden.

function auth_keep_cookie(string $value, int $expires): void {
    setcookie(AUTH_KEEP_COOKIE, $value, ['expires' => $expires, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax', 'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off']); // Lax: Links aus E-Mails und QR-Codes bleiben angemeldet
}

function auth_remember(int $id): void {
    $db = db();
    $db->exec('DELETE FROM auth_remember WHERE expires_at < NOW()');
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + AUTH_KEEP_DAYS * 86400;
    $db->prepare('INSERT INTO auth_remember (selector, validator_hash, user_id, expires_at, user_agent) VALUES (?, ?, ?, FROM_UNIXTIME(?), ?)')
        ->execute([$selector, hash('sha256', $validator), $id, $expires, mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160)]);
    auth_keep_cookie("$selector:$validator", $expires);
    $_SESSION['kept'] = $selector;
}

function auth_restore(): void {
    [$selector, $validator] = array_pad(explode(':', (string) $_COOKIE[AUTH_KEEP_COOKIE], 2), 2, '');
    $q = db()->prepare('SELECT user_id, validator_hash FROM auth_remember WHERE selector = ? AND expires_at > NOW()');
    $q->execute([$selector]);
    $row = $q->fetch();
    if (!$row || !hash_equals($row['validator_hash'], hash('sha256', $validator))) { auth_keep_cookie('', 1); return; }
    auth_start((int) $row['user_id']);
    $_SESSION['kept'] = $selector;
}

// Beim Abmelden: den Schlüssel dieses Geräts löschen
function auth_forget(): void {
    if (!isset($_COOKIE[AUTH_KEEP_COOKIE])) return;
    db()->prepare('DELETE FROM auth_remember WHERE selector = ?')->execute([explode(':', (string) $_COOKIE[AUTH_KEEP_COOKIE])[0]]);
    auth_keep_cookie('', 1);
}

// Alle Geräte eines Benutzers abmelden, auf Wunsch außer diesem (z. B. nach einem neuen Passwort)
function auth_forget_user(int $id, bool $exceptThis = false): void {
    $q = db()->prepare('DELETE FROM auth_remember WHERE user_id = ? AND selector <> ?');
    $q->execute([$id, $exceptThis ? (string) ($_SESSION['kept'] ?? '') : '']);
}

function auth_kept_devices(int $id): int {
    $q = db()->prepare('SELECT COUNT(*) FROM auth_remember WHERE user_id = ? AND expires_at > NOW()');
    $q->execute([$id]);
    return (int) $q->fetchColumn();
}

// Wohin nach der Anmeldung: die Seite, die man ohne Anmeldung aufrufen wollte (z. B. ein gescannter Code), sonst der Start von FIREWARE
function auth_next(string $default): string {
    $back = $_SESSION['back'] ?? null;
    unset($_SESSION['back']);
    return is_string($back) && str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : $default;
}

// Gilt überall, wo ein Passwort gesetzt wird. Gibt den Grund zurück, warum es zu schwach ist, oder null.
function auth_password_problem(string $password, string $email = ''): ?string {
    $low = mb_strtolower($password);
    if (mb_strlen($password) < 12) return 'Das Passwort braucht mindestens 12 Zeichen.';
    $kinds = preg_match('/\p{Ll}/u', $password) + preg_match('/\p{Lu}/u', $password) + preg_match('/\d/', $password) + preg_match('/[^\p{L}\d]/u', $password);
    if (mb_strlen($password) < 16 && $kinds < 3) return 'Bitte mindestens drei Arten mischen (Kleinbuchstaben, Großbuchstaben, Ziffern, Sonderzeichen) oder 16 Zeichen und mehr nehmen.';
    if (count(array_unique(mb_str_split($low))) < 6) return 'Das Passwort wiederholt zu viele gleiche Zeichen.';
    $local = mb_strtolower((string) strstr($email, '@', true));
    if ((mb_strlen($local) >= 4 && str_contains($low, $local)) || preg_match('/feuerwehr|mariakirchen|passwor[dt]|123456|qwert[yz]|asdf/u', $low)) {
        return 'Das Passwort enthält einen leicht zu erratenden Teil (Name, Feuerwehr, Passwort, 123456 …).';
    }
    return null;
}

function auth_logout(): void {
    $_SESSION = [];
    session_regenerate_id(true);
}

// Für geschützte Seiten: ohne Anmeldung zur Anmeldung, ohne Berechtigung 403
function auth_require(string $login, ?string $permission = null): array {
    $user = auth_user();
    if ($user === null) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') $_SESSION['back'] = $_SERVER['REQUEST_URI'];
        header('Location: ' . $login, true, 303);
        exit;
    }
    // Seite eines abgeschalteten Bereichs (Admin › Bereiche): für alle gesperrt, auch für den Admin
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    $pages = realpath(__DIR__ . '/pages/admin');
    if ($pages && str_starts_with($script, $pages . DIRECTORY_SEPARATOR) && !fw_page_on(str_replace('\\', '/', substr($script, strlen($pages) + 1)))) {
        http_response_code(404);
        exit('Dieser Bereich ist abgeschaltet. Ein Admin kann ihn unter Admin › Bereiche wieder einschalten.');
    }
    if ($permission !== null && !auth_can($permission)) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
    if ($permission !== null) auth_require_write($permission);
    return $user;
}

// Alle Rechte (Werte der Spalten roles.permissions = schreiben, roles.read_permissions = lesen) mit Namen und Erklärung
// für die Rollenverwaltung (pages/admin/rollen.php).
// Ein neues Recht kommt immer mit neuem Code: hier eintragen und per Migration (logic/migrations/) zum SET hinzufügen.
const AUTH_RIGHTS = [
    'benutzer'   => ['Benutzer und Rollen', 'Konten anlegen, Rollen und Rechte vergeben, alle Erinnerungen einstellen'],
    'geraete'    => ['Inventur', 'Geräte, Standorte, Prüfungen, Inventuren, Ausgabe und Rückgabe'],
    'maengel'    => ['Mängel melden', 'Geräte ansehen und Mängel melden'],
    'mitglieder' => ['Mitglieder: Verein', 'Kartei mit Stammdaten und Vereinsdaten'],
    'personal'   => ['Mitglieder: Dienst', 'Kartei mit Stammdaten und Dienstakte, Übungs-/Einsatzliste'],
    'uebungen'   => ['Jugendfeuerwehr', 'Übungen und Videos, in der Kartei nur Kinder und Jugend'],
    'dokumente'  => ['Dokumente', 'Vorlagen, offene und unterschriebene Dokumente aller Personen'],
    'galerie'    => ['Galerie', 'Bilder hochladen und verwalten, in Textseiten, Fahrzeugen und Einsätzen verwenden (Alben je nach Rolle)'],
    'einsaetze'  => ['Einsätze', 'Einsätze anlegen, mit Fahrzeugen; öffentliche stehen auf der Website'],
    'termine'    => ['Termine', 'Übungen, Termine und Veranstaltungen; öffentliche stehen auf der Website'],
    'fahrzeuge'  => ['Fahrzeuge', 'Fahrzeuge anlegen, archivieren, Website-Seite mit Bildern; Fahrten ändern'],
    'inhalte'    => ['Inhalte', 'Textseiten der Website als Markdown ändern (Startseite, Verein, Bürgerinfo, Impressum …)'],
    'kasse'      => ['Kasse', 'Kassenbuch mit Belegen, Mitgliedsbeiträge mit Bankdaten, SEPA-Lastschrift, Kontoauszug einlesen, Jahresabschluss'],
    'mcp'        => ['MCP-Zugang', 'Schlüssel für Claude anlegen: Altdaten als Import-Stapel einreichen (übernehmen braucht das Recht des Bereichs); nur Schreiben wirkt'],
];

// ---------- Bereiche an- und abschalten (Admin › Bereiche, pages/admin/bereiche.php) ----------
// Ein abgeschalteter Bereich fehlt in Menü und Start, seine Seiten (Pfade ab pages/admin/, Ordner mit /) antworten
// „abgeschaltet“, und seine eigenen Rechte gelten für niemanden – damit verschwinden auch Knöpfe und Verweise anderswo,
// die diese Rechte prüfen. Rechte, die sich Bereiche teilen (maengel, uebungen), bleiben. Die öffentliche Website bleibt, wie sie ist.
// Name, Erklärung, Seiten, eigene Rechte
const FW_AREAS = [
    'einsaetze'       => ['Einsätze', 'Einsätze erfassen, Einsatzberichte', ['einsaetze/'], ['einsaetze']],
    'fahrzeuge'       => ['Fahrzeuge', 'Fahrzeuge mit Fahrtenbuch, Außer-Dienst-Meldung und Website-Seite', ['fahrzeuge/'], ['fahrzeuge']],
    'jugendfeuerwehr' => ['Jugendfeuerwehr', 'Übungen und Videos der Jugend (die Kartei der Jugend bleibt bei „Mitglieder“)', ['jugendfeuerwehr/'], []],
    'mitglieder'      => ['Mitglieder', 'Kartei, Auswertungen, Übungs-/Einsatzliste, Kataloge', ['mitglieder/'], ['mitglieder', 'personal']],
    'termine'         => ['Termine', 'Übungen, Termine und Veranstaltungen', ['termine/'], ['termine']],
    'kasse'           => ['Kasse', 'Kassenbuch, Mitgliedsbeiträge, Kontoauszug, Jahresabschluss', ['kasse/'], ['kasse']],
    'inhalte'         => ['Textseiten', 'Texte der Website bearbeiten', ['inhalte/'], ['inhalte']],
    'galerie'         => ['Galerie', 'Bilder hochladen und verwalten', ['galerie/'], ['galerie']],
    'dokumente'       => ['Dokumente', 'Zentrale Ablage mit Vorlagen und Kategorien (Dokumente an Personen, Fahrzeugen, Geräten und Belege bleiben)',
        ['dokumente/index.php', 'dokumente/vorlagen.php', 'dokumente/kategorien.php', 'dokumente/ungueltig.php'], ['dokumente']],
    'inventur'        => ['Inventur', 'Geräte, Standorte, Prüfungen, Mängel, Inventuren, QR-Etiketten, 3D-Modell', ['geraete/'], ['geraete']],
];
// Seiten, die in einem Bereichsordner liegen, aber auch anderswo gebraucht werden: bleiben immer erreichbar
const FW_AREAS_KEEP = ['geraete/ils.php']; // ILS-Meldung, auch für Fahrzeuge außer Dienst

// Die abgeschalteten Bereiche (gespeichert in gw_settings unter 'areas_off')
function fw_areas_off(): array {
    static $off = null;
    if ($off !== null) return $off;
    try {
        $v = db()->query("SELECT value FROM gw_settings WHERE name = 'areas_off'")->fetchColumn();
    } catch (PDOException) { $v = false; } // Tabelle fehlt noch (frische Installation): alles an
    return $off = array_values(array_intersect(array_filter(explode(',', (string) $v), 'strlen'), array_keys(FW_AREAS)));
}

function fw_areas_save(array $off): void {
    db()->prepare("REPLACE INTO gw_settings (name, value) VALUES ('areas_off', ?)")->execute([implode(',', array_intersect($off, array_keys(FW_AREAS)))]);
}

function fw_area_on(string $area): bool { return !in_array($area, fw_areas_off(), true); }

// Gehört die Seite (Pfad ab pages/admin/, z. B. kasse/index.php) zu einem abgeschalteten Bereich?
function fw_page_on(string $path): bool {
    $path = strtok($path, '?');
    if (in_array($path, FW_AREAS_KEEP, true)) return true;
    foreach (fw_areas_off() as $a) foreach (FW_AREAS[$a][2] as $p) if ($path === $p || (str_ends_with($p, '/') && str_starts_with($path, $p))) return false;
    return true;
}

// Rechte abgeschalteter Bereiche
function fw_rights_off(): array {
    return array_merge([], ...array_map(fn($a) => FW_AREAS[$a][3], fw_areas_off()));
}

// ---------- Zugriff auf einzelne Dinge nach Rolle (Tabelle role_access), für jede Anwendung gleich ----------
// $kind sagt, was gemeint ist (z. B. 'album'), $id welches. Ohne Eintrag dürfen alle, die das Recht der Anwendung haben;
// mit Einträgen nur diese Rollen. Der Admin (Recht 'benutzer') darf immer, damit nichts unerreichbar wird.

function access_roles(string $kind, int $id): array {
    static $all = [];
    if (!isset($all[$kind])) {
        $all[$kind] = [];
        $q = db()->prepare('SELECT target_id, role_id FROM role_access WHERE kind = ?');
        $q->execute([$kind]);
        foreach ($q->fetchAll() as $r) $all[$kind][(int) $r['target_id']][] = (int) $r['role_id'];
    }
    return $all[$kind][$id] ?? [];
}

function access_allowed(string $kind, int $id): bool {
    $roles = access_roles($kind, $id);
    return !$roles || auth_can_write('benutzer') || in_array(auth_user()['role_id'] ?? 0, $roles, true);
}

// Speichert die Rollen; wer selbst kein Admin ist, behält immer seine eigene Rolle darin (sonst sperrte er sich aus)
function access_save(string $kind, int $id, array $roleIds): void {
    $roleIds = array_values(array_unique(array_intersect(array_map('intval', $roleIds), array_keys(roles()))));
    if ($roleIds && !auth_can_write('benutzer')) $roleIds[] = (int) auth_user()['role_id'];
    $db = db();
    $db->prepare('DELETE FROM role_access WHERE kind = ? AND target_id = ?')->execute([$kind, $id]);
    $q = $db->prepare('INSERT IGNORE INTO role_access (kind, target_id, role_id) VALUES (?, ?, ?)');
    foreach ($roleIds as $r) $q->execute([$kind, $id, $r]);
}

function access_delete(string $kind, int $id): void {
    db()->prepare('DELETE FROM role_access WHERE kind = ? AND target_id = ?')->execute([$kind, $id]);
}

function roles(): array {
    return db()->query('SELECT id, name FROM roles ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
}
