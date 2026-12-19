<?php
// Gemeinsame Logik der Anwendung Inventur (pages/admin/geraete/): Codes, Standorte, Fälligkeiten, Einstellungen, Benachrichtigungen.
// Jede Seite der App bindet nur diese Datei ein und ruft gw_page() auf.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/ils.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/bild.php';
date_default_timezone_set('Europe/Berlin');

const GW_STATUS = ['ok' => 'Einsatzbereit', 'mangel' => 'Mangel gemeldet', 'defekt' => 'Nicht einsatzbereit', 'ausgemustert' => 'Ausgemustert'];
const GW_RESULTS = ['bestanden' => 'Bestanden', 'mangel' => 'Mit Mängeln bestanden', 'nicht_bestanden' => 'Nicht bestanden'];
const GW_STEPS = ['entwurf' => 'In Arbeit', 'geprueft' => 'Wartet auf Freigabe', 'freigegeben' => 'Fertig'];
const GW_CODE_CHARS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'; // ohne 0/O, 1/I/L: lesbar, wenn man den Code abtippen muss

// Für jede Seite der App: Anmeldung und Berechtigung prüfen; 'maengel' dürfen alle Kameraden, 'geraete' nur Gerätewart & Co.
function gw_page(string $permission = 'maengel'): array {
    $user = auth_require(gw_root_rel() . 'login.php', $permission);
    // Zu große Uploads: PHP verwirft dann das ganze Formular samt Token
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        exit('Die Dateien sind zusammen zu groß (höchstens ' . ini_get('post_max_size') . ' je Speichern). Bitte zurückgehen und einzeln hochladen.');
    }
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
        $path = preg_replace('~index\.php$~', '', (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)); // …/index.php wie …/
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
    db()->prepare('INSERT INTO gw_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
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

// Ein Code, wie FIREWARE ihn druckt: ein noch unbekannter davon lässt sich beim Anlegen übernehmen
function gw_code_valid(string $code): bool { return (bool) preg_match('~^[' . GW_CODE_CHARS . ']{8}$~', $code); }

// Gibt einem Gerät oder Standort seinen Code: einen freien (oder noch unbekannten) Vorrats-Code, wenn angegeben, sonst einen neuen
function gw_assign_code(string $target, int $id, ?string $code = null): string {
    $db = db();
    if ($code !== null && gw_code_valid($code)) {
        $db->prepare('INSERT IGNORE INTO gw_codes (code) VALUES (?)')->execute([$code]);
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
// ---------- Etiketten: lesbar (i.O.) oder abgenutzt (n.i.O., muss getauscht werden) ----------
// Getauscht wird mit demselben Code: neues Etikett drucken, aufkleben, wieder auf i.O. setzen.

// Alle n.i.O.-Etiketten: Code => gemeldet am
function gw_labels_bad(bool $fresh = false): array {
    static $bad = null;
    if ($bad === null || $fresh) $bad = db()->query('SELECT code, reported_at FROM gw_label_issues')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $bad;
}

function gw_label_set(string $code, bool $ok): void {
    if ($ok) db()->prepare('DELETE FROM gw_label_issues WHERE code = ?')->execute([$code]);
    else db()->prepare('INSERT IGNORE INTO gw_label_issues (code, reported_by) VALUES (?, ?)')->execute([$code, auth_user()['id'] ?? null]);
    gw_labels_bad(true);
}

// Zu tauschende Etiketten mit Gerät bzw. Standort (ausgemusterte Geräte zählen nicht mehr)
function gw_labels_to_replace(): array {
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
function gw_location_options(int|array|null $selected, ?int $parent = null, int $depth = 0, ?int $skip = null): string {
    $out = '';
    foreach (gw_children($parent) as $l) {
        if ($l['id'] === $skip) continue;
        $out .= '<option value="' . $l['id'] . '"' . ((is_array($selected) ? in_array($l['id'], $selected, true) : $l['id'] === $selected) ? ' selected' : '') . '>' . str_repeat('  ', $depth) . ($depth ? '└ ' : '')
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

// ---------- Prüfvorlagen: „Gilt für“ ----------
// Wofür eine Vorlage gilt, steht in gw_template_targets: Gerätetypen (Kategorien), einzelne Geräte und Standorte (samt Beladung),
// beliebig gemischt. Die Fälligkeiten je Gerät bzw. Standort (gw_item_templates, gw_location_templates) gleichen gw_sync_template
// und gw_sync_item daraus ab: Neues kommt dazu (noch nie geprüft), was nicht mehr gilt, fällt weg; vorhandene Fälligkeiten bleiben.
const GW_TARGET_COLS = ['category' => 'category_id', 'item' => 'item_id', 'location' => 'location_id'];

function gw_sync_template(int $tpl): void {
    $db = db();
    $applies = "(i.category_id IN (SELECT category_id FROM gw_template_targets WHERE template_id = ? AND category_id IS NOT NULL)
        OR i.id IN (SELECT item_id FROM gw_template_targets WHERE template_id = ? AND item_id IS NOT NULL))";
    $db->prepare("INSERT IGNORE INTO gw_item_templates (item_id, template_id) SELECT i.id, ? FROM gw_items i WHERE i.status <> 'ausgemustert' AND $applies")->execute([$tpl, $tpl, $tpl]);
    $db->prepare("DELETE FROM gw_item_templates WHERE template_id = ? AND item_id NOT IN (SELECT i.id FROM gw_items i WHERE $applies)")->execute([$tpl, $tpl, $tpl]);
    $db->prepare('INSERT IGNORE INTO gw_location_templates (location_id, template_id) SELECT location_id, template_id FROM gw_template_targets WHERE template_id = ? AND location_id IS NOT NULL')->execute([$tpl]);
    $db->prepare('DELETE FROM gw_location_templates WHERE template_id = ? AND location_id NOT IN (SELECT location_id FROM gw_template_targets WHERE template_id = ? AND location_id IS NOT NULL)')->execute([$tpl, $tpl]);
}

// Ein Gerät neu angelegt, Gerätetyp geändert oder ersetzt: seine Prüfungen abgleichen
function gw_sync_item(int $item): void {
    $db = db();
    $applies = 'SELECT t.template_id FROM gw_template_targets t JOIN gw_items i ON i.id = ? WHERE t.category_id = i.category_id OR t.item_id = i.id';
    $db->prepare("INSERT IGNORE INTO gw_item_templates (item_id, template_id) SELECT ?, template_id FROM ($applies) x")->execute([$item, $item]);
    $db->prepare("DELETE FROM gw_item_templates WHERE item_id = ? AND template_id NOT IN ($applies)")->execute([$item, $item]);
}

// Einen Eintrag zu „Gilt für“ hinzufügen ($kind: category, item, location) und abgleichen
function gw_target_add(int $tpl, string $kind, int $id): void {
    $col = GW_TARGET_COLS[$kind];
    db()->prepare("INSERT IGNORE INTO gw_template_targets (template_id, $col) VALUES (?, ?)")->execute([$tpl, $id]);
    gw_sync_template($tpl);
}

// „Gilt für“ aller (oder einer) Vorlage: [template_id => ['category' => [id => Name], 'item' => [id => Name], 'location' => [id => Weg]]]
function gw_targets(?int $tpl = null): array {
    $q = db()->prepare('SELECT t.template_id, t.category_id, t.item_id, t.location_id, c.name AS category, i.name AS item FROM gw_template_targets t
        LEFT JOIN gw_categories c ON c.id = t.category_id LEFT JOIN gw_items i ON i.id = t.item_id' . ($tpl ? ' WHERE t.template_id = ?' : '') . ' ORDER BY c.name, i.name, t.id');
    $q->execute($tpl ? [$tpl] : []);
    $out = [];
    foreach ($q->fetchAll() as $r) {
        $out[$r['template_id']] ??= ['category' => [], 'item' => [], 'location' => []];
        if ($r['category_id']) $out[$r['template_id']]['category'][(int) $r['category_id']] = $r['category'];
        if ($r['item_id']) $out[$r['template_id']]['item'][(int) $r['item_id']] = $r['item'];
        if ($r['location_id']) $out[$r['template_id']]['location'][(int) $r['location_id']] = gw_location_path((int) $r['location_id']);
    }
    return $tpl ? ($out[$tpl] ?? ['category' => [], 'item' => [], 'location' => []]) : $out;
}

// „Gilt für“ als kurzer Text, z. B. „Druckschlauch, Saugschlauch · 2 einzelne Geräte · TSF-W“
function gw_targets_label(array $t): string {
    return implode(' · ', array_filter([implode(', ', $t['category']), count($t['item']) === 1 ? reset($t['item']) : (count($t['item']) ? count($t['item']) . ' einzelne Geräte' : ''),
        implode(', ', array_map(fn($p) => preg_replace('/^.* › /', '', $p), $t['location']))])) ?: 'gilt noch für nichts';
}

// Alle anstehenden Prüfungen aktiver Geräte und der Standorte; $within: nur fällig bis heute + so viele Tage (null = alle).
// Je Zeile entweder item_id (Gerät; location_id = sein Standort) oder place_id (Standortprüfung; location_id = der Standort selbst).
// 'item' ist der Name des Geräts bzw. Standorts.
function gw_due(?int $within = null, ?int $item = null, ?int $place = null): array {
    $cols = 't.name AS template, t.is_external, t.external_body, t.interval_months';
    $parts = $args = [];
    if ($place === null) {
        $sql = "SELECT it.item_id, NULL AS place_id, it.template_id, it.next_due, it.reminded, i.name AS item, i.location_id, i.status, $cols
            FROM gw_item_templates it JOIN gw_items i ON i.id = it.item_id JOIN gw_templates t ON t.id = it.template_id WHERE i.status <> 'ausgemustert'";
        if ($within !== null) { $sql .= ' AND (it.next_due IS NULL OR it.next_due <= CURDATE() + INTERVAL ? DAY)'; $args[] = $within; }
        if ($item !== null) { $sql .= ' AND it.item_id = ?'; $args[] = $item; }
        $parts[] = $sql;
    }
    if ($item === null) {
        $sql = "SELECT NULL AS item_id, lt.location_id AS place_id, lt.template_id, lt.next_due, lt.reminded, l.name AS item, l.id AS location_id, 'ok' AS status, $cols
            FROM gw_location_templates lt JOIN gw_locations l ON l.id = lt.location_id JOIN gw_templates t ON t.id = lt.template_id WHERE 1";
        if ($within !== null) { $sql .= ' AND (lt.next_due IS NULL OR lt.next_due <= CURDATE() + INTERVAL ? DAY)'; $args[] = $within; }
        if ($place !== null) { $sql .= ' AND lt.location_id = ?'; $args[] = $place; }
        $parts[] = $sql;
    }
    $q = db()->prepare('SELECT * FROM (' . implode(' UNION ALL ', $parts) . ') d ORDER BY next_due IS NOT NULL, next_due, item');
    $q->execute($args);
    return array_map(fn($d) => $d['place_id'] === null ? $d : ['item' => gw_location_path($d['place_id'])] + $d, $q->fetchAll());
}

// Nach einer bestätigten Prüfung: Vorlage dem Gerät bzw. Standort zuordnen (falls noch nicht) und die nächste Fälligkeit setzen
function gw_set_due(string $target, int $id, int $template, string $next, bool $assign = true): void {
    $table = $target === 'location' ? 'gw_location_templates' : 'gw_item_templates';
    $col = $target === 'location' ? 'location_id' : 'item_id';
    if ($assign) db()->prepare("INSERT INTO $table ($col, template_id, next_due) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE next_due = VALUES(next_due), reminded = NULL")
        ->execute([$id, $template, $next]);
    else db()->prepare("UPDATE $table SET next_due = ?, reminded = NULL WHERE $col = ? AND template_id = ?")->execute([$next, $id, $template]);
}

// Prüfpunkte einer Vorlage aus Markdown, eine Zeile je Punkt: „## Bereifung“ (beliebig viele #) ist eine Zwischenüberschrift, jede andere
// Zeile ein Punkt, mit oder ohne Listenzeichen („- “, „* “, „1. “, „- [ ] “), damit sich auch Zeilen aus Excel einfügen lassen.
// *Kursives* oder _Kursives_ am Zeilenende ist ein Hinweis (z. B. Sollwert); „Text | Hinweis“ gilt weiter (frühere Schreibweise).
// Ergebnis: [['text' => …, 'hint' => …?], ['text' => …, 'head' => 1], …]
function gw_points(string $text): array {
    $out = [];
    foreach (preg_split('/\R/', $text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (preg_match('/^#+\s+(.+)$/u', $line, $m)) { $out[] = ['text' => trim(str_replace('**', '', $m[1])), 'head' => 1]; continue; }
        if (preg_match('/^(?:[-*+]|\d+[.)])(?:\s*\[[ xX]\])?$/u', $line)) continue; // nur ein Listenzeichen
        $line = preg_replace('/^(?:[-*+]|\d+[.)])\s+(?:\[[ xX]\]\s+)?/u', '', $line);
        $hint = '';
        if (preg_match('/^(.*?\S)\s*(?:\*([^*]+)\*|_([^_]+)_)$/u', $line, $m)) [$line, $hint] = [$m[1], ($m[2] ?? '') !== '' ? $m[2] : $m[3]];
        elseif (str_contains($line, '|')) {
            // Spalten wie aus einem Papierprotokoll: „Reifenalter | 26/2023 | i.O.“ – die Spalte „i.O.“ / „n.i.O.“ ist das Abhaken selbst
            $cells = array_map('trim', explode('|', $line));
            $line = array_shift($cells);
            $hint = implode(' · ', array_filter($cells, fn($c) => $c !== '' && !preg_match('/^(?:n\.?\s*)?i\.?\s*o\.?(?:\s*\/\s*(?:n\.?\s*)?i\.?\s*o\.?)?$/iu', $c)));
        }
        $line = trim(str_replace('**', '', $line));
        if ($line !== '') $out[] = ['text' => $line] + (trim($hint) !== '' ? ['hint' => trim($hint)] : []);
    }
    return $out;
}

// Eine Zeile eines Berichts für ein Gerät: Name, dazu Geräte-ID (QR-Code), Seriennummer und ($place) Standort als Hinweis
function gw_item_row(array $i, bool $place = true): array {
    static $codes = null;
    $codes ??= db()->query("SELECT target_id, code FROM gw_codes WHERE target = 'item'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $hint = implode(' · ', array_filter([isset($codes[$i['id']]) ? 'ID ' . $codes[$i['id']] : '', $i['serial'] !== '' ? 'Seriennr. ' . $i['serial'] : '',
        $place ? gw_location_path($i['location_id']) : '']));
    return ['text' => $i['name'], 'item_id' => (int) $i['id']] + ($hint !== '' ? ['hint' => $hint] : []);
}

// Beladung eines Standorts als Prüfpunkte: Überschrift „Beladung“, dann je Fach (Weg ab dem Standort, z. B. „Links › G1“) die
// Geräte darin einzeln mit Geräte-ID und Seriennummer. Leer, wenn dort keine Geräte liegen.
function gw_load_points(int $place): array {
    $q = db()->prepare("SELECT id, name, serial FROM gw_items WHERE location_id = ? AND status <> 'ausgemustert' ORDER BY name, id");
    $out = [];
    $walk = function (int $id, ?string $path) use (&$walk, &$out, $q, $place) {
        $q->execute([$id]);
        if ($items = $q->fetchAll()) {
            $out[] = ['text' => $path ?? gw_locations()[$place]['name'], 'head' => 2];
            foreach ($items as $i) $out[] = gw_item_row($i, false);
        }
        foreach (gw_children($id) as $c) $walk($c['id'], $path === null ? $c['name'] : "$path › {$c['name']}");
    };
    $walk($place, null);
    return $out ? [['text' => 'Beladung', 'head' => 1], ...$out] : [];
}

// Geräte eines Berichts (Zeilen aus gw_items) nach Fach geordnet: je Standort eine Überschrift mit vollem Weg (z. B. „TSF-W › Links › G1“),
// in der Reihenfolge des Standortbaums wie bei der Beladung, darin nach Name; Geräte ohne Standort zuletzt
function gw_group_items(array $items): array {
    $rank = [];
    $walk = function (?int $id) use (&$walk, &$rank) { foreach (gw_children($id) as $c) { $rank[$c['id']] = count($rank); $walk($c['id']); } };
    $walk(null);
    usort($items, fn($a, $b) => [$rank[$a['location_id']] ?? PHP_INT_MAX, $a['name'], $a['id']] <=> [$rank[$b['location_id']] ?? PHP_INT_MAX, $b['name'], $b['id']]);
    $out = [];
    $last = false;
    foreach ($items as $i) {
        if ($i['location_id'] !== $last) $out[] = ['text' => $i['location_id'] !== null ? gw_location_path($i['location_id']) : 'Ohne Standort', 'head' => 2];
        $last = $i['location_id'];
        $out[] = gw_item_row($i, false);
    }
    return $out;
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
    $q = db()->prepare('SELECT u.id, u.name, u.email, u.role_id FROM users u JOIN roles r ON r.id = u.role_id WHERE ' . fw_right_sql($permission) . ' ORDER BY u.name, u.email');
    $q->execute();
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
    $qi = db()->prepare('UPDATE gw_item_templates SET reminded = ? WHERE item_id = ? AND template_id = ?');
    $ql = db()->prepare('UPDATE gw_location_templates SET reminded = ? WHERE location_id = ? AND template_id = ?');
    foreach ($due as $d) ($d['item_id'] !== null ? $qi : $ql)->execute([$d['next_due'], $d['item_id'] ?? $d['place_id'], $d['template_id']]);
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
    $img = fw_image_read($file['tmp_name']);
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

// Bereich eines Standorts auf dem Foto des übergeordneten: Ecken [[x, y], …] in Prozent des Fotos; eine einzige Ecke ist ein Punkt.
// Nimmt auch vier Zahlen [x, y, Breite, Höhe] als Rechteck an (Import). Ungültig oder leer = null.
function gw_area(mixed $v): ?array {
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v)) return null;
    $v = array_values($v);
    if (count($v) === 4 && !array_filter($v, 'is_array')) {
        if (array_filter($v, fn($n) => !is_numeric($n))) return null;
        [$x, $y, $w, $h] = array_map('floatval', $v);
        $v = [[$x, $y], [$x + $w, $y], [$x + $w, $y + $h], [$x, $y + $h]];
    }
    if (count($v) === 2 || !$v || count($v) > 200) return null;
    $out = [];
    foreach ($v as $p) {
        $p = is_array($p) ? array_values($p) : [];
        if (count($p) !== 2 || !is_numeric($p[0]) || !is_numeric($p[1])) return null;
        $out[] = array_map(fn($n) => round(max(0, min(100, (float) $n)), 2), $p);
    }
    return $out;
}

// Schwerpunkt eines Bereichs (dort steht die Beschriftung); bei Fläche 0 der Mittelwert der Ecken
function gw_area_center(array $pts): array {
    $a = $cx = $cy = 0;
    foreach ($pts as $i => [$x0, $y0]) {
        [$x1, $y1] = $pts[($i + 1) % count($pts)];
        $f = $x0 * $y1 - $x1 * $y0;
        $a += $f; $cx += ($x0 + $x1) * $f; $cy += ($y0 + $y1) * $f;
    }
    if (abs($a) < 1e-6) return [array_sum(array_column($pts, 0)) / count($pts), array_sum(array_column($pts, 1)) / count($pts)];
    return [$cx / (3 * $a), $cy / (3 * $a)];
}

// ---------- 3D-Modelle (hochgeladen) ----------
// Ein Standort kann neben dem Foto ein 3D-Modell haben (.glb, glTF 2.0 binär), abgelegt in logic/data/modelle/ und über
// pages/admin/geraete/modell-datei.php ausgeliefert. Die Standorte darunter tragen eine Markierung (marker, [x, y, z]) in
// diesem Modell, und zwar alle bis zum nächsten Standort mit eigenem Modell (siehe gw_marker_places).
const GW_GLB_MAX = 12 * 1024 * 1024;

// Speichert eine hochgeladene oder erzeugte .glb-Datei; prüft Kopf und Länge. Fehlertext oder null.
function gw_save_glb(array $file, string $name): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK || filesize($file['tmp_name']) > GW_GLB_MAX) return 'Das 3D-Modell ist zu groß (höchstens 12 MB) oder kam nicht vollständig an.';
    $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 12);
    $h = strlen($head) === 12 ? unpack('a4magic/Vversion/Vlength', $head) : null;
    if (!$h || $h['magic'] !== 'glTF' || $h['version'] !== 2 || $h['length'] !== filesize($file['tmp_name'])) return 'Das 3D-Modell muss eine .glb-Datei sein (glTF 2.0, binär).';
    $dir = __DIR__ . '/data/modelle';
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    $to = "$dir/" . basename($name) . '.glb';
    if (!(is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $to) : rename($file['tmp_name'], $to))) return 'Das 3D-Modell ließ sich nicht speichern.';
    return null;
}

