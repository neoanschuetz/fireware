<?php
// Testdaten für Inventur und Mitgliederkartei (nur lokal / zum Ausprobieren, NICHT auf dem Server ausführen):
//   php logic/tools/testdaten.php          füllt eine leere Inventur
//   php logic/tools/testdaten.php --neu    löscht vorher ALLE Daten der Inventur (gw_*), der Kartei (mb_people) und die Testkonten
// Legt Testkonten an (Passwort für alle: Test-Passwort-2026!), Standorte, Fahrzeuge mit Fächern, Geräte, Prüfvorlagen,
// Prüfungen in allen Ständen (fällig, überfällig, Entwurf, freigegeben) und Mängel. Beladung beispielhaft, nicht echt.
// Kartei: erfundene Personen in allen Abteilungen mit Lehrgängen, Atemschutz-Fristen in allen Zuständen, Ehrungen, ausgegebener Ausrüstung.
// Kasse: Barkasse und Girokonto mit Buchungen und Belegen über zwei Jahre, Zahlungsdaten mit Mandaten, Beiträge, eine Lastschrift.
// Termine: Monatsübungen, Jugend, Verein, intern und vergangen. Fahrzeuge: TSF-W und MTW mit ihrem Standort verknüpft, HU-Termine, erfundene Einsätze und Fahrten (die Fahrzeuge selbst kommen aus tools/testdaten-grunddaten.sql).
if (PHP_SAPI !== 'cli') exit;
// Nur auf dem eigenen Rechner: dort gibt es logic/.env.local. Auf dem Server würde --neu alle Daten löschen.
if (!is_file(__DIR__ . '/../.env.local')) exit("Abbruch: Testdaten nur lokal (logic/.env.local fehlt).\n");
// Und nur gegen eine Datenbank auf diesem Rechner, auch wenn .env.local versehentlich auf einen Server zeigt
if (!in_array((require __DIR__ . '/../config.php')['db']['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true)) exit("Abbruch: Testdaten nur mit lokaler Datenbank (DB_HOST).\n");
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../pages/admin/geraete/index.php';
$_SERVER['HTTP_HOST'] = 'localhost:8017';
require __DIR__ . '/../geraete.php';
require __DIR__ . '/../dokumente.php';
require __DIR__ . '/../kasse.php';
$db = db();
// Beispiel-Grunddaten (Rollen, Auswahllisten, Vorlagen, Fahrzeuge, Kategorien), auf die die Testdaten aufbauen
foreach (array_filter(array_map('trim', explode(";\n", file_get_contents(__DIR__ . '/testdaten-grunddaten.sql')))) as $sql) $db->exec($sql);

if (in_array('--neu', $argv, true)) {
    foreach (['ils_cases', 'gw_inventory_items', 'gw_inventories', 'gw_defects', 'gw_inspection_items', 'gw_inspections', 'gw_item_templates', 'gw_location_templates', 'gw_template_targets', 'gw_templates', 'gw_codes'] as $t) $db->exec("DELETE FROM $t");
    $db->exec('UPDATE gw_items SET predecessor_id = NULL');
    $db->exec('DELETE FROM gw_items');
    $db->exec('DELETE FROM gw_categories');
    $db->exec('UPDATE gw_locations SET parent_id = NULL');
    $db->exec('DELETE FROM gw_locations');
    $db->exec('DELETE FROM fz_trips');
    $db->exec('DELETE FROM ez_incidents');
    $db->exec('DELETE FROM tm_dates');
    $db->exec('DELETE FROM st_dates');
    foreach (['map_filters', 'map_objects', 'map_kinds', 'map_layers'] as $t) $db->exec("DELETE FROM $t");
    $db->exec("DELETE FROM role_access WHERE kind = 'ebene'");
    $db->exec("DELETE FROM role_access WHERE kind = 'termin'");
    foreach (['ks_fees', 'ks_sepa_runs', 'ks_members'] as $t) $db->exec("DELETE FROM $t");
    $db->exec('DELETE FROM documents');
    $db->exec('DELETE FROM ks_bookings');
    $db->exec('DELETE FROM ks_accounts');
    $db->exec('DELETE FROM mb_people');
    $db->exec("DELETE FROM users WHERE email LIKE '%@test.local'");
} elseif ($db->query('SELECT COUNT(*) FROM gw_items')->fetchColumn() > 0) {
    exit("Die Inventur hat schon Daten. Mit --neu wird vorher alles gelöscht.\n");
}

// Testrolle, die alles nur lesen darf (zum Prüfen der Lese-/Schreibrechte), Nummer 50, damit sie keiner echten Rolle in die Quere kommt
$db->exec("INSERT INTO roles (id, name, permissions, read_permissions) VALUES (50, 'Nur lesen (Test)', '', 'einsaetze,termine,inhalte,uebungen,fahrzeuge,kasse,geraete,maengel,mitglieder,personal,dokumente,galerie,jugend,stammtisch,spiel,karte')
    ON DUPLICATE KEY UPDATE permissions = VALUES(permissions), read_permissions = VALUES(read_permissions)");

// Testkonten
$users = [];
$q = $db->prepare('INSERT INTO users (email, name, password_hash, role_id) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash), role_id = VALUES(role_id)');
foreach ([['geraetewart', 'Georg Wagner', 8], ['kommandant', 'Konrad Huber', 2], ['stellvertreter', 'Stefan Maier', 3], ['kamerad', 'Karla Bauer', 9], ['vorstand', 'Veronika Schmid', 4], ['jugendwart', 'Julia Lang', 7], ['admin', 'Anton Admin', 1], ['kassier', 'Katrin Kastner', 5], ['leser', 'Lena Leser', 50]] as [$k, $name, $role]) {
    $q->execute(["$k@test.local", $name, password_hash('Test-Passwort-2026!', PASSWORD_DEFAULT), $role]);
    $users[$k] = (int) $db->query("SELECT id FROM users WHERE email = '$k@test.local'")->fetchColumn();
}

// Kategorien und Prüfvorlagen
$cat = [];
foreach (['Schläuche', 'Armaturen', 'Atemschutz', 'Leitern', 'Elektrische Geräte', 'Pumpen', 'Feuerlöscher', 'Erste Hilfe', 'Beleuchtung', 'Werkzeug', 'Schutzausrüstung', 'Melder', 'Schlüssel'] as $c) {
    $db->prepare('INSERT INTO gw_categories (name) VALUES (?)')->execute([$c]);
    $cat[$c] = (int) $db->lastInsertId();
}
$tpl = [];
foreach ([
    ['Sichtprüfung Druckschläuche', 'Schläuche', 12, 0, '', "Schlauchgewebe ohne Scheuerstellen und Risse\nEinband fest, keine Undichtigkeit\nKupplungen gängig, Dichtringe vorhanden\nKennzeichnung lesbar"],
    ['Prüfung Armaturen', 'Armaturen', 12, 0, '', "Gehäuse ohne Beschädigung\nAbsperrorgane leichtgängig und dicht\nKupplungen und Dichtungen in Ordnung"],
    ['Atemschutzgerät Jahresprüfung', 'Atemschutz', 12, 1, 'Atemschutzwerkstatt Landkreis', "Hochdruckteil dicht\nLungenautomat Funktion\nWarnsignal bei 55 bar\nMaske Sichtscheibe und Ausatemventil"],
    ['Leiterprüfung', 'Leitern', 12, 0, '', "Holme und Sprossen ohne Risse und Verformung\nBeschläge und Verriegelung fest\nFüße und Gleitschutz vorhanden\nBelastungsprobe nach Herstellerangabe"],
    ['Elektrische Prüfung (DGUV V3)', 'Elektrische Geräte', 12, 1, 'Elektrofachkraft', "Sichtprüfung Gehäuse und Leitungen\nSchutzleiterwiderstand\nIsolationswiderstand\nFunktionsprüfung"],
    ['Pumpenprüfung', 'Pumpen', 12, 0, '', "Trockensaugprobe (Dichtheit)\nFörderleistung bei Nenndruck\nMotor, Öl, Kraftstoff\nBedienelemente und Anzeigen"],
    ['Feuerlöscher Instandhaltung', 'Feuerlöscher', 24, 1, 'Sachkundiger nach DIN 14406', "Löschmittel und Treibmittel\nDruckbehälter äußerlich\nPlombe und Prüfplakette"],
    ['Verbandkasten Inhalt', 'Erste Hilfe', 6, 0, '', "Inhalt vollständig nach DIN 13164\nVerfallsdaten geprüft\nKasten unbeschädigt"],
] as [$name, $c, $months, $ext, $body, $points]) {
    $db->prepare('INSERT INTO gw_templates (name, interval_months, is_external, external_body, points) VALUES (?, ?, ?, ?, ?)')->execute([$name, $months, $ext, $body, $points]);
    $tpl[$c] = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO gw_template_targets (template_id, category_id) VALUES (?, ?)')->execute([$tpl[$c], $cat[$c]]); // gilt für diesen Gerätetyp
}

// Standorte und Geräte: [Art, Name, Lage [x,y,w,h] in % oder null, Unterorte, Geräte [Name, Kategorie, Anzahl, Hersteller]]
$tree = [
    ['bereich', 'Gerätehaus', null, [
        ['raum', 'Lager', null, [
            ['regal', 'Regal 1', null, [], [['B-Druckschlauch 20 m (Reserve)', 'Schläuche', 6, ''], ['C-Druckschlauch 15 m (Reserve)', 'Schläuche', 8, '']]],
            ['regal', 'Regal 2', null, [], [['Warnweste', 'Schutzausrüstung', 10, ''], ['Handscheinwerfer', 'Beleuchtung', 4, 'Adalit']]],
            ['schrank', 'Melderschrank', null, [], [['Funkmeldeempfänger', 'Melder', 10, 'Swissphone'], ['Schlüssel Gerätehaus', 'Schlüssel', 6, '']]],
        ], [['Schlauchpflegewagen', 'Werkzeug', 1, '']]],
        ['raum', 'Fahrzeughalle', null, [], [['Pulverlöscher PG 6', 'Feuerlöscher', 2, 'Gloria'], ['Mehrzweckleiter', 'Leitern', 1, 'Günzburger']]],
        ['raum', 'Atemschutzraum', null, [], [['Atemschutzgerät (Reserve)', 'Atemschutz', 2, 'Dräger'], ['Atemschutzmaske', 'Atemschutz', 6, 'Dräger']]],
    ], []],
    ['fahrzeug', 'TSF-W', null, [
        ['seite', 'Links', null, [
            ['fach', 'G1', null, [], [['Atemschutzgerät PA', 'Atemschutz', 2, 'Dräger'], ['Atemschutzmaske', 'Atemschutz', 2, 'Dräger'], ['Feuerwehrleine', 'Schutzausrüstung', 2, '']]],
            ['fach', 'G3', null, [], [['B-Druckschlauch 20 m', 'Schläuche', 4, ''], ['Verteiler B-CBC', 'Armaturen', 1, 'AWG'], ['Sammelstück A-2B', 'Armaturen', 1, 'AWG']]],
            ['fach', 'G5', null, [], [['C-Druckschlauch 15 m', 'Schläuche', 6, ''], ['C-Hohlstrahlrohr', 'Armaturen', 2, 'AWG'], ['B-Mehrzweckstrahlrohr', 'Armaturen', 1, 'AWG']]],
        ], []],
        ['seite', 'Rechts', null, [
            ['fach', 'G2', null, [], [['Stromerzeuger 5 kVA', 'Elektrische Geräte', 1, 'Eisemann'], ['Leitungsroller 50 m', 'Elektrische Geräte', 2, ''], ['Flutlichtstrahler LED', 'Beleuchtung', 2, 'Setolite']]],
            ['fach', 'G4', null, [], [['Werkzeugkasten', 'Werkzeug', 1, ''], ['Bolzenschneider', 'Werkzeug', 1, ''], ['Verbandkasten', 'Erste Hilfe', 1, 'Söhngen']]],
            ['fach', 'G6', null, [], [['Pulverlöscher PG 12', 'Feuerlöscher', 1, 'Gloria'], ['Kübelspritze', 'Pumpen', 1, '']]],
        ], []],
        ['seite', 'Heck', null, [
            ['fach', 'Heckraum', null, [], [['Tragkraftspritze PFPN 10-1000', 'Pumpen', 1, 'Rosenbauer'], ['A-Saugschlauch 1,6 m', 'Schläuche', 4, ''], ['Saugkorb A', 'Armaturen', 1, '']]],
        ], []],
        ['seite', 'Dach', null, [
            ['fach', 'Dachkasten', [32, 20, 36, 40], [], [['Steckleiter (4 Teile)', 'Leitern', 1, 'Günzburger'], ['Einreißhaken', 'Werkzeug', 1, '']]],
        ], []],
    ], []],
    ['fahrzeug', 'MTW', null, [
        ['seite', 'Heck', null, [
            ['fach', 'Heckfach links', null, [], [['Verkehrsleitkegel', 'Schutzausrüstung', 6, ''], ['Warnleuchte', 'Beleuchtung', 4, 'Nissen']]],
            ['fach', 'Heckfach rechts', null, [], [['Verbandkasten', 'Erste Hilfe', 1, 'Söhngen'], ['Pulverlöscher PG 6', 'Feuerlöscher', 1, 'Gloria']]],
        ], []],
    ], []],
];
$items = [];
$add = function (?int $parent, array $node, int $sort) use (&$add, &$items, $db, $cat) {
    [$kind, $name, $r, $children, $things] = $node;
    $area = gw_area($r);
    $db->prepare('INSERT INTO gw_locations (parent_id, name, description, sort, area) VALUES (?, ?, ?, ?, ?)')->execute([$parent, $name, ucfirst($kind), $sort, $area ? json_encode($area) : null]);
    $id = (int) $db->lastInsertId();
    gw_assign_code('location', $id);
    foreach ($things as [$iname, $c, $n, $maker]) {
        for ($i = 1; $i <= $n; $i++) {
            $db->prepare("INSERT INTO gw_items (name, category_id, location_id, manufacturer, serial, notes) VALUES (?, ?, ?, ?, ?, '')")
                ->execute([$n > 1 ? "$iname Nr. $i" : $iname, $cat[$c], $id, $maker, $maker !== '' ? mb_strtoupper(mb_substr($maker, 0, 2)) . '-' . random_int(10000, 99999) : '']);
            $iid = (int) $db->lastInsertId();
            gw_assign_code('item', $iid);
            gw_sync_item($iid);
            $items[$iname][] = $iid;
        }
    }
    foreach ($children as $k => $child) $add($id, $child, $k + 1);
};
foreach ($tree as $k => $node) $add(null, $node, $k + 1);

// Fälligkeiten verteilen: die meisten in Ordnung, einige bald fällig, einige überfällig, wenige noch nie geprüft
$all = $db->query('SELECT item_id, template_id FROM gw_item_templates')->fetchAll();
$q = $db->prepare('UPDATE gw_item_templates SET next_due = ? WHERE item_id = ? AND template_id = ?');
foreach ($all as $n => $row) {
    $days = match ($n % 10) { 0 => -random_int(5, 60), 1 => random_int(3, 25), 2 => null, default => random_int(40, 330) };
    $q->execute([$days === null ? null : date('Y-m-d', strtotime("$days days")), $row['item_id'], $row['template_id']]);
}

// Prüfprotokolle: freigegeben, eine wartet auf Freigabe, ein Entwurf, eine Korrektur
$insp = function (int $item, string $cat, string $date, string $result, string $status, ?string $correction = null, ?string $number = null, int $version = 1) use ($db, $tpl, $users) {
    $t = $db->query('SELECT * FROM gw_templates WHERE id = ' . $tpl[$cat])->fetch();
    $points = array_map(fn($p) => ['text' => $p, 'state' => 'ok', 'note' => ''], explode("\n", $t['points']));
    if ($result !== 'bestanden') { $points[0]['state'] = 'nok'; $points[0]['note'] = 'Scheuerstelle am Einband, ca. 3 m von der Kupplung'; }
    static $nr = 0;
    $number ??= sprintf('P-%s-%04d', substr($date, 0, 4), ++$nr);
    $db->prepare('INSERT INTO gw_inspections (number, version, item_id, template_id, template_name, performed_on, performed_by, result, points, notes, correction_note, status, inspector_id, approver_id, inspector_confirmed_at, approved_at, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$number, $version, $item, $t['id'], $t['name'], $date, $t['is_external'] ? $t['external_body'] : 'Georg Wagner', $result, json_encode($points, JSON_UNESCAPED_UNICODE),
            $result === 'bestanden' ? '' : 'Schlauch ausgesondert, Ersatz bestellt.', $correction, $status, $users['geraetewart'], $users['kommandant'],
            $status !== 'entwurf' ? "$date 18:30:00" : null, $status === 'freigegeben' ? date('Y-m-d H:i:s', strtotime("$date +2 days 19:00")) : null, $users['geraetewart']]);
    if ($status !== 'entwurf') $db->prepare('INSERT INTO gw_inspection_items (inspection_id, item_id, state) VALUES (?, ?, ?)')->execute([$db->lastInsertId(), $item, $result === 'bestanden' ? 'ok' : 'nok']);
    return $number;
};
$d = fn($days) => date('Y-m-d', strtotime("$days days"));
$nr1 = $insp($items['B-Druckschlauch 20 m'][0], 'Schläuche', $d(-120), 'bestanden', 'freigegeben');
$insp($items['Tragkraftspritze PFPN 10-1000'][0], 'Pumpen', $d(-90), 'bestanden', 'freigegeben');
$insp($items['Steckleiter (4 Teile)'][0], 'Leitern', $d(-200), 'bestanden', 'freigegeben');
$insp($items['Verbandkasten'][0], 'Erste Hilfe', $d(-30), 'bestanden', 'freigegeben');
$insp($items['C-Druckschlauch 15 m'][2], 'Schläuche', $d(-2), 'mangel', 'geprueft');
$insp($items['Verteiler B-CBC'][0], 'Armaturen', $d(-1), 'bestanden', 'entwurf');
$insp($items['B-Druckschlauch 20 m'][0], 'Schläuche', $d(-120), 'bestanden', 'freigegeben', 'Prüfdatum war falsch eingetragen (Tippfehler im Jahr).', $nr1, 2);

// Für die Leitstelle alarmierungsrelevant (logic/ils.php)
foreach (['Atemschutzgerät PA', 'Atemschutzgerät (Reserve)', 'Stromerzeuger 5 kVA'] as $n) foreach ($items[$n] ?? [] as $id) $db->prepare('UPDATE gw_items SET ils = 1 WHERE id = ?')->execute([$id]);

// Mängel
$defect = function (int $item, string $who, string $text, int $unready, ?int $resolvedDaysAgo = null) use ($db, $users) {
    $db->prepare('INSERT INTO gw_defects (item_id, reported_by, text, unready, created_at, resolved_at, resolved_by, resolution) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$item, $users[$who], $text, $unready, date('Y-m-d H:i:s', strtotime('-' . ($resolvedDaysAgo ?? 0) + 3 . ' days')),
            $resolvedDaysAgo !== null ? date('Y-m-d H:i:s', strtotime("-$resolvedDaysAgo days")) : null, $resolvedDaysAgo !== null ? $users['geraetewart'] : null,
            $resolvedDaysAgo !== null ? 'Dichtring getauscht' : null]);
    gw_refresh_status($item);
};
$defect($items['C-Druckschlauch 15 m'][2], 'geraetewart', 'Prüfung: Scheuerstelle am Einband, ausgesondert.', 1);
$defect($items['Handscheinwerfer'][1], 'kamerad', 'Akku hält nur noch wenige Minuten.', 0);
$defect($items['Leitungsroller 50 m'][0], 'kamerad', 'Kabel am Stecker eingerissen, bitte nicht mehr benutzen!', 1);
$defect($items['C-Hohlstrahlrohr'][0], 'kamerad', 'Kupplung tropft beim Übungsdienst.', 0, 20);
// ILS: ein Atemschutzgerät noch abzumelden, der Stromerzeuger schon abgemeldet
$defect($items['Atemschutzgerät PA'][0], 'geraetewart', 'Lungenautomat bläst ab, zur Atemschutzwerkstatt.', 1);
$defect($items['Stromerzeuger 5 kVA'][0], 'kamerad', 'Springt nicht an, Vergaser verharzt.', 1);
$db->prepare('UPDATE ils_cases SET off_at = NOW() - INTERVAL 2 DAY, off_by = ? WHERE item_id = ?')->execute([$users['kommandant'], $items['Stromerzeuger 5 kVA'][0]]);

// Ein Gerätetausch mit Vorgänger im Archiv
$old = $items['Atemschutzmaske'][count($items['Atemschutzmaske']) - 1];
$db->prepare("UPDATE gw_items SET status = 'ausgemustert', retired_at = ?, location_id = NULL WHERE id = ?")->execute([date('Y-m-d H:i:s', strtotime('-40 days')), $old]);
$db->prepare("INSERT INTO gw_items (name, category_id, location_id, manufacturer, serial, notes, predecessor_id) SELECT name, category_id, ?, manufacturer, 'DR-77120', '', id FROM gw_items WHERE id = ?")
    ->execute([(int) $db->query("SELECT id FROM gw_locations WHERE name = 'G1'")->fetchColumn(), $old]);
$new = (int) $db->lastInsertId();
gw_assign_code('item', $new);
gw_sync_item($new);

// Freie Vorrats-Codes
for ($i = 0; $i < 6; $i++) gw_new_code();

// Mitgliederkartei: [Vorname, Nachname, Alter, Abteilung, Dienstjahre, Verein, Vereinsjahre, Dienstgrad-Kürzel, Lehrgänge, Atemschutz, Funktion, Konto]
// Atemschutz: ok, soon, overdue, unfit oder leer. Geburtstage und Eintritte liegen so, dass jede Auswertung etwas zeigt.
mt_srand(1876);
$catalog = [];
foreach (mb_catalog() as $c) $catalog[$c['kind']][$c['short'] !== '' ? $c['short'] : $c['name']] = $c['id'];
$day = fn(int $years, int $offsetDays = 0) => date('Y-m-d', strtotime("-$years years $offsetDays days"));
$basic = ['MTA Basismodul', 'MTA Abschluss (Truppmann)', 'Sprechfunker Digitalfunk', 'Erste Hilfe'];
$people = [
    ['Konrad', 'Huber', 52, 'aktiv', 34, 'aktiv', 34, 'HBM', ['Truppführer', 'Atemschutzgeräteträger', 'Maschinist für Löschfahrzeuge', 'Gruppenführer', 'Zugführer', 'Leiter einer Feuerwehr'], 'ok', 'Kommandant', 'kommandant'],
    ['Stefan', 'Maier', 44, 'aktiv', 25, 'aktiv', 26, 'OBM', ['Truppführer', 'Atemschutzgeräteträger', 'Gruppenführer', 'Technische Hilfeleistung'], 'soon', 'Stellv. Kommandant', 'stellvertreter'],
    ['Georg', 'Wagner', 58, 'aktiv', 40, 'aktiv', 41, 'HLM', ['Truppführer', 'Maschinist für Löschfahrzeuge', 'Gerätewart', 'Atemschutzgerätewart'], '', 'Gerätewart', 'geraetewart'],
    ['Karla', 'Bauer', 27, 'aktiv', 9, 'aktiv', 9, 'HFM', ['Truppführer', 'Atemschutzgeräteträger'], 'overdue', '', 'kamerad'],
    ['Julia', 'Lang', 31, 'aktiv', 15, 'aktiv', 15, 'LM', ['Truppführer', 'Jugendwart'], '', 'Jugendwart', 'jugendwart'],
    ['Michael', 'Gruber', 38, 'aktiv', 20, 'aktiv', 20, 'LM', ['Truppführer', 'Atemschutzgeräteträger', 'Maschinist für Löschfahrzeuge', 'Motorkettensäge'], 'ok', 'Gruppenführer', null],
    ['Andreas', 'Hofer', 65, 'aktiv', 45, 'aktiv', 46, 'HLM', ['Truppführer', 'Maschinist für Löschfahrzeuge'], '', 'Maschinist', null],
    ['Thomas', 'Brandl', 35, 'aktiv', 18, 'aktiv', 18, 'OLM', ['Truppführer', 'Atemschutzgeräteträger', 'Gruppenführer'], 'ok', 'Gruppenführer', null],
    ['Lukas', 'Eder', 23, 'aktiv', 5, 'aktiv', 5, 'OFM', ['Atemschutzgeräteträger'], 'unfit', '', null],
    ['Sebastian', 'Winkler', 29, 'aktiv', 11, 'aktiv', 11, 'HFM', ['Truppführer', 'Atemschutzgeräteträger', 'Technische Hilfeleistung'], 'ok', '', null],
    ['Anna', 'Reiter', 26, 'aktiv', 8, 'aktiv', 8, 'OFM', ['Truppführer', 'Atemschutzgeräteträger'], 'soon', '', null],
    ['Florian', 'Schuster', 41, 'aktiv', 23, 'aktiv', 23, 'LM', ['Truppführer', 'Maschinist für Löschfahrzeuge'], '', '', null],
    ['Martin', 'Weber', 47, 'aktiv', 25, '', 0, 'OLM', ['Truppführer', 'Atemschutzgeräteträger'], 'ok', '', null],
    ['Johannes', 'Pichler', 19, 'aktiv', 1, 'aktiv', 1, 'FM', [], '', '', null],
    ['Lea', 'Mayer', 21, 'aktiv', 3, 'aktiv', 3, 'FM', ['Atemschutzgeräteträger'], 'ok', '', null],
    ['Tobias', 'Kraus', 33, 'aktiv', 14, 'aktiv', 14, 'HFM', ['Truppführer', 'Atemschutzgeräteträger'], 'overdue', '', null],
    ['Daniel', 'Fischer', 37, 'aktiv', 10, 'aktiv', 10, 'HFM', ['Truppführer'], '', '', null],
    ['Simon', 'Lechner', 24, 'aktiv', 6, 'aktiv', 6, 'OFM', ['Atemschutzgeräteträger'], 'ok', '', null],
    ['Paul', 'Zeller', 18, 'jugend', 4, 'aktiv', 4, '', [], '', '', null],
    ['Mia', 'Hofbauer', 16, 'jugend', 3, 'aktiv', 3, '', [], '', '', null],
    ['Leon', 'Aigner', 15, 'jugend', 2, '', 0, '', [], '', '', null],
    ['Emma', 'Steiner', 14, 'jugend', 1, '', 0, '', [], '', '', null],
    ['Jonas', 'Wimmer', 13, 'jugend', 1, '', 0, '', [], '', '', null],
    ['Luis', 'Moser', 12, 'kinder', 3, '', 0, '', [], '', '', null],
    ['Hanna', 'Berger', 8, 'kinder', 1, '', 0, '', [], '', '', null],
    ['Veronika', 'Schmid', 55, '', 0, 'aktiv', 30, '', [], '', '', 'vorstand'],
    ['Franz', 'Huber', 79, 'ehemalig', 0, 'ehren', 60, 'HLM', [], '', '', null],
    ['Josef', 'Gruber', 84, 'ehemalig', 0, 'ehren', 65, 'HBM', [], '', '', null],
    ['Maria', 'Wagner', 69, '', 0, 'foerdernd', 40, '', [], '', '', null],
    ['Herbert', 'Lindner', 60, '', 0, 'foerdernd', 25, '', [], '', '', null],
    ['Elisabeth', 'Koller', 75, '', 0, 'foerdernd', 50, '', [], '', '', null],
    ['Rudolf', 'Danner', 49, '', 0, 'foerdernd', 12, '', [], '', '', null],
    ['Christine', 'Huber', 45, '', 0, 'foerdernd', 8, '', [], '', '', null],
    ['Alois', 'Stadler', 66, 'ehemalig', 0, 'aktiv', 48, 'HLM', ['Truppführer', 'Maschinist für Löschfahrzeuge'], '', '', null],
];
$streets = ['Kreuzstraße', 'Hauptstraße', 'Kirchweg', 'Am Bach', 'Schulstraße', 'Bergstraße', 'Lindenweg', 'Feldweg'];
$insP = $db->prepare("INSERT INTO mb_people (first_name, last_name, birth_date, street, zip, city, phone, mobile, email, notes, user_id, club_kind, club_since, club_until, division, service_since, service_until, licence, size_jacket, size_trousers, size_boots, size_gloves, size_helmet)
    VALUES (?, ?, ?, ?, '94424', 'Mariakirchen', ?, ?, ?, '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$insE = $db->prepare('INSERT INTO mb_entries (person_id, kind, catalog_id, text, date_from, date_to, place, fit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$pid = [];
foreach ($people as $n => [$first, $last, $age, $div, $svc, $club, $clubYears, $rank, $courses, $resp, $function, $account]) {
    // Ein paar runde Geburtstage, Altersgrenzen und Jubiläen fallen in die nächsten Wochen, damit Auswertungen und Monatsmail etwas zeigen
    $birth = $day($age, in_array($n, [6, 18, 23, 27, 29, 30], true) ? 35 : -(($n * 37) % 330) - 40);
    $service = $div !== '' && $svc ? $day($svc, $n === 12 || $n === 1 ? 20 : -(($n * 53) % 300) - 10) : null;
    if ($div === 'ehemalig') $service = $day($age - 16, -100);
    $insP->execute([$first, $last, $birth, $streets[$n % count($streets)] . ' ' . ($n % 23 + 1), '08723 ' . (9000 + $n * 17), '0170 ' . (1234500 + $n * 131),
        strtolower(strtr("$first.$last", ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'])) . '@example.org', $account ? $users[$account] : null,
        $club, $club !== '' ? $day($clubYears, $n === 29 || $n === 30 ? 25 : -(($n * 29) % 300) - 10) : null, $n === 33 ? $day(1) : null,
        $div, $service, $div === 'ehemalig' ? $day(max(1, $age - 63)) : null,
        $div === 'aktiv' ? ['B', 'B, BE', 'B, BE, C1, C1E', 'B, BE, C, CE'][$n % 4] : '',
        $div !== '' ? (string) [48, 50, 52, 54, 56][$n % 5] : '', $div !== '' ? (string) [48, 50, 52, 54][$n % 4] : '', $div !== '' ? (string) (40 + $n % 7) : '',
        $div !== '' ? (string) (8 + $n % 4) : '', $div !== '' ? ['S', 'M', 'L'][$n % 3] : '']);
    $id = $pid[$n] = (int) $db->lastInsertId();
    if (!in_array($div, ['aktiv', 'ehemalig'], true)) {
        if ($div === 'jugend') $insE->execute([$id, 'test', $catalog['test_level']['Stufe 1 (Bronze)'], 'Wissenstest', $day(1, -60), null, 'Landkreis', null]);
        continue;
    }
    $start = $service ?? $birth;
    foreach (array_merge($basic, $courses) as $i => $c) $insE->execute([$id, 'course', $catalog['course'][$c], '', date('Y-m-d', strtotime("$start +" . ($i * 9 + 3) . ' months')), null, $i > 4 ? 'SFS Geretsried' : 'Landkreis', null]);
    $ranks = array_slice(array_keys($catalog['rank']), 0, (int) array_search($rank, array_keys($catalog['rank'])) + 1);
    foreach ($ranks as $i => $r) $insE->execute([$id, 'rank', $catalog['rank'][$r], '', date('Y-m-d', strtotime("$start +" . ($i * 2 + ($i ? 1 : 0)) . ' years')), null, '', null]);
    if ($function !== '') $insE->execute([$id, 'function', null, $function, $day(min(8, $svc), -30), null, '', null]);
    if ($svc >= 3) {
        $insE->execute([$id, 'test', $catalog['test_level']['Stufe 1 (Bronze)'], 'Die Gruppe im Löscheinsatz', date('Y-m-d', strtotime("$start +2 years")), null, 'Gerätehaus', null]);
        if ($svc >= 8) $insE->execute([$id, 'test', $catalog['test_level']['Stufe 3 (Gold)'], 'Technische Hilfeleistung', date('Y-m-d', strtotime("$start +7 years")), null, 'Gerätehaus', null]);
    }
    if ($svc >= 25) $insE->execute([$id, 'honor', $catalog['honor']['Staatliches Feuerwehr-Ehrenzeichen 25 Jahre'], '', date('Y-m-d', strtotime("$start +25 years +2 months")), null, '', null]);
    if ($div === 'aktiv' && str_contains($rank, 'M') && $n % 3 === 0) $insE->execute([$id, 'driver', null, 'TSF-W', $day(1, -45), null, '', null]);
    // Atemschutz: der jüngste Eintrag je Art entscheidet
    if ($resp !== '') {
        $valid = ['ok' => 200, 'soon' => 12, 'overdue' => -20, 'unfit' => 200][$resp];
        $insE->execute([$id, 'g26', null, '', date('Y-m-d', strtotime(($valid - 1080) . ' days')), date('Y-m-d', strtotime("$valid days")), '', $resp === 'unfit' ? 0 : 1]);
        $insE->execute([$id, 'load_test', null, '', date('Y-m-d', strtotime(($resp === 'ok' ? 90 : 300) * -1 . ' days')), date('Y-m-d', strtotime(($resp === 'ok' ? 275 : 65) . ' days')), '', null]);
    }
}
// Vereinsämter und -ehrungen
$insE->execute([$pid[25], 'club_office', null, '1. Vorstand', $day(6, -60), null, '', null]);
$insE->execute([$pid[29], 'club_office', null, 'Kassier', $day(10), $day(2), '', null]);
$insE->execute([$pid[26], 'club_honor', null, 'Ehrenmitglied', $day(5, -10), null, '', null]);
$insE->execute([$pid[27], 'club_honor', null, '60 Jahre Mitglied', $day(5, -10), null, '', null]);
// Persönliche Ausrüstung aus der Inventur ausgeben
$vests = $db->query("SELECT id FROM gw_items WHERE name LIKE 'Warnweste%' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
foreach (array_slice($pid, 0, count($vests)) as $i => $p) $db->prepare('UPDATE gw_items SET holder_id = ? WHERE id = ?')->execute([$p, $vests[$i]]);
$db->prepare("UPDATE gw_items SET holder_id = ? WHERE name LIKE 'Handscheinwerfer%' ORDER BY id LIMIT 1")->execute([$pid[0]]);

// Dokumente: Vorlagen den Kategorien zuordnen, Ausgaben mit Unterschrift, eine Rückgabe mit Schaden, Erklärungen in allen Zuständen
$tplId = fn($name) => (int) $db->query('SELECT id FROM doc_templates WHERE name = ' . $db->quote($name))->fetchColumn();
foreach (['Sorgfaltsvereinbarung Funkmeldeempfänger' => 'Melder', 'Schlüsselübergabe' => 'Schlüssel', 'Ausgabe persönliche Schutzausrüstung' => 'Schutzausrüstung'] as $t => $c) {
    $db->prepare('INSERT IGNORE INTO doc_template_categories (template_id, category_id) VALUES (?, ?)')->execute([$tplId($t), $cat[$c]]);
}
// Eine erfundene Unterschrift: zwei, drei Schwünge, bei jedem Namen etwas anders
$scribble = function (string $seed) {
    $r = crc32($seed);
    $strokes = [];
    for ($s = 0; $s < 2 + $r % 2; $s++) {
        $pts = [];
        $x0 = .06 + $s * .3 + ($r >> ($s + 3) & 7) / 100;
        for ($i = 0; $i <= 40; $i++) {
            $t = $i / 40;
            $pts[] = [round(min(.97, $x0 + $t * .32), 4), round(.55 + .22 * sin($t * (9 + ($r >> $s & 3)) + $s) * (1 - $t * .4) - .1 * $t, 4)];
        }
        $strokes[] = $pts;
    }
    return json_encode($strokes);
};
$person = fn(int $id) => $db->query("SELECT * FROM mb_people WHERE id = $id")->fetch();
$itemRow = fn(int $id) => $db->query("SELECT i.*, c.name AS category, k.code FROM gw_items i LEFT JOIN gw_categories c ON c.id = i.category_id LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id WHERE i.id = $id")->fetch();
$issue = function (int $pid, int $iid, int $daysAgo) use ($db, $tplId, $scribble, $person, $itemRow) {
    $p = $person($pid); $i = $itemRow($iid);
    $db->prepare('UPDATE gw_items SET holder_id = ? WHERE id = ?')->execute([$pid, $iid]);
    $tid = doc_suggest('issue', $i['category_id']);
    if (!$tid) return;
    $t = doc_template($tid);
    $when = date('Y-m-d H:i:s', strtotime("-$daysAgo days 19:30"));
    doc_create(['template' => $t, 'person_id' => $pid, 'item_id' => $iid, 'signed_at' => $when,
        'body' => doc_fill($t['body'], array_merge(doc_vars($p, $i, ['ausgebender' => 'Georg Wagner']), ['datum' => date('d.m.Y', strtotime($when))])),
        'data' => ['Person' => mb_name($p), 'Gerät' => $i['name'], 'Kategorie' => $i['category'], 'Seriennummer' => $i['serial'] ?: '–', 'Code' => $i['code']],
        'signer_name' => mb_name($p), 'signature' => $scribble(mb_name($p))]);
};
$melder = $items['Funkmeldeempfänger'];
foreach ([0, 1, 3, 5, 7, 9, 10] as $k => $n) $issue($pid[$n], $melder[$k], 400 - $k * 37);
foreach ([0, 1, 2] as $k => $n) $issue($pid[$n], $items['Schlüssel Gerätehaus'][$k], 900 - $k * 120);
foreach (array_slice($pid, 0, 4) as $k => $p) {
    $vest = (int) $db->query("SELECT id FROM gw_items WHERE holder_id = $p AND name LIKE 'Warnweste%'")->fetchColumn();
    if ($vest) { $db->exec("UPDATE gw_items SET holder_id = NULL WHERE id = $vest"); $issue($p, $vest, 200 + $k * 20); }
}
// Rückgabe mit Schaden: Melder Nr. 8 war bei Karla Bauer
$issue($pid[3], $melder[7], 300);
$p = $person($pid[3]); $i = $itemRow($melder[7]); $t = doc_template($tplId('Rückgabeprotokoll'));
$state = 'beschädigt – Gehäuse gesprungen, Display ohne Anzeige';
$db->exec("UPDATE gw_items SET holder_id = NULL WHERE id = {$melder[7]}");
doc_create(['template' => $t, 'person_id' => $pid[3], 'item_id' => $melder[7], 'signed_at' => date('Y-m-d 20:10:00', strtotime('-12 days')),
    'body' => doc_fill($t['body'], array_merge(doc_vars($p, $i, ['zustand' => $state, 'ausgebender' => 'Georg Wagner']), ['datum' => date('d.m.Y', strtotime('-12 days'))])),
    'data' => ['Person' => mb_name($p), 'Gerät' => $i['name'], 'Kategorie' => $i['category'], 'Seriennummer' => $i['serial'] ?: '–', 'Code' => $i['code'], 'Zustand' => $state],
    'signer_name' => mb_name($p), 'signature' => $scribble(mb_name($p)), 'second_name' => 'Georg Wagner', 'second_signature' => $scribble('Georg Wagner')]);
$db->prepare('INSERT INTO gw_defects (item_id, reported_by, text, unready, created_at) VALUES (?, ?, ?, 1, ?)')->execute([$melder[7], $users['geraetewart'], 'Bei der Rückgabe von Karla Bauer: ' . $state, date('Y-m-d 20:10:00', strtotime('-12 days'))]);
gw_refresh_status($melder[7]);
// Erklärungen: Datenschutz bei den meisten, Fotos teils abgelaufen, Verschwiegenheit bei einigen Aktiven, Eltern bei der Jugend
$declare = function (int $pid, string $name, int $daysAgo, ?string $guardian = null) use ($tplId, $scribble, $person) {
    $p = $person($pid); $t = doc_template($tplId($name));
    $when = date('Y-m-d H:i:s', strtotime("-$daysAgo days 18:00"));
    doc_create(['template' => $t, 'person_id' => $pid, 'signed_at' => $when,
        'body' => doc_fill($t['body'], array_merge(doc_vars($p, null, ['erziehungsberechtigter' => $guardian ?? '…']), ['datum' => date('d.m.Y', strtotime($when))])),
        'data' => ['Person' => mb_name($p), 'Geboren' => mb_date($p['birth_date'])] + ($guardian ? ['Erziehungsberechtigte/r' => $guardian] : []),
        'signer_name' => $guardian ?? mb_name($p), 'signature' => $scribble($guardian ?? mb_name($p))]);
};
foreach ($pid as $n => $p) if ($n % 4 !== 3 && $n < 30) $declare($p, 'Datenschutz-Einwilligung', 500 - $n * 9);
foreach ([0, 1, 2, 5, 7, 9, 13] as $n) $declare($pid[$n], 'Einwilligung Fotos und Veröffentlichung', $n % 2 ? 780 : 120);
foreach ([0, 1, 2, 4, 5, 6] as $n) $declare($pid[$n], 'Verschwiegenheitserklärung', 1000 - $n * 50);
$declare($pid[18], 'Einverständnis Erziehungsberechtigte', 90, 'Petra Zeller');
$declare($pid[19], 'Einverständnis Erziehungsberechtigte', 400, 'Markus Hofbauer');
$declare($pid[20], 'Einverständnis Erziehungsberechtigte', 355, 'Sandra Aigner');

// Fahrzeuge: mit ihrem Standort verknüpfen, HU einmal bald fällig, Einsätze und Fahrten der letzten Monate
$veh = $db->query("SELECT short, id FROM fz_vehicles")->fetchAll(PDO::FETCH_KEY_PAIR);
$link = $db->prepare('UPDATE fz_vehicles SET location_id = (SELECT id FROM gw_locations WHERE name = ? AND parent_id IS NULL LIMIT 1), hu_due = ?, hu_reminded = NULL, plate = ?, built = ? WHERE id = ?');
if (isset($veh['TSF-W'])) $link->execute(['TSF-W', date('Y-m-d', strtotime('+20 days')), 'PAN-FM 461', 2019, $veh['TSF-W']]);
if (isset($veh['MTW'])) $link->execute(['MTW', date('Y-m-d', strtotime('+230 days')), 'PAN-FM 141', 2014, $veh['MTW']]);
// Jahresprüfung je Fahrzeug (Standortprüfung: die Beladung kommt bei der Prüfung aus der Inventur dazu); Sollwerte je Fahrzeug
$vehicleCheck = fn(string $front, string $rear) => "# Fahrzeug allgemein\nLenksystem | spielfrei\nSondersignalanlage\nScheibenwaschanlage\nRollläden/Türen\nGerätehalterungen\n"
    . "Fahrzeugbeleuchtung\nLadehalterungen\nFahrzeugbatterie\n# Flüssigkeitskontrolle\nMotoröl\nKühlung\nKraftstoff\nLenkung\nKupplung\nBremsanlage\nScheibenwaschanlage\n"
    . "# Bereifung\nReifendruck vorne | Soll $front bar\nReifendruck hinten | Soll $rear bar\nReifenalter | DOT (Woche/Jahr) in die Bemerkung\nProfiltiefe/Beschädigung | Profiltiefe in mm in die Bemerkung\n"
    . "# Beladung allgemein\nVollständig\nGewichtskontrolle\n# Technische Prüffristen\nHauptuntersuchung | nächsten Termin in die Bemerkung\n# Ausstattung\nLardis System";
foreach (['MTW' => ['3,8', '4,6', 40], 'TSF-W' => ['7,5', '5,7', 20]] as $short => [$front, $rear, $days]) {
    $loc = $db->prepare('SELECT id FROM gw_locations WHERE name = ? AND parent_id IS NULL LIMIT 1');
    $loc->execute([$short]);
    if (!($loc = $loc->fetchColumn())) continue;
    $db->prepare('INSERT INTO gw_templates (name, interval_months, points) VALUES (?, 12, ?)')->execute(["Jahresprüfung $short", $vehicleCheck($front, $rear)]);
    $tid = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO gw_template_targets (template_id, location_id) VALUES (?, ?)')->execute([$tid, $loc]);
    gw_sync_template($tid);
    $db->prepare('UPDATE gw_location_templates SET next_due = ? WHERE template_id = ?')->execute([date('Y-m-d', strtotime("+$days days")), $tid]);
}
$drivers = $db->query("SELECT id FROM mb_people WHERE division = 'aktiv' AND service_until IS NULL ORDER BY id LIMIT 6")->fetchAll(PDO::FETCH_COLUMN);
$insI = $db->prepare('INSERT INTO ez_incidents (date, time, keyword, place, text, is_public) VALUES (?, ?, ?, ?, ?, ?)');
$insV = $db->prepare('INSERT INTO ez_incident_vehicles (incident_id, vehicle_id) VALUES (?, ?)');
$insT = $db->prepare('INSERT INTO fz_trips (vehicle_id, date, driver_id, purpose, reason, km_start, km_end, incident_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
// Fahrten nach Datum, damit die km-Stände steigen
$trips = [];
foreach ([
    [160, '02:14', 'Brand Kamin', 'Mariakirchen, Kirchweg', 'Kaminbrand, mit dem Kaminkehrer abgearbeitet.', 1, ['TSF-W' => 6, 'MTW' => 6]],
    [118, '17:40', 'VU, Öl auf Fahrbahn', 'Kreisstraße PAN 23', '', 1, ['TSF-W' => 9]],
    [75, '13:05', 'Baum auf Fahrbahn', 'Kollbachtal, Höhe Mühle', 'Sturmschaden, Baum mit der Motorsäge beseitigt.', 1, ['TSF-W' => 11]],
    [41, '21:52', 'Brandmeldeanlage', 'Gewerbegebiet Arnstorf', '', 0, ['TSF-W' => 18, 'MTW' => 18]],
    [12, '07:30', 'Unterstützung Rettungsdienst', 'Mariakirchen', 'Tragehilfe.', 0, ['MTW' => 4]],
] as [$ago, $time, $keyword, $place, $text, $public, $cars]) {
    $insI->execute([date('Y-m-d', strtotime("-$ago days")), $time, $keyword, $place, $text, $public]);
    $iid = (int) $db->lastInsertId();
    // Zwei Bilder aus der Galerie beim Kaminbrand (für Website und Einsatzbericht)
    if ($keyword === 'Brand Kamin') foreach (['tsf-w-nacht', 'mtw-heck-offen'] as $sort => $img) $db->prepare('INSERT IGNORE INTO ez_images (incident_id, image, sort) SELECT ?, name, ? FROM gl_images WHERE name = ?')->execute([$iid, $sort, $img]);
    foreach ($cars as $v => $dist) { if (isset($veh[$v])) $insV->execute([$iid, $veh[$v]]); $trips[] = [$ago, $v, 'einsatz', "$keyword, $place", $dist, $iid]; }
}
array_push($trips, [140, 'TSF-W', 'uebung', 'Übungsabend Wasserförderung am Kollbach', 5, null], [96, 'MTW', 'sonstiges', 'Jugendfeuerwehr zum Wissenstest nach Eggenfelden', 38, null],
    [60, 'TSF-W', 'werkstatt', 'Inspektion und Bremsenprüfung, Werkstatt Huber', 22, null], [33, 'TSF-W', 'uebung', 'Leistungsprüfung THL, Probe am Gerätehaus', 2, null],
    [20, 'MTW', 'werkstatt', 'Reifenwechsel Winterreifen', 14, null], [5, 'TSF-W', 'uebung', 'Übungsabend Gerätekunde', 3, null]);
usort($trips, fn($a, $b) => $b[0] <=> $a[0]);
$km = ['TSF-W' => 18240, 'MTW' => 61210];
foreach ($trips as $i => [$ago, $v, $purpose, $reason, $dist, $iid]) {
    if (!isset($veh[$v]) || !$drivers) continue;
    $insT->execute([$veh[$v], date('Y-m-d', strtotime("-$ago days")), $drivers[$i % count($drivers)], $purpose, $reason, $km[$v], $km[$v] += $dist, $iid, $users['geraetewart'] ?? null]);
}

// Termine: Monatsübung am ersten Freitag, Jugend alle zwei Wochen, Vereinstermine, eine interne Besprechung, zwei vergangene
$insD = $db->prepare('INSERT INTO tm_dates (date, time, title, place, note, kind, is_public) VALUES (?, ?, ?, ?, ?, ?, ?)');
for ($m = -1; $m <= 5; $m++) $insD->execute([date('Y-m-d', strtotime('first friday of ' . date('Y-m', strtotime("first day of $m months")))), '19:00', 'Monatsübung', 'Gerätehaus', $m === 1 ? 'Thema: Technische Hilfeleistung' : '', 'feuerwehr', 1]);
for ($w = 0; $w < 8; $w++) $insD->execute([date('Y-m-d', strtotime('next tuesday +' . (2 * $w) . ' weeks')), '18:00', 'Gruppenstunde', 'Gerätehaus', '', 'jugend', 1]);
$insD->execute([date('Y-m-d', strtotime('+9 days')), '20:00', 'Führungsbesprechung', 'Gerätehaus', 'Einsatzplanung Winter', 'feuerwehr', 0]);
$insD->execute([date('Y-m-d', strtotime('second saturday of next month')), '19:30', 'Weihnachtsfeier', 'Gasthaus Huber', '', 'verein', 1]);
$insD->execute([date('Y-m-d', strtotime('+70 days')), '19:30', 'Jahreshauptversammlung mit Neuwahlen', 'Gasthaus Huber', 'Anträge bis eine Woche vorher an den Vorstand.', 'verein', 1]);
$insD->execute([date('Y-m-d', strtotime('-20 days')), '14:00', 'Leistungsprüfung THL', 'Gerätehaus', '', 'feuerwehr', 1]);

// Hochgeladene Dokumente: kleine PDFs als Platzhalter (Fahrzeugschein, Prüfbericht läuft bald ab, Versicherung allgemein, Nachweis)
$pdfFile = function (string $title) {
    $p = new Pdf(); $p->addPage(); $p->text(20, 30, $title, 16, true); $p->text(20, 40, 'Testdokument (Platzhalter)', 10);
    ob_start(); @$p->output('x.pdf'); $tmp = tempnam(sys_get_temp_dir(), 'ffm'); file_put_contents($tmp, ob_get_clean()); return $tmp;
};
$upload = function (string $title, string $file, array $f) use ($pdfFile) {
    $tmp = $pdfFile($title);
    dc_upload(['name' => $file, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK], $f + ['title' => $title, 'uploaded' => false]);
    @unlink($tmp);
};
if (isset($veh['TSF-W'])) {
    $upload('Fahrzeugschein TSF-W', 'Fahrzeugschein-TSF-W.pdf', ['category_id' => 5, 'vehicle_id' => $veh['TSF-W']]);
    $upload('Prüfbericht Lichtmast', 'Pruefbericht-Lichtmast.pdf', ['category_id' => 6, 'vehicle_id' => $veh['TSF-W'], 'valid_until' => date('Y-m-d', strtotime('+18 days'))]);
}
if (isset($veh['MTW'])) $upload('Fahrzeugschein MTW', 'Fahrzeugschein-MTW.pdf', ['category_id' => 5, 'vehicle_id' => $veh['MTW']]);
$upload('Versicherungsschein Feuerwehr', 'Versicherung-2026.pdf', ['category_id' => 7, 'valid_until' => date('Y-12-31')]);
$upload('Mietvertrag Gerätehaus-Lager', 'Mietvertrag-Lager.pdf', ['category_id' => 8, 'valid_until' => date('Y-m-d', strtotime('-5 days')), 'note' => 'Verlängerung mit der Gemeinde klären.']);
$entry = $db->query("SELECT id, person_id FROM mb_entries WHERE kind = 'course' LIMIT 1")->fetch();
if ($entry) $upload('Lehrgangsurkunde', 'Urkunde-Lehrgang.pdf', ['category_id' => DC_PROOF, 'person_id' => $entry['person_id'], 'entry_id' => $entry['id']]);

// Kasse: zwei Konten ab Vorjahr, Gläubiger-ID der Bundesbank für Tests, Zahlungsdaten (die Hälfte per Lastschrift), Beiträge beider Jahre
$y0 = (int) date('Y') - 1;
$y1 = (int) date('Y');
$db->prepare("INSERT INTO ks_accounts (name, kind, iban, bic, start_date, start_balance, sort) VALUES ('Barkasse', 'bar', '', '', ?, 31240, 1), ('Girokonto Raiffeisenbank', 'bank', 'DE89370400440532013000', 'COBADEFFXXX', ?, 487315, 2)")
    ->execute(["$y0-01-01", "$y0-01-01"]);
$bar = (int) $db->query("SELECT id FROM ks_accounts WHERE kind = 'bar'")->fetchColumn();
$giro = (int) $db->query("SELECT id FROM ks_accounts WHERE kind = 'bank'")->fetchColumn();
foreach (['ks_creditor_id' => 'DE98ZZZ09999999999', 'ks_creditor_account' => $giro, 'ks_closed' => ''] as $k => $v) ks_setting_save($k, $v);
$ibanFor = function (int $n): string {
    $bban = '74061813' . str_pad((string) (1000000 + $n * 7919), 10, '0', STR_PAD_LEFT);
    $num = '';
    foreach (str_split($bban . 'DE00') as $ch) $num .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
    $mod = 0;
    foreach (str_split($num, 7) as $part) $mod = (int) ((string) $mod . $part) % 97;
    return 'DE' . str_pad((string) (98 - $mod), 2, '0', STR_PAD_LEFT) . $bban;
};
$members = $db->query("SELECT id, first_name, last_name, club_kind, club_since FROM mb_people WHERE club_kind <> '' AND club_until IS NULL ORDER BY id")->fetchAll();
$insM = $db->prepare('INSERT INTO ks_members (person_id, method, holder, iban, mandate_ref, mandate_date, fee, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
foreach ($members as $i => $m) {
    if ($m['club_kind'] === 'ehren') continue;
    $method = $i % 5 === 4 ? 'bar' : ($i % 2 ? 'ueberweisung' : 'lastschrift');
    // Einer ohne Mandatsdatum, damit „Mandat unvollständig“ zu sehen ist
    $insM->execute([$m['id'], $method, $i === 2 ? "Eltern {$m['last_name']}" : '', $method === 'lastschrift' || $i % 3 === 0 ? $ibanFor($i) : '',
        $method === 'lastschrift' ? ks_mandate_ref((int) $m['id']) : '', $method === 'lastschrift' && $i !== 6 ? "$y0-0" . (1 + $i % 9) . '-1' . ($i % 9) : null,
        $i === 8 ? 3000 : null, $i === 8 ? 'zahlt freiwillig mehr' : '']);
}
ks_fee_run($y0);
ks_fee_run($y1);
// Vorjahr: Lastschrift im März, die übrigen bar oder per Überweisung bezahlt, einer erlassen
$cand = ks_sepa_candidates($y0);
if ($cand['ok']) ks_sepa_run($y0, "$y0-03-15", $cand['ok']);
foreach ($db->query("SELECT * FROM ks_fees WHERE year = $y0 AND status = 'offen'")->fetchAll() as $k => $f) {
    $f += $db->query('SELECT first_name, last_name FROM mb_people WHERE id = ' . (int) $f['person_id'])->fetch();
    if ($k === 0) { $db->exec("UPDATE ks_fees SET status = 'erlassen', note = 'Vorstandsbeschluss: Härtefall' WHERE id = {$f['id']}"); continue; }
    ks_fee_pay($f, ['id' => $k % 2 ? $bar : $giro], "$y0-0" . (4 + $k % 5) . '-' . (10 + $k));
}
// Laufendes Jahr: zwei bar bezahlt, der Rest offen (Lastschrift steht noch aus)
foreach ($db->query("SELECT f.* FROM ks_fees f JOIN ks_members m ON m.person_id = f.person_id WHERE f.year = $y1 AND m.method = 'bar' LIMIT 2")->fetchAll() as $f) {
    $f += $db->query('SELECT first_name, last_name FROM mb_people WHERE id = ' . (int) $f['person_id'])->fetch();
    ks_fee_pay($f, ['id' => $bar], date('Y-m-d', strtotime('-20 days')));
}
$book = function (int $acc, string $date, int $cents, int $cat, string $who, string $text, ?string $receipt = null) use ($upload, $y1) {
    if ($date > date('Y-m-d') && substr($date, 0, 4) == $y1) return;
    $id = ks_book(['account_id' => $acc, 'date' => $date, 'amount' => $cents, 'category_id' => $cat, 'counterparty' => $who, 'text' => $text]);
    if ($receipt) $upload("Beleg $who", $receipt, ['category_id' => 9, 'booking_id' => $id]);
};
foreach ([$y0, $y1] as $y) {
    for ($mo = 1; $mo <= 12; $mo++) $book($giro, sprintf('%d-%02d-28', $y, $mo), -790, 8, 'Raiffeisenbank', "Kontoführung $mo/$y");
    $book($giro, "$y-01-15", -48600, 7, 'Versicherungskammer Bayern', "Vereinshaftpflicht $y", 'Versicherung.pdf');
    $book($giro, "$y-02-03", -6500, 7, 'Kreisfeuerwehrverband', "Mitgliedsbeitrag KFV $y", 'Rechnung-KFV.pdf');
    $book($giro, "$y-03-20", 150000, 3, 'Gemeinde Mariakirchen', "Zuschuss Vereinsarbeit $y");
    $book($bar, "$y-05-04", 18750, 2, 'Sammlung Florianstag', 'Spendenbox Florianstag');
    $book($bar, "$y-05-04", -21480, 4, 'Metzgerei Wimmer', 'Brotzeit Florianstag', 'Quittung-Metzgerei.jpg');
    $book($bar, "$y-07-13", 412500, 10, 'Sommerfest', 'Kasse Sommerfest (Getränke, Essen)');
    $book($giro, "$y-07-08", -168340, 11, 'Getränke Huber', 'Getränke Sommerfest', 'Rechnung-Huber.pdf');
    $book($bar, "$y-07-13", -32000, 11, 'Musikverein', 'Musik Sommerfest');
    $book($giro, "$y-09-30", 2500, 9, 'Raiffeisenbank', 'Zinsen');
    $book($giro, "$y-10-11", 25000, 2, 'Max Mustermann', 'Spende Jugendfeuerwehr');
    $book($bar, "$y-11-30", -8950, 5, 'Blumen Lindner', 'Geschenk 60. Geburtstag', 'Quittung-Blumen.jpg');
    $book($giro, "$y-12-05", -74900, 6, 'Feuerwehrbedarf Süd', 'Ehrenamtsjacken Vorstand');
    if ("$y-07-15" <= date('Y-m-d')) ks_transfer(['id' => $bar], ['id' => $giro], "$y-07-15", 350000, 'Bareinzahlung Sommerfest');
}
// Stammtisch: Kameraden lesen (sehen, selbst eintragen), der Vorstand verwaltet; alle 2 Wochen, einige mit Wirt, der nächste ohne
$db->exec("UPDATE roles SET read_permissions = CONCAT_WS(',', NULLIF(read_permissions, ''), 'stammtisch') WHERE name = 'Kamerad' AND NOT FIND_IN_SET('stammtisch', read_permissions)");
$db->exec("UPDATE roles SET permissions = CONCAT_WS(',', NULLIF(permissions, ''), 'stammtisch') WHERE name = 'Vorstand' AND NOT FIND_IN_SET('stammtisch', permissions)");
$stDate = $db->prepare("INSERT INTO st_dates (date, time, place, note) VALUES (?, '19:30', 'Gasthaus zur Post', '')");
$stHost = $db->prepare('INSERT INTO st_hosts (date_id, person_id, name) VALUES (?, ?, ?)');
$stPeople = $db->query("SELECT id FROM mb_people WHERE division = 'aktiv' ORDER BY id LIMIT 8")->fetchAll(PDO::FETCH_COLUMN);
$friday = strtotime('friday this week');
foreach (range(-3, 6) as $n) {
    $stDate->execute([date('Y-m-d', strtotime(($n * 14) . ' days', $friday))]);
    $sid = (int) $db->lastInsertId();
    if (($n < 1 || $n % 3 === 2) && $stPeople) $stHost->execute([$sid, $stPeople[($n + 3) % count($stPeople)], '']);
    if ($n === 4) $stHost->execute([$sid, null, 'Sepp vom Schützenverein']);
}

// Karte: Ebenen Wasser, Gebäude, Gefahren mit Beispiel-Arten, Objekten rund um die Ortsmitte und Filtern für die Einsatzansicht
$mapLayer = $db->prepare('INSERT INTO map_layers (name, sort) VALUES (?, ?)');
$mapKind = $db->prepare('INSERT INTO map_kinds (layer_id, name, geometry, short, color, dashed, fields) VALUES (?, ?, ?, ?, ?, ?, ?)');
$mapObj = $db->prepare('INSERT INTO map_objects (kind_id, name, geom, lat, lng, vals, note) VALUES (?, ?, ?, ?, ?, ?, ?)');
$ml = [];
foreach ([['Wasser', 1], ['Gebäude', 2], ['Gefahren', 3]] as [$n, $s]) { $mapLayer->execute([$n, $s]); $ml[$n] = (int) $db->lastInsertId(); }
$hy = "Ruhedruck: Zahl bar\nFließdruck: Zahl bar\nNennweite: Zahl DN\nErgiebigkeit: Zahl l/min\nZustand: Auswahl In Ordnung, Mangel, Außer Betrieb\nZuletzt geprüft: Datum\nLeitung: Verweis Wasserleitung";
$mk = [];
foreach ([['Wasser', 'Unterflurhydrant', 'point', 'U', '#c0392b', 0, $hy], ['Wasser', 'Überflurhydrant', 'point', 'Ü', '#d97b00', 0, $hy],
    ['Wasser', 'Zisterne', 'point', 'Z', '#1f6fd1', 0, "Inhalt: Zahl m³\nZustand: Auswahl In Ordnung, Mangel, Außer Betrieb\nZuletzt geprüft: Datum"],
    ['Wasser', 'Löschteich', 'point', 'T', '#0e9bb5', 0, "Inhalt: Zahl m³\nFrostfrei: Ja/Nein\nZustand: Auswahl In Ordnung, Mangel, Außer Betrieb\nZuletzt geprüft: Datum"],
    ['Wasser', 'Wasserleitung', 'line', '', '#1f6fd1', 0, "Form: Auswahl Ring, Linie, Bus\nNennweite: Zahl DN\nVersorger: Text"],
    ['Gebäude', 'Gerätehaus', 'point', 'FW', '#a72920', 0, "Adresse: Text\nSchlüssel: Text"],
    ['Gebäude', 'Einsatzobjekt', 'area', '', '#7d4cc2', 0, "Objektplan: Ja/Nein\nAnsprechpartner: Text"],
    ['Gefahren', 'Gastank', 'point', 'Gas', '#c9a400', 0, "Inhalt: Zahl l"],
    ['Gefahren', 'Photovoltaik', 'area', '', '#d97b00', 1, "Abschaltung: Text"]] as [$l, $n, $g, $s, $c, $dash, $f]) {
    $mapKind->execute([$ml[$l], $n, $g, $s, $c, $dash, $f]);
    $mk[$n] = (int) $db->lastInsertId();
}
$obj = function (string $kind, string $name, array $geom, array $vals, string $note = '') use ($mapObj, $mk, $db): int {
    $c = isset($geom[0]) && is_array($geom[0]) ? [array_sum(array_column(array_merge(...$geom), 0)) / count(array_merge(...$geom)), array_sum(array_column(array_merge(...$geom), 1)) / count(array_merge(...$geom))] : $geom;
    $mapObj->execute([$mk[$kind], $name, json_encode($geom), round($c[0], 6), round($c[1], 6), $vals ? json_encode($vals, JSON_UNESCAPED_UNICODE) : null, $note]);
    return (int) $db->lastInsertId();
};
$ring = [[48.5368, 12.8618], [48.5371, 12.8652], [48.5356, 12.8671], [48.5340, 12.8655], [48.5343, 12.8622]];
$line = $obj('Wasserleitung', 'Ringleitung Ortsmitte', [[...$ring, $ring[0]], [[48.5371, 12.8652], [48.5389, 12.8668]]], ['form' => 'Ring', 'nennweite' => 150, 'versorger' => 'Zweckverband Wasserversorgung'], 'Höchstens zwei Hydranten gleichzeitig.');
$ago = fn(string $m) => date('Y-m-d', strtotime($m));
foreach ([['Unterflurhydrant', 'H 1', [48.5368, 12.8618], 5.5, 3.8, 100, 1600, 'In Ordnung', $ago('-3 months'), ''],
    ['Unterflurhydrant', 'H 2', [48.5371, 12.8652], 5.2, 3.5, 100, 1400, 'In Ordnung', $ago('-5 months'), ''],
    ['Überflurhydrant', 'H 3', [48.5356, 12.8671], 5.0, 3.9, 150, 2400, 'Mangel', $ago('-14 months'), 'Kappe schwergängig.'],
    ['Unterflurhydrant', 'H 4', [48.5340, 12.8655], 4.8, 2.9, 80, 900, 'In Ordnung', null, 'Im Winter oft zugeparkt.'],
    ['Unterflurhydrant', 'H 5', [48.5389, 12.8668], 4.1, 2.2, 80, 800, 'Außer Betrieb', $ago('-2 months'), 'Außer Betrieb bis zur Reparatur durch den Zweckverband.']] as [$k, $n, $p, $ru, $fl, $dn, $erg, $st, $gp, $note]) {
    $obj($k, $n, $p, array_filter(['ruhedruck' => $ru, 'fließdruck' => $fl, 'nennweite' => $dn, 'ergiebigkeit' => $erg, 'zustand' => $st, 'zuletzt geprüft' => $gp, 'leitung' => $line], fn($v) => $v !== null), $note);
}
$obj('Zisterne', 'Zisterne Süd', [48.5328, 12.8590], ['inhalt' => 100, 'zustand' => 'In Ordnung', 'zuletzt geprüft' => $ago('-8 months')], 'Saugschlauch 2 Längen.');
$obj('Löschteich', 'Löschteich Lohe', [48.5402, 12.8603], ['inhalt' => 450, 'frostfrei' => false, 'zustand' => 'In Ordnung'], 'Zufahrt nur bei trockenem Boden.');
$obj('Gerätehaus', 'Gerätehaus', [48.5362, 12.8628], ['adresse' => 'Kreuzstraße 1', 'schlüssel' => 'Depot links neben dem Tor'], '');
$obj('Einsatzobjekt', 'Grundschule', [[[48.5359, 12.8664], [48.5361, 12.8678], [48.5352, 12.8681], [48.5350, 12.8667]]], ['objektplan' => true, 'ansprechpartner' => 'Hausmeister, Tel. im Objektplan'], 'Zufahrt über den Pausenhof.');
$obj('Gastank', 'Flüssiggastank Hof Brunner', [48.5385, 12.8660], ['inhalt' => 4850], 'Tank hinter der Maschinenhalle.');
$obj('Photovoltaik', 'PV Maschinenhalle', [[[48.5381, 12.8655], [48.5383, 12.8664], [48.5378, 12.8666], [48.5376, 12.8657]]], ['abschaltung' => 'Feuerwehrschalter am Hallentor'], '');
$mapFilter = $db->prepare('INSERT INTO map_filters (name, kinds, conds, radius, max_hits, list_fields, auto, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$mapFilter->execute(['Nächste Löschwasserstellen', implode(',', [$mk['Unterflurhydrant'], $mk['Überflurhydrant'], $mk['Zisterne'], $mk['Löschteich']]), 'Zustand ≠ Außer Betrieb', null, 5, 'Ruhedruck, Inhalt, Zustand', 1, 1]);
$mapFilter->execute(['Gefahren im Umkreis', implode(',', [$mk['Gastank'], $mk['Photovoltaik']]), '', 300, null, 'Hinweis', 1, 2]);
$mapFilter->execute(['Prüfung fällig', implode(',', [$mk['Unterflurhydrant'], $mk['Überflurhydrant'], $mk['Zisterne'], $mk['Löschteich']]), 'Zuletzt geprüft älter als 12 Monate', null, null, 'Zuletzt geprüft', 0, 3]);

$count = fn($t) => $db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
echo "Testdaten angelegt: {$count('gw_locations')} Standorte, {$count('gw_items')} Geräte, {$count('gw_templates')} Prüfvorlagen, {$count('gw_inspections')} Protokolle, {$count('gw_defects')} Mängel, 6 freie Codes, {$count('mb_people')} Personen in der Kartei, {$count('documents')} Dokumente, {$count('ez_incidents')} Einsätze, {$count('fz_trips')} Fahrten, {$count('tm_dates')} Termine, {$count('ks_bookings')} Buchungen, {$count('ks_fees')} Beiträge, {$count('map_objects')} Kartenobjekte.\n";
echo "Testkonten (Passwort Test-Passwort-2026!): geraetewart@, kommandant@, stellvertreter@, kamerad@, vorstand@, jugendwart@, admin@, kassier@, leser@test.local (nur lesen)\n";
echo "Der Code für den zweiten Schritt steht lokal in logic/data/mail.log.\n";
