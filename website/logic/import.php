<?php
// Import von Altdaten (Excel-Listen u. Ä.) in FIREWARE. Die Dateien liest der Client (Claude Code/Desktop) selbst und schickt über
// den MCP-Zugang (pages/mcp.php) nur Zeilen: als Probelauf (im_check_rows) oder als Stapel (im_create). In die echten Tabellen kommt
// erst etwas, wenn jemand mit dem Recht des Bereichs den Stapel in Admin ▸ Importe übernimmt (im_apply); das lässt sich zurücknehmen
// (im_undo), solange an den angelegten Datensätzen nichts Neues hängt und die ergänzten Felder unverändert sind.
// Ohne auth.php, weil der MCP-Zugang keine Sitzung hat: der Benutzer kommt als ['id', 'permissions' => [...]] herein.
require_once __DIR__ . '/db.php';

const IM_MAX_ROWS = 2000;
const IM_STATES = ['ok' => 'In Ordnung', 'warnung' => 'Mit Hinweis', 'dublette' => 'Schon vorhanden', 'fehler' => 'Fehler'];
const IM_ACTIONS = ['neu' => 'Neu anlegen', 'ergaenzen' => 'Vorhandenen ergänzen', 'ueberspringen' => 'Überspringen'];
const IM_STATUS = ['offen' => 'Offen', 'uebernommen' => 'Übernommen', 'verworfen' => 'Verworfen', 'rueckgaengig' => 'Zurückgenommen'];
const IM_CODE_CHARS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'; // wie GW_CODE_CHARS (geraete.php)
// Tabelle, in der ein Bereich „vorhanden“ sucht (im_rows.match_id zeigt dorthin)
const IM_TABLES = ['personen' => 'mb_people', 'akte' => 'mb_entries', 'standorte' => 'gw_locations', 'geraete' => 'gw_items', 'pruefungen' => 'gw_inspections',
    'maengel' => 'gw_defects', 'einsaetze' => 'ez_incidents', 'fahrten' => 'fz_trips', 'termine' => 'tm_dates'];

// Die Bereiche. Feld: [Bezeichnung, Typ, Länge bzw. erlaubte Werte, 'req' => Pflicht, 'can' => nur mit diesem Recht, 'hint' => für Claude].
// Typen: text (mit Höchstlänge), long (mehrzeilig), date, time, bool, int, email, enum (Werte => Bezeichnung, 'alias' => [Wort => Wert]).
function im_areas(): array {
    static $areas;
    if ($areas) return $areas;
    $club = ['aktiv' => 'Aktives Mitglied', 'foerdernd' => 'Förderndes Mitglied', 'ehren' => 'Ehrenmitglied'];
    $division = ['kinder' => 'Kinderfeuerwehr', 'jugend' => 'Jugendfeuerwehr', 'aktiv' => 'Aktiver Dienst', 'ehemalig' => 'Ehemalig'];
    // ID aus dem Export: ist die Spalte da, ordnet sie zu (mit ID = dieser Datensatz, leer = neu), sonst die Namen wie bisher
    $id = fn(string $what) => ['id' => ['ID', 'text', 40, 'hint' => "$what aus dem Export; leer = neu anlegen. Ohne diese Spalte wird über die Namen zugeordnet."]];
    $item = [
        'geraet_id' => ['Geräte-ID', 'text', 12, 'hint' => 'QR-Code des Geräts (aus dem Export); gilt vor Name, Seriennummer und Standort'],
        'geraet' => ['Gerät (Name)', 'text', 160, 'hint' => 'nötig ohne Geräte-ID'],
        'seriennummer' => ['Seriennummer', 'text', 120, 'hint' => 'eindeutigste Zuordnung zum Gerät'],
        'standort' => ['Standort des Geräts', 'text', 400, 'hint' => 'Pfad wie „TSF-W › G1“, nur nötig, wenn der Name mehrdeutig ist'],
    ];
    return $areas = [
        'personen' => [
            'name' => 'Personen', 'group' => 'Mitglieder', 'can' => ['mitglieder', 'personal'], 'merge' => true,
            'text' => 'Kartei: Stammdaten, Verein, Dienst. Vorhanden = gleicher Vor- und Nachname, Geburtsdatum passt; dann ergänzen oder überspringen.',
            'fields' => $id('Nummer der Person') + [
                'vorname' => ['Vorname', 'text', 80, 'req' => true, 'col' => 'first_name'],
                'nachname' => ['Nachname', 'text', 80, 'req' => true, 'col' => 'last_name'],
                'geburtsdatum' => ['Geburtsdatum', 'date', 'col' => 'birth_date'],
                'strasse' => ['Straße', 'text', 120, 'col' => 'street'],
                'plz' => ['PLZ', 'text', 10, 'col' => 'zip'],
                'ort' => ['Ort', 'text', 80, 'col' => 'city', 'cols' => ['Wohnort']],
                'telefon' => ['Telefon', 'text', 40, 'col' => 'phone'],
                'mobil' => ['Mobil', 'text', 40, 'col' => 'mobile'],
                'email' => ['E-Mail', 'email', 'col' => 'email'],
                'notizen' => ['Notizen', 'long', 'col' => 'notes'],
                'verein' => ['Mitgliedschaft', 'enum', $club, 'col' => 'club_kind', 'can' => 'mitglieder', 'cols' => ['Vereinsmitgliedschaft'],
                    'alias' => ['mitglied' => 'aktiv', 'aktiv' => 'aktiv', 'passiv' => 'foerdernd', 'foerderer' => 'foerdernd', 'ehrenmitglied' => 'ehren']],
                'verein_seit' => ['Eintritt Verein', 'date', 'col' => 'club_since', 'can' => 'mitglieder', 'cols' => ['Im Verein seit']],
                'verein_bis' => ['Austritt Verein', 'date', 'col' => 'club_until', 'can' => 'mitglieder', 'cols' => ['Im Verein bis'], 'hint' => 'ausgetreten/verstorben'],
                'abteilung' => ['Abteilung', 'enum', $division, 'col' => 'division', 'can' => 'personal',
                    'alias' => ['aktive' => 'aktiv', 'jugend' => 'jugend', 'jf' => 'jugend', 'kinder' => 'kinder', 'kf' => 'kinder', 'passiv' => 'ehemalig', 'ausgeschieden' => 'ehemalig']],
                'dienst_seit' => ['Im Dienst seit', 'date', 'col' => 'service_since', 'can' => 'personal'],
                'dienst_bis' => ['Ausgeschieden', 'date', 'col' => 'service_until', 'can' => 'personal', 'cols' => ['Im Dienst bis']],
                'dienstgrad' => ['Dienstgrad', 'text', 120, 'can' => 'personal', 'hint' => 'aktueller Dienstgrad aus dem Katalog (Name oder Kürzel); kommt als Eintrag in die Akte'],
                'fuehrerschein' => ['Führerschein', 'text', 60, 'col' => 'licence', 'can' => 'personal', 'cols' => ['Führerscheinklassen']],
                'groesse_jacke' => ['Größe Jacke', 'text', 10, 'col' => 'size_jacket', 'can' => 'personal'],
                'groesse_hose' => ['Größe Hose', 'text', 10, 'col' => 'size_trousers', 'can' => 'personal'],
                'groesse_stiefel' => ['Größe Stiefel', 'text', 10, 'col' => 'size_boots', 'can' => 'personal'],
                'groesse_handschuhe' => ['Größe Handschuhe', 'text', 10, 'col' => 'size_gloves', 'can' => 'personal'],
                'groesse_helm' => ['Größe Helm', 'text', 10, 'col' => 'size_helmet', 'can' => 'personal'],
            ],
        ],
        'akte' => [
            'name' => 'Einträge der Akte', 'group' => 'Mitglieder', 'can' => ['mitglieder', 'personal'], 'merge' => true,
            'text' => 'Lehrgänge, Dienstgrade, Funktionen, Ehrungen, Leistungsprüfungen, G 26, Belastungsübungen, Unterweisungen, Vereinsämter. Die Person muss schon in der Kartei stehen.',
            'fields' => $id('Nummer des Eintrags') + [
                'person_id' => ['Personen-ID', 'int', 'hint' => 'Nummer der Person (aus dem Export); gilt vor den Namen'],
                'vorname' => ['Vorname', 'text', 80, 'hint' => 'nötig ohne Personen-ID'],
                'nachname' => ['Nachname', 'text', 80, 'hint' => 'nötig ohne Personen-ID'],
                'geburtsdatum' => ['Geburtsdatum', 'date', 'hint' => 'nur zur Zuordnung bei gleichen Namen'],
                'art' => ['Art', 'enum', [
                    'course' => 'Lehrgang', 'rank' => 'Dienstgrad', 'function' => 'Funktion', 'honor' => 'Ehrung', 'test' => 'Leistungsprüfung',
                    'g26' => 'Eignungsuntersuchung G 26.3', 'load_test' => 'Belastungsübung', 'drill' => 'Unterweisung Atemschutz',
                    'driver' => 'Fahrerunterweisung', 'club_office' => 'Vereinsamt', 'club_honor' => 'Vereinsehrung'],
                    'req' => true, 'alias' => ['g26' => 'g26', 'g263' => 'g26', 'g2603' => 'g26', 'untersuchung' => 'g26', 'arbeitsmedizinischeuntersuchung' => 'g26',
                        'belastung' => 'load_test', 'atemschutzstrecke' => 'load_test', 'unterweisung' => 'drill', 'atemschutzunterweisung' => 'drill',
                        'leistungsabzeichen' => 'test', 'lp' => 'test', 'amt' => 'club_office', 'ausbildung' => 'course']],
                'bezeichnung' => ['Bezeichnung', 'text', 160, 'hint' => 'Lehrgang/Dienstgrad/Ehrung/Stufe wie im Katalog (Name oder Kürzel), sonst freier Text (Funktion, Vereinsamt …)'],
                'von' => ['Datum bzw. von', 'date'],
                'bis' => ['bis bzw. gültig bis', 'date', 'hint' => 'bei G 26/Belastungsübung/Unterweisung: gültig bis (für die Erinnerung)'],
                'ort' => ['Ort', 'text', 120],
                'tauglich' => ['Tauglich (nur G 26)', 'bool'],
            ],
        ],
        'standorte' => [
            'name' => 'Standorte', 'group' => 'Inventur', 'can' => ['geraete'], 'merge' => true,
            'text' => 'Standorte als Pfad („Gerätehaus › Lager › Regal 1“). Fehlende Ebenen werden mit angelegt. Mit ID (QR-Code) lässt sich ein Standort umbenennen oder verschieben.',
            'fields' => $id('QR-Code des Standorts') + [
                'pfad' => ['Pfad', 'text', 400, 'req' => true, 'hint' => 'Ebenen mit › oder > oder / trennen'],
                'beschreibung' => ['Beschreibung', 'text', 80],
            ],
        ],
        'geraete' => [
            'name' => 'Geräte', 'group' => 'Inventur', 'can' => ['geraete'], 'merge' => true,
            'text' => 'Geräte mit Gerätetyp und Standort; fehlende Gerätetypen und Standorte werden angelegt. Mit ID (QR-Code) wird genau dieses Gerät geändert, ohne ID neu angelegt; ohne ID-Spalte gilt: vorhanden = gleiche Seriennummer, ohne Seriennummer gleicher Name am selben Standort.',
            'fields' => $id('QR-Code des Geräts') + [
                'name' => ['Name', 'text', 160, 'req' => true, 'col' => 'name', 'cols' => ['Gerät']],
                'kategorie' => ['Kategorie', 'text', 80, 'hint' => 'z. B. Atemschutz, Leitern; bestimmt die Prüfvorlagen'],
                'standort' => ['Standort', 'text', 400, 'hint' => 'Pfad wie „TSF-W › G1“', 'cols' => ['Standort laut App']],
                'hersteller' => ['Hersteller', 'text', 120, 'col' => 'manufacturer'],
                'seriennummer' => ['Seriennummer', 'text', 120, 'col' => 'serial'],
                'notizen' => ['Notizen', 'long', 'col' => 'notes'],
                'ausgemustert' => ['Ausgemustert', 'bool'],
            ],
        ],
        'pruefungen' => [
            'name' => 'Prüfungen', 'group' => 'Inventur', 'can' => ['geraete'],
            'text' => 'Frühere Prüfungen als freigegebene Protokolle (ohne Prüfpunkte). Die Prüfvorlage muss es geben; die nächste Fälligkeit rechnet FIREWARE.',
            'fields' => $id('Prüfnummer') + $item + [
                'vorlage' => ['Prüfvorlage', 'text', 120, 'req' => true],
                'datum' => ['Prüfdatum', 'date', 'req' => true],
                'ergebnis' => ['Ergebnis', 'enum', ['bestanden' => 'Bestanden', 'mangel' => 'Mit Mängeln bestanden', 'nicht_bestanden' => 'Nicht bestanden'], 'req' => true,
                    'alias' => ['ok' => 'bestanden', 'io' => 'bestanden', 'ja' => 'bestanden', 'mitmaengeln' => 'mangel', 'maengel' => 'mangel', 'nio' => 'nicht_bestanden', 'nein' => 'nicht_bestanden', 'durchgefallen' => 'nicht_bestanden']],
                'pruefer' => ['Geprüft von', 'text', 160, 'hint' => 'Name oder Firma'],
                'bemerkung' => ['Bemerkung', 'long'],
            ],
        ],
        'maengel' => [
            'name' => 'Mängel', 'group' => 'Inventur', 'can' => ['geraete'], 'merge' => true,
            'text' => 'Mängel an Geräten, offen oder behoben. Offene ändern den Zustand des Geräts.',
            'fields' => $id('Nummer des Mangels') + $item + [
                'beschreibung' => ['Beschreibung', 'long', 'req' => true],
                'nicht_einsatzbereit' => ['Nicht einsatzbereit', 'bool'],
                'gemeldet_am' => ['Gemeldet am', 'date'],
                'behoben_am' => ['Behoben am', 'date', 'hint' => 'leer = noch offen'],
                'behebung' => ['Wie behoben', 'long'],
            ],
        ],
        'einsaetze' => [
            'name' => 'Einsätze', 'group' => 'Feuerwehr', 'can' => ['einsaetze'], 'merge' => true,
            'text' => 'Einsätze mit Fahrzeugen. Vorhanden = gleiches Datum und Stichwort.',
            'fields' => $id('Nummer des Einsatzes') + [
                'datum' => ['Datum', 'date', 'req' => true],
                'uhrzeit' => ['Uhrzeit', 'time'],
                'stichwort' => ['Stichwort', 'text', 120, 'req' => true],
                'ort' => ['Einsatzort', 'text', 120],
                'bericht' => ['Bericht', 'long'],
                'oeffentlich' => ['Auf der Website', 'bool', 'hint' => 'leer = intern'],
                'fahrzeuge' => ['Fahrzeuge', 'text', 400, 'hint' => 'Kurzbezeichnungen, mit Komma getrennt (TSF-W, MTW)'],
            ],
        ],
        'fahrten' => [
            'name' => 'Fahrtenbuch', 'group' => 'Feuerwehr', 'can' => ['fahrzeuge'], 'merge' => true,
            'text' => 'Fahrten je Fahrzeug. Fahrer wird in der Kartei gesucht; Einsatzfahrten werden dem Einsatz am selben Tag zugeordnet, wenn er eindeutig ist.',
            'fields' => $id('Nummer der Fahrt') + [
                'fahrzeug' => ['Fahrzeug', 'text', 40, 'req' => true, 'hint' => 'Kurzbezeichnung, z. B. TSF-W'],
                'datum' => ['Datum', 'date', 'req' => true],
                'fahrer' => ['Fahrer', 'text', 160, 'hint' => '„Vorname Nachname“ oder „Nachname, Vorname“'],
                'anlass' => ['Anlass', 'enum', ['einsatz' => 'Einsatz', 'uebung' => 'Übung', 'werkstatt' => 'Werkstatt / Prüfung', 'sonstiges' => 'Sonstiges'], 'req' => true,
                    'alias' => ['e' => 'einsatz', 'ue' => 'uebung', 'probe' => 'uebung', 'pruefung' => 'werkstatt', 'tuev' => 'werkstatt', 'hu' => 'werkstatt', 'tanken' => 'sonstiges', 'dienstfahrt' => 'sonstiges']],
                'begruendung' => ['Begründung', 'text', 255, 'req' => true, 'hint' => 'wohin und wozu'],
                'km_start' => ['km-Stand Beginn', 'int', 'req' => true],
                'km_ende' => ['km-Stand Ende', 'int', 'req' => true],
            ],
        ],
        'termine' => [
            'name' => 'Termine', 'group' => 'Verwaltung', 'can' => ['termine'], 'merge' => true,
            'text' => 'Übungen, Termine, Veranstaltungen. Vorhanden = gleiches Datum und gleicher Titel.',
            'fields' => $id('Nummer des Termins') + [
                'datum' => ['Datum', 'date', 'req' => true],
                'uhrzeit' => ['Uhrzeit', 'time'],
                'titel' => ['Was', 'text', 160, 'req' => true],
                'ort' => ['Ort', 'text', 120],
                'notiz' => ['Notiz', 'long'],
                'art' => ['Art', 'enum', ['feuerwehr' => 'Feuerwehr', 'jugend' => 'Jugendfeuerwehr', 'verein' => 'Verein'], 'alias' => ['jf' => 'jugend', 'uebung' => 'feuerwehr'], 'hint' => 'leer = Feuerwehr'],
                'oeffentlich' => ['Auf der Website', 'bool', 'hint' => 'leer = öffentlich'],
            ],
        ],
    ];
}

