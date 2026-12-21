<?php
// Anmeldung für FIREWARE, den Verwaltungsbereich: Benutzer (E-Mail, Passwort-Hash, Rolle) und Rollen stehen in der Datenbank.
// Jede Seite, die das einbindet, ist privat: nicht in Suchmaschinen, nicht im Browser-Cache.
require_once __DIR__ . '/db.php';

const AUTH_IDLE = 2 * 3600;     // nach so vielen Sekunden ohne Aufruf ist man abgemeldet
const AUTH_MAX = 12 * 3600;     // und spätestens so lange nach der Anmeldung („angemeldet bleiben“ meldet dann neu an)
const AUTH_TRIES = 10;          // so viele Fehlversuche je Konto (Passwort oder Code) ...
const AUTH_IP_TRIES = 30;       // ... oder je Gerät, gleich bei welchem Konto, ...
const AUTH_LOCK = 15;           // ... sperren die Anmeldung so viele Minuten
const AUTH_KEEP_DAYS = 30;      // „angemeldet bleiben“: so lange gilt der Schlüssel im Cookie (ab der Anmeldung, nicht verlängert)
const AUTH_KEEP_COOKIE = 'ffm_keep';
// Gerätekonten (Migration 0018): Anmeldung mit PIN über den Einrichtungslink admin/geraet.php?k=…; das Gerät merkt sich den Schlüssel im Cookie
const AUTH_DEVICE_COOKIE = 'ffm_device';
const AUTH_PIN_TRIES = 5;         // so viele falsche PINs je Gerätekonto sperren die PIN-Anmeldung AUTH_LOCK Minuten
const AUTH_DEVICE_IDLE = 15;      // Minuten ohne Bedienung bis zur erneuten PIN-Abfrage, wenn am Konto nichts eingestellt ist
const AUTH_PIN_OFFLINE_ROUNDS = 100000; // PBKDF2-Runden des Prüfwerts für die PIN ohne Netz (auth_pin_login, logic/seite.js)
const AUTH_DEVICE_NOT = ['benutzer', 'mcp']; // diese Rechte hat ein Gerätekonto nie, auch wenn seine Rolle sie hat

