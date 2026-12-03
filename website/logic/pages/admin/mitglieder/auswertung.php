<?php
// Auswertungen als Explorer: links die Auswertungen (je nach Rechten: Atemschutz-Fristen, Altersgrenzen, Dienst- und Vereinsjubiläen,
// runde Geburtstage), in der Mitte die Personen, rechts die gewählte mit Link zur Akte. ?a=…, ?i=… (Zeile der Liste).
// Dieselben Listen gehen als Erinnerung per Mail raus (mb_reminders, eingestellt unter Admin › Einstellungen).
require __DIR__ . '/../../../mitglieder.php';
$user = mb_page('../../login.php');
$today = date('Y-m-d');
$year = (int) date('Y');

// Jede Auswertung: [Name, Erklärung, Icon, Zeilen als ['person' => …, 'text' => …, 'date' => …, 'dot' => …]]
$reports = [];
if (mb_service()) {
    $people = array_column(db()->query('SELECT * FROM mb_people')->fetchAll(), null, 'id');
    $reports['atemschutz'] = ['Atemschutz', 'Abgelaufen, nicht geeignet oder in den nächsten ' . mb_settings()['mb_resp_days'] . ' Tagen fällig.', 'alert',
        array_values(array_map(fn($e) => ['person' => $people[$e['person_id']], 'text' => MB_KINDS[$e['kind']][0] . ': ' . mb_resp_label($e), 'date' => $e['date_to'],
            'dot' => mb_resp_state($e) === 'soon' ? 'mangel' : 'defekt'], array_filter(mb_respiratory(), fn($e) => mb_resp_state($e) !== 'ok')))];
}
if (mb_service() || auth_can('uebungen')) {
    $reports['alter'] = ['Altersgrenzen', 'Übertritte und Altersgrenze in den nächsten zwölf Monaten, bereits erreichte bis ein Jahr zurück.', 'users',
        array_map(fn($r) => ['person' => $r['person'], 'text' => "wird {$r['years']} am " . mb_date($r['date']) . " · {$r['what']}", 'date' => $r['date'], 'dot' => $r['date'] < $today ? 'ausgemustert' : null],
            mb_age_limits($today, date('Y-m-d', strtotime('+12 months'))))];
}
if (mb_service()) {
    $reports['dienst'] = ['Dienstjubiläen', "25 und 40 Jahre aktiver Dienst $year und " . ($year + 1) . ' (Staatliches Feuerwehr-Ehrenzeichen).', 'flame',
        array_map(fn($r) => ['person' => $r['person'], 'text' => "{$r['years']} Jahre am " . mb_date($r['date']), 'date' => $r['date']], mb_anniversaries('service_since', [25, 40], "$year-01-01", ($year + 1) . '-12-31'))];
}
if (mb_club()) {
    $reports['verein'] = ['Vereinsjubiläen', "25, 40, 50, 60 und 70 Jahre Mitglied $year und " . ($year + 1) . '.', 'users',
        array_map(fn($r) => ['person' => $r['person'], 'text' => "{$r['years']} Jahre am " . mb_date($r['date']), 'date' => $r['date']], mb_anniversaries('club_since', [25, 40, 50, 60, 70], "$year-01-01", ($year + 1) . '-12-31'))];
    $reports['geburtstage'] = ['Runde Geburtstage', '50, 60, 65, 70, 75 und ab 80 jedes Jahr, in diesem und im nächsten Monat.', 'calendar',
        array_map(fn($r) => ['person' => $r['person'], 'text' => "{$r['years']} am " . mb_date($r['date']), 'date' => $r['date']], mb_birthdays(date('Y-m-01'), date('Y-m-t', strtotime('first day of next month'))))];
}
if (!$reports) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
$key = isset($reports[$_GET['a'] ?? '']) ? $_GET['a'] : array_key_first($reports);
[$label, $explain, , $rows] = $reports[$key];
$i = isset($_GET['i']) && isset($rows[(int) $_GET['i']]) ? (int) $_GET['i'] : null;
$title = $i !== null ? mb_name($rows[$i]['person']) : 'Auswertungen';
$bare = true;
require __DIR__ . '/../../../admin.php';

$tools = [];
$detail = null;
if ($i !== null) {
    $p = $rows[$i]['person'];
    $tools[] = ['account', 'Zur Akte', "liste.php?id={$p['id']}"];
    // Alle Zeilen dieser Auswertung zur selben Person (z. B. mehrere Atemschutz-Fristen)
    $same = array_filter($rows, fn($r) => (int) $r['person']['id'] === (int) $p['id']);
    $detail = ['title' => mb_name($p), 'back' => "auswertung.php?a=$key", 'html' => '<ul class="mini">' . implode('', array_map(fn($r) => '<li' . (($r['dot'] ?? '') === 'defekt' ? ' class="overdue"' : '') . '><span>' . $h($label) . '</span><span>' . $h($r['text']) . '</span></li>', $same)) . '</ul>'
        . '<dl><dt>Geboren</dt><dd>' . mb_date($p['birth_date']) . ($p['birth_date'] ? ' (' . mb_years($p['birth_date']) . ')' : '') . '</dd>'
        . '<dt>Zugehörigkeit</dt><dd>' . $h(implode(', ', array_filter([MB_DIVISIONS[$p['division']] ?? '', mb_club() ? (MB_CLUB[$p['club_kind']] ?? '') : ''])) ?: '–') . '</dd>'
        . ($p['mobile'] !== '' || $p['phone'] !== '' ? '<dt>Telefon</dt><dd>' . $h($p['mobile'] ?: $p['phone']) . '</dd>' : '') . '</dl>'
        . '<p><a class="more" href="liste.php?id=' . $p['id'] . '">Akte öffnen</a></p>'];
}
$tools[] = ['users', 'Kartei', 'liste.php'];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'tree' => ['label' => 'Auswertungen', 'items' => array_map(fn($k, $r) => [$r[0], "auswertung.php?a=$k", $r[2], 'count' => count($r[3]), 'current' => $k === $key], array_keys($reports), $reports)],
    'list' => ['label' => 'Personen', 'title' => $label, 'items' => array_map(fn($r, $n) => [mb_name($r['person'], true), "auswertung.php?a=$key&i=$n", 'sub' => $r['text'],
        'meta' => $r['date'] ? date('d.m.Y', strtotime($r['date'])) : '', 'dot' => $r['dot'] ?? null, 'selected' => $n === $i], $rows, array_keys($rows)),
        'empty' => $key === 'atemschutz' ? 'Alles gültig.' : 'Niemand.'],
    'detail' => $detail,
    'detailEmpty' => $explain,
    'pane' => $i !== null ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
