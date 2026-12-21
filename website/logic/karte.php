<?php
// Karte (pages/admin/karte/, logic/karte.js, Tabellen siehe migrations/0017-karte.sql): interne Karte auf OpenStreetMap (Leaflet aus
// logic/vendor/leaflet/) mit selbst definierten Ebenen, Arten (mit eigenen Feldern) und Objekten (Punkt, Linie, Fläche), gespeicherten
// Filtern und der Einsatzansicht. Ebenen lassen sich an Rollen binden (role_access 'ebene'); was man nicht sehen darf, fehlt überall.
// Filterbedingungen werden hier (Liste) und in logic/karte.js (Einsatzansicht, mit Entfernung) nach denselben Regeln geprüft.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/geraete.php'; // Fotos (gw_save_photo, gw_photo_path)

const KM_GEOMS = ['point' => 'Punkt', 'line' => 'Linie', 'area' => 'Fläche'];
const KM_TYPES = ['text' => 'Text', 'zahl' => 'Zahl', 'auswahl' => 'Auswahl', 'datum' => 'Datum', 'janein' => 'Ja/Nein', 'verweis' => 'Verweis'];
const KM_COLORS = ['#c0392b' => 'Rot', '#d97b00' => 'Orange', '#c9a400' => 'Gelb', '#2e8b3e' => 'Grün', '#0e9bb5' => 'Türkis', '#1f6fd1' => 'Blau',
    '#7d4cc2' => 'Lila', '#c2408f' => 'Pink', '#8a5a2b' => 'Braun', '#5f6b7a' => 'Grau'];
// Bedingungen: Schreibweise => Vergleich (längere zuerst, damit „≥“ vor „>“ und „ist nicht leer“ vor „ist leer“ greift)
const KM_OPS = ['ist nicht leer' => 'nichtleer', 'ist leer' => 'leer', 'älter als' => 'aelter', 'jünger als' => 'juenger', 'enthält' => 'enthaelt',
    '>=' => '>=', '<=' => '<=', '!=' => '!=', '≥' => '>=', '≤' => '<=', '≠' => '!=', '>' => '>', '<' => '<', '=' => '='];
const KM_SPECIAL = ['name' => 'Name', 'art' => 'Art', 'ebene' => 'Ebene', 'hinweis' => 'Hinweis']; // in Bedingungen und Listen nutzbar wie Felder
// Startpunkt der Karte, solange keiner festgelegt ist (Admin › Einstellungen, gespeichert in gw_settings 'map_home' als „lat,lng,zoom“)
const KM_HOME = [48.5355, 12.8640];

// Startpunkt: ['lat' =>, 'lng' =>, 'zoom' =>, 'set' => festgelegt?]
function km_home(): array {
    $v = db()->query("SELECT value FROM gw_settings WHERE name = 'map_home'")->fetchColumn();
    $p = $v ? array_map('floatval', explode(',', $v)) : null;
    return $p && count($p) === 3 ? ['lat' => $p[0], 'lng' => $p[1], 'zoom' => (int) $p[2], 'set' => true] : ['lat' => KM_HOME[0], 'lng' => KM_HOME[1], 'zoom' => 15, 'set' => false];
}

// Feldname → Schlüssel: Groß-/Kleinschreibung und Leerraum egal, damit gleich benannte Felder verschiedener Arten zusammengehören
function km_key(string $name): string {
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
}

