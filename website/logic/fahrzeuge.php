<?php
// Gemeinsame Logik der Anwendung Fahrzeuge (pages/admin/fahrzeuge/): Fahrzeuge, Website-Bilder, Fahrtenbuch, HU-Erinnerung.
// Das Fahrzeug ist der Mittelpunkt: die Inventur hängt über location_id daran, Einsätze über ez_incident_vehicles (logic/einsaetze.php),
// die Website, die Übungs-/Einsatzliste und die Akte lesen es über logic/vehicles.php (ohne Anmeldung, nur Datenbank).
// Rechte: 'fahrzeuge' pflegt Fahrzeuge und Bilder; Fahrten eintragen darf jeder, der Fahrzeuge sieht ('maengel' haben alle Kameraden).
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/galerie.php';
date_default_timezone_set('Europe/Berlin');

const FZ_ANY = ['fahrzeuge', 'maengel', 'einsaetze'];
const FZ_PURPOSES = ['einsatz' => 'Einsatz', 'uebung' => 'Übung', 'werkstatt' => 'Werkstatt / Prüfung', 'sonstiges' => 'Sonstiges'];

function fz_page(string $login): array {
    $user = auth_require($login);
    if (!auth_can(FZ_ANY)) auth_deny();
    auth_require_write(FZ_ANY); // Fahrten eintragen usw. nur mit Schreiben
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) {
        http_response_code(400);
        exit('Die Seite war zu lange offen. Bitte zurückgehen, neu laden und noch einmal versuchen.');
    }
    return $user;
}

// Fahrzeuge pflegen (anlegen, ändern, Bilder, fremde Fahrten) braucht Schreiben auf „Fahrzeuge“
function fz_manage(): bool { return auth_can_write('fahrzeuge'); }

// Im Dienst zuerst, dann archivierte; innerhalb nach Reihenfolge
function fz_all(): array {
    return db()->query('SELECT * FROM fz_vehicles ORDER BY archived, sort, short')->fetchAll();
}

function fz_vehicle(int $id): ?array {
    $q = db()->prepare('SELECT * FROM fz_vehicles WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function fz_date(?string $d): string {
    return $d ? date('d.m.Y', strtotime($d)) : '–';
}

// ---------- Bilder für die Website (aus der Galerie, Tabelle fz_images) ----------

function fz_images(int $vehicle): array { return gl_attached('fz_images', 'vehicle_id', $vehicle); }

// ---------- Fahrtenbuch ----------

function fz_trips(int $vehicle): array {
    $q = db()->prepare("SELECT t.*, CONCAT(p.first_name, ' ', p.last_name) AS driver, e.keyword, e.date AS incident_date
        FROM fz_trips t LEFT JOIN mb_people p ON p.id = t.driver_id LEFT JOIN ez_incidents e ON e.id = t.incident_id
        WHERE t.vehicle_id = ? ORDER BY t.date DESC, t.km_end DESC, t.id DESC");
    $q->execute([$vehicle]);
    return $q->fetchAll();
}

function fz_km(int $vehicle): ?int {
    $km = db()->query('SELECT MAX(km_end) FROM fz_trips WHERE vehicle_id = ' . $vehicle)->fetchColumn();
    return $km === null ? null : (int) $km;
}

// Wer fahren kann: aktive Kameraden, ausgeschiedene nicht
function fz_drivers(): array {
    return db()->query("SELECT id, CONCAT(last_name, ', ', first_name) FROM mb_people WHERE division = 'aktiv' AND service_until IS NULL ORDER BY last_name, first_name")->fetchAll(PDO::FETCH_KEY_PAIR);
}

// Die Person in der Kartei zum angemeldeten Konto (Vorschlag als Fahrer): die verknüpfte (Kartei › Person › FIREWARE-Konto),
// sonst die einzige aktive mit derselben E-Mail-Adresse, sonst die einzige aktive mit demselben Namen („Vorname Nachname“)
function fz_me(): ?int {
    $user = auth_user();
    if (!$user) return null;
    $db = db();
    $q = $db->prepare('SELECT id FROM mb_people WHERE user_id = ?');
    $q->execute([$user['id']]);
    if ($id = $q->fetchColumn()) return (int) $id;
    $active = "division = 'aktiv' AND service_until IS NULL AND user_id IS NULL";
    foreach (["LOWER(email) = LOWER(?)" => $user['email'], "CONCAT(first_name, ' ', last_name) = ?" => trim((string) ($user['name'] ?? ''))] as $match => $value) {
        if ($value === '') continue;
        $q = $db->prepare("SELECT id FROM mb_people WHERE $active AND $match LIMIT 2");
        $q->execute([$value]);
        $ids = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) === 1) return (int) $ids[0];
    }
    return null;
}