function im_can(string $area, array $user): bool {
    return isset(im_areas()[$area]) && array_intersect(im_areas()[$area]['can'], $user['permissions'] ?? []);
}
// Einen Stapel sehen und bearbeiten: der eigene, solange man den Bereich darf; fremde nur mit allen Rechten des Bereichs
// (Personen/Akte: Verein und Dienst). Sonst sähe der Vorstand über den Stapel des Kommandanten Dienstdaten, die ihm die Kartei verbirgt.
function im_can_batch(array $batch, array $user): bool {
    if (!im_can($batch['area'], $user)) return false;
    return (int) $batch['created_by'] === (int) $user['id'] || !array_diff(im_areas()[$batch['area']]['can'], $user['permissions'] ?? []);
}
function im_has(array $user, string $permission): bool { return in_array($permission, $user['permissions'] ?? [], true); }

// Vergleichsform: klein, Umlaute ausgeschrieben, nur Buchstaben und Ziffern
function im_norm(string $s): string {
    return preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e']));
}

function im_date(mixed $raw): string|false {
    if (is_int($raw) || is_float($raw) || preg_match('/^\d{5}(\.\d+)?$/', (string) $raw)) { // Excel-Seriennummer (Tage seit 30.12.1899)
        $n = (float) $raw;
        return $n > 0 && $n < 80000 ? gmdate('Y-m-d', (int) round(($n - 25569) * 86400)) : false;
    }
    $s = trim((string) $raw);
    if (preg_match('/^(\d{4})-(\d\d?)-(\d\d?)([ T].*)?$/', $s, $m)) [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    elseif (preg_match('/^(\d\d?)\.(\d\d?)\.(\d{2}|\d{4})( .*)?$/', $s, $m)) {
        [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if (strlen($m[3]) === 2) $y += $y > (int) date('y') ? 1900 : 2000;
    } else return false;
    return checkdate($mo, $d, $y) && $y >= 1850 ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : false;
}

function im_time(mixed $raw): string|false {
    if (is_float($raw) && $raw >= 0 && $raw < 1) { $min = (int) round($raw * 1440); return sprintf('%02d:%02d:00', intdiv($min, 60) % 24, $min % 60); }
    if (!preg_match('/^(\d\d?)(?:[:.](\d\d))?(?::\d\d)?\s*(uhr)?$/i', trim((string) $raw), $m) || (int) $m[1] > 23 || (int) ($m[2] ?? 0) > 59) return false;
    return sprintf('%02d:%02d:00', $m[1], $m[2] ?? 0);
}

// Ein Wert der Zeile in die Form der Datenbank; null = leer. $problem bekommt den Fehler.
function im_value(array $f, mixed $raw, ?string &$problem): mixed {
    $problem = null;
    if (is_float($raw) && floor($raw) == $raw && $f[1] !== 'time') $raw = (string) (int) $raw;
    if (is_bool($raw)) $raw = $raw ? 'ja' : 'nein';
    if ($raw === null || (is_string($raw) && trim($raw) === '')) return null;
    if (is_array($raw)) { $problem = 'ist eine Liste statt eines Werts'; return null; }
    $s = $f[1] === 'long' ? trim(str_replace("\r\n", "\n", (string) $raw)) : trim(preg_replace('/\s+/u', ' ', (string) $raw));
    if (preg_match("/^'[=+\-@]/", $s)) $s = substr($s, 1); // das ' setzt der Export vor Werte, die wie eine Formel anfangen (fw_csv_cell)
    switch ($f[1]) {
        case 'text':
            if (mb_strlen($s) > $f[2]) $problem = "ist länger als $f[2] Zeichen";
            return $s;
        case 'long': return $s;
        case 'email':
            if (!filter_var($s, FILTER_VALIDATE_EMAIL)) $problem = "„{$s}“ ist keine E-Mail-Adresse";
            return $s;
        case 'date':
            $d = im_date($raw);
            if ($d === false) $problem = "„{$s}“ ist kein Datum (erwartet TT.MM.JJJJ oder JJJJ-MM-TT)";
            return $d ?: null;
        case 'time':
            $t = im_time($raw);
            if ($t === false) $problem = "„{$s}“ ist keine Uhrzeit (erwartet HH:MM)";
            return $t ?: null;
        case 'int':
            if (preg_match('/^\d{1,3}([. ]\d{3})+$/', $s)) $s = preg_replace('/[. ]/', '', $s); // 12.345 km
            elseif (preg_match('/^(\d+)[.,]0+$/', $s, $m)) $s = $m[1];
            if (!preg_match('/^\d{1,9}$/', $s)) { $problem = "„{$s}“ ist keine ganze Zahl"; return null; }
            return (int) $s;
        case 'bool':
            $n = im_norm($s);
            if (in_array($n, ['ja', 'j', 'x', '1', 'true', 'wahr', 'yes', 'y'], true)) return 1;
            if (in_array($n, ['nein', 'n', '0', 'false', 'falsch', 'no', '-'], true)) return 0;
            $problem = "„{$s}“ ist weder ja noch nein";
            return null;
        case 'enum':
            $n = im_norm($s);
            foreach ($f[2] as $k => $label) if ($n === im_norm($k) || $n === im_norm($label)) return $k;
            foreach ($f['alias'] ?? [] as $word => $k) if ($n === im_norm($word)) return $k;
            $problem = "„{$s}“ ist nicht erlaubt (" . implode(', ', $f[2]) . ')';
            return null;
    }
    return $s;
}

// ---------- Nachschlagen ----------

// Welche Personen der Benutzer sieht (wie mb_scope in mitglieder.php)
function im_person_scope(array $user): string {
    if (!empty($user['driver'])) return "p.division = 'aktiv'"; // Fahrer (im_driver_user)
    $club = im_has($user, 'mitglieder');
    $service = im_has($user, 'personal');
    if ($club && $service) return '1';
    $or = [];
    if ($club) $or[] = "p.club_kind <> ''";
    if ($service) $or[] = "p.division <> ''";
    if (im_has($user, 'jugend')) $or[] = "p.division IN ('kinder', 'jugend')";
    return $or ? '(' . implode(' OR ', $or) . ')' : '0';
}

// [id oder null, Problem oder null]; mit Geburtsdatum gewinnt der genaue Treffer, ohne gespeichertes Geburtsdatum passt jeder
function im_find_person(string $first, string $last, ?string $birth, array $user): array {
    $q = db()->prepare('SELECT p.id, p.birth_date FROM mb_people p WHERE ' . im_person_scope($user) . ' AND p.first_name = ? AND p.last_name = ?');
    $q->execute([$first, $last]);
    $all = $q->fetchAll();
    if ($birth) {
        $exact = array_filter($all, fn($p) => $p['birth_date'] === $birth);
        $all = $exact ?: array_filter($all, fn($p) => $p['birth_date'] === null);
    }
    if (count($all) > 1) return [null, "„$first $last“ gibt es mehrmals in der Kartei" . ($birth ? '' : ' (Geburtsdatum angeben)')];
    return [$all ? (int) reset($all)['id'] : null, null];
}

// Eine Person aus „Vorname Nachname“ oder „Nachname, Vorname“
function im_find_person_name(string $name, array $user): array {
    if (str_contains($name, ',')) [$last, $first] = array_map('trim', explode(',', $name, 2));
    else {
        $parts = preg_split('/\s+/', $name);
        if (count($parts) < 2) return [null, "„$name“: bitte Vor- und Nachnamen angeben"];
        $last = array_pop($parts);
        $first = implode(' ', $parts);
    }
    [$id, $problem] = im_find_person($first, $last, null, $user);
    if (!$id && !$problem && !str_contains($name, ',')) [$id, $problem] = im_find_person($last, $first, null, $user); // „Nachname Vorname“
    return [$id, $problem];
}

function im_path(string $path): array {
    $split = fn(string $re) => array_values(array_filter(array_map('trim', preg_split($re, $path)), fn($p) => $p !== ''));
    if (preg_match('/[›»]/u', $path)) return $split('/\s*[›»]\s*/u'); // so schreibt es der Export; „/“ kann dann im Namen stehen
    $q = db()->prepare('SELECT 1 FROM gw_locations WHERE parent_id IS NULL AND name = ?');
    $q->execute([trim($path)]);
    return $q->fetchColumn() ? [trim($path)] : $split('/\s*(?:>|\/|\\\\)\s*/u');
}

// Standort zum Pfad: [id des tiefsten vorhandenen, fehlende Namen]; Vergleich ohne Groß-/Kleinschreibung
function im_find_location(array $parts): array {
    $q = db()->prepare('SELECT id FROM gw_locations WHERE parent_id <=> ? AND name = ? ORDER BY id LIMIT 1');
    $id = null;
    foreach ($parts as $i => $name) {
        $q->execute([$id, $name]);
        $next = $q->fetchColumn();
        if ($next === false) return [$id, array_slice($parts, $i)];
        $id = (int) $next;
    }
    return [$id, []];
}

function im_location_label(?int $id): string {
    $names = [];
    $q = db()->prepare('SELECT parent_id, name FROM gw_locations WHERE id = ?');
    for ($n = 0; $id && $n < 20; $n++) {
        $q->execute([$id]);
        $l = $q->fetch();
        if (!$l) break;
        array_unshift($names, $l['name']);
        $id = $l['parent_id'] ? (int) $l['parent_id'] : null;
    }
    return implode(' › ', $names);
}

// Gerät zu Name, Seriennummer und ggf. Standort: [id oder null, Problem oder null]
function im_find_item(array $v): array {
    $db = db();
    if ($v['seriennummer'] ?? null) {
        $q = $db->prepare("SELECT id FROM gw_items WHERE serial = ? AND status <> 'ausgemustert'");
        $q->execute([$v['seriennummer']]);
        $ids = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) === 1) return [(int) $ids[0], null];
        if (count($ids) > 1) return [null, "Seriennummer „{$v['seriennummer']}“ gibt es mehrmals"];
    }
    $q = $db->prepare('SELECT id, location_id FROM gw_items WHERE name = ? ORDER BY status = \'ausgemustert\', id');
    $q->execute([$v['geraet']]);
    $all = $q->fetchAll();
    if (($v['standort'] ?? null) && $all) {
        [$loc, $missing] = im_find_location(im_path($v['standort']));
        $all = $missing ? [] : array_values(array_filter($all, fn($i) => (int) $i['location_id'] === $loc));
    }
    if (!$all) return [null, "Gerät „{$v['geraet']}“ gibt es nicht" . (($v['standort'] ?? null) ? " am Standort „{$v['standort']}“" : '')];
    if (count($all) > 1) return [null, "Gerät „{$v['geraet']}“ gibt es mehrmals: bitte Seriennummer oder Standort angeben"];
    return [(int) $all[0]['id'], null];
}