session_name('ffm');
session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off']);
session_cache_limiter('');
session_start();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
// Gerätekonten haben ihren eigenen, kürzeren Leerlauf ($_SESSION['idle'], gesetzt bei der PIN-Anmeldung)
if (isset($_SESSION['user']) && (time() - ($_SESSION['seen'] ?? 0) > ($_SESSION['idle'] ?? AUTH_IDLE) || time() - ($_SESSION['started'] ??= time()) > AUTH_MAX)) auth_logout();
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
    $sql = 'SELECT u.id, u.email, u.name, r.id AS role_id, r.name AS role, r.permissions, r.read_permissions%s FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?';
    try {
        $q = db()->prepare(sprintf($sql, ', u.session_epoch, u.device_key, u.idle_minutes'));
        $q->execute([$_SESSION['user']]);
    } catch (PDOException) { // Migration 0009 fehlt noch
        $q = db()->prepare(sprintf($sql, ''));
        $q->execute([$_SESSION['user']]);
    }
    $user = $q->fetch() ?: null;
    if ($user === null) { auth_logout(); return null; } // inzwischen gelöscht
    // Passwort neu, zurückgesetzt oder „überall abmelden“ nach dieser Anmeldung: Sitzung gilt nicht mehr
    if ((int) ($user['session_epoch'] ?? 0) !== (int) ($_SESSION['epoch'] ?? 0)) { auth_logout(); return $user = null; }
    unset($user['session_epoch']);
    $user['device'] = !empty($user['device_key']);
    // Leerlauf des Gerätekontos frisch aus der Datenbank: eine Änderung beim Admin gilt ab dem nächsten Aufruf
    if ($user['device']) $_SESSION['idle'] = 60 * auth_device_idle($user['idle_minutes'] ?? null);
    unset($user['device_key'], $user['idle_minutes']);
    // permissions = darf schreiben (und lesen), readable = darf mindestens lesen; dazu die Rechte für alle Angemeldeten (fw_all_rights)
    $all = fw_all_rights();
    $user['permissions'] = array_values(array_unique(array_merge($user['permissions'] === '' ? [] : explode(',', $user['permissions']), $all['write'])));
    $user['readable'] = array_values(array_unique(array_merge($user['permissions'], $user['read_permissions'] === '' ? [] : explode(',', $user['read_permissions']), $all['read'])));
    // Abgeschaltete Bereiche (Admin › Bereiche): ihre Rechte gelten für niemanden; Gerätekonten nie Benutzer/Rollen und MCP
    if ($off = array_merge(fw_rights_off(), $user['device'] ? AUTH_DEVICE_NOT : [])) {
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
    // Über post_max_size verwirft PHP das ganze Formular samt Token: dann ist die Datei zu groß, nicht die Seite zu lange offen
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > auth_ini_bytes('post_max_size')) {
        http_response_code(413);
        exit('Die Datei ist zu groß (höchstens ' . ini_get('post_max_size') . 'B je Speichern). Bitte zurückgehen und eine kleinere Datei wählen.');
    }
    return is_string($_POST['token'] ?? null) && hash_equals(auth_token(), $_POST['token']);
}
// „8M“, „512K“, „1G“ aus php.ini in Bytes (0 = keine Grenze)
function auth_ini_bytes(string $key): int {
    $v = trim((string) ini_get($key));
    $n = (int) $v;
    return match (strtoupper(substr($v, -1))) { 'G' => $n << 30, 'M' => $n << 20, 'K' => $n << 10, default => $n } ?: PHP_INT_MAX;
}