// ---------- HU-Erinnerung (eingestellt vom Admin unter Admin › Einstellungen) ----------

function fz_settings(): array {
    static $s;
    if ($s) return $s;
    $s = ['fz_hu_days' => 30, 'fz_hu_roles' => [8], 'fz_last_run' => ''];
    foreach (db()->query("SELECT name, value FROM gw_settings WHERE name LIKE 'fz\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        if (array_key_exists($k, $s)) $s[$k] = is_array($s[$k]) ? array_map('intval', array_filter(explode(',', $v), 'strlen')) : (is_int($s[$k]) ? (int) $v : $v);
    }
    return $s;
}

function fz_setting_save(string $name, int|string|array $value): void {
    db()->prepare('INSERT INTO gw_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
        ->execute([$name, is_array($value) ? implode(',', $value) : (string) $value]);
}

function fz_hu_state(?string $due): string {
    if (!$due) return '';
    if ($due < date('Y-m-d')) return 'overdue';
    return $due <= date('Y-m-d', strtotime('+' . fz_settings()['fz_hu_days'] . ' days')) ? 'soon' : '';
}

// Einmal am Tag: Fahrzeuge, deren HU bald fällig ist (je Fälligkeit nur einmal). Läuft per Cron und beim Öffnen der Anwendung.
function fz_reminders(bool $force = false): int {
    if (!fw_area_on('fahrzeuge')) return 0; // Bereich abgeschaltet (Admin › Bereiche)
    $s = fz_settings();
    if (!$force && $s['fz_last_run'] === date('Y-m-d')) return 0;
    fz_setting_save('fz_last_run', date('Y-m-d'));
    if (!$s['fz_hu_roles']) return 0;
    $q = db()->prepare('SELECT * FROM fz_vehicles WHERE archived = 0 AND hu_due IS NOT NULL AND hu_due <= ? AND (hu_reminded IS NULL OR hu_reminded <> hu_due)');
    $q->execute([date('Y-m-d', strtotime("+{$s['fz_hu_days']} days"))]);
    $due = $q->fetchAll();
    if (!$due) return 0;
    $q = db()->prepare('SELECT email FROM users WHERE role_id IN (' . implode(',', array_fill(0, count($s['fz_hu_roles']), '?')) . ')');
    $q->execute($s['fz_hu_roles']);
    $to = $q->fetchAll(PDO::FETCH_COLUMN);
    $lines = array_map(fn($v) => "- {$v['short']}" . ($v['plate'] !== '' ? " ({$v['plate']})" : '') . ': HU ' . ($v['hu_due'] < date('Y-m-d') ? 'überfällig seit ' : 'fällig am ') . fz_date($v['hu_due']), $due);
    if (!$to || !send_mail($to, 'FIREWARE Fahrzeuge: HU steht an', "Bei diesen Fahrzeugen steht die Hauptuntersuchung an:\n\n" . implode("\n", $lines))) return 0;
    $u = db()->prepare('UPDATE fz_vehicles SET hu_reminded = hu_due WHERE id = ?');
    foreach ($due as $v) $u->execute([$v['id']]);
    return count($to);
}
