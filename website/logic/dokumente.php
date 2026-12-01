<?php
// Dokumente mit Unterschrift auf dem Bildschirm: Ausgabe und Rückgabe von Geräten, Erklärungen einer Person, Einverständnis
// der Erziehungsberechtigten. Vorlagen (doc_templates) mit Platzhaltern; ein unterschriebenes Dokument (documents) hält Text,
// Daten und Unterschriften fest und ist danach unveränderlich. Das PDF entsteht bei jedem Abruf aus diesen Daten.
require_once __DIR__ . '/geraete.php';
require_once __DIR__ . '/mitglieder.php';
require_once __DIR__ . '/pdf.php';

const DOC_KINDS = ['issue' => 'Ausgabe', 'return' => 'Rückgabe', 'declaration' => 'Erklärung', 'guardian' => 'Erziehungsberechtigte'];
const DOC_TARGETS = ['alle' => 'Alle Personen', 'aktiv' => 'Aktiver Dienst', 'jugend' => 'Jugend und Kinder', 'verein' => 'Vereinsmitglieder'];
const DOC_TARGET_SQL = [
    'alle' => MB_CURRENT, 'aktiv' => "p.division = 'aktiv'", 'jugend' => "p.division IN ('kinder', 'jugend')",
    'verein' => "p.club_kind <> '' AND p.club_until IS NULL",
];
const DOC_CONDITIONS = ['ok' => 'in Ordnung', 'beschaedigt' => 'beschädigt', 'verloren' => 'verloren'];
const DOC_PLACEHOLDERS = [
    'name' => 'Vor- und Nachname', 'vorname' => 'Vorname', 'nachname' => 'Nachname', 'geburtsdatum' => 'Geburtsdatum', 'anschrift' => 'Anschrift',
    'geraet' => 'Gerät', 'seriennummer' => 'Seriennummer', 'code' => 'Code des Etiketts', 'kategorie' => 'Kategorie des Geräts',
    'datum' => 'heutiges Datum', 'ausgebender' => 'wer ausgibt / annimmt', 'zustand' => 'Zustand bei Rückgabe',
    'erziehungsberechtigter' => 'Name der/des Erziehungsberechtigten', 'feuerwehr' => 'Freiwilligen Feuerwehr Mariakirchen',
];
const DOC_SOON_DAYS = 30;

function doc_manage(): bool { return auth_can('dokumente'); }
function doc_items(): bool { return auth_can(['personal', 'geraete', 'dokumente']); }

// ---------- Vorlagen ----------

function doc_template(int $id): ?array {
    $q = db()->prepare('SELECT * FROM doc_templates WHERE id = ?');
    $q->execute([$id]);
    $t = $q->fetch() ?: null;
    if ($t) {
        $q = db()->prepare('SELECT category_id FROM doc_template_categories WHERE template_id = ?');
        $q->execute([$id]);
        $t['categories'] = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    }
    return $t;
}

function doc_templates(array $kinds, bool $activeOnly = true): array {
    $q = db()->prepare('SELECT * FROM doc_templates WHERE kind IN (' . implode(',', array_fill(0, count($kinds), '?')) . ')' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY name');
    $q->execute($kinds);
    return array_column($q->fetchAll(), null, 'id');
}

// Vorschlag für Ausgabe/Rückgabe: die Vorlage der Kategorie; bei der Rückgabe sonst eine ohne Kategorie (gilt für alle)
function doc_suggest(string $kind, ?int $category): ?int {
    $q = db()->prepare('SELECT t.id FROM doc_templates t JOIN doc_template_categories c ON c.template_id = t.id WHERE t.kind = ? AND t.active = 1 AND c.category_id = ? ORDER BY t.name LIMIT 1');
    $q->execute([$kind, (int) $category]);
    if ($id = $q->fetchColumn()) return (int) $id;
    if ($kind !== 'return') return null;
    $q = db()->prepare('SELECT id FROM doc_templates t WHERE kind = ? AND active = 1 AND NOT EXISTS (SELECT 1 FROM doc_template_categories c WHERE c.template_id = t.id) ORDER BY name LIMIT 1');
    $q->execute([$kind]);
    return ($id = $q->fetchColumn()) ? (int) $id : null;
}

// Werte der Platzhalter für eine Person, optional ein Gerät (gw_items mit category, code) und Zusätzliches
function doc_vars(array $person, ?array $item = null, array $extra = []): array {
    $user = auth_user();
    return array_merge([
        'name' => "{$person['first_name']} {$person['last_name']}", 'vorname' => $person['first_name'], 'nachname' => $person['last_name'],
        'geburtsdatum' => mb_date($person['birth_date'] ?? null),
        'anschrift' => trim(($person['street'] ?? '') . ', ' . trim(($person['zip'] ?? '') . ' ' . ($person['city'] ?? '')), ', ') ?: '–',
        'geraet' => $item['name'] ?? '–', 'seriennummer' => ($item['serial'] ?? '') !== '' ? $item['serial'] : '–',
        'code' => $item['code'] ?? '–', 'kategorie' => $item['category'] ?? '–',
        'datum' => date('d.m.Y'), 'ausgebender' => $user ? ($user['name'] !== '' ? $user['name'] : $user['email']) : '–',
        'zustand' => '–', 'erziehungsberechtigter' => '…', 'feuerwehr' => DOC_PLACEHOLDERS['feuerwehr'],
    ], $extra);
}

function doc_fill(string $text, array $vars): string {
    return strtr($text, array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($vars)), array_values($vars)));
}