// Gibt den Fehlertext zurück oder null bei Erfolg
// $keep: „angemeldet bleiben“ angekreuzt; gilt, sobald die Anmeldung vollständig ist (auth_start)
function auth_login(string $email, string $password, bool $keep = false): ?string {
    if (auth_locked($email)) return 'Zu viele Fehlversuche. Bitte in einer Viertelstunde noch einmal versuchen.';
    $db = db();

    $q = $db->prepare('SELECT id, password_hash FROM users WHERE email = ? AND device_key IS NULL'); // Gerätekonten nur per PIN (auth_pin_login)
    $q->execute([$email]);
    $user = $q->fetch();
    // Auch bei unbekannter Adresse wird gerechnet, damit die Antwortzeit nicht verrät, ob es sie gibt
    $ok = password_verify($password, $user['password_hash'] ?? '$2y$12$' . str_repeat('x', 53)) && $user;
    if (!$ok) {
        auth_failed($email);
        return 'E-Mail oder Passwort stimmt nicht.';
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    // Zum Testen ohne zweiten Faktor (TWO_FACTOR=aus in logic/.env): Passwort reicht
    if (!auth_two_factor()) { auth_succeeded($email); $_SESSION['keep_wanted'] = $keep; auth_start($user['id']); return null; }
    // Das Passwort allein reicht nicht: angemeldet ist man erst nach dem zweiten Faktor (auth_second)
    auth_begin_second((int) $user['id'], $keep);
    if (!auth_pending()['totp_secret']) auth_send_code();
    return null;
}

// Zweiter Schritt der Anmeldung beginnt (login.php fragt dann den Code ab)
function auth_begin_second(int $id, bool $keep): void {
    session_regenerate_id(true);
    $_SESSION = ['pending' => [$id, time(), 0], 'token' => bin2hex(random_bytes(32)), 'back' => $_SESSION['back'] ?? null, 'keep_wanted' => $keep];
}

// Vor heiklen Änderungen am eigenen Konto (Authenticator entfernen, Passkey oder MCP-Schlüssel anlegen) das Passwort noch einmal abfragen.
// Fehlversuche zählen wie bei der Anmeldung. Gibt den Fehlertext zurück oder null.
function auth_confirm(array $user, string $password): ?string {
    if (auth_locked($user['email'])) return 'Zu viele Fehlversuche. Bitte in einer Viertelstunde noch einmal versuchen.';
    $q = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $q->execute([$user['id']]);
    if (password_verify($password, (string) $q->fetchColumn())) return null;
    auth_failed($user['email']);
    return 'Das Passwort stimmt nicht.';
}

// Fehlversuche zählen je Gerät (IP) und je Konto (E-Mail), beides nur als Hash. Ein eigenes Konto setzt so nicht die Zählung
// für fremde zurück, und ein Fremder sperrt mit ein paar Versuchen nicht gleich das ganze Gerätehaus-WLAN.
function auth_attempt_keys(string $email): array {
    return [auth_hash($_SERVER['REMOTE_ADDR'] ?? ''), auth_hash('konto:' . mb_strtolower(trim($email)))];
}
// Hash für IP-Adresse bzw. Konto der Fehlversuche: mit SECRET_KEY (HMAC) nicht zurückzurechnen; ohne Schlüssel einfacher SHA-256
function auth_hash(string $value): string {
    $key = fw_secret_key();
    return $key ? hash_hmac('sha256', $value, $key) : hash('sha256', $value);
}
// Abgelaufene Fehlversuche löschen; beim Anmelden und täglich im Cronjob (tools/erinnerungen.php, pages/cron.php)
function auth_attempts_cleanup(): void {
    db()->prepare('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL ? MINUTE')->execute([AUTH_LOCK]);
}

function auth_locked(string $email, int $max = AUTH_TRIES): bool {
    [$ip, $account] = auth_attempt_keys($email);
    $db = db();
    auth_attempts_cleanup();
    $q = $db->prepare('SELECT COALESCE(SUM(ip_hash = ?), 0), COALESCE(SUM(account_hash = ?), 0) FROM login_attempts WHERE ip_hash = ? OR account_hash = ?');
    $q->execute([$ip, $account, $ip, $account]);
    [$byIp, $byAccount] = $q->fetch(PDO::FETCH_NUM);
    return $byIp >= AUTH_IP_TRIES || $byAccount >= $max;
}

function auth_failed(string $email): void {
    db()->prepare('INSERT INTO login_attempts (ip_hash, account_hash) VALUES (?, ?)')->execute(auth_attempt_keys($email));
}

// Erst nach vollständiger Anmeldung (auch zweiter Faktor) und nur für dieses Konto
function auth_succeeded(string $email): void {
    db()->prepare('DELETE FROM login_attempts WHERE account_hash = ?')->execute([auth_attempt_keys($email)[1]]);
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
    $user = $q->fetch();
    if (!$user) return null;
    // Nicht zu entschlüsseln (SECRET_KEY fehlt oder geändert): dann wie ohne App, Code per E-Mail
    $user['stored_secret'] = $user['totp_secret'];
    $user['totp_secret'] = fw_unseal($user['totp_secret']);
    return $user;
}

function auth_send_code(): bool {
    $user = auth_pending();
    // Mit Authenticator-App gilt nur deren Code: ein Code per E-Mail ließe jeden mit Zugriff aufs Postfach herein (Passwort-Link + Mail-Code).
    // Handy verloren: der Admin setzt die App unter Admin › Benutzer zurück, danach kommt der Code wieder per E-Mail.
    if (!$user || $user['totp_secret']) return false;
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
    // Falsche Codes zählen beim Konto mit: neu anmelden setzt die fünf Versuche je Sitzung zurück, die Sperre des Kontos nicht
    if (auth_locked($user['email'])) { unset($_SESSION['pending']); return 'Zu viele Fehlversuche. Bitte in einer Viertelstunde noch einmal versuchen.'; }
    $_SESSION['pending'][2]++;
    $code = preg_replace('/\D/', '', $code);
    if (!$user['totp_secret']) { // ohne App: Code per E-Mail ($byMail zählt nur dann)
        [$hash, $time] = $_SESSION['mailcode'] ?? ['', 0];
        $ok = $hash && time() - $time <= AUTH_SECOND_TIME && password_verify($code, $hash);
    } else {
        $step = totp_verify($user['totp_secret'], $code, (int) $user['totp_last']);
        $ok = $step !== null;
        // Alte Klartext-Schlüssel werden dabei verschlüsselt, sobald SECRET_KEY gesetzt ist
        if ($ok) db()->prepare('UPDATE users SET totp_last = ?, totp_secret = ? WHERE id = ?')->execute([$step, fw_is_sealed($user['stored_secret']) ? $user['stored_secret'] : fw_seal($user['totp_secret']), $user['id']]);
    }
    if (!$ok) {
        auth_failed($user['email']);
        return $_SESSION['pending'][2] >= AUTH_SECOND_TRIES ? 'Zu viele falsche Codes. Bitte noch einmal mit Passwort anmelden.' : 'Der Code stimmt nicht.';
    }
    auth_succeeded($user['email']);
    unset($_SESSION['mailcode']);
    auth_start($user['id']);
    return null;
}

// Geheimnisse in der Datenbank (Authenticator-Schlüssel) mit SECRET_KEY aus logic/.env verschlüsseln: „enc:“ + base64(Nonce + Box).
// Ohne SECRET_KEY bleibt es Klartext; alte Klartext-Werte gelten weiter. Nicht zu öffnen (Schlüssel fehlt/falsch) = null.
function fw_secret_key(): ?string {
    static $key;
    $key ??= (string) ((require __DIR__ . '/config.php')['secret_key'] ?? '');
    return $key === '' ? null : sodium_crypto_generichash($key, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
}
function fw_is_sealed(?string $v): bool { return $v !== null && str_starts_with($v, 'enc:'); }
function fw_seal(string $plain): string {
    if (!$key = fw_secret_key()) return $plain;
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return 'enc:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
}
function fw_unseal(?string $stored): ?string {
    if (!fw_is_sealed($stored)) return $stored;
    $raw = base64_decode(substr($stored, 4), true);
    $key = fw_secret_key();
    if (!$key || $raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
    $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
    return $plain === false ? null : $plain;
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
    $_SESSION = ['user' => $id, 'seen' => time(), 'started' => time(), 'epoch' => auth_epoch($id), 'token' => bin2hex(random_bytes(32)), 'back' => $_SESSION['back'] ?? null];
    fw_audit('anmeldung', '', null, $id);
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

// Alle Geräte eines Benutzers abmelden, auf Wunsch außer diesem (z. B. nach einem neuen Passwort): „angemeldet bleiben“ und laufende Sitzungen
function auth_end_sessions(int $id, bool $exceptThis = false): void {
    $q = db()->prepare('DELETE FROM auth_remember WHERE user_id = ? AND selector <> ?');
    $q->execute([$id, $exceptThis ? (string) ($_SESSION['kept'] ?? '') : '']);
    try {
        db()->prepare('UPDATE users SET session_epoch = session_epoch + 1 WHERE id = ?')->execute([$id]);
    } catch (PDOException) { return; } // Migration 0009 fehlt noch
    if ($exceptThis && ($_SESSION['user'] ?? 0) === $id) $_SESSION['epoch'] = auth_epoch($id);
}

// Stand der Sitzungs-Epoche (users.session_epoch, Migration 0009)
function auth_epoch(int $id): int {
    try {
        $q = db()->prepare('SELECT session_epoch FROM users WHERE id = ?');
        $q->execute([$id]);
        return (int) $q->fetchColumn();
    } catch (PDOException) {
        return 0;
    }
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
        auth_deny('Dieser Bereich ist abgeschaltet. Ein Admin kann ihn unter Admin › Bereiche wieder einschalten.', 404);
    }
    if ($permission !== null && !auth_can($permission)) auth_deny();
    if ($permission !== null) auth_require_write($permission);
    return $user;
}

// Abweisen mit Menü und Weg zurück; Formular-Posts und schon begonnene Seiten bekommen nur den Text
function auth_deny(string $text = 'Dafür fehlt die Berechtigung.', int $code = 403): never {
    http_response_code($code);
    $user = auth_user();
    if ($user === null || $_SERVER['REQUEST_METHOD'] !== 'GET' || headers_sent() || function_exists('fw_explorer')) exit($text);
    $title = $code === 404 ? 'Bereich abgeschaltet' : 'Keine Berechtigung';
    require __DIR__ . '/admin.php';
    echo '<p class="lead">' . htmlspecialchars($text) . '</p><p><a href="' . ($app ?: './') . '">Zum Start von FIREWARE</a></p>';
    require __DIR__ . '/footer.php';
    exit;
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
    'jugend'     => ['Mitglieder: Jugend', 'Kartei nur mit Kinder- und Jugendfeuerwehr: Stammdaten, Dienstakte, Übungs-/Einsatzliste der Jugend'],
    'uebungen'   => ['Jugendfeuerwehr', 'Übungen und Videos der Jugend'],
    'dokumente'  => ['Dokumente', 'Vorlagen, offene und unterschriebene Dokumente aller Personen'],
    'galerie'    => ['Galerie', 'Bilder hochladen und verwalten, in Textseiten, Fahrzeugen und Einsätzen verwenden (Alben je nach Rolle)'],
    'einsaetze'  => ['Einsätze', 'Einsätze anlegen, mit Fahrzeugen; öffentliche stehen auf der Website'],
    'termine'    => ['Termine', 'Übungen, Termine und Veranstaltungen; öffentliche stehen auf der Website'],
    'fahrzeuge'  => ['Fahrzeuge', 'Fahrzeuge anlegen, archivieren, Website-Seite mit Bildern; Fahrten ändern'],
    'inhalte'    => ['Inhalte', 'Textseiten der Website als Markdown ändern (Startseite, Verein, Bürgerinfo, Impressum …)'],
    'kasse'      => ['Kasse', 'Kassenbuch mit Belegen, Mitgliedsbeiträge mit Bankdaten, SEPA-Lastschrift, Kontoauszug einlesen, Jahresabschluss'],
    'stammtisch' => ['Stammtisch', 'Lesen: Termine und Wirte sehen, sich selbst als Wirt eintragen. Schreiben: Termine anlegen, Wirte für alle eintragen'],
    'karte'      => ['Karte', 'Lesen: Karte mit Löschwasser, Gebäuden, Gefahren usw. und Einsatzansicht. Schreiben: Ebenen, Arten, Objekte und Filter pflegen'],
    'spiel'      => ['Sortierspiel', 'Lesen: Spiele und Ranglisten sehen, mit eigenen Standorten spielen. Schreiben: Spiele mit Code anlegen, deaktivieren, löschen, Ranglisten pflegen'],
    'mcp'        => ['MCP-Zugang', 'Schlüssel für Claude anlegen: Altdaten als Import-Stapel einreichen (übernehmen braucht das Recht des Bereichs); nur Schreiben wirkt'],
];

// Bereiche an- und abschalten: logic/bereiche.php
require_once __DIR__ . '/bereiche.php';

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

// ---------- Gerätekonten: Anmeldung mit PIN ----------
// Das Gerätekonto zum Schlüssel aus dem Einrichtungslink bzw. Cookie: [id, name, idle_minutes, pin_hash] oder null
function auth_device(?string $key): ?array {
    if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/', $key)) return null;
    $q = db()->prepare('SELECT id, name, idle_minutes, pin_hash FROM users WHERE device_key = ?');
    $q->execute([$key]);
    return $q->fetch() ?: null;
}

// Das Gerät merkt sich sein Konto (10 Jahre; neuer Link beim Admin macht den alten Schlüssel ungültig)
function auth_device_cookie(string $key): void {
    setcookie(AUTH_DEVICE_COOKIE, $key, ['expires' => $key === '' ? 1 : time() + 10 * 365 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off']);
}

// PIN prüfen und anmelden; Fehlversuche zählen je Gerätekonto (AUTH_PIN_TRIES) und je IP. Fehlertext oder null
function auth_pin_login(array $device, string $pin): ?string {
    $who = 'geraet-' . $device['id'];
    // Den Versuch zuerst zählen, dann prüfen: so kommen auch gleichzeitige Anfragen nicht über AUTH_PIN_TRIES Prüfungen hinaus
    auth_failed($who);
    if (auth_locked($who, AUTH_PIN_TRIES + 1)) return 'Zu viele falsche PINs. Bitte in einer Viertelstunde noch einmal versuchen.';
    if (!$device['pin_hash'] || !password_verify($pin, $device['pin_hash'])) {
        fw_audit('pin-falsch', 'benutzer', (int) $device['id'], (int) $device['id']);
        return 'Die PIN stimmt nicht.';
    }
    auth_succeeded($who);
    $_SESSION['keep_wanted'] = false;
    auth_start((int) $device['id']);
    $_SESSION['idle'] = 60 * auth_device_idle($device['idle_minutes']);
    // Prüfwert für die Sperre ohne Netz (logic/seite.js; admin.php gibt ihn Gerätekonten im Seitenkopf mit): PBKDF2-SHA256 der PIN mit
    // frischem Salz. Er liegt damit auch in gespeicherten Seiten (Einsatzkarte ohne Netz). Wer den Speicher des Geräts ausliest, kann die
    // 6-stellige PIN daraus durchprobieren – hat dann aber ohnehin schon die gespeicherten Daten; online gilt weiter AUTH_PIN_TRIES.
    $salt = random_bytes(16);
    $_SESSION['pin_check'] = AUTH_PIN_OFFLINE_ROUNDS . '.' . base64_encode($salt) . '.' . base64_encode(hash_pbkdf2('sha256', $pin, $salt, AUTH_PIN_OFFLINE_ROUNDS, 32, true));
    return null;
}

// Leerlauf eines Gerätekontos in Minuten: eingestellt oder AUTH_DEVICE_IDLE, höchstens so lang wie bei normalen Konten (AUTH_IDLE)
function auth_device_idle(mixed $minutes): int {
    return max(1, min(intdiv(AUTH_IDLE, 60), (int) ($minutes ?: AUTH_DEVICE_IDLE)));
}

// Taugt die PIN? 6 Ziffern, keine gleichen Ziffern, keine Reihen (123456, 987654), kein Muster wie 121212 oder 123123. Grund oder null
function auth_pin_problem(string $pin): ?string {
    if (!preg_match('/^\d{6}$/', $pin)) return 'Die PIN muss aus genau 6 Ziffern bestehen.';
    $d = array_map('intval', str_split($pin));
    $steps = array_unique(array_map(fn($i) => ($d[$i + 1] - $d[$i] + 10) % 10, range(0, 4)));
    if (count($steps) === 1 && in_array($steps[0], [0, 1, 9], true)) return 'Diese PIN ist zu leicht zu erraten (gleiche Ziffern oder eine Reihe).';
    if (substr($pin, 0, 2) === substr($pin, 2, 2) && substr($pin, 2, 2) === substr($pin, 4, 2) || substr($pin, 0, 3) === substr($pin, 3, 3)) return 'Diese PIN ist zu leicht zu erraten (Muster).';
    return null;
}
