<?php
// Stammtisch (Anwendung pages/admin/stammtisch/): Termine, je Termin ein oder mehrere Wirte, Erinnerung bei fehlendem Wirt.
// Recht „Stammtisch“: Lesen = sehen und das eigene Konto als Wirt ein- und austragen (selbst.php), Schreiben = alles verwalten.
// Einstellungen (Vorlauf, Empfänger-Rollen) in gw_settings mit Präfix st_, eingestellt vom Admin (Admin › Einstellungen).
require_once __DIR__ . '/bereiche.php';
require_once __DIR__ . '/mail.php';
date_default_timezone_set('Europe/Berlin');

const ST_REPEAT = ['' => 'nicht', '1' => 'jede Woche', '2' => 'alle 2 Wochen', '4' => 'alle 4 Wochen', 'month' => 'jeden Monat am selben Tag'];
const ST_DAYS = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];

function st_settings(): array {
    static $s;
    if ($s) return $s;
    $s = ['st_days' => 7, 'st_roles' => [], 'st_last_run' => ''];
    foreach (db()->query("SELECT name, value FROM gw_settings WHERE name LIKE 'st\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        if (array_key_exists($k, $s)) $s[$k] = is_array($s[$k]) ? array_map('intval', array_filter(explode(',', $v), 'strlen')) : (is_int($s[$k]) ? (int) $v : $v);
    }
    return $s;
}

function st_setting_save(string $name, int|string|array $value): void {
    db()->prepare('INSERT INTO gw_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
        ->execute([$name, is_array($value) ? implode(',', $value) : (string) $value]);
}

// Termine: $when 'kommend' (ab heute, der nächste zuerst) oder 'vergangen' (der letzte zuerst); jeder mit 'hosts' (siehe st_hosts)
function st_dates(string $when): array {
    $rows = db()->query('SELECT * FROM st_dates WHERE ' . ($when === 'vergangen' ? 'date < CURDATE() ORDER BY date DESC, time DESC' : 'date >= CURDATE() ORDER BY date, time'))->fetchAll();
    $hosts = st_hosts(array_column($rows, 'id'));
    return array_map(fn($d) => $d + ['hosts' => $hosts[$d['id']] ?? []], $rows);
}

function st_date(int $id): ?array {
    $q = db()->prepare('SELECT * FROM st_dates WHERE id = ?');
    $q->execute([$id]);
    $d = $q->fetch();
    return $d ? $d + ['hosts' => st_hosts([$id])[$id] ?? []] : null;
}

// Wirte je Termin: [Termin-id => [['id', 'name', 'kind' => person|user|name, 'user_id'], …]]; Name immer aktuell aus Kartei bzw. Konto
function st_hosts(array $dateIds): array {
    if (!$dateIds) return [];
    $rows = db()->query("SELECT h.id, h.date_id, h.person_id, h.user_id, h.name, p.first_name, p.last_name, u.name AS user_name, u.email
        FROM st_hosts h LEFT JOIN mb_people p ON p.id = h.person_id LEFT JOIN users u ON u.id = h.user_id
        WHERE h.date_id IN (" . implode(',', array_map('intval', $dateIds)) . ') ORDER BY h.id')->fetchAll();
    $out = [];
    foreach ($rows as $r) $out[$r['date_id']][] = [
        'id' => (int) $r['id'],
        'kind' => $r['person_id'] ? 'person' : ($r['user_id'] ? 'user' : 'name'),
        'user_id' => $r['user_id'] ? (int) $r['user_id'] : null,
        'name' => $r['person_id'] ? "{$r['first_name']} {$r['last_name']}" : ($r['user_id'] ? ($r['user_name'] !== '' ? $r['user_name'] : $r['email']) : $r['name']),
    ];
    return $out;
}

function st_host_names(array $d): string {
    return implode(', ', array_column($d['hosts'], 'name'));
}

// Neuer Wirt: das Melden von „Wirt fehlt“ beginnt von vorn (fällt er wieder weg, wird erneut gemeldet)
function st_add_host(int $date, ?int $person, ?int $user, string $name = ''): void {
    $db = db();
    $db->prepare('INSERT IGNORE INTO st_hosts (date_id, person_id, user_id, name) VALUES (?, ?, ?, ?)')->execute([$date, $person, $user, mb_substr($name, 0, 120)]);
    $db->prepare('UPDATE st_dates SET reminded = NULL WHERE id = ?')->execute([$date]);
}

function st_label(array $d, bool $weekday = true): string {
    return ($weekday ? ST_DAYS[(int) date('w', strtotime($d['date']))] . ', ' : '') . date('d.m.Y', strtotime($d['date'])) . ($d['time'] ? ', ' . substr($d['time'], 0, 5) . ' Uhr' : '');
}

// Einmal am Tag (Cron über reminders_run, sonst beim Öffnen der Anwendung): kommende, nicht abgesagte Termine im Vorlauf ohne Wirt
// an die eingestellten Rollen; je Termin einmal, bis er einen Wirt bekommt und wieder verliert.
function st_reminders(bool $force = false): int {
    if (!fw_area_on('stammtisch')) return 0;
    $s = st_settings();
    if (!$force && $s['st_last_run'] === date('Y-m-d')) return 0;
    st_setting_save('st_last_run', date('Y-m-d'));
    if (!$s['st_roles']) return 0;
    $db = db();
    $q = $db->prepare('SELECT * FROM st_dates d WHERE cancelled = 0 AND reminded IS NULL AND date BETWEEN CURDATE() AND CURDATE() + INTERVAL ? DAY
        AND NOT EXISTS (SELECT 1 FROM st_hosts h WHERE h.date_id = d.id) ORDER BY date, time');
    $q->execute([$s['st_days']]);
    $open = $q->fetchAll();
    if (!$open) return 0;
    $q = $db->prepare('SELECT email FROM users WHERE role_id IN (' . implode(',', array_fill(0, count($s['st_roles']), '?')) . ')');
    $q->execute($s['st_roles']);
    $to = $q->fetchAll(PDO::FETCH_COLUMN);
    $lines = array_map(fn($d) => '- ' . st_label($d) . ($d['place'] !== '' ? ", {$d['place']}" : ''), $open);
    $link = st_url('index.php?gruppe=offen');
    if (!$to || !send_mail($to, count($open) === 1 ? 'FIREWARE Stammtisch: Wirt fehlt' : 'FIREWARE Stammtisch: ' . count($open) . ' Termine ohne Wirt',
        "Für diese Stammtische hat sich noch kein Wirt eingetragen:\n\n" . implode("\n", $lines) . "\n\nEintragen: $link")) return 0;
    $u = $db->prepare('UPDATE st_dates SET reminded = CURDATE() WHERE id = ?');
    foreach ($open as $d) $u->execute([$d['id']]);
    return count($to);
}

// Absolute Adresse einer Seite der Anwendung, für Mails: SITE_URL aus logic/.env, sonst die aufgerufene Adresse bis vor /admin/
function st_url(string $page): string {
    $root = rtrim((string) ((require __DIR__ . '/config.php')['url'] ?? ''), '/');
    if ($root === '') {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $root = (($_SERVER['HTTPS'] ?? 'off') !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
            . (($p = strpos($path, '/admin/')) !== false ? substr($path, 0, $p) : '');
    }
    return "$root/admin/stammtisch/$page";
}

// Für das Kalender-Abo (pages/kalender.php): kommende und kürzlich vergangene, nicht abgesagte, als Zeilen wie tm_dates
function st_feed_dates(int $pastDays): array {
    $q = db()->prepare('SELECT * FROM st_dates WHERE cancelled = 0 AND date >= CURDATE() - INTERVAL ? DAY ORDER BY date, time');
    $q->execute([$pastDays]);
    $rows = $q->fetchAll();
    $hosts = st_hosts(array_column($rows, 'id'));
    return array_map(fn($d) => ['id' => "stammtisch-{$d['id']}", 'date' => $d['date'], 'time' => $d['time'], 'title' => 'Stammtisch', 'place' => $d['place'],
        'note' => trim((($h = implode(', ', array_column($hosts[$d['id']] ?? [], 'name'))) !== '' ? "Wirt: $h" : 'Wirt fehlt noch') . "\n" . $d['note']),
        'kind' => 'Stammtisch', 'is_public' => 0], $rows);
}

// Darf diese Rolle den Stammtisch sehen (Lesen oder Schreiben)? Für das Kalender-Abo, dort gibt es keine Sitzung.
function st_role_can(int $roleId): bool {
    if (!fw_area_on('stammtisch')) return false;
    $q = db()->prepare("SELECT FIND_IN_SET('stammtisch', permissions) OR FIND_IN_SET('stammtisch', read_permissions) FROM roles WHERE id = ?");
    $q->execute([$roleId]);
    return (bool) $q->fetchColumn();
}
