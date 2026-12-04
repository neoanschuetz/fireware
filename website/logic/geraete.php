<?php
// Gemeinsame Logik der Anwendung Inventur (pages/admin/geraete/): Codes, Standorte, Fälligkeiten, Einstellungen, Benachrichtigungen.
// Jede Seite der App bindet nur diese Datei ein und ruft gw_page() auf.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/ils.php';
require_once __DIR__ . '/mail.php';
date_default_timezone_set('Europe/Berlin');

const GW_STATUS = ['ok' => 'Einsatzbereit', 'mangel' => 'Mangel gemeldet', 'defekt' => 'Nicht einsatzbereit', 'ausgemustert' => 'Ausgemustert'];
const GW_RESULTS = ['bestanden' => 'Bestanden', 'mangel' => 'Mit Mängeln bestanden', 'nicht_bestanden' => 'Nicht bestanden'];
const GW_STEPS = ['entwurf' => 'Entwurf', 'geprueft' => 'Vom Prüfer bestätigt', 'freigegeben' => 'Freigegeben'];
const GW_CODE_CHARS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'; // ohne 0/O, 1/I/L: lesbar, wenn man den Code abtippen muss

// Für jede Seite der App: Anmeldung und Berechtigung prüfen; 'maengel' dürfen alle Kameraden, 'geraete' nur Gerätewart & Co.
function gw_page(string $permission = 'maengel'): array {
    $user = auth_require(gw_root_rel() . 'login.php', $permission);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) {
        http_response_code(400);
        exit('Die Seite war zu lange offen. Bitte zurückgehen, neu laden und noch einmal versuchen.');
    }
    return $user;
}

// Volle Inventur: ansehen mit Lesen, ändern nur mit Schreiben (gw_full(true))
function gw_full(bool $write = false): bool { return $write ? auth_can_write('geraete') : auth_can('geraete'); }

// Formular-/Fensterseiten zum Ändern: wer nur lesen darf, bekommt sie gar nicht erst (auch nicht per GET)
function gw_need_write(string|array $permission = 'geraete'): void {
    if (!auth_can_write($permission)) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
}

// Relativer Weg von der aufgerufenen Seite zum Stamm der Website, z. B. "../../"
function gw_root_rel(): string {
    $rel = ltrim(str_replace('\\', '/', substr(realpath($_SERVER['SCRIPT_FILENAME']), strlen(realpath(__DIR__ . '/pages')))), '/');
    return str_repeat('../', substr_count($rel, '/'));
}

// Absolute Adresse einer Seite der App, für QR-Codes und E-Mails. SITE_URL aus logic/.env gilt vor der aufgerufenen Adresse.
function gw_url(string $page): string {
    $root = rtrim((string) (gw_config()['url'] ?? ''), '/');
    if ($root === '') {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $rel = ltrim(str_replace('\\', '/', substr(realpath($_SERVER['SCRIPT_FILENAME']), strlen(realpath(__DIR__ . '/pages')))), '/');
        $dir = substr($path, 0, strlen($path) - strlen(preg_replace('~index\.php$~', '', $rel)));
        $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off';
        $root = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim($dir, '/');
    }
    return "$root/admin/geraete/$page";
}

function gw_config(): array {
    static $c;
    return $c ??= is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
}