// ---------- Zuordnung über die ID aus dem Export ----------
// Hat die Datei eine Spalte „ID“, ordnet nur sie zu: mit ID genau dieser Datensatz (ergänzen), leer = neu anlegen, ohne Abgleich über Namen.
// Geräte und Standorte haben ihren QR-Code als ID, Prüfungen ihre Prüfnummer, alles andere die Nummer in der Datenbank.

function im_code_id(string $target, ?string $code): ?int {
    if ($code === null) return null;
    $q = db()->prepare('SELECT target_id FROM gw_codes WHERE code = ? AND target = ?');
    $q->execute([strtoupper(trim($code)), $target]);
    return ($id = $q->fetchColumn()) === false ? null : (int) $id;
}

// Arten der Akte, die der Benutzer sieht und einträgt (wie im Export)
function im_akte_kinds(array $user): array {
    return array_merge(im_has($user, 'mitglieder') ? IM_CLUB_KINDS : [], im_has($user, 'personal') ? ['course', 'rank', 'function', 'honor', 'test', 'g26', 'load_test', 'drill', 'driver'] : []);
}

// Datensatz zur ID, nur was der Benutzer auch exportieren könnte; null = gibt es nicht
function im_find_id(string $area, string $id, array $user): ?int {
    $num = ctype_digit($id) ? (int) $id : 0;
    $one = function (string $sql, array $p): ?int { $q = db()->prepare($sql); $q->execute($p); return ($x = $q->fetchColumn()) === false ? null : (int) $x; };
    $kinds = im_akte_kinds($user);
    return match ($area) {
        'personen' => $one('SELECT p.id FROM mb_people p WHERE ' . im_person_scope($user) . ' AND p.id = ?', [$num]),
        'akte' => $kinds ? $one('SELECT e.id FROM mb_entries e JOIN mb_people p ON p.id = e.person_id WHERE ' . im_person_scope($user) . " AND e.kind IN ('" . implode("','", $kinds) . "') AND e.id = ?", [$num]) : null,
        'standorte' => im_code_id('location', $id),
        'geraete' => im_code_id('item', $id),
        'pruefungen' => $one('SELECT id FROM gw_inspections WHERE number = ? AND location_id IS NULL ORDER BY version DESC LIMIT 1', [$id]),
        'maengel' => $one('SELECT id FROM gw_defects WHERE id = ? AND item_id IS NOT NULL', [$num]),
        'einsaetze' => $one('SELECT id FROM ez_incidents WHERE id = ?', [$num]),
        'fahrten' => $one('SELECT id FROM fz_trips WHERE id = ?', [$num]),
        'termine' => $one('SELECT id FROM tm_dates WHERE id = ?', [$num]),
        default => null,
    };
}

// Was „ergänzen“ an einem vorhandenen Datensatz ändern würde: die Bezeichnungen der Felder. Verglichen wird mit dem Export dieses
// Datensatzes, in der Form der Datei; leere Zellen ändern nichts. Verweise (Person, Gerät, Fahrer, Fahrzeuge) über das, was sie meinen;
// steht ein Verweis in der Zelle wie im Export, bleibt er, wie er ist (gleich lautende Fahrzeuge oder Fahrer, „/“ im Standortnamen).
// $suspect: die Zeile passt in keinem Merkmal zum Datensatz (ID aus einer fremden Liste?).
function im_changes(string $area, array &$v, int $id, array $user, ?bool &$suspect = null): array {
    $suspect = false;
    $cur = im_export_rows($area, $user, $id)[0] ?? null;
    if (!$cur) return [];
    $fields = im_areas()[$area]['fields'];
    // der gespeicherte Wert so, wie er aus der Datei zurückkäme (Leerraum, Datum, Auswahlwerte)
    $same = fn(array $f, mixed $x) => im_format($f, im_value($f, im_format($f, $x), $problem));
    $keep = fn(string $k) => $v[$k] !== null && ($cur[$k] ?? null) !== null && im_norm(im_format($fields[$k], $v[$k])) === im_norm($same($fields[$k], $cur[$k]));
    if ($area === 'fahrten') {
        if ($keep('fahrzeug')) $v['_vehicle'] = $cur['_vehicle'];
        if ($keep('fahrer')) $v['_driver'] = $cur['_driver'];
    }
    if ($area === 'einsaetze' && $keep('fahrzeuge')) $v['_vehicles'] = $cur['_vehicles'];
    if ($area === 'geraete' && $keep('standort')) $v['_same_location'] = true;
    $changed = [];
    $refs = ['akte' => ['_person' => 'Person'], 'maengel' => ['_item' => 'Gerät'], 'fahrten' => ['_vehicle' => 'Fahrzeug', '_driver' => 'Fahrer'], 'einsaetze' => ['_vehicles' => 'Fahrzeuge']][$area] ?? [];
    foreach ($refs as $k => $label) {
        $a = $v[$k] ?? null;
        if (is_array($a)) { $a = array_values(array_unique($a)); sort($a); }
        $given = match ($k) { '_driver' => $v['fahrer'] !== null && $a, '_vehicles' => $v['fahrzeuge'] !== null, default => true };
        if ($given && $a != ($cur[$k] ?? null)) $changed[$k] = $label;
    }
    $skip = ['id', 'person_id', 'vorname', 'nachname', 'geburtsdatum', 'geraet_id', 'geraet', 'seriennummer', 'fahrzeug', 'fahrer', 'fahrzeuge'];
    if (!isset($refs['_person'])) $skip = array_diff($skip, ['vorname', 'nachname', 'geburtsdatum']);
    if (!isset($refs['_item'])) $skip = array_diff($skip, ['seriennummer']);
    if ($area === 'maengel') $skip[] = 'standort';
    if (!empty($v['_same_path'])) $skip[] = 'pfad';
    if (!empty($v['_same_location'])) $skip[] = 'standort';
    foreach ($fields as $k => $f) {
        if (in_array($k, $skip, true) || $v[$k] === null || !array_key_exists($k, $cur)) continue;
        $a = im_format($f, $v[$k]);
        $b = $same($f, $cur[$k]);
        if ($k === 'pfad') { $a = implode(' › ', im_path($a)); $b = implode(' › ', im_path($b)); } // eigener Name: auch Groß-/Kleinschreibung zählt
        if (in_array($k, ['standort', 'kategorie'], true)) { $a = im_norm(implode('/', im_path($a))); $b = im_norm(implode('/', im_path($b))); } // Verweise
        // Excel macht aus „01067“ oder „0871123“ eine Zahl ohne führende Null: gilt als unverändert und wird nicht überschrieben
        if ($f[1] === 'text' && ctype_digit($a) && $b !== $a && ltrim($b, '0') === ltrim($a, '0')) { $v[$k] = null; continue; }
        if ($a !== $b) $changed[$k] = $f[0];
    }
    // Merkmale, an denen man den Datensatz erkennt: ändern sich alle, gehört die ID wohl zu etwas anderem
    $ident = ['personen' => ['vorname', 'nachname'], 'akte' => ['_person', 'art'], 'maengel' => ['_item', 'beschreibung'], 'einsaetze' => ['datum', 'stichwort'],
        'fahrten' => ['_vehicle', 'datum'], 'termine' => ['datum', 'titel']][$area] ?? [];
    $suspect = $ident && !array_diff($ident, array_keys($changed));
    return array_values($changed);
}

function im_vehicle(string $s): ?array {
    foreach (db()->query('SELECT id, slug, short FROM fz_vehicles ORDER BY archived, sort')->fetchAll() as $car) {
        if (im_norm($s) === im_norm($car['short']) || im_norm($s) === im_norm($car['slug'])) return $car;
    }
    return null;
}

// Katalogart je Art der Akte (mb_entries.kind => mb_catalog.kind)
const IM_CATALOG = ['course' => 'course', 'rank' => 'rank', 'test' => 'test_level', 'honor' => 'honor'];
const IM_CLUB_KINDS = ['club_office', 'club_honor'];

function im_catalog_id(string $kind, string $name): ?int {
    $q = db()->prepare('SELECT id FROM mb_catalog WHERE kind = ? AND (name = ? OR (short <> \'\' AND short = ?)) LIMIT 1');
    $q->execute([$kind, $name, $name]);
    $id = $q->fetchColumn();
    return $id === false ? null : (int) $id;
}

// ---------- Prüfen ----------
// Je Bereich: prüft die schon umgewandelten Werte $v gegen den Bestand, ergänzt Zuordnungen (Schlüssel mit _), sammelt Meldungen
// [Stufe fehler|warnung|hinweis, Text] und gibt die id des vorhandenen Datensatzes zurück (oder null).