// Beispielwerte für die Vorschau im Vorlagen-Editor
function doc_sample(): array {
    return doc_vars(['first_name' => 'Max', 'last_name' => 'Muster', 'birth_date' => '1990-05-17', 'street' => 'Kreuzstraße 1', 'zip' => '94424', 'city' => 'Mariakirchen'],
        ['name' => 'Funkmeldeempfänger Nr. 7', 'serial' => 'SW-48213', 'code' => 'K7MX2QPA', 'category' => 'Melder'],
        ['zustand' => 'beschädigt – Clip abgebrochen', 'erziehungsberechtigter' => 'Erika Muster']);
}

// ---------- Unterschriften ----------
// Striche als [[[x, y], …], …], Koordinaten 0..1 im Feld (Seitenverhältnis 3:1). Gibt die geprüfte, gerundete Fassung zurück oder null.
function doc_signature(?string $json): ?string {
    if ($json === null || strlen($json) > 200000) return null;
    $strokes = json_decode($json, true);
    if (!is_array($strokes) || count($strokes) > 300) return null;
    $out = [];
    $total = 0;
    foreach ($strokes as $stroke) {
        if (!is_array($stroke)) return null;
        $points = [];
        foreach ($stroke as $pt) {
            if (!is_array($pt) || count($pt) !== 2 || !is_numeric($pt[0]) || !is_numeric($pt[1])) return null;
            $points[] = [round(max(0, min(1, (float) $pt[0])), 4), round(max(0, min(1, (float) $pt[1])), 4)];
        }
        if ($points) { $out[] = $points; $total += count($points); }
    }
    return $total >= 8 ? json_encode($out) : null;
}

// ---------- Dokumente ----------

function doc_number(): string {
    $year = date('Y');
    $q = db()->prepare('SELECT MAX(CAST(SUBSTRING(number, 8) AS UNSIGNED)) FROM documents WHERE number LIKE ?');
    $q->execute(["D-$year-%"]);
    return sprintf('D-%s-%04d', $year, (int) $q->fetchColumn() + 1);
}

// Legt ein unterschriebenes Dokument an. $f: template (Zeile), person_id, item_id, body, data, signer_name, signature, second_name, second_signature
// (signed_at nur für Testdaten)
function doc_create(array $f): int {
    $user = auth_user();
    $signed = $f['signed_at'] ?? date('Y-m-d H:i:s');
    for ($try = 0; ; $try++) {
        $number = doc_number();
        $row = [
            'number' => $number, 'template_id' => $f['template']['id'] ?? null, 'template_version' => $f['template']['version'] ?? 0,
            'kind' => $f['template']['kind'] ?? $f['kind'], 'person_id' => $f['person_id'], 'item_id' => $f['item_id'] ?? null,
            'title' => $f['template']['title'] ?? $f['title'], 'body' => $f['body'], 'data' => json_encode($f['data'] ?? [], JSON_UNESCAPED_UNICODE),
            'signer_name' => $f['signer_name'], 'signature' => $f['signature'], 'second_name' => $f['second_name'] ?? null,
            'second_signature' => $f['second_signature'] ?? null, 'user_id' => $user['id'] ?? null, 'signed_at' => $signed,
        ];
        $row['checksum'] = doc_checksum($row);
        try {
            db()->prepare('INSERT INTO documents (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
            return (int) db()->lastInsertId();
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062 || $try > 3) throw $e; // gleichzeitig dieselbe Nummer vergeben
        }
    }
}