// Felder einer Art aus dem Text, je Zeile „Name: Typ …“: Text | Zahl [Einheit] | Auswahl a, b, c | Datum | Ja/Nein | Verweis Art[, Art].
// ['fields' => [[key, label, type, unit, options, ref], …], 'errors' => [Text, …]]
function km_fields(string $text): array {
    $fields = $errors = [];
    foreach (preg_split('/\r?\n/', $text) as $i => $line) {
        if (($line = trim($line)) === '') continue;
        $n = $i + 1;
        if (!str_contains($line, ':')) { $errors[] = "Zeile $n: Doppelpunkt fehlt („Name: Typ“)."; continue; }
        [$label, $rest] = array_map('trim', explode(':', $line, 2));
        if (!preg_match('~^(text|zahl|auswahl|datum|ja\s*/\s*nein|janein|verweis)\b\s*:?\s*(.*)$~iu', $rest, $m)) { $errors[] = "Zeile $n: Typ „{$rest}“ unbekannt (Text, Zahl, Auswahl, Datum, Ja/Nein, Verweis)."; continue; }
        $type = preg_replace('~[\s/]~', '', mb_strtolower($m[1]));
        $param = trim($m[2]);
        $list = array_values(array_filter(array_map('trim', explode(',', $param)), 'strlen'));
        $key = km_key($label);
        if ($label === '' || isset(KM_SPECIAL[$key])) { $errors[] = "Zeile $n: „{$label}“ geht als Feldname nicht."; continue; }
        if (isset($fields[$key])) { $errors[] = "Zeile $n: Feld „{$label}“ steht doppelt."; continue; }
        if ($type === 'auswahl' && !$list) { $errors[] = "Zeile $n: bei Auswahl die Möglichkeiten mit Komma angeben, z. B. „Zustand: Auswahl In Ordnung, Mangel“."; continue; }
        if ($type === 'verweis' && !$list) { $errors[] = "Zeile $n: bei Verweis die Art angeben, z. B. „Leitung: Verweis Wasserleitung“."; continue; }
        $fields[$key] = ['key' => $key, 'label' => mb_substr($label, 0, 40), 'type' => $type, 'unit' => $type === 'zahl' ? mb_substr($param, 0, 12) : '',
            'options' => $type === 'auswahl' ? $list : [], 'ref' => $type === 'verweis' ? $list : []];
    }
    return ['fields' => array_values($fields), 'errors' => $errors];
}

// Ebenen, die der Angemeldete sehen darf: id => [id, name, sort]
function km_layers(): array {
    static $all = null;
    return $all ??= array_column(array_values(array_filter(array_map(fn($l) => ['id' => (int) $l['id'], 'sort' => (int) $l['sort']] + $l,
        db()->query('SELECT * FROM map_layers ORDER BY sort, name')->fetchAll()), fn($l) => access_allowed('ebene', $l['id']))), null, 'id');
}

// Arten der sichtbaren Ebenen: id => [id, layer_id, name, geometry, short, color, dashed, fields (Text), def (km_fields)]
function km_kinds(): array {
    static $all = null;
    if ($all !== null) return $all;
    $layers = km_layers();
    $all = [];
    foreach (db()->query('SELECT * FROM map_kinds ORDER BY name')->fetchAll() as $k) {
        if (!isset($layers[(int) $k['layer_id']])) continue;
        $all[(int) $k['id']] = ['id' => (int) $k['id'], 'layer_id' => (int) $k['layer_id'], 'dashed' => (bool) $k['dashed'], 'def' => km_fields($k['fields'])['fields']] + $k;
    }
    return $all;
}

// Objekte der sichtbaren Arten: id => [… , geom (Array oder null), vals (Array), label]
function km_objects(): array {
    static $all = null;
    if ($all !== null) return $all;
    $kinds = km_kinds();
    $all = [];
    foreach (db()->query('SELECT * FROM map_objects ORDER BY name = \'\', name, id')->fetchAll() as $o) {
        $k = $kinds[(int) $o['kind_id']] ?? null;
        if (!$k) continue;
        $o = ['id' => (int) $o['id'], 'kind_id' => $k['id'], 'geom' => json_decode((string) $o['geom'], true) ?: null, 'vals' => json_decode((string) $o['vals'], true) ?: [],
            'lat' => $o['lat'] === null ? null : (float) $o['lat'], 'lng' => $o['lng'] === null ? null : (float) $o['lng']] + $o;
        $o['label'] = $o['name'] !== '' ? $o['name'] : $k['name'];
        $all[$o['id']] = $o;
    }
    return $all;
}

