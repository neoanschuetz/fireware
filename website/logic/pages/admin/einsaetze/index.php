<?php
// Einsätze als Explorer (fw_explorer in admin.php): links die Jahre, in der Mitte die Einsätze, rechts der gewählte mit Fahrzeugen,
// Fahrten aus dem Fahrtenbuch, Bericht, Bildern und Dokumenten. ?jahr=…, ?id=…; Anlegen und Bearbeiten als Fenster (einsatz.php),
// Einsatzbericht als PDF (pdf.php). Öffentliche stehen auch auf der Website unter Feuerwehr › Einsätze.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../einsaetze.php';
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php', 'einsaetze');
$db = db();
$years = ez_years();
$sel = isset($_GET['id']) ? ez_get((int) $_GET['id']) : null;
$year = in_array((int) ($_GET['jahr'] ?? 0), $years, true) ? (int) $_GET['jahr'] : ($sel ? (int) substr($sel['date'], 0, 4) : ($years[0] ?? (int) date('Y')));
$list = ez_list(true, null, $year);
$counts = array_map('intval', $db->query('SELECT YEAR(date), COUNT(*) FROM ez_incidents GROUP BY YEAR(date)')->fetchAll(PDO::FETCH_KEY_PAIR));
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $sel ? $sel['keyword'] : 'Einsätze';
$bare = true;
require __DIR__ . '/../../../admin.php';

$canWrite = auth_can_write('einsaetze');
$tools = $canWrite ? [['plus', 'Neuer Einsatz', 'einsatz.php?neu']] : [];
$detail = null;
if ($sel) {
    $id = (int) $sel['id'];
    if ($canWrite) $tools[] = ['edit', 'Bearbeiten', "einsatz.php?id=$id", false, true];
    $tools[] = ['print', 'Einsatzbericht (PDF)', "pdf.php?id=$id", true];
    if (auth_can('karte')) $tools[] = ['pin', 'Auf der Karte', "../karte/index.php?einsatz=$id"]; // Einsatzansicht: Löschwasser, Gefahren usw. am Einsatzort
    if ($canWrite && auth_can_write('galerie')) $tools[] = ['image', 'Bilder hinzufügen', "../galerie/waehlen.php?einsatz=$id", false, true];
    if (dc_can_edit('einsatz', $id)) $tools[] = ['plus', 'Dokument', "../dokumente/bearbeiten.php?neu&einsatz=$id&zurueck=einsatz", false, true];
    $cars = $sel['vehicle_ids'] ? $db->query('SELECT short FROM fz_vehicles WHERE id IN (' . implode(',', $sel['vehicle_ids']) . ') ORDER BY sort')->fetchAll(PDO::FETCH_COLUMN) : [];
    $q = $db->prepare("SELECT t.*, v.short, CONCAT(p.first_name, ' ', p.last_name) AS driver FROM fz_trips t JOIN fz_vehicles v ON v.id = t.vehicle_id LEFT JOIN mb_people p ON p.id = t.driver_id WHERE t.incident_id = ? ORDER BY v.sort");
    $q->execute([$id]);
    $trips = $q->fetchAll();
    $images = ez_images($id);
    $html = '<dl><dt>Datum</dt><dd>' . date('d.m.Y', strtotime($sel['date'])) . ($sel['time'] ? ', ' . substr($sel['time'], 0, 5) . ' Uhr' : '') . '</dd>'
        . '<dt>Einsatzort</dt><dd>' . $h($sel['place'] ?: '–') . '</dd>'
        . '<dt>Fahrzeuge</dt><dd>' . $h($cars ? implode(', ', $cars) : '–') . '</dd>'
        . '<dt>Website</dt><dd>' . ($sel['is_public'] ? 'öffentlich' : 'intern') . '</dd></dl>';
    $html .= '<h2>Fahrten</h2>' . ($trips ? '<ul class="mini">' . implode('', array_map(fn($t) => '<li><span>' . $h($t['short']) . ' · ' . $h($t['driver'] ?? '–') . '</span><span>'
        . number_format($t['km_end'] - $t['km_start'], 0, ',', '.') . ' km</span></li>', $trips)) . '</ul>' : '<p class="muted">Keine Fahrt im Fahrtenbuch.</p>');
    $html .= '<h2>Bericht</h2>' . ($sel['text'] !== '' ? '<p class="note">' . nl2br($h($sel['text'])) . '</p>' : '<p class="muted">Kein Bericht.</p>');
    $html .= '<h2>Bilder</h2>' . ($images ? '<ul class="shots">' . implode('', array_map(fn($i) => '<li><a href="' . $h(gl_url($i['name'], '../../')) . '" target="_blank"><img src="'
        . $h(gl_url($i['name'], '../../', true)) . '" alt="" loading="lazy"></a><span>' . $h($i['alt']) . '</span></li>', $images)) . '</ul>' : '<p class="muted">Keine Bilder.</p>');
    $html .= '<h2>Dokumente</h2>' . dc_mini(dc_list('d.incident_id = ?', [$id]), '../');
    $detail = ['title' => $sel['keyword'], 'back' => "index.php?jahr=$year", 'html' => $html];
}
$tools[] = ['website', 'Auf der Website', '../../feuerwehr/einsaetze.php', true];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Jahre', 'items' => array_map(fn($y) => [(string) $y, "index.php?jahr=$y", 'calendar', 'count' => $counts[$y] ?? 0, 'current' => $y === $year], $years ?: [$year])],
    'list' => ['label' => 'Einsätze', 'title' => "Einsätze $year", 'items' => array_map(fn($e) => [$e['keyword'], "index.php?jahr=$year&id={$e['id']}", 'siren',
        'sub' => implode(' · ', array_filter([$e['place'], $e['vehicles']])), 'meta' => date('d.m.', strtotime($e['date'])) . ($e['is_public'] ? '' : ' · intern'),
        'selected' => $sel && (int) $sel['id'] === (int) $e['id']], $list), 'empty' => 'Keine Einsätze in diesem Jahr.'],
    'detail' => $detail,
    'detailEmpty' => 'Einsatz wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
