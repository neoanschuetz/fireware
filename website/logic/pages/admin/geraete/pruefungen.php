<?php
// Alle Prüfprotokolle als Explorer (fw_explorer): links nach Stand (Entwurf, vom Prüfer bestätigt, freigegeben), in der Mitte die
// Protokolle (neueste zuerst), rechts das gewählte mit Kerndaten; Öffnen führt zu pruefung.php. ?stand=…, ?sel=…, ?q= sucht.
// Offene Fälligkeiten stehen unter faellig.php.
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$step = isset(GW_STEPS[$_GET['stand'] ?? '']) ? $_GET['stand'] : '';
$search = trim((string) ($_GET['q'] ?? ''));
$sql = "SELECT p.*, i.name AS item, i.location_id, a.name AS inspector, b.name AS approver FROM gw_inspections p JOIN gw_items i ON i.id = p.item_id
    LEFT JOIN users a ON a.id = p.inspector_id LEFT JOIN users b ON b.id = p.approver_id WHERE 1";
$args = [];
if ($step !== '') { $sql .= ' AND p.status = ?'; $args[] = $step; }
if ($search !== '') { $sql .= " AND CONCAT_WS(' ', p.number, p.template_name, i.name, p.performed_by) LIKE ?"; $args[] = '%' . addcslashes($search, '%_\\') . '%'; }
$stmt = $db->prepare($sql . ' ORDER BY p.performed_on DESC, p.number DESC, p.version DESC LIMIT 300');
$stmt->execute($args);
$rows = $stmt->fetchAll();
$counts = array_map('intval', $db->query('SELECT status, COUNT(*) FROM gw_inspections GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR));
$sel = null;
foreach ($rows as $r) if ((int) $r['id'] === (int) ($_GET['sel'] ?? 0)) $sel = $r;

$title = $sel ? $sel['number'] : 'Prüfprotokolle';
$bare = true;
require __DIR__ . '/../../../admin.php';
$keep = http_build_query(array_filter(['stand' => $step, 'q' => $search], 'strlen'));
$tools = [];
$detail = null;
if ($sel) {
    $tools[] = ['website', 'Öffnen', "pruefung.php?id={$sel['id']}"];
    $tools[] = ['package', 'Zum Gerät', "geraet.php?id={$sel['item_id']}"];
    $resultDot = ['bestanden' => 'ok', 'mangel' => 'mangel', 'nicht_bestanden' => 'defekt'];
    $detail = ['title' => $sel['number'] . ($sel['version'] > 1 ? ' v' . $sel['version'] : ''), 'back' => 'pruefungen.php' . ($keep ? "?$keep" : ''),
        'html' => '<dl><dt>Prüfung</dt><dd>' . $h($sel['template_name']) . '</dd>'
            . '<dt>Gerät</dt><dd><a href="geraet.php?id=' . $sel['item_id'] . '">' . $h($sel['item']) . '</a></dd>'
            . '<dt>Standort</dt><dd>' . $h(gw_location_path($sel['location_id']) ?: 'ohne Standort') . '</dd>'
            . '<dt>Geprüft am</dt><dd>' . gw_date($sel['performed_on']) . ($sel['performed_by'] !== '' ? ', ' . $h($sel['performed_by']) : '') . '</dd>'
            . '<dt>Ergebnis</dt><dd><span class="status ' . $resultDot[$sel['result']] . '">' . GW_RESULTS[$sel['result']] . '</span></dd>'
            . '<dt>Stand</dt><dd>' . GW_STEPS[$sel['status']] . '</dd>'
            . '<dt>Prüfer</dt><dd>' . $h($sel['inspector'] ?? '–') . ($sel['inspector_confirmed_at'] ? ' · bestätigt ' . gw_date($sel['inspector_confirmed_at']) : '') . '</dd>'
            . '<dt>Freigabe</dt><dd>' . $h($sel['approver'] ?? '–') . ($sel['approved_at'] ? ' · ' . gw_date($sel['approved_at']) : '') . '</dd></dl>'
            . ($sel['notes'] !== '' ? '<p class="note">' . nl2br($h($sel['notes'])) . '</p>' : '')];
}
$tools[] = ['alert', 'Offene Prüfungen', 'faellig.php'];
$tree = [['Alle', 'pruefungen.php', 'folder', 'count' => array_sum($counts), 'current' => $step === '' && $search === '']];
foreach (GW_STEPS as $k => $label) $tree[] = [$label, "pruefungen.php?stand=$k", $k === 'freigegeben' ? 'check' : 'edit', 'count' => $counts[$k] ?? 0, 'current' => $step === $k];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'search' => ['action' => 'pruefungen.php', 'value' => $search, 'placeholder' => 'Protokoll suchen'],
    'tree' => ['label' => 'Stand', 'items' => $tree],
    'list' => ['label' => 'Protokolle', 'title' => $search !== '' ? "Suche „{$search}“" : ($step !== '' ? GW_STEPS[$step] : 'Alle Protokolle'),
        'items' => array_map(fn($r) => [$r['item'], 'pruefungen.php?' . ($keep ? "$keep&" : '') . "sel={$r['id']}", null,
            'sub' => $r['number'] . ($r['version'] > 1 ? ' v' . $r['version'] : '') . ' · ' . $r['template_name'], 'meta' => gw_date($r['performed_on']),
            'dot' => $r['result'] === 'bestanden' ? '' : ($r['result'] === 'mangel' ? 'mangel' : 'defekt'), 'dotTitle' => GW_RESULTS[$r['result']],
            'selected' => $sel && (int) $sel['id'] === (int) $r['id']], $rows),
        'empty' => $search !== '' ? 'Nichts gefunden.' : 'Noch keine Protokolle. Geprüft wird vom Gerät oder von den offenen Prüfungen aus.'],
    'detail' => $detail,
    'detailEmpty' => 'Protokoll wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