// Gespeicherte Filter: id => [… , kinds (IDs der sichtbaren Arten), cond (km_conds), fields (Schlüssel für die Liste)].
// Ein Filter, dessen Arten alle in für mich verborgenen Ebenen liegen, fehlt ganz (Name und Bedingungen verraten sonst etwas).
function km_filters(): array {
    static $all = null;
    if ($all !== null) return $all;
    $kinds = km_kinds();
    $all = [];
    foreach (db()->query('SELECT * FROM map_filters ORDER BY sort, name')->fetchAll() as $f) {
        $visible = array_values(array_filter(array_map('intval', explode(',', $f['kinds'])), fn($id) => isset($kinds[$id])));
        if (!$visible) continue;
        $all[(int) $f['id']] = ['id' => (int) $f['id'], 'kinds' => $visible,
            'cond' => km_conds($f['conds'])['conds'], 'fields' => array_values(array_filter(array_map('km_key', explode(',', $f['list_fields'])), 'strlen')),
            'radius' => $f['radius'] === null ? null : (int) $f['radius'], 'max_hits' => $f['max_hits'] === null ? null : (int) $f['max_hits'], 'auto' => (bool) $f['auto']] + $f;
    }
    return $all;
}

// Bedingungen aus dem Text, je Zeile „Feld Vergleich Wert“, z. B. „Zustand ≠ Außer Betrieb“, „Ruhedruck ≥ 3“, „Zuletzt geprüft älter als 12 Monate“,
// „Hinweis ist nicht leer“. Feld ist ein Feldname oder Name, Art, Ebene, Hinweis. ['conds' => [[field, op, value, text], …], 'errors' => […]]
function km_conds(string $text): array {
    $conds = $errors = [];
    foreach (preg_split('/\r?\n/', $text) as $i => $line) {
        if (($line = trim($line)) === '') continue;
        $hit = null;
        foreach (KM_OPS as $word => $op) {
            $pos = mb_stripos($line, $word);
            if ($pos !== false && $pos > 0 && ($hit === null || $pos < $hit[0])) $hit = [$pos, $word, $op];
        }
        if (!$hit) { $errors[] = 'Zeile ' . ($i + 1) . ': kein Vergleich gefunden (=, ≠, ≥, ≤, >, <, enthält, ist leer, ist nicht leer, älter als, jünger als).'; continue; }
        [$pos, $word, $op] = $hit;
        $field = km_key(mb_substr($line, 0, $pos));
        $value = trim(mb_substr($line, $pos + mb_strlen($word)));
        if (in_array($op, ['aelter', 'juenger'], true) && !km_age($value)) { $errors[] = 'Zeile ' . ($i + 1) . ': bei „älter als“/„jünger als“ eine Zeit angeben, z. B. „12 Monate“, „30 Tage“, „2 Jahre“.'; continue; }
        if (!in_array($op, ['leer', 'nichtleer'], true) && $value === '') { $errors[] = 'Zeile ' . ($i + 1) . ': Wert fehlt.'; continue; }
        $conds[] = ['field' => $field, 'op' => $op, 'value' => $value, 'text' => $line];
    }
    return ['conds' => $conds, 'errors' => $errors];
}

// Passt der Wert einer Bedingung zum Feldtyp? Fehlertext oder null (filter.php beim Speichern)
function km_cond_check(array $c, array $f): ?string {
    if (in_array($c['op'], ['leer', 'nichtleer', 'enthaelt'], true)) return null;
    if (in_array($c['op'], ['aelter', 'juenger'], true)) return $f['type'] === 'datum' ? null : "„{$c['text']}“: älter/jünger als geht nur bei Datum.";
    if (in_array($c['op'], ['>=', '<=', '>', '<'], true) && !in_array($f['type'], ['zahl', 'datum'], true)) return "„{$c['text']}“: ≥, ≤, >, < gehen nur bei Zahl und Datum.";
    return match ($f['type']) {
        'zahl' => km_num($c['value']) === null ? "„{$c['text']}“: bitte eine Zahl vergleichen, z. B. 3 oder 4,5." : null,
        'datum' => km_date($c['value']) === null ? "„{$c['text']}“: bitte ein Datum vergleichen, z. B. 31.12.2026." : null,
        'janein' => in_array(mb_strtolower(trim($c['value'])), ['ja', 'nein'], true) ? null : "„{$c['text']}“: bitte mit Ja oder Nein vergleichen.",
        'auswahl' => in_array(mb_strtolower(trim($c['value'])), array_map('mb_strtolower', $f['options']), true) ? null
            : "„{$c['text']}“: möglich sind " . implode(', ', $f['options']) . '.',
        default => null,
    };
}