// $strict: die Datei hat eine Spalte „ID“, $byId ist der Datensatz dazu (null = neu anlegen); der Rückgabewert (Treffer über die Namen)
// zählt dann nicht, außer bei Standorten ohne ID (ihr Pfad ist eindeutig).
function im_check_area(string $area, array &$v, array $user, array &$m, bool $strict = false, ?int $byId = null): ?int {
    $db = db();
    $err = function (string $t) use (&$m) { $m[] = ['fehler', $t]; };
    $warn = function (string $t) use (&$m) { $m[] = ['warnung', $t]; };
    $note = function (string $t) use (&$m) { $m[] = ['hinweis', $t]; };
    $today = date('Y-m-d');
    // Gerät zu Prüfung oder Mangel: die Geräte-ID gilt vor Name, Seriennummer und Standort
    $findItem = function () use (&$v, $err, $warn, $db): ?int {
        if ($v['geraet_id'] !== null) {
            $id = im_code_id('item', $v['geraet_id']);
            if (!$id) { $err("Geräte-ID „{$v['geraet_id']}“ gibt es nicht."); return null; }
            $q = $db->prepare('SELECT name FROM gw_items WHERE id = ?');
            $q->execute([$id]);
            $name = (string) $q->fetchColumn();
            if ($v['geraet'] !== null && im_norm($v['geraet']) !== im_norm($name)) $warn("Geräte-ID {$v['geraet_id']} ist „{$name}“, nicht „{$v['geraet']}“: es gilt die ID.");
            return $id;
        }
        if ($v['geraet'] === null) { $err('Gerät fehlt (Name oder Geräte-ID).'); return null; }
        [$item, $problem] = im_find_item($v);
        if (!$item) $err($problem);
        return $item;
    };
    switch ($area) {
        case 'personen':
            [$id, $problem] = $strict ? [$byId, null] : im_find_person($v['vorname'], $v['nachname'], $v['geburtsdatum'] ?? null, $user);
            if ($problem) $warn($problem . ': wird neu angelegt, wenn nicht übersprungen');
            if (($v['dienstgrad'] ?? null) !== null && !im_catalog_id('rank', $v['dienstgrad'])) $note("Dienstgrad „{$v['dienstgrad']}“ kommt neu in den Katalog.");
            // Wie beim Anlegen in der Kartei: ohne Zugehörigkeit, die der Anlegende sieht, wäre die Person für ihn gleich wieder verschwunden
            if (!$id && !(im_has($user, 'mitglieder') && im_has($user, 'personal')) && ($v['verein'] ?? null) === null && ($v['abteilung'] ?? null) === null)
                $err('Bitte Vereinsmitgliedschaft oder Abteilung angeben, sonst ist die Person für dich nicht sichtbar.');
            return $id;

        case 'akte':
            $kind = $v['art'];
            if (in_array($kind, IM_CLUB_KINDS, true) ? !im_has($user, 'mitglieder') : !im_has($user, 'personal')) { $err('Diese Art darfst du nicht eintragen.'); return null; }
            if ($v['person_id'] !== null) {
                $q = $db->prepare('SELECT p.id, p.first_name, p.last_name FROM mb_people p WHERE ' . im_person_scope($user) . ' AND p.id = ?');
                $q->execute([$v['person_id']]);
                $p = $q->fetch();
                if (!$p) { $err("Eine Person mit der Nummer {$v['person_id']} gibt es nicht (oder du siehst sie nicht)."); return null; }
                if (($v['vorname'] !== null && im_norm($v['vorname']) !== im_norm($p['first_name'])) || ($v['nachname'] !== null && im_norm($v['nachname']) !== im_norm($p['last_name'])))
                    $warn("Personen-ID {$v['person_id']} ist „{$p['first_name']} {$p['last_name']}“: es gilt die ID.");
                $person = (int) $p['id'];
            } else {
                if ($v['vorname'] === null || $v['nachname'] === null) { $err('Vor- und Nachname fehlen (oder die Personen-ID).'); return null; }
                [$person, $problem] = im_find_person($v['vorname'], $v['nachname'], $v['geburtsdatum'] ?? null, $user);
                if ($problem) { $err($problem); return null; }
                if (!$person) { $err("„{$v['vorname']} {$v['nachname']}“ steht nicht in der Kartei: zuerst die Personen importieren und übernehmen."); return null; }
            }
            $v['_person'] = $person;
            $v['_catalog'] = null;
            if (isset(IM_CATALOG[$kind])) {
                if (($v['bezeichnung'] ?? null) === null) { $err('Bezeichnung fehlt (Eintrag aus dem Katalog).'); return null; }
                $v['_catalog'] = im_catalog_id(IM_CATALOG[$kind], $v['bezeichnung']);
                if (!$v['_catalog']) $note("„{$v['bezeichnung']}“ kommt neu in den Katalog.");
            } elseif (($v['bezeichnung'] ?? null) === null && !in_array($kind, ['g26', 'load_test', 'drill', 'driver'], true)) $err('Bezeichnung fehlt.');
            if (in_array($kind, ['g26', 'load_test', 'drill'], true) && !($v['bis'] ?? null)) $warn('Ohne „gültig bis“ gibt es keine Erinnerung.');
            if (($v['von'] ?? null) && ($v['bis'] ?? null) && $v['bis'] < $v['von']) $err('„bis“ liegt vor „von“.');
            $q = $db->prepare('SELECT id FROM mb_entries WHERE person_id = ? AND kind = ? AND (catalog_id <=> ?) AND (? IS NOT NULL OR text = ?) AND date_from <=> ? LIMIT 1');
            $q->execute([$person, $kind, $v['_catalog'], $v['_catalog'], $v['bezeichnung'] ?? '', $v['von'] ?? null]);
            return ($id = $q->fetchColumn()) === false ? null : (int) $id;

        case 'standorte':
            $parts = im_path($v['pfad']);
            if (!$parts) { $err('Pfad ist leer.'); return null; }
            if (array_filter($parts, fn($p) => mb_strlen($p) > 120)) $err('Ein Name ist länger als 120 Zeichen.');
            if ($byId && $v['pfad'] === im_location_label($byId)) { $v['_same_path'] = true; return $byId; } // wie im Export: bleibt, wo er ist
            if ($byId) {
                // Umbenennen oder verschieben: nicht in sich selbst, und keinen gleichnamigen daneben
                [$parent, $missing] = im_find_location(array_slice($parts, 0, -1));
                $up = $db->prepare('SELECT parent_id FROM gw_locations WHERE id = ?');
                for ($x = $parent, $n = 0; $x && $n < 30; $n++) {
                    if ($x === $byId) { $err('Ein Standort kann nicht in sich selbst liegen.'); return $byId; }
                    $up->execute([$x]);
                    $x = ($y = $up->fetchColumn()) ? (int) $y : null;
                }
                if ($missing) $note('Legt mit an: ' . implode(' › ', $missing));
                else {
                    $q = $db->prepare('SELECT 1 FROM gw_locations WHERE parent_id <=> ? AND name = ? AND id <> ?');
                    $q->execute([$parent, end($parts), $byId]);
                    if ($q->fetchColumn()) $err('„' . implode(' › ', $parts) . '“ gibt es schon als anderen Standort.');
                }
                return $byId;
            }
            [$id, $missing] = im_find_location($parts);
            if (!$missing) return $id;
            if (count($missing) > 1) $note('Legt mit an: ' . implode(' › ', array_slice($missing, 0, -1)));
            return null;

        case 'geraete':
            if ($v['standort'] ?? null) {
                [$loc, $missing] = im_find_location(im_path($v['standort']));
                if ($missing) $note('Standort wird angelegt: ' . implode(' › ', $missing));
                $v['_location'] = $missing ? null : $loc;
            }
            if (($v['kategorie'] ?? null) !== null) {
                $q = $db->prepare('SELECT id FROM gw_categories WHERE name = ?');
                $q->execute([$v['kategorie']]);
                if ($q->fetchColumn() === false) $note("Kategorie „{$v['kategorie']}“ wird angelegt.");
            }
            if ($v['seriennummer'] ?? null) {
                $q = $db->prepare('SELECT id FROM gw_items WHERE serial = ? ORDER BY id LIMIT 1');
                $q->execute([$v['seriennummer']]);
                return ($id = $q->fetchColumn()) === false ? null : (int) $id;
            }
            if (($v['standort'] ?? null) && ($v['_location'] ?? null) === null) return null; // Standort neu: Gerät kann dort nicht schon liegen
            $q = $db->prepare("SELECT id FROM gw_items WHERE name = ? AND location_id <=> ? AND serial = '' ORDER BY id LIMIT 1");
            $q->execute([$v['name'], $v['_location'] ?? null]);
            return ($id = $q->fetchColumn()) === false ? null : (int) $id;

        case 'pruefungen':
            if (!($item = $findItem())) return null;
            $v['_item'] = $item;
            if ($byId) {
                $q = $db->prepare('SELECT 1 FROM gw_inspection_items WHERE inspection_id = ? AND item_id = ?');
                $q->execute([$byId, $item]);
                if (!$q->fetchColumn()) $err("Das Gerät steht nicht in der Prüfung {$v['id']}.");
                else $note('Prüfungen sind freigegeben und werden beim Import nicht geändert.');
            }
            $q = $db->prepare('SELECT id FROM gw_templates WHERE name = ?');
            $q->execute([$v['vorlage']]);
            $tpl = $q->fetchColumn();
            if ($tpl === false) { $err("Prüfvorlage „{$v['vorlage']}“ gibt es nicht (Inventur › Prüfungen › Prüfvorlagen)."); return null; }
            $v['_template'] = (int) $tpl;
            if ($v['datum'] > $today) $err('Das Prüfdatum liegt in der Zukunft.');
            $q = $db->prepare('SELECT x.id FROM gw_inspections x JOIN gw_inspection_items ii ON ii.inspection_id = x.id WHERE ii.item_id = ? AND x.template_id <=> ? AND x.performed_on = ? LIMIT 1');
            $q->execute([$item, $v['_template'], $v['datum']]);
            return ($id = $q->fetchColumn()) === false ? null : (int) $id;

        case 'maengel':
            if (!($item = $findItem())) return null;
            $v['_item'] = $item;
            if (($v['behoben_am'] ?? null) && ($v['gemeldet_am'] ?? null) && $v['behoben_am'] < $v['gemeldet_am']) $err('Behoben vor dem Melden?');
            if (($v['behebung'] ?? null) && !($v['behoben_am'] ?? null)) $warn('„Wie behoben“ ohne „Behoben am“: der Mangel bleibt offen.');
            $q = $db->prepare('SELECT id FROM gw_defects WHERE item_id = ? AND text = ? LIMIT 1');
            $q->execute([$item, $v['beschreibung']]);
            return ($id = $q->fetchColumn()) === false ? null : (int) $id;

        case 'einsaetze':
            if ($v['datum'] > $today) $err('Das Datum liegt in der Zukunft.');
            $v['_vehicles'] = [];
            foreach (array_filter(array_map('trim', preg_split('/[,;\/+]|\bund\b/u', $v['fahrzeuge'] ?? ''))) as $s) {
                $car = im_vehicle($s);
                if ($car) $v['_vehicles'][] = (int) $car['id'];
                else $err("Fahrzeug „{$s}“ gibt es nicht.");
            }
            $q = $db->prepare('SELECT id FROM ez_incidents WHERE date = ? AND keyword = ? LIMIT 1');
            $q->execute([$v['datum'], $v['stichwort']]);
            return ($id = $q->fetchColumn()) === false ? null : (int) $id;

        case 'fahrten':
            $car = im_vehicle($v['fahrzeug']);
            if (!$car) { $err("Fahrzeug „{$v['fahrzeug']}“ gibt es nicht."); return null; }
            $v['_vehicle'] = (int) $car['id'];
            if ($v['datum'] > $today) $err('Das Datum liegt in der Zukunft.');
            if ($v['km_ende'] < $v['km_start']) $err('Der km-Stand am Ende ist kleiner als am Anfang.');
            elseif ($v['km_ende'] - $v['km_start'] > 2000) $err('Mehr als 2.000 km auf einer Fahrt? Bitte die km-Stände prüfen.');
            $v['_driver'] = null;
            if ($v['fahrer'] ?? null) {
                [$v['_driver'], $problem] = im_find_person_name($v['fahrer'], $user);
                if (!$v['_driver']) $warn(($problem ?? "Fahrer „{$v['fahrer']}“ steht nicht in der Kartei") . ': Fahrt ohne Fahrer.');
            } else $warn('Ohne Fahrer.');
            $v['_incident'] = null;
            if ($v['anlass'] === 'einsatz') {
                $q = $db->prepare('SELECT i.id FROM ez_incidents i LEFT JOIN ez_incident_vehicles iv ON iv.incident_id = i.id AND iv.vehicle_id = ? WHERE i.date = ? ORDER BY iv.vehicle_id IS NULL');
                $q->execute([$v['_vehicle'], $v['datum']]);
                $ids = $q->fetchAll(PDO::FETCH_COLUMN);
                if (count($ids) === 1) { $v['_incident'] = (int) $ids[0]; $note('Wird dem Einsatz an diesem Tag zugeordnet.'); }
                elseif (count($ids) > 1) $warn('Mehrere Einsätze an diesem Tag: bitte die Fahrt danach im Einsatz zuordnen.');
            }
            $q = $db->prepare('SELECT id FROM fz_trips WHERE vehicle_id = ? AND date = ? AND km_start = ? LIMIT 1');
            $q->execute([$v['_vehicle'], $v['datum'], $v['km_start']]);
            return ($id = $q->fetchColumn()) === false ? null : (int) $id;

        case 'termine':
            $q = $db->prepare('SELECT id FROM tm_dates WHERE date = ? AND title = ? LIMIT 1');
            $q->execute([$v['datum'], $v['titel']]);
            return ($id = $q->fetchColumn()) === false ? null : (int) $id;
    }
    return null;
}

// Fahrer sucht jeder, der Fahrten importieren darf, wie die Fahrerauswahl im Fahrtenbuch nur im aktiven Dienst (für alte Fahrten
// auch schon Ausgeschiedene), nie unter Kindern, Jugend oder bloßen Vereinsmitgliedern
function im_driver_user(): array { return ['permissions' => [], 'driver' => true]; }

// Spaltennamen der Zeile auf die Felder des Bereichs abbilden (Schlüssel oder Bezeichnung, Groß-/Kleinschreibung egal)
function im_columns(string $area): array {
    $map = [];
    foreach (im_areas()[$area]['fields'] as $k => $f) {
        $map[im_norm($k)] = $map[im_norm($f[0])] = $k;
        foreach ($f['cols'] ?? [] as $c) $map[im_norm($c)] ??= $k;
    }
    return $map;
}

// Hat die Liste eine Spalte „ID“ (in irgendeiner Zeile)? Dann ordnet sie für alle Zeilen zu.
function im_has_id(string $area, array $rows): bool {
    $cols = im_columns($area);
    foreach ($rows as $row) foreach (array_keys(is_array($row) ? $row : []) as $k) if (($cols[im_norm((string) $k)] ?? null) === 'id') return true;
    return false;
}

// Prüft eine Zeile: ['v' => Werte, 'm' => Meldungen, 'match' => id oder null, 'state' => ok|warnung|dublette|fehler, 'strict', 'suspect'].
// $strict: Liste mit Spalte „ID“ (im_has_id); null = an dieser Zeile ablesen
function im_check_row(string $area, array $row, array $user, ?bool $strict = null): array {
    $fields = im_areas()[$area]['fields'];
    $cols = im_columns($area);
    $v = array_fill_keys(array_keys($fields), null);
    $m = $bad = [];
    $strict ??= im_has_id($area, [$row]); // Spalte „ID“ da: nur sie ordnet zu
    foreach ($row as $k => $raw) {
        $key = $cols[im_norm((string) $k)] ?? null;
        if ($key === null) continue;
        $v[$key] = im_value($fields[$key], $raw, $problem);
        if ($problem) $bad[$key] = true;
        if ($key === 'standort' && is_string($v[$key]) && im_norm($v[$key]) === 'ohnestandort') $v[$key] = null; // so steht es im Inventur-Export
        if ($problem) $m[] = ['fehler', "{$fields[$key][0]}: $problem"];
    }
    foreach ($fields as $k => $f) {
        if (!empty($f['req']) && $v[$k] === null && !isset($bad[$k])) $m[] = ['fehler', "{$f[0]} fehlt."];
        if (isset($f['can']) && $v[$k] !== null && !im_has($user, $f['can'])) $m[] = ['fehler', "{$f[0]}: darfst du nicht eintragen."];
    }
    $match = null;
    $changes = [];
    $suspect = false;
    $failed = function () use (&$m): bool { return (bool) array_filter($m, fn($x) => $x[0] === 'fehler'); };
    if (!$failed()) {
        $byId = $strict && $v['id'] !== null ? im_find_id($area, $v['id'], $user) : null;
        if ($strict && $v['id'] !== null && !$byId) $m[] = ['fehler', "ID „{$v['id']}“ gibt es nicht" . ($area === 'personen' || $area === 'akte' ? ' (oder du siehst den Datensatz nicht)' : '') . '. Für einen neuen Datensatz die ID leer lassen.'];
        else {
            $checkUser = $area === 'fahrten' ? im_driver_user() : $user;
            $found = im_check_area($area, $v, $checkUser, $m, $strict, $byId);
            $match = !$strict || ($area === 'standorte' && $v['id'] === null) ? $found : $byId;
            // Mit ID: geändert wird, was abweicht; ist nichts anders, ist die Zeile „schon vorhanden“
            if ($strict && $match && !$failed() && !empty(im_areas()[$area]['merge'])) {
                $changes = im_changes($area, $v, $match, $checkUser, $suspect);
                if ($suspect) $m[] = ['warnung', "Die Zeile passt in keinem Merkmal zum Datensatz mit der ID {$v['id']}: stimmt die ID? Übernommen wird sie nur, wenn du „ergänzen“ wählst."];
                if ($changes) $m[] = ['hinweis', 'Ändert: ' . implode(', ', $changes) . '.'];
            }
        }
    }
    $levels = array_column($m, 0);
    $state = in_array('fehler', $levels, true) ? 'fehler' : ($match && !$changes ? 'dublette' : (in_array('warnung', $levels, true) ? 'warnung' : 'ok'));
    return ['v' => $v, 'm' => $m, 'match' => $match, 'state' => $state, 'strict' => $strict, 'suspect' => $suspect];
}