function doc_checksum(array $d): string {
    return hash('sha256', json_encode([$d['number'], $d['title'], $d['body'], json_decode((string) $d['data'], true), $d['signer_name'], $d['signature'],
        $d['second_name'], $d['second_signature'], date('Y-m-d H:i:s', strtotime($d['signed_at']))], JSON_UNESCAPED_UNICODE));
}

function doc_get(int $id): ?array {
    $q = db()->prepare('SELECT d.*, u.name AS user_name, u.email AS user_email FROM documents d LEFT JOIN users u ON u.id = d.user_id WHERE d.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

// Ausgabe/Rückgabe sieht, wer Geräte ausgibt; Erklärungen, wer die Person in der Kartei sieht; mit 'dokumente' alles
function doc_visible(array $doc): bool {
    if (doc_manage()) return true;
    if (in_array($doc['kind'], ['issue', 'return'], true)) return auth_can(['personal', 'geraete']);
    return mb_person((int) $doc['person_id']) !== null;
}

function doc_person_docs(int $person): array {
    $q = db()->prepare('SELECT * FROM documents WHERE person_id = ? ORDER BY signed_at DESC');
    $q->execute([$person]);
    return array_values(array_filter($q->fetchAll(), 'doc_visible'));
}

// Pflichtdokumente (Erklärungen, Erziehungsberechtigte), die fehlen, abgelaufen sind oder bald ablaufen.
// [['person' => …, 'template' => …, 'state' => missing|expired|soon, 'last' => Datum|null, 'due' => Datum|null], …]
function doc_required(?int $person = null, bool $all = false): array {
    $out = [];
    foreach (doc_templates(['declaration', 'guardian']) as $t) {
        $sql = 'SELECT p.*, MAX(d.signed_at) AS last FROM mb_people p LEFT JOIN documents d ON d.person_id = p.id AND d.template_id = ? AND d.voided_at IS NULL
            WHERE ' . DOC_TARGET_SQL[$t['kind'] === 'guardian' ? 'jugend' : $t['target']] . ' AND ' . ($all ? '1' : mb_scope()) . ($person ? ' AND p.id = ?' : '') . ' GROUP BY p.id ORDER BY p.last_name, p.first_name';
        $q = db()->prepare($sql);
        $q->execute($person ? [$t['id'], $person] : [$t['id']]);
        foreach ($q->fetchAll() as $p) {
            $due = $p['last'] && $t['renew_months'] ? date('Y-m-d', strtotime($p['last'] . " +{$t['renew_months']} months")) : null;
            $state = !$p['last'] ? 'missing' : ($due === null ? null : ($due < date('Y-m-d') ? 'expired' : ($due <= date('Y-m-d', strtotime('+' . DOC_SOON_DAYS . ' days')) ? 'soon' : null)));
            if ($state) $out[] = ['person' => $p, 'template' => $t, 'state' => $state, 'last' => $p['last'], 'due' => $due];
        }
    }
    return $out;
}

function doc_state_label(array $r): string {
    return match ($r['state']) {
        'missing' => 'fehlt',
        'expired' => 'abgelaufen seit ' . mb_date($r['due']),
        default => 'läuft ab am ' . mb_date($r['due']),
    };
}

// ---------- PDF ----------

function doc_pdf(array $d): never {
    $pdf = new Pdf();
    $pdf->addPage();
    $l = 20; $w = 170;
    $pdf->text($l, 20, 'FREIWILLIGE FEUERWEHR MARIAKIRCHEN', 9, true, 'l', .35);
    $pdf->text($l + $w, 20, $d['number'], 9, false, 'r', .35);
    $y = $pdf->paragraph($l, 32, $w, $d['title'], 16, true, 1.2) + 4;
    $y = $pdf->paragraph($l, $y, $w, $d['body'], 10.5, false, 1.45) + 3;
    $data = json_decode($d['data'], true) ?: [];
    if ($data) {
        $pdf->line($l, $y - 3, $l + $w, $y - 3, .2, .7);
        foreach ($data as $label => $value) {
            $pdf->text($l, $y + 2, $label, 9, false, 'l', .4);
            $y = max($y + 6, $pdf->paragraph($l + 38, $y + 2, $w - 38, (string) $value, 10) - 2);
        }
        $y += 2;
    }
    $y = max($y + 6, 150);
    $pdf->text($l, $y, 'Mariakirchen, ' . date('d.m.Y, H:i', strtotime($d['signed_at'])) . ' Uhr', 10);
    $y += 6;
    $box = function (float $x, float $y, ?string $json, string $name, string $role) use ($pdf) {
        $bw = 78; $bh = 26;
        foreach (json_decode((string) $json, true) ?: [] as $stroke) $pdf->polyline(array_map(fn($p) => [$x + $p[0] * $bw, $y + $p[1] * $bh], $stroke), .45);
        $pdf->line($x, $y + $bh, $x + $bw, $y + $bh, .3);
        $pdf->text($x, $y + $bh + 4.5, $name, 9.5);
        $pdf->text($x, $y + $bh + 8.5, $role, 7.5, false, 'l', .45);
    };
    $roles = ['issue' => 'Empfänger/in', 'return' => 'Rückgeber/in', 'declaration' => 'Unterschrift', 'guardian' => 'Erziehungsberechtigte/r'];
    $box($l, $y, $d['signature'], $d['signer_name'], $roles[$d['kind']]);
    if ($d['second_signature']) $box($l + 92, $y, $d['second_signature'], (string) $d['second_name'], 'Annehmende/r');
    $by = $d['user_name'] ?? '' ?: ($d['user_email'] ?? '');
    $pdf->line($l, 278, $l + $w, 278, .2, .7);
    $pdf->text($l, 282, "Dokument {$d['number']} · unterschrieben am " . date('d.m.Y \u\m H:i:s', strtotime($d['signed_at'])) . ' · Vorlage Version ' . $d['template_version'] . ($by !== '' ? " · erfasst von $by" : ''), 7, false, 'l', .4);
    $pdf->text($l, 286, 'Prüfsumme (SHA-256): ' . $d['checksum'] . (doc_checksum($d) === $d['checksum'] ? '' : '  – STIMMT NICHT ÜBEREIN'), 7, false, 'l', .4);
    if ($d['voided_at']) {
        $pdf->watermark('UNGÜLTIG');
        $pdf->text($l, 274, 'Für ungültig erklärt am ' . mb_date($d['voided_at']) . ': ' . $d['void_reason'], 8.5, true);
    }
    $pdf->output($d['number'] . '.pdf');
    exit;
}

// ---------- Erinnerung (eingestellt unter Admin › Einstellungen) ----------

function doc_settings(): array {
    $s = ['doc_month_roles' => [1], 'doc_last_month' => ''];
    foreach (db()->query("SELECT name, value FROM gw_settings WHERE name LIKE 'doc\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        if (array_key_exists($k, $s)) $s[$k] = is_array($s[$k]) ? array_map('intval', array_filter(explode(',', $v), 'strlen')) : $v;
    }
    return $s;
}

// Einmal im Monat: fehlende und ablaufende Pflichtdokumente an die eingestellten Rollen
function doc_reminders(bool $force = false): int {
    $s = doc_settings();
    if (!$force && $s['doc_last_month'] === date('Y-m')) return 0;
    mb_setting_save('doc_last_month', date('Y-m'));
    $open = doc_required(null, true);
    if (!$open || !$s['doc_month_roles']) return 0;
    $lines = array_map(fn($r) => '- ' . mb_name($r['person']) . ': ' . $r['template']['name'] . ', ' . doc_state_label($r), $open);
    $url = rtrim((string) (gw_config()['url'] ?? ''), '/');
    $q = db()->prepare('SELECT email FROM users WHERE role_id IN (' . implode(',', array_fill(0, count($s['doc_month_roles']), '?')) . ')');
    $q->execute($s['doc_month_roles']);
    $to = $q->fetchAll(PDO::FETCH_COLUMN);
    return $to && send_mail($to, 'FIREWARE Dokumente: ' . count($open) . ' Unterschriften fehlen oder laufen ab',
        "Diese Unterschriften fehlen oder müssen erneuert werden:\n\n" . implode("\n", $lines) . ($url !== '' ? "\n\nÜbersicht: $url/admin/dokumente/" : '')) ? count($to) : 0;
}