// „12 Monate“ → Stichtag (Y-m-d) bzw. null; dieselbe Rechnung in logic/karte.js (age)
function km_age(string $v): ?string {
    if (!preg_match('/^(\d+)\s*(tag|tage|tagen|woche|wochen|monat|monate|monaten|jahr|jahre|jahren)$/iu', trim($v), $m)) return null;
    $unit = ['t' => 'days', 'w' => 'weeks', 'm' => 'months', 'j' => 'years'][mb_strtolower(mb_substr($m[2], 0, 1))];
    return date('Y-m-d', strtotime("-{$m[1]} $unit"));
}

function km_home_save(float $lat, float $lng, int $zoom): void {
    db()->prepare("INSERT INTO gw_settings (name, value) VALUES ('map_home', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([round($lat, 6) . ',' . round($lng, 6) . ',' . max(3, min(19, $zoom))]);
}

// Formularwert als Text; Listen (manipuliertes Formular, name="x[]") werden zu '' statt zu einem Fehler
function km_str(mixed $v): string {
    return is_scalar($v) ? (string) $v : '';
}

// Zahl aus Eingabe („2,5“, „-3“, „1600“) oder null; streng wie num() in logic/karte.js (kein 0x…, keine Exponenten)
function km_num(mixed $v): ?float {
    $v = str_replace(' ', '', trim((string) $v));
    return preg_match('/^-?\d+(?:[.,]\d+)?$/', $v) ? (float) str_replace(',', '.', $v) : null;
}

// Datum aus Eingabe („31.12.2026“ oder „2026-12-31“) als Y-m-d oder null
function km_date(mixed $v): ?string {
    $v = trim((string) $v);
    if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $v, $m)) $v = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    return fw_date($v);
}

// Feld eines Objekts nach Schlüssel: [Wert, Felddefinition oder null]; Name, Art, Ebene, Hinweis als Text
function km_get(array $o, string $key): array {
    $k = km_kinds()[$o['kind_id']];
    if ($key === 'name') return [$o['label'], ['type' => 'text']];
    if ($key === 'art') return [$k['name'], ['type' => 'text']];
    if ($key === 'ebene') return [km_layers()[$k['layer_id']]['name'], ['type' => 'text']];
    if ($key === 'hinweis') return [$o['note'], ['type' => 'text']];
    foreach ($k['def'] as $f) if ($f['key'] === $key) return [$o['vals'][$key] ?? null, $f];
    return [null, null];
}

// Erfüllt das Objekt alle Bedingungen? Regeln wie in logic/karte.js (matches)
function km_match(array $o, array $conds): bool {
    foreach ($conds as $c) {
        [$v, $f] = km_get($o, $c['field']);
        $empty = $v === null || $v === '';
        $type = $f['type'] ?? 'text';
        $ok = match ($c['op']) {
            'leer' => $empty,
            'nichtleer' => !$empty,
            'aelter' => $type === 'datum' && ($empty || $v < km_age($c['value'])),
            'juenger' => $type === 'datum' && !$empty && $v >= km_age($c['value']),
            'enthaelt' => !$empty && mb_stripos(km_text($f, $v), $c['value']) !== false,
            '=', '!=' => ($c['op'] === '!=') !== (!$empty && km_cmp($type, $v, $c['value']) === 0),
            default => !$empty && ($r = km_cmp($type, $v, $c['value'])) !== null
                && match ($c['op']) { '>=' => $r >= 0, '<=' => $r <= 0, '>' => $r > 0, '<' => $r < 0 },
        };
        if (!$ok) return false;
    }
    return true;
}