// Schlüssel, an dem doppelte Zeilen innerhalb einer Liste erkannt werden
function im_row_key(string $area, array $v, bool $strict = false): ?string {
    // Mit Spalte „ID“: doppelt ist dieselbe ID (bei Prüfungen dasselbe Gerät im selben Bericht); ohne ID ist jede Zeile neu
    if ($strict && ($v['id'] !== null || $area !== 'standorte')) return $v['id'] === null ? null : 'id|' . im_norm($v['id']) . ($area === 'pruefungen' ? '|' . ($v['_item'] ?? '') : '');
    $k = match ($area) {
        'personen' => [$v['vorname'], $v['nachname'], $v['geburtsdatum']],
        'akte' => [$v['_person'] ?? $v['vorname'] . ' ' . $v['nachname'], $v['art'], $v['bezeichnung'], $v['von']],
        'standorte' => [implode('/', im_path((string) $v['pfad']))],
        'geraete' => $v['seriennummer'] ? [$v['seriennummer']] : [$v['name'], $v['standort']],
        'pruefungen' => [$v['_item'] ?? $v['geraet'] . '|' . $v['seriennummer'], $v['vorlage'], $v['datum']],
        'maengel' => [$v['_item'] ?? $v['geraet'] . '|' . $v['seriennummer'], $v['beschreibung']],
        'einsaetze' => [$v['datum'], $v['stichwort']],
        'fahrten' => [$v['fahrzeug'], $v['datum'], $v['km_start']],
        'termine' => [$v['datum'], $v['titel']],
        default => null,
    };
    return $k === null ? null : im_norm(implode('|', array_map('strval', $k)));
}

// Probelauf über alle Zeilen: [['nr', 'v', 'm', 'match', 'state'], …] plus Spalten, die nicht übernommen werden
function im_check_rows(string $area, array $rows, array $user): array {
    $cols = im_columns($area);
    $seen = [];
    $unknown = [];
    $out = [];
    $strict = im_has_id($area, $rows);
    foreach (array_values($rows) as $i => $row) {
        if (!is_array($row)) $row = [];
        $nr = (int) ($row['_zeile'] ?? $i + 1);
        unset($row['_zeile']);
        foreach (array_keys($row) as $k) if (!isset($cols[im_norm((string) $k)])) $unknown[(string) $k] = true;
        $c = im_check_row($area, $row, $user, $strict) + ['nr' => $nr, 'raw' => $row];
        $key = im_row_key($area, $c['v'], $c['strict']);
        if ($key !== null && isset($seen[$key])) {
            $c['m'][] = ['warnung', "Steht schon in Zeile {$seen[$key]} dieser Liste."];
            if ($c['state'] !== 'fehler') $c['state'] = 'dublette'; // „Schon vorhanden“: wird übersprungen (im_default_action), wie beim Übernehmen
        } elseif ($key !== null && $c['state'] !== 'fehler') $seen[$key] = $nr;
        $out[] = $c;
    }
    return ['rows' => $out, 'unknown' => array_keys($unknown)];
}

// Mit Treffer und Änderungen (Zuordnung über die ID) ergänzen, sonst neu; Fehler und schon Vorhandenes überspringen
function im_default_action(string $state, ?int $match = null, bool $suspect = false): string {
    return in_array($state, ['fehler', 'dublette'], true) || $suspect ? 'ueberspringen' : ($match ? 'ergaenzen' : 'neu');
}

// ---------- Stapel ----------

