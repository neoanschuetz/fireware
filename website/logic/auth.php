<?php
// Anmeldung für FIREWARE, den Verwaltungsbereich: Benutzer (E-Mail, Passwort-Hash, Rolle) und Rollen stehen in der Datenbank.
// Jede Seite, die das einbindet, ist privat: nicht in Suchmaschinen, nicht im Browser-Cache.
require_once __DIR__ . '/db.php';

const AUTH_IDLE = 2 * 3600;     // nach so vielen Sekunden ohne Aufruf ist man abgemeldet
const AUTH_TRIES = 5;           // so viele Fehlversuche je Gerät ...
const AUTH_LOCK = 15;           // ... sperren die Anmeldung so viele Minuten

session_name('ffm');
session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off']);
session_cache_limiter('');
session_start();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
if (isset($_SESSION['user']) && time() - ($_SESSION['seen'] ?? 0) > AUTH_IDLE) auth_logout();
if (isset($_SESSION['user'])) $_SESSION['seen'] = time();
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
    $q = db()->prepare('SELECT u.id, u.email, u.name, r.id AS role_id, r.name AS role, r.permissions FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
    $q->execute([$_SESSION['user']]);
    $user = $q->fetch() ?: null;
    if ($user === null) { auth_logout(); return null; } // inzwischen gelöscht
    $user['permissions'] = $user['permissions'] === '' ? [] : explode(',', $user['permissions']);
    return $user;
}

// Mit einer Liste: mindestens eine davon
function auth_can(string|array $permission): bool {
    return (bool) array_intersect((array) $permission, auth_user()['permissions'] ?? []);
}

// Schutz gegen fremde Formulare, die im Namen des Angemeldeten abschicken
function auth_token(): string {
    return $_SESSION['token'] ??= bin2hex(random_bytes(32));
}

function auth_token_ok(): bool {
    return is_string($_POST['token'] ?? null) && hash_equals(auth_token(), $_POST['token']);
}

// Gibt den Fehlertext zurück oder null bei Erfolg
function auth_login(string $email, string $password): ?string {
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
    // Das Passwort allein reicht nicht: angemeldet ist man erst nach dem zweiten Faktor (auth_second)
    session_regenerate_id(true);
    $_SESSION = ['pending' => [$user['id'], time(), 0], 'token' => bin2hex(random_bytes(32)), 'back' => $_SESSION['back'] ?? null];
    if (!auth_pending()['totp_secret']) auth_send_code();
    return null;
}

// ---------- Zweiter Faktor ----------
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

// Nach erfolgreicher Anmeldung (Passwort oder Passkey)
function auth_start(int $id): void {
    db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$id]);
    session_regenerate_id(true);
    $_SESSION = ['user' => $id, 'seen' => time(), 'token' => bin2hex(random_bytes(32)), 'back' => $_SESSION['back'] ?? null];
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
    if ($permission !== null && !auth_can($permission)) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
    return $user;
}

function roles(): array {
    return db()->query('SELECT id, name FROM roles ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
}
