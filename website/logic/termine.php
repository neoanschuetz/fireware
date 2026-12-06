<?php
// Die Termine: gepflegt in FIREWARE (Anwendung Termine, pages/admin/termine/), die öffentlichen kommenden stehen auf der Website
// (Feuerwehr › Übungen und Termine: Feuerwehr und Jugend; Verein › Veranstaltungen: Verein). Vergangene zeigt nur FIREWARE.
// Nur Datenbank, ohne Anmeldung: die Website bindet das auch ein.
require_once __DIR__ . '/db.php';

const TM_KINDS = ['feuerwehr' => 'Feuerwehr', 'jugend' => 'Jugendfeuerwehr', 'verein' => 'Verein'];
const TM_REPEAT = ['' => 'nicht', '1 week' => 'jede Woche', '2 weeks' => 'alle 2 Wochen', '1 month' => 'jeden Monat am selben Tag'];

// $upcoming: ab heute, der nächste zuerst; sonst vergangene, der letzte zuerst. $kinds leer = alle.
function tm_list(bool $upcoming, array $kinds = [], bool $all = true): array {
    $where = [$upcoming ? 'date >= CURDATE()' : 'date < CURDATE()'];
    if (!$all) $where[] = 'is_public = 1';
    if ($kinds) $where[] = "kind IN ('" . implode("','", array_intersect($kinds, array_keys(TM_KINDS))) . "')";
    $dir = $upcoming ? 'ASC' : 'DESC';
    return db()->query('SELECT * FROM tm_dates WHERE ' . implode(' AND ', $where) . " ORDER BY date $dir, time IS NULL, time $dir, id")->fetchAll();
}

// Für die Website: wie tm_list, aber ohne Datenbank eine leere Liste statt eines Fehlers
function tm_public(array $kinds): array {
    try { return tm_list(true, $kinds, false); } catch (Throwable) { return []; }
}

// ---------- Rollen und Kalender-Abo ----------
// Ein Termin kann für bestimmte Rollen sein (role_access, kind 'termin'); ohne Rolle ist er für alle. Das wirkt im Kalender-Abo:
// Jedes Konto hat einen eigenen geheimen Abo-Link (tm_feeds, Mein Konto), der zeigt die öffentlichen und internen Termine seiner Rolle.
// Ohne Link (/kalender.ics) gibt es nur die öffentlichen. Die Seite dazu ist pages/kalender.php.

const TM_FEED_PAST_DAYS = 90;

function tm_role_map(): array {
    $map = [];
    foreach (db()->query("SELECT target_id, role_id FROM role_access WHERE kind = 'termin'")->fetchAll() as $r) $map[(int) $r['target_id']][] = (int) $r['role_id'];
    return $map;
}

function tm_roles_save(int $id, array $roleIds): void {
    $db = db();
    $db->prepare("DELETE FROM role_access WHERE kind = 'termin' AND target_id = ?")->execute([$id]);
    $q = $db->prepare("INSERT IGNORE INTO role_access (kind, target_id, role_id) SELECT 'termin', ?, id FROM roles WHERE id = ?");
    foreach (array_unique(array_map('intval', $roleIds)) as $r) $q->execute([$id, $r]);
}

// Neuer Abo-Schlüssel eines Kontos (der alte gilt danach nicht mehr). Gespeichert wird nur der Hash: zeigen lässt er sich nur jetzt.
function tm_feed_token(int $userId): string {
    $token = bin2hex(random_bytes(16));
    db()->prepare('INSERT INTO tm_feeds (user_id, token_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), created_at = NOW(), last_used = NULL')
        ->execute([$userId, hash('sha256', $token)]);
    return $token;
}

// Hat das Konto einen Abo-Link? created_at, last_used oder null
function tm_feed_info(int $userId): ?array {
    $q = db()->prepare('SELECT created_at, last_used FROM tm_feeds WHERE user_id = ?');
    $q->execute([$userId]);
    return $q->fetch() ?: null;
}

function tm_feed_user(string $token): ?array {
    if (!preg_match('~^[0-9a-f]{32}$~', $token)) return null;
    $q = db()->prepare('SELECT u.id, u.role_id FROM tm_feeds f JOIN users u ON u.id = f.user_id WHERE f.token_hash = ?');
    $q->execute([hash('sha256', $token)]);
    $user = $q->fetch() ?: null;
    if ($user) db()->prepare('UPDATE tm_feeds SET last_used = NOW() WHERE user_id = ?')->execute([$user['id']]);
    return $user;
}

