<?php
// Datenauskunft nach Art. 15 DSGVO für eine Person als PDF zum Aushändigen: alles, was FIREWARE zu ihr speichert (Stammdaten, Verein,
// Dienst, Akte, Benutzerkonto, Beiträge und Zahlungsdaten, Buchungen, Dokumente, ausgegebene Geräte, Fahrten). ?id=…
// Nur mit Schreibrecht Personal oder Mitglieder und nur für Personen, die man in der Kartei sieht; der Abruf steht im Protokoll (pdf.php).
require __DIR__ . '/../../../mitglieder.php';
require __DIR__ . '/../../../pdf.php';
require __DIR__ . '/../../../kasse.php';
mb_page('../../login.php');
if (!auth_can_write(['personal', 'mitglieder'])) auth_deny();
$person = mb_person((int) ($_GET['id'] ?? 0));
if (!$person) { http_response_code(404); exit('Diese Person gibt es nicht.'); }
$db = db();
$id = (int) $person['id'];
$all = function (string $sql) use ($db, $id): array {
    $q = $db->prepare($sql);
    $q->execute([$id]);
    return $q->fetchAll();
};
$eur = fn(int $cent) => number_format($cent / 100, 2, ',', '.') . ' €';

const L = 18, R = 192, BOTTOM = 280;
$pdf = new Pdf();
$pdf->addPage();
$y = 0;
$need = function (float $h) use ($pdf, &$y): void {
    if ($y + $h <= BOTTOM) return;
    $pdf->addPage();
    $y = 20;
};
$section = function (string $title) use ($pdf, &$y, $need): void {
    $need(16);
    $y += 6;
    $pdf->text(L, $y, $title, 12, true);
    $pdf->line(L, $y + 1.6, R, $y + 1.6, .3, .6);
    $y += 7;
};
$row = function (string $label, ?string $value) use ($pdf, &$y, $need): void {
    if ($value === null || $value === '') return;
    $lines = count($pdf->lines($value, R - L - 52, 9.5));
    $need($lines * 4.6 + 1);
    $pdf->text(L, $y, $label, 9.5, false, 'l', .35);
    $y = $pdf->paragraph(L + 52, $y, R - L - 52, $value, 9.5) + 1.2;
};
$list = function (array $items, string $empty = 'Keine.') use ($pdf, &$y, $need): void {
    if (!$items) { $need(6); $pdf->text(L, $y, $empty, 9.5, false, 'l', .4); $y += 5.5; return; }
    foreach ($items as $item) {
        $need(count($pdf->lines($item, R - L - 4, 9.5)) * 4.6 + 1);
        $pdf->text(L, $y, '•', 9.5);
        $y = $pdf->paragraph(L + 4, $y, R - L - 4, $item, 9.5) + 1.2;
    }
};

$pdf->text(L, 16, 'Freiwillige Feuerwehr Mariakirchen', 9.5, true, 'l', .3);
$pdf->text(L, 26, 'Auskunft über gespeicherte Daten', 18, true);
$pdf->text(L, 33, 'nach Art. 15 DSGVO für ' . mb_name($person) . ', Stand ' . date('d.m.Y'), 10.5, false, 'l', .3);
$y = 36;
$y = $pdf->paragraph(L, $y + 6, R - L, 'Diese Aufstellung enthält alle Daten, die in der Verwaltungssoftware FIREWARE der Feuerwehr zu Ihrer Person gespeichert '
    . 'sind. Zweck: Mitgliederverwaltung des Vereins und Organisation des Feuerwehrdienstes; Beiträge und Lastschriften für die Vereinskasse. '
    . 'Die Daten stammen von Ihnen oder aus dem Dienstbetrieb. Kassendaten werden wegen gesetzlicher Aufbewahrungspflichten bis zu 10 Jahre aufbewahrt. '
    . 'Sie haben das Recht auf Berichtigung, Löschung, Einschränkung der Verarbeitung und Widerspruch sowie auf Beschwerde bei der zuständigen '
    . 'Datenschutz-Aufsichtsbehörde. Erteilte Einwilligungen können Sie jederzeit für die Zukunft widerrufen.', 9, false, 1.4);

$section('Stammdaten');
$row('Name', mb_name($person));
$row('Geburtsdatum', $person['birth_date'] ? mb_date($person['birth_date']) : null);
$row('Anschrift', trim("{$person['street']}, {$person['zip']} {$person['city']}", ', '));
$row('Telefon', $person['phone']);
$row('Mobil', $person['mobile']);
$row('E-Mail', $person['email']);
$row('Notizen', $person['notes']);
$row('Erfasst am', mb_date($person['created_at']));

if ($person['club_kind'] !== '') {
    $section('Verein');
    $row('Mitgliedschaft', MB_CLUB[$person['club_kind']] ?? $person['club_kind']);
    $row('Eingetreten', $person['club_since'] ? mb_date($person['club_since']) : null);
    $row('Ausgetreten', $person['club_until'] ? mb_date($person['club_until']) : null);
}
if ($person['division'] !== '') {
    $section('Feuerwehrdienst');
    $row('Abteilung', MB_DIVISIONS[$person['division']] ?? $person['division']);
    $row('Im Dienst seit', $person['service_since'] ? mb_date($person['service_since']) : null);
    $row('Ausgeschieden', $person['service_until'] ? mb_date($person['service_until']) : null);
    $row('Führerschein', $person['licence']);
    $sizes = array_filter(['Jacke' => $person['size_jacket'], 'Hose' => $person['size_trousers'], 'Stiefel' => $person['size_boots'],
        'Handschuhe' => $person['size_gloves'], 'Helm' => $person['size_helmet']], fn($v) => $v !== '');
    $row('Größen', implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($sizes), $sizes)));
}