// Wert mit Bedingungswert vergleichen: -1/0/1, null = nicht vergleichbar (≥ usw. nur bei Zahl und Datum)
function km_cmp(string $type, mixed $v, string $want): ?int {
    if ($type === 'zahl') { $w = km_num($want); $n = is_int($v) || is_float($v) ? (float) $v : km_num($v); return $w === null || $n === null ? null : ($n <=> $w); }
    if ($type === 'datum') { $w = km_date($want); return $w === null ? null : strcmp((string) $v, $w) <=> 0; }
    if ($type === 'janein') return ($v ? 'ja' : 'nein') === mb_strtolower(trim($want)) ? 0 : null;
    if ($type === 'verweis') $v = km_objects()[(int) $v]['label'] ?? '';
    return mb_strtolower(trim((string) $v)) === mb_strtolower(trim($want)) ? 0 : null;
}

// Wert zum Anzeigen als Text (Zahl mit Einheit, Datum deutsch, Ja/Nein, Verweis = Name des Objekts)
function km_text(?array $f, mixed $v): string {
    if ($v === null || $v === '') return '';
    return match ($f['type'] ?? 'text') {
        'zahl' => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',') . ($f['unit'] !== '' ? ' ' . $f['unit'] : ''),
        'datum' => date('d.m.Y', strtotime((string) $v)),
        'janein' => $v ? 'Ja' : 'Nein',
        'verweis' => km_objects()[(int) $v]['label'] ?? '–',
        default => (string) $v,
    };
}

// Koordinaten aus dem Browser prüfen. Punkt: [lat, lng]; Linie/Fläche: Stränge/Umrisse, je mindestens 2 bzw. 3 Punkte, zusammen höchstens 3000.
// Leere Linie/Fläche = [] (noch nicht gezeichnet); ungültig = null
function km_geom(mixed $in, string $geometry): ?array {
    if (is_string($in)) $in = json_decode($in, true);
    $pt = fn($p) => is_array($p) && count($p) === 2 && is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null) && abs($p[0]) <= 90 && abs($p[1]) <= 180
        ? [round((float) $p[0], 6), round((float) $p[1], 6)] : null;
    if ($geometry === 'point') return $pt($in);
    if (!is_array($in)) return null;
    $out = [];
    $n = 0;
    foreach ($in as $seg) {
        if (!is_array($seg)) return null;
        $pts = [];
        foreach ($seg as $p) { if (!($p = $pt($p))) return null; $pts[] = $p; }
        if (count($pts) >= ($geometry === 'area' ? 3 : 2)) { $out[] = $pts; $n += count($pts); }
    }
    return $n <= 3000 ? $out : null;
}

// Bezugspunkt: der Punkt selbst bzw. der Mittelwert aller Ecken; null = noch nicht gezeichnet
function km_center(?array $geom, string $geometry): ?array {
    if (!$geom) return null;
    if ($geometry === 'point') return $geom;
    $all = array_merge(...$geom);
    return [round(array_sum(array_column($all, 0)) / count($all), 6), round(array_sum(array_column($all, 1)) / count($all), 6)];
}

// Länge von Linien (m) bzw. Umfang; Fläche von Umrissen (m², eben gerechnet, reicht für Ortsgröße)
function km_length(array $segs, bool $closed = false): float {
    $m = 0.0;
    foreach ($segs as $s) {
        if ($closed) $s[] = $s[0];
        for ($i = 1; $i < count($s); $i++) {
            [$a, $b] = [array_map('deg2rad', $s[$i - 1]), array_map('deg2rad', $s[$i])];
            $h = sin(($b[0] - $a[0]) / 2) ** 2 + cos($a[0]) * cos($b[0]) * sin(($b[1] - $a[1]) / 2) ** 2;
            $m += 2 * 6371000 * asin(min(1, sqrt($h)));
        }
    }
    return $m;
}
function km_area(array $rings): float {
    $sum = 0.0;
    foreach ($rings as $r) {
        $lat0 = deg2rad($r[0][0]);
        $xy = array_map(fn($p) => [deg2rad($p[1]) * 6371000 * cos($lat0), deg2rad($p[0]) * 6371000], $r);
        $a = 0.0;
        for ($i = 0, $n = count($xy); $i < $n; $i++) { [$x1, $y1] = $xy[$i]; [$x2, $y2] = $xy[($i + 1) % $n]; $a += $x1 * $y2 - $x2 * $y1; }
        $sum += abs($a) / 2;
    }
    return $sum;
}

