<?php
// Passwort per Link aus einer E-Mail setzen (pages/passwort.php). Zwei Anlässe:
//   Einladung: der Admin legt ein Konto ohne Passwort an; wird der Link nicht binnen PWLINK_INVITE_DAYS Tagen genutzt, wird das Konto gelöscht.
//   Zurücksetzen: der Admin schickt den Link (Benutzer bearbeiten) oder der Benutzer fordert ihn an (pages/passwort-vergessen.php).
require_once __DIR__ . '/db.php';

const PWLINK_INVITE_DAYS = 7;
const PWLINK_RESET_HOURS = 24;
const PWLINK_RESET_GAP = 5;     // so viele Minuten nach einem Link schickt „Passwort vergessen“ keinen neuen

// Neuer Link für das Konto (ein älterer gilt dann nicht mehr), per E-Mail. Gibt den Link zurück und ob die Mail rausging.
function pwlink_send(int $userId, string $email, string $name, string $purpose): array {
    $key = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $invite = $purpose === 'einladung';
    db()->prepare('REPLACE INTO password_links (user_id, purpose, token_hash, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? HOUR)')
        ->execute([$userId, $invite ? 'einladung' : 'reset', hash('sha256', $key), $invite ? PWLINK_INVITE_DAYS * 24 : PWLINK_RESET_HOURS]);
    $url = pwlink_site_url() . '/passwort.php?k=' . $key;
    $hello = 'Hallo' . ($name !== '' ? " $name" : '') . ",\n\n";
    require_once __DIR__ . '/mail.php';
    $sent = $invite
        ? send_mail([$email], 'Dein Zugang zu FIREWARE', $hello
            . "für dich ist ein Konto in FIREWARE angelegt, der Verwaltung der Feuerwehr Mariakirchen. Bitte setze über diesen Link dein Passwort:\n\n$url\n\n"
            . 'Der Link gilt ' . PWLINK_INVITE_DAYS . " Tage. Danach wird das Konto wieder gelöscht, und du müsstest neu eingeladen werden.\n\n"
            . 'Wenn du damit nichts anfangen kannst, ignoriere diese E-Mail einfach.')
        : send_mail([$email], 'FIREWARE: Passwort zurücksetzen', $hello
            . "über diesen Link setzt du ein neues Passwort für FIREWARE:\n\n$url\n\n"
            . 'Der Link gilt ' . PWLINK_RESET_HOURS . " Stunden und nur einmal. Dein bisheriges Passwort gilt, bis du ein neues gesetzt hast.\n\n"
            . 'Wenn du das nicht angefordert hast, ignoriere diese E-Mail einfach.');
    return [$url, $sent];
}

// „Passwort vergessen“: Link nur, wenn es das Konto gibt, es nicht auf seine Einladung wartet und nicht gerade erst einen bekam.
// Die Seite antwortet in jedem Fall gleich, damit sie nicht verrät, welche Adressen ein Konto haben.
function pwlink_request(string $email): void {
    $q = db()->prepare('SELECT u.id, u.email, u.name, l.purpose, l.created_at > NOW() - INTERVAL ? MINUTE AS recent
        FROM users u LEFT JOIN password_links l ON l.user_id = u.id AND l.expires_at > NOW() WHERE u.email = ? AND u.device_key IS NULL');
    $q->execute([PWLINK_RESET_GAP, mb_strtolower(trim($email))]);
    $u = $q->fetch();
    if (!$u || $u['purpose'] === 'einladung' || $u['recent']) return;
    pwlink_send((int) $u['id'], $u['email'], $u['name'], 'reset');
}

// Der Benutzer zu einem Schlüssel aus dem Link, solange er gilt (mit purpose und expires_at)
function pwlink_user(string $key): ?array {
    if ($key === '') return null;
    $q = db()->prepare('SELECT u.id, u.email, u.name, l.purpose, l.expires_at FROM password_links l JOIN users u ON u.id = l.user_id WHERE l.token_hash = ? AND l.expires_at > NOW()');
    $q->execute([hash('sha256', $key)]);
    return $q->fetch() ?: null;
}

// Offene Einladungen: Benutzer-ID => Ablauf
function pwlink_invites(): array {
    return db()->query("SELECT user_id, expires_at FROM password_links WHERE purpose = 'einladung'")->fetchAll(PDO::FETCH_KEY_PAIR);
}

// Abgelaufene Links entfernen; Konten mit abgelaufener Einladung löschen. Gibt die Zahl der gelöschten Konten zurück.
function pwlink_expire(): int {
    $db = db();
    $n = 0;
    foreach ($db->query("SELECT user_id FROM password_links WHERE purpose = 'einladung' AND expires_at <= NOW()")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        try {
            $db->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            $n++;
        } catch (PDOException $e) {
            // Inzwischen anderswo eingetragen (z. B. als Prüfer): Konto bleibt, nur die Einladung verfällt
            error_log("Einladung: Konto $id nicht gelöscht: " . $e->getMessage());
        }
    }
    $db->exec('DELETE FROM password_links WHERE expires_at <= NOW()');
    return $n;
}

function pwlink_site_url(): string {
    $url = rtrim((string) ((is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [])['url'] ?? ''), '/');
    return $url !== '' ? $url : ((($_SERVER['HTTPS'] ?? 'off') !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}