$section('Akte (Lehrgänge, Dienstgrade, Ehrungen, Untersuchungen …)');
$list(array_map(function ($e) {
    $what = (MB_KINDS[$e['kind']][0] ?? $e['kind']) . (($e['name'] ?? '') !== '' || $e['text'] !== '' ? ': ' . trim(($e['name'] ?? '') . ' ' . $e['text']) : '');
    $when = $e['date_from'] ? mb_date($e['date_from']) . ($e['date_to'] ? ' bis ' . mb_date($e['date_to']) : '') : '';
    $fit = $e['kind'] === 'g26' && $e['fit'] !== null ? ((int) $e['fit'] ? 'geeignet' : 'nicht geeignet') : '';
    return implode(', ', array_filter([$what, $when, $e['place'], $fit], fn($v) => $v !== '' && $v !== null));
}, $all('SELECT e.*, c.name FROM mb_entries e LEFT JOIN mb_catalog c ON c.id = e.catalog_id WHERE e.person_id = ? ORDER BY e.kind, e.date_from')));

if ($person['user_id']) {
    $section('Benutzerkonto');
    $q = $db->prepare('SELECT u.email, u.created_at, u.last_login, r.name AS role, u.totp_secret IS NOT NULL AS app FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
    $q->execute([$person['user_id']]);
    if ($u = $q->fetch()) {
        $row('Anmeldung mit', $u['email']);
        $row('Rolle', $u['role']);
        $row('Angelegt', mb_date($u['created_at']));
        $row('Zuletzt angemeldet', $u['last_login'] ? date('d.m.Y, H:i', strtotime($u['last_login'])) . ' Uhr' : 'nie');
        $row('Zweiter Faktor', $u['app'] ? 'Authenticator-App' : 'Code per E-Mail');
    }
}

$section('Beiträge und Zahlungsdaten');
$m = $all('SELECT * FROM ks_members WHERE person_id = ?')[0] ?? null;
if ($m) {
    $row('Zahlweise', KS_METHODS[$m['method']] ?? $m['method']);
    $row('Kontoinhaber', $m['holder']);
    $row('IBAN', $m['iban'] !== '' ? ks_iban_format($m['iban']) : null);
    $row('BIC', $m['bic']);
    $row('SEPA-Mandat', $m['mandate_ref'] !== '' ? $m['mandate_ref'] . ($m['mandate_date'] ? ' vom ' . mb_date($m['mandate_date']) : '') : null);
    $row('Eigener Beitrag', $m['fee'] !== null ? $eur((int) $m['fee']) : null);
}
$list(array_map(fn($f) => "Beitrag {$f['year']}: " . $eur((int) $f['amount']) . ', ' . (KS_FEE_STATUS[$f['status']] ?? $f['status']) . ($f['paid_on'] ? ' am ' . mb_date($f['paid_on']) : ''),
    $all('SELECT * FROM ks_fees WHERE person_id = ? ORDER BY year')), $m ? 'Keine Beiträge.' : 'Keine.');
$bookings = $all('SELECT date, amount, text FROM ks_bookings WHERE person_id = ? ORDER BY date');
if ($bookings) {
    $need(10);
    $pdf->text(L, $y + 2, 'Buchungen in der Vereinskasse', 10, true);
    $y += 7;
    $list(array_map(fn($b) => mb_date($b['date']) . ': ' . $eur((int) $b['amount']) . ($b['text'] !== '' ? ", {$b['text']}" : ''), $bookings));
}

$section('Dokumente');
$list(array_map(fn($d) => trim($d['title'] . ($d['category'] ? " ({$d['category']})" : '')) . ', ' . ($d['source'] === 'signed' ? 'unterschrieben am ' . mb_date($d['signed_at'] ?: $d['created_at']) : 'abgelegt am ' . mb_date($d['created_at']))
    . ($d['valid_until'] ? ', gültig bis ' . mb_date($d['valid_until']) : '') . ($d['voided_at'] ? ', ungültig' : ''),
    $all('SELECT d.title, d.source, d.signed_at, d.created_at, d.valid_until, d.voided_at, c.name AS category FROM documents d LEFT JOIN dc_categories c ON c.id = d.category_id WHERE d.person_id = ? ORDER BY d.created_at')));

$section('Ausgegebene Geräte und Ausrüstung');
$list(array_map(fn($i) => $i['name'] . ($i['serial'] !== '' ? " (Seriennummer {$i['serial']})" : ''), $all('SELECT name, serial FROM gw_items WHERE holder_id = ? AND retired_at IS NULL ORDER BY name')));

$trips = $all('SELECT t.date, v.short FROM fz_trips t JOIN fz_vehicles v ON v.id = t.vehicle_id WHERE t.driver_id = ? ORDER BY t.date');
if ($trips) {
    $section('Fahrten als Fahrer/in');
    $list([count($trips) . ' Fahrten, ' . mb_date($trips[0]['date']) . ' bis ' . mb_date(end($trips)['date']) . ': '
        . implode(', ', array_map(fn($v, $n) => "$v ($n)", array_keys($c = array_count_values(array_column($trips, 'short'))), $c))]);
}

$hosted = $all('SELECT d.date FROM st_hosts h JOIN st_dates d ON d.id = h.date_id WHERE h.person_id = ? ORDER BY d.date');
if ($hosted) {
    $section('Stammtisch als Wirt');
    $list([implode(', ', array_map(fn($d) => mb_date($d['date']), $hosted))]);
}

$pdf->output('Datenauskunft-' . preg_replace('/[^A-Za-z0-9-]/', '_', $person['last_name'] . '-' . $person['first_name']) . '-' . date('Y-m-d') . '.pdf');