// 1234 m → „1,2 km“; 87 m → „90 m“
function km_meters(float $m): string {
    return $m >= 1000 ? number_format($m / 1000, 1, ',', '') . ' km' : round($m, $m >= 100 ? -1 : 0) . ' m';
}

function km_go(string $to, ?string $flash = null): never {
    if ($flash !== null) $_SESSION['flash'] = $flash;
    header("Location: $to", true, 303);
    exit;
}

// Seiten zum Pflegen: nur mit Schreiben
function km_require_write(): void {
    if (!auth_can_write('karte')) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
}

// ---------- Dokumente an Objekten (Tabelle map_files, Migration 0019) ----------
// Nur PDF und Bilder: die öffnet der Browser selbst, auch ohne Netz aus dem Speicher des Geräts (Einsatzansicht, logic/ohnenetz.js)
const KM_FILE_TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

function km_file_dir(): string { return __DIR__ . '/data/karte'; }

// Dokumente der sichtbaren Objekte: object_id => [[id, object_id, title, file_name, size, …], …]
function km_files(): array {
    static $all = null;
    if ($all !== null) return $all;
    $objects = km_objects();
    $all = [];
    foreach (db()->query('SELECT * FROM map_files ORDER BY title, id')->fetchAll() as $f) {
        if (!isset($objects[(int) $f['object_id']])) continue;
        $all[(int) $f['object_id']][] = ['id' => (int) $f['id'], 'object_id' => (int) $f['object_id'], 'size' => (int) $f['size']] + $f;
    }
    return $all;
}

// Ein Dokument, wenn sein Objekt sichtbar ist
function km_file(int $id): ?array {
    foreach (km_files() as $list) foreach ($list as $f) if ($f['id'] === $id) return $f;
    return null;
}

// Hochgeladene Dateien (name="files[]") an ein Objekt hängen; gibt Fehlertexte zurück
function km_file_upload(int $objectId, array $files, int $userId): array {
    $errors = [];
    foreach (array_keys((array) ($files['name'] ?? [])) as $i) {
        $err = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        $name = trim(basename((string) ($files['name'][$i] ?? '')));
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if ($err !== UPLOAD_ERR_OK) { $errors[] = "„{$name}“ ist zu groß oder kam nicht vollständig an."; continue; }
        if (!isset(KM_FILE_TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))])) { $errors[] = "„{$name}“: nur PDF oder Bild (JPEG, PNG, WebP)."; continue; }
        if (!is_dir(km_file_dir())) mkdir(km_file_dir(), 0770, true);
        $disk = bin2hex(random_bytes(16));
        if (!move_uploaded_file($files['tmp_name'][$i], km_file_dir() . "/$disk")) { $errors[] = "„{$name}“ ließ sich nicht speichern."; continue; }
        db()->prepare('INSERT INTO map_files (object_id, title, file_name, disk_name, size, created_by) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$objectId, mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 120), mb_substr($name, 0, 200), $disk, filesize(km_file_dir() . "/$disk"), $userId]);
    }
    return $errors;
}

// Dokumente löschen (nur die des Objekts); $ids = null: alle
function km_file_delete(int $objectId, ?array $ids = null): void {
    $q = db()->prepare('SELECT id, disk_name FROM map_files WHERE object_id = ?');
    $q->execute([$objectId]);
    foreach ($q->fetchAll() as $f) {
        if ($ids !== null && !in_array((int) $f['id'], $ids, true)) continue;
        db()->prepare('DELETE FROM map_files WHERE id = ?')->execute([$f['id']]);
        @unlink(km_file_dir() . '/' . basename($f['disk_name']));
    }
}

function km_size(int $bytes): string {
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
}