function gw_glb_path(?string $name): ?string {
    if ($name === null || $name === '') return null;
    $f = __DIR__ . '/data/modelle/' . basename($name) . '.glb';
    return is_file($f) ? $f : null;
}

// Markierung im Modell: [x, y, z] oder null
function gw_marker(mixed $v): ?array {
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v) || count($v) !== 3) return null;
    $v = array_values($v);
    foreach ($v as $n) if (!is_numeric($n) || !is_finite((float) $n) || abs((float) $n) > 1e6) return null;
    return array_map(fn($n) => round((float) $n, 4), $v);
}

// Der nächste Standort mit hochgeladenem Modell: $id selbst oder darüber; null = keiner
function gw_model_home(?int $id, bool $self = true): ?int {
    $locs = gw_locations();
    for ($p = $self ? $id : ($locs[$id]['parent_id'] ?? null), $n = 0; $p !== null && isset($locs[$p]) && $n < 30; $p = $locs[$p]['parent_id'], $n++) {
        if (gw_glb_path($locs[$p]['model'])) return $p;
    }
    return null;
}

// Die Standorte, die im Modell von $home markiert werden: alles darunter, bis zu (einschließlich) Standorten mit eigenem Modell.
// [id => Weg ab $home, z. B. „Links › G1“], in Baumreihenfolge
function gw_marker_places(int $home): array {
    $out = [];
    $walk = function (int $id, string $prefix) use (&$walk, &$out) {
        foreach (gw_children($id) as $c) {
            $out[$c['id']] = $prefix . $c['name'];
            if (!gw_glb_path($c['model'])) $walk($c['id'], $prefix . $c['name'] . ' › ');
        }
    };
    $walk($home, '');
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