// $roleId null = nur öffentliche; sonst öffentliche und interne, die für alle oder für diese Rolle sind
function tm_feed_dates(?int $roleId): array {
    $rows = db()->query('SELECT * FROM tm_dates WHERE date >= CURDATE() - INTERVAL ' . TM_FEED_PAST_DAYS . ' DAY' . ($roleId === null ? ' AND is_public = 1' : '') . ' ORDER BY date, time')->fetchAll();
    if ($roleId === null) return $rows;
    $map = tm_role_map();
    return array_values(array_filter($rows, fn($d) => empty($map[$d['id']]) || in_array($roleId, $map[$d['id']], true)));
}

// Die nächsten Termine für ein Konto (Startseite „Was steht an“): ab heute, höchstens $days Tage voraus, öffentliche und interne
// wie im Kalender-Abo (für alle oder für diese Rolle)
function tm_next(int $roleId, int $limit = 3, int $days = 60): array {
    $q = db()->prepare('SELECT * FROM tm_dates WHERE date >= CURDATE() AND date <= CURDATE() + INTERVAL ? DAY ORDER BY date, time IS NULL, time, id');
    $q->execute([$days]);
    $map = tm_role_map();
    return array_slice(array_values(array_filter($q->fetchAll(), fn($d) => empty($map[$d['id']]) || in_array($roleId, $map[$d['id']], true))), 0, $limit);
}

function tm_ics(array $dates, string $name, string $host): string {
    $text = fn(string $s) => str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $s);
    // Zeilen über 75 Byte umbrechen, ohne ein UTF-8-Zeichen zu teilen
    $fold = function (string $line) {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) $cut--;
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $out . $line . "\r\n";
    };
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//FF Mariakirchen//FIREWARE//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'X-WR-CALNAME:' . $text($name), 'X-WR-TIMEZONE:Europe/Berlin', 'REFRESH-INTERVAL;VALUE=DURATION:PT4H', 'X-PUBLISHED-TTL:PT4H',
        'BEGIN:VTIMEZONE', 'TZID:Europe/Berlin',
        'BEGIN:DAYLIGHT', 'TZOFFSETFROM:+0100', 'TZOFFSETTO:+0200', 'TZNAME:CEST', 'DTSTART:19700329T020000', 'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU', 'END:DAYLIGHT',
        'BEGIN:STANDARD', 'TZOFFSETFROM:+0200', 'TZOFFSETTO:+0100', 'TZNAME:CET', 'DTSTART:19701025T030000', 'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU', 'END:STANDARD',
        'END:VTIMEZONE'];
    $stamp = gmdate('Ymd\THis\Z');
    foreach ($dates as $d) {
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = "UID:termin-{$d['id']}@$host";
        $lines[] = "DTSTAMP:$stamp";
        if ($d['time']) {
            $start = strtotime("{$d['date']} {$d['time']}");
            $lines[] = 'DTSTART;TZID=Europe/Berlin:' . date('Ymd\THis', $start);
            $lines[] = 'DTEND;TZID=Europe/Berlin:' . date('Ymd\THis', strtotime('+2 hours', $start));
        } else {
            $lines[] = 'DTSTART;VALUE=DATE:' . date('Ymd', strtotime($d['date']));
            $lines[] = 'DTEND;VALUE=DATE:' . date('Ymd', strtotime("{$d['date']} +1 day"));
            $lines[] = 'TRANSP:TRANSPARENT';
        }
        $lines[] = 'SUMMARY:' . $text($d['title']);
        if ($d['place'] !== '') $lines[] = 'LOCATION:' . $text($d['place']);
        if ($d['note'] !== '') $lines[] = 'DESCRIPTION:' . $text($d['note']);
        $lines[] = 'CATEGORIES:' . $text(TM_KINDS[$d['kind']] ?? $d['kind']); // Stammtisch bringt seinen Namen mit (st_feed_dates)
        $lines[] = 'CLASS:' . ($d['is_public'] ? 'PUBLIC' : 'PRIVATE');
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';
    return implode('', array_map($fold, $lines));
}