function gw_flash(?string $set = null): ?string {
    if ($set !== null) { $_SESSION['flash'] = $set; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function gw_redirect(string $to, ?string $flash = null): never {
    if ($flash !== null) gw_flash($flash);
    header('Location: ' . $to, true, 303);
    exit;
}

// ---------- Einstellungen ----------

function gw_settings(): array {
    static $s;
    if ($s) return $s;
    $s = [
        'soon_days' => 30,           // so viele Tage vorher gilt eine Prüfung als bald fällig
        'remind_days' => 14,         // so viele Tage vorher geht die Erinnerung raus
        'remind_roles' => [8],       // an diese Funktionen (Rollen), nicht an Personen
        'defect_roles' => [8],       // Mängelmeldungen gehen an diese Funktionen
        'approver_roles' => [2, 3],  // diese Funktionen schlägt die App als Freigeber vor
        'last_reminder_run' => '',
        'cron_key' => '',            // Schlüssel für den Aufruf von außen (pages/cron.php), leer = aus
        'cron_last' => '',
        'ils_roles' => [2, 3],       // Ausfälle alarmierungsrelevanter Geräte und Fahrzeuge (Abmelden bei der ILS) gehen an diese Funktionen
        'ils_portal' => 'https://eus-ils.de',  // EUS-Portal der ILS Passau, Rubrik „Fahrzeuge/Geräte“
        'ils_phone' => '0851 98850-114',       // Einsatzzentrale, für Fahrzeuge länger als 24 Stunden außer Dienst
    ];
    foreach (db()->query('SELECT name, value FROM gw_settings')->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        if (array_key_exists($k, $s)) $s[$k] = is_array($s[$k]) ? array_map('intval', array_filter(explode(',', $v), 'strlen')) : (is_int($s[$k]) ? (int) $v : $v);
    }
    return $s;
}

function gw_setting_save(string $name, int|string|array $value): void {
    db()->prepare('INSERT INTO gw_settings (name, value) VALUES (?, ?) AS n ON DUPLICATE KEY UPDATE value = n.value')
        ->execute([$name, is_array($value) ? implode(',', $value) : (string) $value]);
}

// ---------- QR-Codes ----------

function gw_new_code(): string {
    $q = db()->prepare('INSERT IGNORE INTO gw_codes (code) VALUES (?)');
    do {
        $code = '';
        for ($i = 0; $i < 8; $i++) $code .= GW_CODE_CHARS[random_int(0, strlen(GW_CODE_CHARS) - 1)];
        $q->execute([$code]);
    } while ($q->rowCount() === 0);
    return $code;
}

// Gibt einem Gerät oder Standort seinen Code: einen freien Vorrats-Code, wenn angegeben, sonst einen neuen
function gw_assign_code(string $target, int $id, ?string $code = null): string {
    $db = db();
    if ($code !== null) {
        $q = $db->prepare('UPDATE gw_codes SET target = ?, target_id = ? WHERE code = ? AND target IS NULL');
        $q->execute([$target, $id, $code]);
        if ($q->rowCount() === 1) return $code;
    }
    $code = gw_new_code();
    $db->prepare('UPDATE gw_codes SET target = ?, target_id = ? WHERE code = ?')->execute([$target, $id, $code]);
    return $code;
}

function gw_code(string $target, int $id): ?string {
    $q = db()->prepare('SELECT code FROM gw_codes WHERE target = ? AND target_id = ?');
    $q->execute([$target, $id]);
    return $q->fetchColumn() ?: null;
}

function gw_code_url(string $code): string { return gw_url('c.php?c=' . $code); }
// Mängel ohne Gerät (allgemein, optional mit Ort/Fahrzeug): item_id darf leer sein, location_id sagt wo.
// Ältere Datenbanken stellt die App beim ersten Gebrauch selbst um.
function gw_defects_general(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    if (!db()->query("SHOW COLUMNS FROM gw_defects LIKE 'location_id'")->fetch())
        db()->exec('ALTER TABLE gw_defects MODIFY item_id INT UNSIGNED NULL, ADD COLUMN location_id INT UNSIGNED NULL AFTER item_id');
}
// ---------- Etiketten: lesbar (i.O.) oder abgenutzt (n.i.O., muss getauscht werden) ----------
// Getauscht wird mit demselben Code: neues Etikett drucken, aufkleben, wieder auf i.O. setzen. Die Tabelle legt die App selbst an.

function gw_label_table(): void {
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS gw_label_issues (code CHAR(8) PRIMARY KEY, reported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        reported_by INT UNSIGNED NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $done = true;
}

// Alle n.i.O.-Etiketten: Code => gemeldet am
function gw_labels_bad(bool $fresh = false): array {
    static $bad = null;
    if ($bad === null || $fresh) { gw_label_table(); $bad = db()->query('SELECT code, reported_at FROM gw_label_issues')->fetchAll(PDO::FETCH_KEY_PAIR); }
    return $bad;
}

function gw_label_set(string $code, bool $ok): void {
    gw_label_table();
    if ($ok) db()->prepare('DELETE FROM gw_label_issues WHERE code = ?')->execute([$code]);
    else db()->prepare('INSERT IGNORE INTO gw_label_issues (code, reported_by) VALUES (?, ?)')->execute([$code, auth_user()['id'] ?? null]);
    gw_labels_bad(true);
}

// Zu tauschende Etiketten mit Gerät bzw. Standort (ausgemusterte Geräte zählen nicht mehr)
function gw_labels_to_replace(): array {
    gw_label_table();
    return db()->query("SELECT l.code, l.reported_at, c.target, c.target_id, COALESCE(i.name, o.name) AS name, COALESCE(i.location_id, o.parent_id) AS place
        FROM gw_label_issues l JOIN gw_codes c ON c.code = l.code
        LEFT JOIN gw_items i ON c.target = 'item' AND i.id = c.target_id LEFT JOIN gw_locations o ON c.target = 'location' AND o.id = c.target_id
        WHERE (c.target = 'item' AND i.status <> 'ausgemustert') OR (c.target = 'location' AND o.id IS NOT NULL) ORDER BY l.reported_at, l.code")->fetchAll();
}

function gw_normalize_code(string $raw): string {
    // Gescannt wird meist die ganze Adresse, abgetippt nur der Code
    if (preg_match('~[?&]c=([A-Za-z0-9]+)~', $raw, $m)) $raw = $m[1];
    return strtoupper(preg_replace('~[^A-Za-z0-9]~', '', $raw));
}

// ---------- Standorte ----------

function gw_locations(): array {
    static $all;
    return $all ??= array_column(db()->query('SELECT * FROM gw_locations ORDER BY sort, name')->fetchAll(), null, 'id');
}

function gw_location_path(?int $id, string $sep = ' › '): string {
    $all = gw_locations();
    $names = [];
    while ($id !== null && isset($all[$id])) { array_unshift($names, $all[$id]['name']); $id = $all[$id]['parent_id']; }
    return implode($sep, $names);
}

function gw_children(?int $id): array {
    return array_filter(gw_locations(), fn($l) => $l['parent_id'] === $id);
}

// Der Standort mit allen Standorten darunter; null = alle Standorte
function gw_subtree(?int $id): array {
    if ($id === null) return array_keys(gw_locations());
    $ids = [$id];
    foreach (gw_children($id) as $c) $ids = array_merge($ids, gw_subtree($c['id']));
    return $ids;
}

// Alle Standorte als eingerückte Auswahlliste
function gw_location_options(?int $selected, ?int $parent = null, int $depth = 0, ?int $skip = null): string {
    $out = '';
    foreach (gw_children($parent) as $l) {
        if ($l['id'] === $skip) continue;
        $out .= '<option value="' . $l['id'] . '"' . ($l['id'] === $selected ? ' selected' : '') . '>' . str_repeat('  ', $depth) . ($depth ? '└ ' : '')
            . htmlspecialchars($l['name'] . ($l['description'] !== '' ? " ({$l['description']})" : '')) . '</option>' . gw_location_options($selected, $l['id'], $depth + 1, $skip);
    }
    return $out;
}

// ---------- Geräte und Prüfungen ----------

function gw_item(int $id): ?array {
    $q = db()->prepare('SELECT i.*, c.name AS category FROM gw_items i LEFT JOIN gw_categories c ON c.id = i.category_id WHERE i.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function gw_categories(): array {
    return db()->query('SELECT id, name FROM gw_categories ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
}

// Vorlagen der Kategorie automatisch zuordnen (neues Gerät oder Kategorie geändert)
function gw_attach_templates(int $item): void {
    db()->prepare('INSERT IGNORE INTO gw_item_templates (item_id, template_id) SELECT i.id, t.id FROM gw_items i JOIN gw_templates t ON t.category_id = i.category_id WHERE i.id = ?')
        ->execute([$item]);
}

// Alle anstehenden Prüfungen aktiver Geräte; $within: nur fällig bis heute + so viele Tage (null = alle)
function gw_due(?int $within = null, ?int $item = null): array {
    $sql = 'SELECT it.item_id, it.template_id, it.next_due, it.reminded, i.name AS item, i.location_id, i.status, t.name AS template, t.is_external, t.external_body, t.interval_months
        FROM gw_item_templates it JOIN gw_items i ON i.id = it.item_id JOIN gw_templates t ON t.id = it.template_id
        WHERE i.status <> \'ausgemustert\'';
    $args = [];
    if ($within !== null) { $sql .= ' AND (it.next_due IS NULL OR it.next_due <= CURDATE() + INTERVAL ? DAY)'; $args[] = $within; }
    if ($item !== null) { $sql .= ' AND it.item_id = ?'; $args[] = $item; }
    $q = db()->prepare($sql . ' ORDER BY it.next_due IS NOT NULL, it.next_due, i.name');
    $q->execute($args);
    return $q->fetchAll();
}

function gw_due_state(?string $due): string {
    if ($due === null) return 'never';
    $today = date('Y-m-d');
    if ($due < $today) return 'overdue';
    return $due <= date('Y-m-d', strtotime('+' . gw_settings()['soon_days'] . ' days')) ? 'soon' : 'ok';
}

function gw_due_label(?string $due): string {
    return match (gw_due_state($due)) {
        'never' => 'noch nie geprüft',
        'overdue' => 'überfällig seit ' . gw_date($due),
        'soon' => 'fällig am ' . gw_date($due),
        default => 'nächste am ' . gw_date($due),
    };
}

function gw_date(?string $d, bool $time = false): string {
    return $d ? date($time ? 'd.m.Y, H:i' : 'd.m.Y', strtotime($d)) : '–';
}

// Status eines Geräts aus seinen offenen Mängeln neu bestimmen (ausgemustert bleibt ausgemustert)
function gw_refresh_status(int $item): void {
    $q = db()->prepare('SELECT MAX(unready) AS unready, COUNT(*) AS n FROM gw_defects WHERE item_id = ? AND resolved_at IS NULL');
    $q->execute([$item]);
    $d = $q->fetch();
    $status = !$d['n'] ? 'ok' : ($d['unready'] ? 'defekt' : 'mangel');
    db()->prepare('UPDATE gw_items SET status = ? WHERE id = ? AND status <> \'ausgemustert\'')->execute([$status, $item]);
    ils_sync_item($item);
}

function gw_users_with(string $permission): array {
    $q = db()->prepare('SELECT u.id, u.name, u.email, u.role_id FROM users u JOIN roles r ON r.id = u.role_id WHERE FIND_IN_SET(?, r.permissions) ORDER BY u.name, u.email');
    $q->execute([$permission]);
    return array_column($q->fetchAll(), null, 'id');
}

function gw_user_name(?array $u): string {
    return $u ? ($u['name'] !== '' ? $u['name'] : $u['email']) : '–';
}

// ---------- Benachrichtigungen ----------

// E-Mail an alle Benutzer der angegebenen Rollen (Funktionen); gibt die Zahl der Empfänger zurück
function gw_mail(array $roles, string $subject, string $body): int {
    if (!$roles) return 0;
    $q = db()->prepare('SELECT email FROM users WHERE role_id IN (' . implode(',', array_fill(0, count($roles), '?')) . ')');
    $q->execute(array_values($roles));
    $to = $q->fetchAll(PDO::FETCH_COLUMN);
    return $to && send_mail($to, 'FIREWARE Inventur: ' . $subject, $body) ? count($to) : 0;
}

// Erinnerungen an bald fällige Prüfungen, höchstens einmal am Tag. Läuft per Cron (logic/tools/erinnerungen.php)
// und zur Sicherheit auch beim Öffnen der Übersicht. Jede Fälligkeit wird nur einmal gemeldet.
function gw_reminders(bool $force = false): int {
    if (!fw_area_on('inventur')) return 0; // Bereich abgeschaltet (Admin › Bereiche)
    $s = gw_settings();
    if (!$force && $s['last_reminder_run'] === date('Y-m-d')) return 0;
    gw_setting_save('last_reminder_run', date('Y-m-d'));
    $due = array_filter(gw_due($s['remind_days']), fn($d) => $d['next_due'] !== null && $d['reminded'] !== $d['next_due']);
    if (!$due) return 0;
    $lines = [];
    foreach ($due as $d) {
        $lines[] = '- ' . $d['item'] . ': ' . $d['template'] . ', ' . gw_due_label($d['next_due'])
            . ($d['is_external'] ? ' (nicht selbst prüfen: an ' . ($d['external_body'] ?: 'eine geeignete Stelle') . ' geben)' : '');
    }
    $sent = gw_mail($s['remind_roles'], count($due) === 1 ? 'eine Prüfung steht an' : count($due) . ' Prüfungen stehen an',
        "Diese Prüfungen sind bald oder schon fällig:\n\n" . implode("\n", $lines) . "\n\nÜbersicht: " . gw_url(''));
    $q = db()->prepare('UPDATE gw_item_templates SET reminded = ? WHERE item_id = ? AND template_id = ?');
    foreach ($due as $d) $q->execute([$d['next_due'], $d['item_id'], $d['template_id']]);
    return $sent;
}

// ---------- Darstellung ----------

function gw_status_badge(string $status): string {
    return '<span class="status ' . $status . '">' . GW_STATUS[$status] . '</span>';
}

// ---------- Fotos ----------
// Hochgeladene Fotos liegen in logic/data/fotos/ (von außen gesperrt) und werden über pages/admin/geraete/foto.php gezeigt.
// Beim Speichern auf höchstens 1600 px verkleinert und neu als JPEG geschrieben (das entfernt auch Ortsangaben aus dem Bild).
function gw_save_photo(array $file, string $name): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) return 'Das Foto ist zu groß oder kam nicht vollständig an.';
    $img = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
    if (!$img) return 'Das Foto ließ sich nicht lesen (JPEG, PNG oder WebP bitte).';
    $w = imagesx($img); $h = imagesy($img);
    $scale = min(1, 1600 / max($w, $h));
    if ($scale < 1) $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale));
    $dir = __DIR__ . '/data/fotos';
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    imagejpeg($img, "$dir/$name.jpg", 82);
    return null;
}

function gw_photo_path(string $name): ?string {
    $f = __DIR__ . '/data/fotos/' . basename($name) . '.jpg';
    return is_file($f) ? $f : null;
}

// Die Kästen der Standorte unter $parent auf dessen Foto, in Prozent [x, y, w, h]; ohne gespeicherte Lage als Raster
function gw_boxes(int $parent): array {
    $children = array_values(gw_children($parent));
    $cols = max(1, (int) ceil(sqrt(count($children))));
    $rows = max(1, (int) ceil(count($children) / $cols));
    $out = [];
    foreach ($children as $i => $c) {
        $out[$c['id']] = $c['x'] !== null ? array_map('floatval', [$c['x'], $c['y'], $c['w'], $c['h']])
            : [4 + ($i % $cols) * 92 / $cols, 4 + intdiv($i, $cols) * 92 / $rows, 92 / $cols - 3, 92 / $rows - 3];
    }
    return $out;
}

// Adresse eines Standorts oder Geräts im Explorer (liste.php)
function gw_explore(?int $place = null, ?int $item = null): string {
    return 'liste.php' . (($q = http_build_query(array_filter(['ort' => $place, 'geraet' => $item]))) ? "?$q" : '');
}

// ---------- 3D-Modell ----------
// Fahrzeuge mit interaktivem Modell (logic/modelle/<slug>.html) und den Fächern darin. Ein Standort unter dem Fahrzeug,
// der so heißt wie ein Fach (G1, U3, Mannschaftsraum …), ist dieses Fach; alles darunter liegt mit darin.
const GW_MODELS = [
    'tsf-w' => ['G1', 'G2', 'G3', 'G4', 'G5', 'U1', 'U2', 'U3', 'Fahrerraum', 'Mannschaftsraum'],
];

// Modell zum Standort: ['slug', 'root' => Fahrzeug-Standort, 'fach' => Name des Fachs oder null, 'faecher' => [Name => Standort-id]]
// oder null. Das Fahrzeug findet sich über fz_vehicles.location_id, sonst über den Namen des obersten Standorts (TSF-W …).
function gw_model(?int $place): ?array {
    $locs = gw_locations();
    $path = [];
    for ($p = $place; $p !== null && isset($locs[$p]) && count($path) < 20; $p = $locs[$p]['parent_id']) $path[] = $p;
    if (!$path) return null;
    $norm = fn(string $s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
    $slug = null;
    $root = end($path);
    $q = db()->prepare('SELECT slug FROM fz_vehicles WHERE location_id = ?');
    foreach ($path as $p) {
        $q->execute([$p]);
        if (($s = $q->fetchColumn()) !== false && isset(GW_MODELS[$s])) { $slug = $s; $root = $p; break; }
    }
    if ($slug === null) foreach (GW_MODELS as $s => $_) if (str_starts_with($norm($locs[$root]['name']), $norm($s))) $slug = $s;
    if ($slug === null || !is_file(__DIR__ . "/modelle/$slug.html")) return null;
    // Fächer: der erste Standort unter dem Fahrzeug (in jeder Tiefe), der wie ein Fach heißt
    $names = array_combine(array_map($norm, GW_MODELS[$slug]), GW_MODELS[$slug]);
    $faecher = [];
    $walk = function (int $id) use (&$walk, &$faecher, $names, $norm) {
        foreach (gw_children($id) as $c) {
            $name = $names[$norm($c['name'])] ?? null;
            if ($name !== null && !isset($faecher[$name])) $faecher[$name] = $c['id'];
            else $walk($c['id']);
        }
    };
    $walk($root);
    $fach = null;
    foreach ($path as $p) if (($n = array_search($p, $faecher, true)) !== false) $fach = $n;
    return ['slug' => $slug, 'root' => $root, 'fach' => $fach, 'faecher' => $faecher];
}

// Alle Fahrzeuge mit Modell und eingepflegten Fächern (für die Kacheln der Übersicht): [['root' => Standort-id, 'name' => …]]
function gw_model_list(): array {
    $locs = gw_locations();
    $norm = fn(string $s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
    $out = [];
    foreach (GW_MODELS as $slug => $_) {
        $q = db()->prepare('SELECT location_id FROM fz_vehicles WHERE slug = ? AND location_id IS NOT NULL');
        $q->execute([$slug]);
        $cands = $q->fetchAll(PDO::FETCH_COLUMN);
        // ohne Verknüpfung in den Fahrzeugen: oberster Standort, der wie das Fahrzeug heißt
        if (!$cands) foreach ($locs as $id => $l) if ($l['parent_id'] === null && str_starts_with($norm($l['name']), $norm($slug))) $cands[] = $id;
        foreach ($cands as $loc) {
            $m = gw_model((int) $loc);
            if ($m && $m['faecher'] && !isset($out[$m['root']])) $out[$m['root']] = ['root' => $m['root'], 'name' => $locs[$m['root']]['name']];
        }
    }
    return array_values($out);
}