// Rohdaten (die Zeilen wie aus der Datei) abgeschlossener Stapel nach 30 Tagen löschen; bei verworfenen und zurückgenommenen auch
// das Protokoll. Übernommene behalten das Protokoll, damit Zurücknehmen weiter geht.
function im_expire_rows(): void {
    db()->exec("UPDATE im_rows r JOIN im_batches b ON b.id = r.batch_id SET r.data = '{}', r.log = IF(b.status = 'uebernommen', r.log, NULL)
        WHERE b.status <> 'offen' AND b.done_at < NOW() - INTERVAL 30 DAY AND (JSON_LENGTH(r.data) > 0 OR (b.status <> 'uebernommen' AND r.log IS NOT NULL))");
}

// Kinder, Jugendliche und G 26 (Gesundheitsdaten) nicht über MCP (das Sprachmodell läuft bei einem Anbieter außerhalb der EU):
// die Zeilennummern, die das betrifft. Sie gehen nur über den Datei-Import in FIREWARE.
function im_mcp_blocked(string $area, array $rows, array $user): array {
    if (!in_array($area, ['personen', 'akte'], true)) return [];
    $adult = date('Y-m-d', strtotime('-18 years'));
    $youth = db()->prepare("SELECT 1 FROM mb_people WHERE first_name = ? AND last_name = ? AND (division IN ('kinder', 'jugend') OR birth_date > ?) LIMIT 1");
    $youthId = db()->prepare("SELECT 1 FROM mb_people WHERE id = ? AND (division IN ('kinder', 'jugend') OR birth_date > ?)");
    $out = [];
    foreach (im_check_rows($area, $rows, $user)['rows'] as $r) {
        $v = $r['v'];
        $minor = in_array($v['abteilung'] ?? null, ['kinder', 'jugend'], true) || ($v['geburtsdatum'] && $v['geburtsdatum'] > $adult);
        if (!$minor && $area === 'akte' && $v['vorname'] !== null && $v['nachname'] !== null) {
            $youth->execute([$v['vorname'], $v['nachname'], $adult]);
            $minor = (bool) $youth->fetchColumn();
        }
        // Personen über ihre Nummer: in der Kartei die ID; in der Akte die Personen-ID und die Person hinter der Eintrags-ID (und deren Art)
        $pids = [];
        if ($area === 'personen' && $v['id'] !== null && ctype_digit($v['id'])) $pids[] = (int) $v['id'];
        if ($area === 'akte') {
            if ($v['person_id']) $pids[] = $v['person_id'];
            if ($v['id'] !== null && ctype_digit($v['id']) && ($e = db()->query('SELECT person_id, kind, fit FROM mb_entries WHERE id = ' . (int) $v['id'])->fetch())) {
                $pids[] = (int) $e['person_id'];
                if ($e['kind'] === 'g26' || $e['fit'] !== null) $minor = true; // Gesundheitsdaten: wie G 26 in der Zeile
            }
        }
        foreach ($pids as $pid) if (!$minor) {
            $youthId->execute([$pid, $adult]);
            $minor = (bool) $youthId->fetchColumn();
        }
        if ($minor || ($area === 'akte' && ($v['art'] === 'g26' || ($v['tauglich'] ?? null) !== null))) $out[] = $r['nr'];
    }
    return $out;
}

function im_create(string $area, string $title, string $source, array $rows, array $user): array {
    if (!im_can($area, $user)) throw new InvalidArgumentException("Für den Bereich „{$area}“ fehlt dir das Recht.");
    if (!$rows) throw new InvalidArgumentException('Keine Zeilen.');
    if (count($rows) > IM_MAX_ROWS) throw new InvalidArgumentException('Höchstens ' . IM_MAX_ROWS . ' Zeilen je Stapel.');
    im_expire_rows();
    $check = im_check_rows($area, $rows, $user);
    $db = db();
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO im_batches (area, title, source, created_by) VALUES (?, ?, ?, ?)')
            ->execute([$area, mb_substr(trim($title) ?: im_areas()[$area]['name'] . ' vom ' . date('d.m.Y'), 0, 160), mb_substr(trim($source), 0, 255), $user['id']]);
        $id = (int) $db->lastInsertId();
        $q = $db->prepare('INSERT INTO im_rows (batch_id, nr, data, state, messages, match_id, action) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($check['rows'] as $r) {
            $q->execute([$id, $r['nr'], json_encode($r['raw'], JSON_UNESCAPED_UNICODE), $r['state'], json_encode($r['m'], JSON_UNESCAPED_UNICODE), $r['match'], im_default_action($r['state'], $r['match'], $r['suspect'])]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return ['id' => $id, 'check' => $check];
}

function im_batch(int $id): ?array {
    $q = db()->prepare('SELECT b.*, u.name AS creator, u.email AS creator_email, d.name AS doer FROM im_batches b LEFT JOIN users u ON u.id = b.created_by LEFT JOIN users d ON d.id = b.done_by WHERE b.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function im_rows(int $batch): array {
    $q = db()->prepare('SELECT * FROM im_rows WHERE batch_id = ? ORDER BY nr, id');
    $q->execute([$batch]);
    return array_map(function ($r) {
        $r['data'] = json_decode($r['data'], true) ?: [];
        $r['messages'] = json_decode($r['messages'], true) ?: [];
        $r['log'] = $r['log'] ? json_decode($r['log'], true) : null;
        return $r;
    }, $q->fetchAll());
}

function im_counts(int $batch): array {
    $q = db()->prepare('SELECT state, COUNT(*) FROM im_rows WHERE batch_id = ? GROUP BY state');
    $q->execute([$batch]);
    return array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR)) + array_fill_keys(array_keys(IM_STATES), 0);
}

// Offenen Stapel neu prüfen (der Bestand kann sich geändert haben, z. B. Personen inzwischen übernommen)
function im_recheck(int $batch, array $user): void {
    $b = im_batch($batch);
    if (!$b || $b['status'] !== 'offen') return;
    $rows = im_rows($batch);
    $check = im_check_rows($b['area'], array_map(fn($r) => $r['data'] + ['_zeile' => $r['nr']], $rows), $user);
    $q = db()->prepare('UPDATE im_rows SET state = ?, messages = ?, match_id = ?, action = ? WHERE id = ?');
    foreach ($rows as $i => $r) {
        $c = $check['rows'][$i];
        $action = $r['action'];
        // Eigene Wahl bleibt, solange sie noch geht; Fehler werden immer übersprungen
        if ($c['state'] === 'fehler' || ($action === 'ergaenzen' && !$c['match'])) $action = 'ueberspringen';
        elseif ($r['state'] !== $c['state'] || (int) $r['match_id'] !== (int) $c['match']) $action = im_default_action($c['state'], $c['match'], $c['suspect']);
        $q->execute([$c['state'], json_encode($c['m'], JSON_UNESCAPED_UNICODE), $c['match'], $action, $r['id']]);
    }
}

function im_set_action(int $rowId, int $batchId, string $action): ?string {
    $q = db()->prepare('SELECT r.state, r.match_id, b.status, b.area FROM im_rows r JOIN im_batches b ON b.id = r.batch_id WHERE r.id = ? AND r.batch_id = ?');
    $q->execute([$rowId, $batchId]);
    $r = $q->fetch();
    if (!$r || $r['status'] !== 'offen') return 'Der Stapel ist nicht mehr offen.';
    if (!isset(IM_ACTIONS[$action])) return 'Unbekannte Aktion.';
    if ($r['state'] === 'fehler' && $action !== 'ueberspringen') return 'Zeilen mit Fehler werden übersprungen.';
    if ($action === 'ergaenzen' && (!$r['match_id'] || empty(im_areas()[$r['area']]['merge']))) return 'Hier lässt sich nichts ergänzen.';
    db()->prepare('UPDATE im_rows SET action = ? WHERE id = ?')->execute([$action, $rowId]);
    return null;
}

function im_discard(int $batch, array $user): ?string {
    $q = db()->prepare("UPDATE im_batches SET status = 'verworfen', done_by = ?, done_at = NOW() WHERE id = ? AND status = 'offen'");
    $q->execute([$user['id'], $batch]);
    return $q->rowCount() ? null : 'Der Stapel ist nicht mehr offen.';
}

// ---------- Übernehmen ----------
// Jede Änderung kommt als Eintrag ins Protokoll der Zeile: ['t' => Tabelle, 'k' => [Spalte => Wert], 'neu' => true] oder
// ['t', 'k', 'vorher' => [...], 'nachher' => [...]]. Rückgängig geht es rückwärts durch.

function im_insert(string $table, array $f, array &$log, string $key = 'id'): int {
    db()->prepare("INSERT INTO $table (" . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    $id = (int) db()->lastInsertId();
    $log[] = ['t' => $table, 'k' => $key === 'id' ? ['id' => $id] : array_intersect_key($f, array_flip(explode(',', $key))), 'neu' => true];
    return $id;
}

// Ändert nur, was abweicht; protokolliert vorher/nachher
function im_update(string $table, array $k, array $f, array &$log): void {
    $where = implode(' AND ', array_map(fn($c) => "$c = ?", array_keys($k)));
    $q = db()->prepare('SELECT ' . implode(', ', array_keys($f)) . " FROM $table WHERE $where FOR UPDATE");
    $q->execute(array_values($k));
    $old = $q->fetch();
    if (!$old) return;
    $diff = array_filter($f, fn($val, $c) => (string) $old[$c] !== (string) $val || ($old[$c] === null) !== ($val === null), ARRAY_FILTER_USE_BOTH);
    if (!$diff) return;
    db()->prepare("UPDATE $table SET " . implode(', ', array_map(fn($c) => "$c = ?", array_keys($diff))) . " WHERE $where")->execute([...array_values($diff), ...array_values($k)]);
    $log[] = ['t' => $table, 'k' => $k, 'vorher' => array_intersect_key($old, $diff), 'nachher' => $diff];
}

// Löscht eine Zeile; Rückgängig legt sie wieder an
function im_delete(string $table, array $k, array &$log): void {
    $where = implode(' AND ', array_map(fn($c) => "$c = ?", array_keys($k)));
    $q = db()->prepare("SELECT * FROM $table WHERE $where FOR UPDATE");
    $q->execute(array_values($k));
    if (!($old = $q->fetch())) return;
    db()->prepare("DELETE FROM $table WHERE $where")->execute(array_values($k));
    $log[] = ['t' => $table, 'k' => $k, 'weg' => $old];
}

function im_code(string $target, int $id, array &$log): void {
    $q = db()->prepare('INSERT IGNORE INTO gw_codes (code, target, target_id) VALUES (?, ?, ?)');
    do {
        $code = '';
        for ($i = 0; $i < 8; $i++) $code .= IM_CODE_CHARS[random_int(0, strlen(IM_CODE_CHARS) - 1)];
        $q->execute([$code, $target, $id]);
    } while ($q->rowCount() === 0);
    $log[] = ['t' => 'gw_codes', 'k' => ['code' => $code], 'neu' => true];
}

// Pfad bis zum Ende anlegen, wo er fehlt; gibt die id des letzten Standorts zurück
function im_make_location(array $parts, array &$log, string $description = ''): ?int {
    [$id, $missing] = im_find_location($parts);
    foreach ($missing as $i => $name) {
        $q = db()->prepare('SELECT COALESCE(MAX(sort), 0) + 1 FROM gw_locations WHERE parent_id <=> ?');
        $q->execute([$id]);
        $id = im_insert('gw_locations', ['parent_id' => $id, 'name' => mb_substr($name, 0, 120), 'description' => $i === count($missing) - 1 ? $description : '', 'sort' => (int) $q->fetchColumn()], $log);
        im_code('location', $id, $log);
    }
    return $id;
}

function im_refresh_item(int $item, array &$log): void {
    $q = db()->prepare('SELECT MAX(unready) AS unready, COUNT(*) AS n FROM gw_defects WHERE item_id = ? AND resolved_at IS NULL');
    $q->execute([$item]);
    $d = $q->fetch();
    $q = db()->prepare('SELECT status FROM gw_items WHERE id = ?');
    $q->execute([$item]);
    if ($q->fetchColumn() === 'ausgemustert') return;
    im_update('gw_items', ['id' => $item], ['status' => !$d['n'] ? 'ok' : ($d['unready'] ? 'defekt' : 'mangel')], $log);
}

function im_apply_row(string $area, array $v, string $action, ?int $match, array $user, array &$log): void {
    $db = db();
    $cols = fn(array $keys) => array_combine(array_map(fn($k) => im_areas()[$area]['fields'][$k]['col'], $keys), array_map(fn($k) => $v[$k], $keys));
    switch ($area) {
        case 'personen':
            $given = array_keys(array_filter($v, fn($x, $k) => $x !== null && isset(im_areas()[$area]['fields'][$k]['col']), ARRAY_FILTER_USE_BOTH));
            $f = $cols($given);
            if ($action === 'ergaenzen') im_update('mb_people', ['id' => $person = $match], $f, $log);
            else $person = im_insert('mb_people', $f + ['notes' => ''], $log);
            // Dienstgrad als Eintrag der Akte, wenn die Person ihn noch nicht hat
            if (($v['dienstgrad'] ?? null) !== null) {
                $rank = im_catalog_id('rank', $v['dienstgrad']) ?? im_insert('mb_catalog', ['kind' => 'rank', 'name' => $v['dienstgrad'], 'sort' => 999], $log);
                $q = $db->prepare("SELECT 1 FROM mb_entries WHERE person_id = ? AND kind = 'rank' AND catalog_id = ?");
                $q->execute([$person, $rank]);
                if (!$q->fetchColumn()) im_insert('mb_entries', ['person_id' => $person, 'kind' => 'rank', 'catalog_id' => $rank], $log);
            }
            return;

        case 'akte':
            $catalog = $v['_catalog'];
            if (isset(IM_CATALOG[$v['art']]) && !$catalog) {
                $catalog = im_catalog_id(IM_CATALOG[$v['art']], $v['bezeichnung']) // in diesem Stapel schon angelegt
                    ?? im_insert('mb_catalog', ['kind' => IM_CATALOG[$v['art']], 'name' => $v['bezeichnung'], 'sort' => 999], $log);
            }
            if ($action === 'ergaenzen') {
                $f = ['person_id' => $v['_person'], 'kind' => $v['art']] + array_filter(['date_from' => $v['von'], 'date_to' => $v['bis'], 'place' => $v['ort'],
                    'fit' => $v['art'] === 'g26' ? $v['tauglich'] : null], fn($x) => $x !== null);
                if ($v['bezeichnung'] !== null) $f += ['catalog_id' => $catalog, 'text' => $catalog ? '' : $v['bezeichnung']];
                elseif (!isset(IM_CATALOG[$v['art']])) $f['catalog_id'] = null;
                if ($v['art'] !== 'g26') $f['fit'] = null;
                im_update('mb_entries', ['id' => $match], $f, $log);
                return;
            }
            im_insert('mb_entries', ['person_id' => $v['_person'], 'kind' => $v['art'], 'catalog_id' => $catalog, 'text' => $catalog ? '' : (string) $v['bezeichnung'],
                'date_from' => $v['von'], 'date_to' => $v['bis'], 'place' => (string) $v['ort'], 'fit' => $v['art'] === 'g26' ? ($v['tauglich'] ?? 1) : null], $log);
            return;

        case 'standorte':
            $parts = im_path($v['pfad']);
            if ($action !== 'ergaenzen') { im_make_location($parts, $log, (string) $v['beschreibung']); return; }
            // umbenennen bzw. verschieben; fehlende Ebenen darüber kommen dazu
            $f = !empty($v['_same_path']) ? [] : ['parent_id' => count($parts) > 1 ? im_make_location(array_slice($parts, 0, -1), $log) : null, 'name' => mb_substr(end($parts), 0, 120)];
            if ($v['beschreibung'] !== null) $f['description'] = $v['beschreibung'];
            im_update('gw_locations', ['id' => $match], $f, $log);
            return;

        case 'geraete':
            $f = ['name' => $v['name']] + array_filter(['manufacturer' => $v['hersteller'], 'serial' => $v['seriennummer'], 'notes' => $v['notizen']], fn($x) => $x !== null);
            if ($v['kategorie'] !== null) {
                $q = $db->prepare('SELECT id FROM gw_categories WHERE name = ?');
                $q->execute([$v['kategorie']]);
                $f['category_id'] = (int) ($q->fetchColumn() ?: im_insert('gw_categories', ['name' => $v['kategorie']], $log));
            }
            if ($v['standort'] !== null && empty($v['_same_location'])) $f['location_id'] = im_make_location(im_path($v['standort']), $log);
            $was = null;
            if ($action === 'ergaenzen') {
                $q = $db->prepare('SELECT status FROM gw_items WHERE id = ?');
                $q->execute([$match]);
                $was = $q->fetchColumn();
            }
            if ($v['ausgemustert'] && $was !== 'ausgemustert') $f += ['status' => 'ausgemustert', 'retired_at' => date('Y-m-d H:i:s')];
            if ($v['ausgemustert'] === 0 && $was === 'ausgemustert') $f += ['status' => 'ok', 'retired_at' => null]; // wieder in Gebrauch; Zustand aus den Mängeln unten
            if ($action === 'ergaenzen') im_update('gw_items', ['id' => $id = $match], $f, $log);
            else { $id = im_insert('gw_items', $f + ['notes' => ''], $log); im_code('item', $id, $log); }
            if (($f['status'] ?? null) === 'ok') im_refresh_item($id, $log);
            // Prüfvorlagen, die für den Gerätetyp gelten (wie gw_sync_item)
            $q = $db->prepare('SELECT DISTINCT t.template_id FROM gw_template_targets t JOIN gw_items i ON i.id = ? WHERE t.category_id = i.category_id
                AND NOT EXISTS (SELECT 1 FROM gw_item_templates x WHERE x.item_id = i.id AND x.template_id = t.template_id)');
            $q->execute([$id]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $t) im_insert('gw_item_templates', ['item_id' => $id, 'template_id' => (int) $t], $log, 'item_id,template_id');
            return;

        case 'pruefungen':
            $q = $db->prepare('SELECT name, interval_months FROM gw_templates WHERE id = ?');
            $q->execute([$v['_template']]);
            $tpl = $q->fetch();
            $year = substr($v['datum'], 0, 4);
            $q = $db->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(number, 8) AS UNSIGNED)), 0) + 1 FROM gw_inspections WHERE number LIKE ? FOR UPDATE');
            $q->execute(["P-$year-%"]);
            $number = sprintf('P-%s-%04d', $year, $q->fetchColumn());
            $insp = im_insert('gw_inspections', ['number' => $number, 'item_id' => $v['_item'], 'template_id' => $v['_template'], 'template_name' => $tpl['name'],
                'performed_on' => $v['datum'], 'performed_by' => (string) $v['pruefer'], 'result' => $v['ergebnis'], 'points' => '[]',
                'notes' => trim(($v['bemerkung'] ?? '') . "\n(Aus Altdaten übernommen, ohne Prüfpunkte)"), 'status' => 'freigegeben',
                'inspector_id' => $user['id'], 'approver_id' => $user['id'], 'inspector_confirmed_at' => date('Y-m-d H:i:s'), 'approved_at' => date('Y-m-d H:i:s'),
                'created_by' => $user['id']], $log);
            im_insert('gw_inspection_items', ['inspection_id' => $insp, 'item_id' => $v['_item'], 'state' => $v['ergebnis'] === 'bestanden' ? 'ok' : 'nok'], $log, 'inspection_id,item_id');
            $k = ['item_id' => $v['_item'], 'template_id' => $v['_template']];
            $q = $db->prepare('SELECT next_due FROM gw_item_templates WHERE item_id = ? AND template_id = ?');
            $q->execute(array_values($k));
            $due = $q->fetch();
            if (!$due) {
                // Gilt die Vorlage noch nicht für das Gerät, gilt sie ab jetzt für es einzeln („Gilt für“ der Vorlage)
                im_insert('gw_template_targets', ['template_id' => $v['_template'], 'item_id' => $v['_item']], $log);
                im_insert('gw_item_templates', $k, $log, 'item_id,template_id');
                $due = ['next_due' => null];
            }
            $next = date('Y-m-d', strtotime($v['datum'] . ' +' . $tpl['interval_months'] . ' months'));
            if ($due['next_due'] === null || $due['next_due'] < $next) im_update('gw_item_templates', $k, ['next_due' => $next, 'reminded' => null], $log);
            return;

        case 'maengel':
            if ($action === 'ergaenzen') {
                $q = $db->prepare('SELECT item_id, created_at, resolved_at, resolved_by FROM gw_defects WHERE id = ?');
                $q->execute([$match]);
                $old = $q->fetch();
                $f = ['item_id' => $v['_item'], 'text' => $v['beschreibung']];
                if ($v['nicht_einsatzbereit'] !== null) $f['unready'] = $v['nicht_einsatzbereit'];
                if ($v['gemeldet_am'] && $v['gemeldet_am'] !== substr($old['created_at'], 0, 10)) $f['created_at'] = $v['gemeldet_am'] . ' 12:00:00';
                if ($v['behoben_am'] && $v['behoben_am'] !== substr((string) $old['resolved_at'], 0, 10)) $f += ['resolved_at' => $v['behoben_am'] . ' 12:00:00', 'resolved_by' => $old['resolved_by'] ?? $user['id']];
                if ($v['behebung'] !== null) $f['resolution'] = $v['behebung'];
                im_update('gw_defects', ['id' => $match], $f, $log);
                foreach (array_unique([(int) $old['item_id'], $v['_item']]) as $i) if ($i) im_refresh_item($i, $log);
                return;
            }
            $f = ['item_id' => $v['_item'], 'reported_by' => $user['id'], 'text' => $v['beschreibung'], 'unready' => (int) ($v['nicht_einsatzbereit'] ?? 0)];
            if ($v['gemeldet_am']) $f['created_at'] = $v['gemeldet_am'] . ' 12:00:00';
            if ($v['behoben_am']) $f += ['resolved_at' => $v['behoben_am'] . ' 12:00:00', 'resolved_by' => $user['id'], 'resolution' => (string) $v['behebung']];
            im_insert('gw_defects', $f, $log);
            im_refresh_item($v['_item'], $log);
            return;

        case 'einsaetze':
            if ($action === 'ergaenzen') {
                im_update('ez_incidents', ['id' => $match], ['date' => $v['datum'], 'keyword' => $v['stichwort']] + array_filter(['time' => $v['uhrzeit'], 'place' => $v['ort'],
                    'text' => $v['bericht'], 'is_public' => $v['oeffentlich']], fn($x) => $x !== null), $log);
                if ($v['fahrzeuge'] !== null) {
                    $q = $db->prepare('SELECT vehicle_id FROM ez_incident_vehicles WHERE incident_id = ?');
                    $q->execute([$match]);
                    $had = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
                    foreach (array_diff($had, $v['_vehicles']) as $car) im_delete('ez_incident_vehicles', ['incident_id' => $match, 'vehicle_id' => $car], $log);
                    foreach (array_unique(array_diff($v['_vehicles'], $had)) as $car) im_insert('ez_incident_vehicles', ['incident_id' => $match, 'vehicle_id' => $car], $log, 'incident_id,vehicle_id');
                }
                return;
            }
            $id = im_insert('ez_incidents', ['date' => $v['datum'], 'time' => $v['uhrzeit'], 'keyword' => $v['stichwort'], 'place' => (string) $v['ort'],
                'text' => (string) $v['bericht'], 'is_public' => (int) ($v['oeffentlich'] ?? 0), 'created_by' => $user['id']], $log);
            foreach (array_unique($v['_vehicles']) as $car) im_insert('ez_incident_vehicles', ['incident_id' => $id, 'vehicle_id' => $car], $log, 'incident_id,vehicle_id');
            return;

        case 'fahrten':
            if ($action === 'ergaenzen') {
                $f = ['vehicle_id' => $v['_vehicle'], 'date' => $v['datum'], 'purpose' => $v['anlass'], 'reason' => $v['begruendung'], 'km_start' => $v['km_start'], 'km_end' => $v['km_ende']];
                if ($v['_driver']) $f['driver_id'] = $v['_driver'];
                if ($v['anlass'] !== 'einsatz') $f['incident_id'] = null;
                elseif ($v['_incident']) $f['incident_id'] = $v['_incident'];
                im_update('fz_trips', ['id' => $match], $f, $log);
                return;
            }
            im_insert('fz_trips', ['vehicle_id' => $v['_vehicle'], 'date' => $v['datum'], 'driver_id' => $v['_driver'], 'purpose' => $v['anlass'], 'reason' => $v['begruendung'],
                'km_start' => $v['km_start'], 'km_end' => $v['km_ende'], 'incident_id' => $v['_incident'], 'created_by' => $user['id']], $log);
            return;

        case 'termine':
            if ($action === 'ergaenzen') {
                im_update('tm_dates', ['id' => $match], ['date' => $v['datum'], 'title' => $v['titel']] + array_filter(['time' => $v['uhrzeit'], 'place' => $v['ort'], 'note' => $v['notiz'],
                    'kind' => $v['art'], 'is_public' => $v['oeffentlich']], fn($x) => $x !== null), $log);
                return;
            }
            im_insert('tm_dates', ['date' => $v['datum'], 'time' => $v['uhrzeit'], 'title' => $v['titel'], 'place' => (string) $v['ort'], 'note' => (string) $v['notiz'],
                'kind' => $v['art'] ?? 'feuerwehr', 'is_public' => (int) ($v['oeffentlich'] ?? 1), 'created_by' => $user['id']], $log);
            return;
    }
}

// Übernimmt alle Zeilen, die nicht übersprungen werden, in einem Rutsch (alles oder nichts). Gibt [übernommen, übersprungen] zurück.
// Jede Zeile wird direkt vor dem Übernehmen neu geprüft: frühere Zeilen desselben Stapels können Standorte, Kategorien usw. angelegt haben.
function im_apply(int $batch, array $user): array {
    $b = im_batch($batch);
    if (!$b || $b['status'] !== 'offen') throw new RuntimeException('Der Stapel ist nicht mehr offen.');
    if (!im_can($b['area'], $user)) throw new RuntimeException('Für diesen Bereich fehlt dir das Recht.');
    $db = db();
    $db->beginTransaction();
    try {
        $rows = im_rows($batch);
        $strict = im_has_id($b['area'], array_column($rows, 'data'));
        // Standorte von oben nach unten: wer eine Ebene umbenennt, nennt sie in den Pfaden darunter schon neu
        if ($b['area'] === 'standorte') {
            $cols = im_columns('standorte');
            $depth = function (array $r) use ($cols) { foreach ($r['data'] as $k => $x) if (($cols[im_norm((string) $k)] ?? null) === 'pfad') return count(im_path((string) $x)); return 0; };
            usort($rows, fn($a, $b) => [$depth($a), $a['nr']] <=> [$depth($b), $b['nr']]);
        }
        $created = [];
        $done = $skipped = 0;
        $save = $db->prepare('UPDATE im_rows SET log = ?, state = ?, messages = ?, match_id = ? WHERE id = ?');
        foreach ($rows as $r) {
            if ($r['action'] === 'ueberspringen') { $skipped++; continue; }
            $c = im_check_row($b['area'], $r['data'], $user, $strict);
            $new = $c['match'] && isset($created[IM_TABLES[$b['area']] . ':' . $c['match']]); // in diesem Stapel eben angelegt: doppelte Zeile
            if ($c['state'] === 'fehler' || $new || ($r['action'] === 'ergaenzen' && !$c['match'])) {
                $c['m'][] = ['hinweis', $new ? 'Übersprungen: stand schon weiter oben in der Liste.' : 'Übersprungen: beim Übernehmen nicht mehr gültig.'];
                $save->execute([null, $c['state'], json_encode($c['m'], JSON_UNESCAPED_UNICODE), $c['match'], $r['id']]);
                $skipped++;
                continue;
            }
            $log = [];
            im_apply_row($b['area'], $c['v'], $r['action'], $c['match'], $user, $log);
            foreach ($log as $op) if (!empty($op['neu']) && isset($op['k']['id'])) $created[$op['t'] . ':' . $op['k']['id']] = true;
            $save->execute([json_encode($log, JSON_UNESCAPED_UNICODE), $c['state'], json_encode($c['m'], JSON_UNESCAPED_UNICODE), $c['match'], $r['id']]);
            $done++;
        }
        $db->prepare("UPDATE im_batches SET status = 'uebernommen', done_by = ?, done_at = NOW() WHERE id = ?")->execute([$user['id'], $batch]);
        $db->commit();
        return [$done, $skipped];
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

// ---------- Rückgängig ----------

// Welche Spalten anderer Tabellen auf eine Tabelle zeigen (Fremdschlüssel)
function im_references(string $table): array {
    static $refs;
    if ($refs === null) {
        $refs = [];
        foreach (db()->query('SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS r FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL AND REFERENCED_COLUMN_NAME = \'id\'')->fetchAll() as $x) $refs[$x['r']][] = [$x['t'], $x['c']];
    }
    return $refs[$table] ?? [];
}

const IM_LABELS = ['ez_incident_vehicles' => 'Fahrzeug am Einsatz', 'mb_people' => 'Person', 'mb_entries' => 'Eintrag', 'mb_catalog' => 'Katalogeintrag', 'gw_locations' => 'Standort', 'gw_items' => 'Gerät',
    'gw_categories' => 'Kategorie', 'gw_inspections' => 'Prüfung', 'gw_defects' => 'Mangel', 'ez_incidents' => 'Einsatz', 'fz_trips' => 'Fahrt', 'tm_dates' => 'Termin'];

// Nimmt einen übernommenen Stapel zurück. Gibt null zurück oder die Gründe, warum es nicht geht (dann bleibt alles, wie es ist).
function im_undo(int $batch, array $user): ?array {
    $b = im_batch($batch);
    if (!$b || $b['status'] !== 'uebernommen') return ['Der Stapel ist nicht übernommen.'];
    if (!im_can($b['area'], $user)) return ['Für diesen Bereich fehlt dir das Recht.'];
    $db = db();
    $ops = [];
    foreach (im_rows($batch) as $r) foreach ($r['log'] ?? [] as $op) $ops[] = $op + ['nr' => $r['nr']];
    $problems = [];
    $db->beginTransaction();
    try {
        foreach (array_reverse($ops) as $op) {
            $t = $op['t'];
            $where = implode(' AND ', array_map(fn($c) => "$c = ?", array_keys($op['k'])));
            $label = (IM_LABELS[$t] ?? $t) . " aus Zeile {$op['nr']}";
            if (isset($op['weg'])) {
                $f = $op['weg'];
                $q = $db->prepare('INSERT INTO ' . $t . ' (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')');
                try { $q->execute(array_values($f)); } catch (PDOException) { $problems[] = "$label lässt sich nicht wiederherstellen."; }
            } elseif (!empty($op['neu'])) {
                if (isset($op['k']['id'])) {
                    foreach (im_references($t) as [$rt, $rc]) {
                        if ($rt === 'gw_item_templates') continue; // fällt mit dem Gerät (Prüfvorlagen der Kategorie)
                        $q = $db->prepare("SELECT COUNT(*) FROM $rt WHERE $rc = ?");
                        $q->execute([$op['k']['id']]);
                        if ($q->fetchColumn() > 0) { $problems[] = "$label wird inzwischen benutzt ($rt)."; continue 2; }
                    }
                    // Eine Person, die inzwischen Verein- oder Dienstdaten außerhalb der eigenen Rechte hat, löscht nur, wer beide Teile darf
                    if ($t === 'mb_people') {
                        $q = $db->prepare('SELECT club_kind, division FROM mb_people WHERE id = ?');
                        $q->execute([$op['k']['id']]);
                        $p = $q->fetch();
                        if ($p && (($p['club_kind'] !== '' && !im_has($user, 'mitglieder')) || ($p['division'] !== '' && !im_has($user, 'personal')))) {
                            $problems[] = "$label gehört inzwischen auch zu einem Teil der Kartei, für den dir das Recht fehlt."; continue;
                        }
                    }
                    if (in_array($t, ['gw_items', 'gw_locations'], true)) {
                        $q = $db->prepare('SELECT COUNT(*) FROM gw_codes WHERE target = ? AND target_id = ?');
                        $q->execute([$t === 'gw_items' ? 'item' : 'location', $op['k']['id']]);
                        if ($q->fetchColumn() > 0) { $problems[] = "$label hat inzwischen einen anderen QR-Code."; continue; }
                    }
                }
                $db->prepare("DELETE FROM $t WHERE $where")->execute(array_values($op['k']));
            } else {
                $q = $db->prepare('SELECT ' . implode(', ', array_keys($op['nachher'])) . " FROM $t WHERE $where");
                $q->execute(array_values($op['k']));
                $now = $q->fetch();
                if (!$now || array_map('strval', $now) != array_map('strval', $op['nachher'])) { $problems[] = "$label ist seitdem geändert worden."; continue; }
                $db->prepare("UPDATE $t SET " . implode(', ', array_map(fn($c) => "$c = ?", array_keys($op['vorher']))) . " WHERE $where")
                    ->execute([...array_values($op['vorher']), ...array_values($op['k'])]);
            }
        }
        if ($problems) { $db->rollBack(); return array_values(array_unique($problems)); }
        $db->prepare("UPDATE im_batches SET status = 'rueckgaengig', done_by = ?, done_at = NOW() WHERE id = ?")->execute([$user['id'], $batch]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return null;
}

// ---------- Für den MCP-Zugang ----------

// Felder eines Bereichs in lesbarer Form
function im_describe(string $area): array {
    $a = im_areas()[$area];
    $fields = [];
    foreach ($a['fields'] as $k => $f) {
        $fields[$k] = array_filter([
            'spalte' => $f[0],
            'typ' => match ($f[1]) { 'text' => "Text (höchstens $f[2] Zeichen)", 'long' => 'Text, mehrzeilig', 'date' => 'Datum (TT.MM.JJJJ oder JJJJ-MM-TT)', 'time' => 'Uhrzeit (HH:MM)',
                'bool' => 'ja/nein', 'int' => 'ganze Zahl', 'email' => 'E-Mail-Adresse', 'enum' => 'einer der Werte', default => $f[1] },
            'werte' => $f[1] === 'enum' ? $f[2] : null,
            'pflicht' => !empty($f['req']) ?: null,
            'nur_mit_recht' => $f['can'] ?? null,
            'hinweis' => $f['hint'] ?? null,
        ], fn($x) => $x !== null);
    }
    return ['bereich' => $area, 'name' => $a['name'], 'beschreibung' => $a['text'], 'ergaenzen_moeglich' => !empty($a['merge']), 'felder' => $fields];
}

// Was es schon gibt, damit der Client Spalten und Werte zuordnen kann
function im_lookups(string $area, array $user): array {
    $db = db();
    $out = [];
    if (in_array($area, ['geraete', 'standorte', 'pruefungen', 'maengel'], true)) {
        $out['standorte'] = array_values(array_filter(array_map(fn($id) => im_location_label((int) $id), $db->query('SELECT id FROM gw_locations ORDER BY parent_id IS NOT NULL, sort')->fetchAll(PDO::FETCH_COLUMN))));
        sort($out['standorte']);
    }
    if ($area === 'geraete') $out['kategorien'] = $db->query('SELECT name FROM gw_categories ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    if ($area === 'pruefungen') $out['pruefvorlagen'] = $db->query("SELECT t.name, t.interval_months AS intervall_monate, GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ') AS kategorie
        FROM gw_templates t LEFT JOIN gw_template_targets x ON x.template_id = t.id LEFT JOIN gw_categories c ON c.id = x.category_id GROUP BY t.id ORDER BY t.name")->fetchAll();
    if (in_array($area, ['pruefungen', 'maengel'], true)) $out['geraete'] = array_map(fn($i) => array_filter(['geraet_id' => $i['code'], 'name' => $i['name'], 'seriennummer' => $i['serial'], 'standort' => im_location_label($i['location_id'] ? (int) $i['location_id'] : null)]),
        $db->query("SELECT name, serial, location_id, (SELECT MIN(gc.code) FROM gw_codes gc WHERE gc.target = 'item' AND gc.target_id = gw_items.id) AS code FROM gw_items WHERE status <> 'ausgemustert' ORDER BY name")->fetchAll());
    if (in_array($area, ['einsaetze', 'fahrten'], true)) $out['fahrzeuge'] = $db->query('SELECT short AS kurz, kind AS art, archived AS ausser_dienst FROM fz_vehicles ORDER BY archived, sort')->fetchAll();
    if ($area === 'akte') foreach (IM_CATALOG as $kind => $cat) {
        $q = $db->prepare('SELECT name, short FROM mb_catalog WHERE kind = ? ORDER BY sort, name');
        $q->execute([$cat]);
        $out['katalog_' . $kind] = array_map(fn($c) => $c['short'] !== '' ? "{$c['name']} ({$c['short']})" : $c['name'], $q->fetchAll());
    }
    if (in_array($area, ['akte', 'personen', 'fahrten'], true)) {
        $scope = im_person_scope($area === 'fahrten' ? im_driver_user() : $user);
        // Nur Namen (geht über MCP an das Sprachmodell): kein Geburtsdatum; gleiche Namen ordnet „pruefen“ in FIREWARE zu
        $out['personen'] = array_map(fn($p) => trim("{$p['first_name']} {$p['last_name']}"),
            $db->query("SELECT first_name, last_name FROM mb_people p WHERE $scope ORDER BY last_name, first_name")->fetchAll());
    }
    return $out;
}

// ---------- Datei-Import und Export im selben Format ----------
// Format: CSV mit Semikolon, UTF-8 mit BOM (wie mitglieder/export.php), erste Zeile = Bezeichnungen der Felder, Datum TT.MM.JJJJ,
// Auswahlwerte als Bezeichnung, ja/nein. Ein Export lässt sich unverändert wieder einlesen (dann ist alles „schon vorhanden“).

// Die Datensätze eines Bereichs in Feldschlüsseln, nur was der Benutzer sehen darf. $only: nur dieser Datensatz (für im_changes).
// Felder mit „_“ (die Nummer und Verweise in der Datenbank) kommen nicht in die Datei.
function im_export_rows(string $area, array $user, ?int $only = null): array {
    $db = db();
    $scope = im_person_scope($user);
    $loc = fn($id) => $id ? im_location_label((int) $id) : null;
    $w = fn(string $col) => $only === null ? '' : " AND $col = " . (int) $only;
    $code = fn(string $target, string $col) => "(SELECT MIN(gc.code) FROM gw_codes gc WHERE gc.target = '$target' AND gc.target_id = $col)";
    switch ($area) {
        case 'personen':
            $ranks = [];
            foreach ($db->query("SELECT e.person_id, c.name FROM mb_entries e JOIN mb_catalog c ON c.id = e.catalog_id WHERE e.kind = 'rank'{$w('e.person_id')} ORDER BY e.date_from IS NULL, e.date_from, e.id") as $r) $ranks[$r['person_id']] = $r['name'];
            $out = [];
            foreach ($db->query("SELECT p.* FROM mb_people p WHERE $scope{$w('p.id')} ORDER BY p.last_name, p.first_name") as $p) {
                $row = ['_id' => (int) $p['id'], 'id' => $p['id']];
                foreach (im_areas()['personen']['fields'] as $k => $f) if (isset($f['col'])) $row[$k] = $p[$f['col']] === '' ? null : $p[$f['col']];
                $out[] = $row + ['dienstgrad' => $ranks[$p['id']] ?? null];
            }
            return $out;
        case 'akte':
            $kinds = im_akte_kinds($user);
            if (!$kinds) return [];
            return array_map(fn($r) => ['_id' => (int) $r['id'], '_person' => (int) $r['person_id']] + $r, $db->query("SELECT e.id, e.person_id, p.first_name AS vorname, p.last_name AS nachname, p.birth_date AS geburtsdatum,
                e.kind AS art, COALESCE(c.name, NULLIF(e.text, '')) AS bezeichnung, e.date_from AS von, e.date_to AS bis, NULLIF(e.place, '') AS ort, e.fit AS tauglich
                FROM mb_entries e JOIN mb_people p ON p.id = e.person_id LEFT JOIN mb_catalog c ON c.id = e.catalog_id
                WHERE $scope AND e.kind IN ('" . implode("','", $kinds) . "'){$w('e.id')} ORDER BY p.last_name, p.first_name, e.kind, e.date_from")->fetchAll());
        case 'standorte':
            return array_map(fn($l) => ['_id' => (int) $l['id'], 'id' => $l['code'], 'pfad' => im_location_label((int) $l['id']), 'beschreibung' => $l['description'] ?: null],
                $db->query("SELECT l.id, l.description, {$code('location', 'l.id')} AS code FROM gw_locations l WHERE 1{$w('l.id')} ORDER BY l.parent_id IS NOT NULL, l.sort, l.name")->fetchAll());
        case 'geraete':
            return array_map(fn($i) => ['_id' => (int) $i['id'], 'id' => $i['code'], 'name' => $i['name'], 'kategorie' => $i['kategorie'], 'standort' => $loc($i['location_id']), 'hersteller' => $i['manufacturer'] ?: null,
                'seriennummer' => $i['serial'] ?: null, 'notizen' => $i['notes'] ?: null, 'ausgemustert' => $i['status'] === 'ausgemustert' ? 1 : 0],
                $db->query("SELECT i.*, c.name AS kategorie, {$code('item', 'i.id')} AS code FROM gw_items i LEFT JOIN gw_categories c ON c.id = i.category_id WHERE 1{$w('i.id')} ORDER BY i.name")->fetchAll());
        case 'pruefungen':
            // je Gerät eines fertigen Berichts eine Zeile, so lässt sich die Datei wieder importieren (Standortberichte nicht: die Beladung
            // ist dort Teil der Fahrzeugprüfung, keine eigene Prüfung des Geräts)
            return array_map(fn($p) => ['_id' => (int) $p['id'], 'id' => $p['number'], '_item' => (int) $p['item_id_'], 'geraet_id' => $p['code'], 'geraet' => $p['item'], 'seriennummer' => $p['serial'] ?: null, 'standort' => $loc($p['location_id']), 'vorlage' => $p['template_name'],
                'datum' => $p['performed_on'], 'ergebnis' => $p['item_id'] ? $p['result'] : ($p['state'] === 'ok' ? 'bestanden' : 'mangel'), 'pruefer' => $p['performed_by'] ?: null, 'bemerkung' => $p['notes'] ?: null],
                $db->query("SELECT x.*, i.id AS item_id_, i.name AS item, i.serial, i.location_id, ii.state, {$code('item', 'i.id')} AS code FROM gw_inspections x
                    JOIN gw_inspection_items ii ON ii.inspection_id = x.id JOIN gw_items i ON i.id = ii.item_id
                    WHERE x.location_id IS NULL AND x.status = 'freigegeben'{$w('x.id')} AND x.version = (SELECT MAX(y.version) FROM gw_inspections y WHERE y.number = x.number) ORDER BY x.performed_on, x.number")->fetchAll());
        case 'maengel':
            return array_map(fn($d) => ['_id' => (int) $d['id'], 'id' => $d['id'], '_item' => (int) $d['item_id'], 'geraet_id' => $d['code'], 'geraet' => $d['item'], 'seriennummer' => $d['serial'] ?: null, 'standort' => $loc($d['location_id']), 'beschreibung' => $d['text'],
                'nicht_einsatzbereit' => (int) $d['unready'], 'gemeldet_am' => substr($d['created_at'], 0, 10), 'behoben_am' => $d['resolved_at'] ? substr($d['resolved_at'], 0, 10) : null,
                'behebung' => $d['resolution'] ?: null],
                $db->query("SELECT d.*, i.name AS item, i.serial, i.location_id, {$code('item', 'i.id')} AS code FROM gw_defects d JOIN gw_items i ON i.id = d.item_id WHERE 1{$w('d.id')} ORDER BY d.created_at")->fetchAll());
        case 'einsaetze':
            return array_map(fn($e) => ['_id' => (int) $e['id'], 'id' => $e['id'], '_vehicles' => $e['car_ids'] ? array_map('intval', explode(',', $e['car_ids'])) : [], 'datum' => $e['date'], 'uhrzeit' => $e['time'], 'stichwort' => $e['keyword'], 'ort' => $e['place'] ?: null, 'bericht' => $e['text'] ?: null,
                'oeffentlich' => (int) $e['is_public'], 'fahrzeuge' => $e['cars']],
                $db->query("SELECT e.*, (SELECT GROUP_CONCAT(v.short ORDER BY v.sort SEPARATOR ', ') FROM ez_incident_vehicles iv JOIN fz_vehicles v ON v.id = iv.vehicle_id WHERE iv.incident_id = e.id) AS cars,
                    (SELECT GROUP_CONCAT(iv.vehicle_id ORDER BY iv.vehicle_id) FROM ez_incident_vehicles iv WHERE iv.incident_id = e.id) AS car_ids
                    FROM ez_incidents e WHERE 1{$w('e.id')} ORDER BY e.date, e.time")->fetchAll());
        case 'fahrten':
            return array_map(fn($t) => ['_id' => (int) $t['id'], 'id' => $t['id'], '_driver' => $t['driver_id'] ? (int) $t['driver_id'] : null, '_vehicle' => (int) $t['vehicle_id'], 'fahrzeug' => $t['short'], 'datum' => $t['date'], 'fahrer' => $t['driver'], 'anlass' => $t['purpose'], 'begruendung' => $t['reason'],
                'km_start' => (int) $t['km_start'], 'km_ende' => (int) $t['km_end']],
                $db->query("SELECT t.*, v.short, CONCAT(p.first_name, ' ', p.last_name) AS driver FROM fz_trips t JOIN fz_vehicles v ON v.id = t.vehicle_id
                    LEFT JOIN mb_people p ON p.id = t.driver_id WHERE 1{$w('t.id')} ORDER BY v.sort, t.date, t.km_start")->fetchAll());
        case 'termine':
            return array_map(fn($d) => ['_id' => (int) $d['id'], 'id' => $d['id'], 'datum' => $d['date'], 'uhrzeit' => $d['time'], 'titel' => $d['title'], 'ort' => $d['place'] ?: null, 'notiz' => $d['note'] ?: null,
                'art' => $d['kind'], 'oeffentlich' => (int) $d['is_public']],
                $db->query("SELECT * FROM tm_dates WHERE 1{$w('id')} ORDER BY date, time")->fetchAll());
    }
    return [];
}

// Felder, die der Benutzer in der Datei sieht (ohne die, für die ihm das Recht fehlt)
function im_file_fields(string $area, array $user): array {
    return array_filter(im_areas()[$area]['fields'], fn($f) => !isset($f['can']) || im_has($user, $f['can']));
}

// Ein Wert in der Form der Datei
function im_format(array $f, mixed $x): string {
    if ($x === null || $x === '') return '';
    return match ($f[1]) {
        'date' => date('d.m.Y', strtotime($x)),
        'time' => substr($x, 0, 5),
        'bool' => $x ? 'ja' : 'nein',
        'enum' => $f[2][$x] ?? (string) $x,
        default => (string) $x,
    };
}

// Schickt die CSV-Datei; $rows leer = nur die Kopfzeile (Vorlage)
function im_send_csv(string $area, array $user, array $rows, string $file): never {
    $fields = im_file_fields($area, $user);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_column($fields, 0), ';', '"', '');
    if ($rows) fw_audit('export-csv', "import $area");
    foreach ($rows as $r) fputcsv($out, array_map(fn($k) => fw_csv_cell(im_format($fields[$k], $r[$k] ?? null)), array_keys($fields)), ';', '"', '');
    exit;
}

// Liest eine hochgeladene CSV- oder Excel-Datei (erstes Tabellenblatt): Zeilen als [Kopf => Wert, '_zeile' => Nummer in der Datei]
function im_read_file(string $path, string $name): array {
    $lines = str_ends_with(strtolower($name), '.xlsx') ? im_read_xlsx($path) : im_read_csv($path);
    $lines = array_filter($lines, fn($l) => array_filter($l, fn($c) => trim((string) $c) !== ''));
    if (!$lines) throw new InvalidArgumentException('Die Datei ist leer.');
    $head = array_map(fn($c) => trim((string) $c), $lines[array_key_first($lines)]);
    unset($lines[array_key_first($lines)]); // nicht array_shift: das zählt die Zeilennummern neu
    $rows = [];
    foreach ($lines as $nr => $l) {
        $row = ['_zeile' => $nr];
        foreach ($head as $i => $h) if ($h !== '' && isset($l[$i])) $row[$h] = $l[$i];
        $rows[] = $row;
    }
    return $rows;
}

function im_read_csv(string $path): array {
    $text = (string) file_get_contents($path);
    if (str_starts_with($text, "\xEF\xBB\xBF")) $text = substr($text, 3);
    elseif (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252'); // ältere Excel-Exporte
    $first = strtok($text, "\n");
    $sep = substr_count($first, ';') >= substr_count($first, ',') ? (substr_count($first, "\t") > substr_count($first, ';') ? "\t" : ';') : ',';
    $f = fopen('php://memory', 'r+');
    fwrite($f, $text);
    rewind($f);
    $out = [];
    for ($nr = 1; ($l = fgetcsv($f, null, $sep, '"', '')) !== false; $nr++) $out[$nr] = $l;
    return $out;
}

// Minimaler Leser für .xlsx (Zip mit XML): erstes Blatt, Text und Zahlen; Datumszellen kommen als Excel-Zahl (im_date versteht sie)
function im_read_xlsx(string $path): array {
    if (!class_exists('ZipArchive')) throw new InvalidArgumentException('Excel-Dateien gehen auf diesem Server nicht: bitte als CSV speichern.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new InvalidArgumentException('Die Excel-Datei lässt sich nicht öffnen.');
    $strings = [];
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $sx = simplexml_load_string($xml, options: LIBXML_NONET);
        foreach ($sx->si as $si) $strings[] = isset($si->t) ? (string) $si->t : implode('', array_map('strval', $si->xpath('.//*[local-name()="t"]')));
    }
    $sheet = 'xl/worksheets/sheet1.xml';
    if (($rels = $zip->getFromName('xl/_rels/workbook.xml.rels')) !== false && ($wb = $zip->getFromName('xl/workbook.xml')) !== false) {
        $w = simplexml_load_string($wb, options: LIBXML_NONET);
        $w->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $first = $w->xpath('//m:sheets/m:sheet')[0] ?? null;
        $rid = $first ? (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
        foreach (simplexml_load_string($rels, options: LIBXML_NONET)->Relationship as $r) {
            if ((string) $r['Id'] === $rid) $sheet = 'xl/' . ltrim(preg_replace('~^/?xl/~', '', (string) $r['Target']), '/');
        }
    }
    $xml = $zip->getFromName($sheet);
    $zip->close();
    if ($xml === false) throw new InvalidArgumentException('In der Excel-Datei fehlt das Tabellenblatt.');
    $out = [];
    foreach (simplexml_load_string($xml, options: LIBXML_NONET)->sheetData->row as $row) {
        $line = [];
        foreach ($row->c as $c) {
            preg_match('/^([A-Z]+)/', (string) $c['r'], $m);
            $col = 0;
            foreach (str_split($m[1] ?? 'A') as $ch) $col = $col * 26 + ord($ch) - 64;
            $t = (string) $c['t'];
            $val = match ($t) {
                's' => $strings[(int) $c->v] ?? '',
                'inlineStr' => (string) ($c->is->t ?? ''),
                'b' => (string) $c->v === '1' ? 'ja' : 'nein',
                'str', 'e' => (string) $c->v,
                default => isset($c->v) ? (str_contains((string) $c->v, '.') || stripos((string) $c->v, 'e') !== false ? (float) $c->v : (int) $c->v) : '',
            };
            $line[$col - 1] = $val;
        }
        if ($line) { $max = max(array_keys($line)); $out[(int) $row['r']] = array_replace(array_fill(0, $max + 1, ''), $line); }
    }
    return $out;
}
