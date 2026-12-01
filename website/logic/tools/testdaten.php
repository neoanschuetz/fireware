<?php
// Testdaten für Inventur und Mitgliederkartei (nur lokal / zum Ausprobieren, NICHT auf dem Server ausführen):
//   php logic/tools/testdaten.php          füllt eine leere Inventur
//   php logic/tools/testdaten.php --neu    löscht vorher ALLE Daten der Inventur (gw_*), der Kartei (mb_people) und die Testkonten
// Legt Testkonten an (Passwort für alle: Test-Passwort-2026!), Standorte, Fahrzeuge mit Fächern, Geräte, Prüfvorlagen,
// Prüfungen in allen Ständen (fällig, überfällig, Entwurf, freigegeben) und Mängel. Beladung beispielhaft, nicht echt.
// Kartei: erfundene Personen in allen Abteilungen mit Lehrgängen, Atemschutz-Fristen in allen Zuständen, Ehrungen, ausgegebener Ausrüstung.
if (PHP_SAPI !== 'cli') exit;
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../pages/admin/geraete/index.php';
$_SERVER['HTTP_HOST'] = 'localhost:8017';
require __DIR__ . '/../geraete.php';
require __DIR__ . '/../dokumente.php';
$db = db();

if (in_array('--neu', $argv, true)) {
    foreach (['gw_inventory_items', 'gw_inventories', 'gw_defects', 'gw_inspections', 'gw_item_templates', 'gw_templates', 'gw_codes'] as $t) $db->exec("DELETE FROM $t");
    $db->exec('UPDATE gw_items SET predecessor_id = NULL');
    $db->exec('DELETE FROM gw_items');
    $db->exec('DELETE FROM gw_categories');
    $db->exec('UPDATE gw_locations SET parent_id = NULL');
    $db->exec('DELETE FROM gw_locations');
    $db->exec('DELETE FROM mb_people');
    $db->exec("DELETE FROM users WHERE email LIKE '%@test.local'");
} elseif ($db->query('SELECT COUNT(*) FROM gw_items')->fetchColumn() > 0) {
    exit("Die Inventur hat schon Daten. Mit --neu wird vorher alles gelöscht.\n");
}

// Testkonten
$users = [];
$q = $db->prepare('INSERT INTO users (email, name, password_hash, role_id) VALUES (?, ?, ?, ?) AS n ON DUPLICATE KEY UPDATE name = n.name, password_hash = n.password_hash, role_id = n.role_id');
foreach ([['geraetewart', 'Georg Wagner', 8], ['kommandant', 'Konrad Huber', 2], ['stellvertreter', 'Stefan Maier', 3], ['kamerad', 'Karla Bauer', 9], ['vorstand', 'Veronika Schmid', 4], ['jugendwart', 'Julia Lang', 7], ['admin', 'Anton Admin', 1]] as [$k, $name, $role]) {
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
    $db->prepare('INSERT INTO gw_templates (name, category_id, interval_months, is_external, external_body, points) VALUES (?, ?, ?, ?, ?, ?)')->execute([$name, $cat[$c], $months, $ext, $body, $points]);
    $tpl[$c] = (int) $db->lastInsertId();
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
    $r ??= [null, null, null, null];
    $db->prepare('INSERT INTO gw_locations (parent_id, name, description, sort, x, y, w, h) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$parent, $name, ucfirst($kind), $sort, ...$r]);
    $id = (int) $db->lastInsertId();
    gw_assign_code('location', $id);
    foreach ($things as [$iname, $c, $n, $maker]) {
        for ($i = 1; $i <= $n; $i++) {
            $db->prepare("INSERT INTO gw_items (name, category_id, location_id, manufacturer, serial, notes) VALUES (?, ?, ?, ?, ?, '')")
                ->execute([$n > 1 ? "$iname Nr. $i" : $iname, $cat[$c], $id, $maker, $maker !== '' ? mb_strtoupper(mb_substr($maker, 0, 2)) . '-' . random_int(10000, 99999) : '']);
            $iid = (int) $db->lastInsertId();
            gw_assign_code('item', $iid);
            gw_attach_templates($iid);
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

// Ein Gerätetausch mit Vorgänger im Archiv
$old = $items['Atemschutzmaske'][count($items['Atemschutzmaske']) - 1];
$db->prepare("UPDATE gw_items SET status = 'ausgemustert', retired_at = ?, location_id = NULL WHERE id = ?")->execute([date('Y-m-d H:i:s', strtotime('-40 days')), $old]);
$db->prepare("INSERT INTO gw_items (name, category_id, location_id, manufacturer, serial, notes, predecessor_id) SELECT name, category_id, ?, manufacturer, 'DR-77120', '', id FROM gw_items WHERE id = ?")
    ->execute([(int) $db->query("SELECT id FROM gw_locations WHERE name = 'G1'")->fetchColumn(), $old]);
$new = (int) $db->lastInsertId();
gw_assign_code('item', $new);
gw_attach_templates($new);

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

$count = fn($t) => $db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
echo "Testdaten angelegt: {$count('gw_locations')} Standorte, {$count('gw_items')} Geräte, {$count('gw_templates')} Prüfvorlagen, {$count('gw_inspections')} Protokolle, {$count('gw_defects')} Mängel, 6 freie Codes, {$count('mb_people')} Personen in der Kartei, {$count('documents')} unterschriebene Dokumente.\n";
echo "Testkonten (Passwort Test-Passwort-2026!): geraetewart@, kommandant@, stellvertreter@, kamerad@, vorstand@, jugendwart@, admin@test.local\n";
echo "Der Code für den zweiten Schritt steht lokal in logic/data/mail.log.\n";
