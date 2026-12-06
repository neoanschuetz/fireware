<?php
// Offene Prüfungen als Explorer (fw_explorer): links Für dich zu bestätigen, Überfällig, Noch nie geprüft, Bald fällig; in der Mitte
// die Prüfungen der Gruppe, rechts die gewählte mit Werkzeug „Prüfen“ bzw. „Öffnen“. ?gruppe=bestaetigen|overdue|never|soon, ?sel=…
// (Gerät-Vorlage, z. B. 12-3, Standort-Vorlage o7-3, oder bei bestaetigen die Nummer des Protokolls).
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$q = $db->prepare("SELECT i.id, i.number, i.version, i.status, i.template_name, i.performed_on, i.item_id, COALESCE(g.name, l.name) AS item, COALESCE(g.location_id, i.location_id) AS location_id
    FROM gw_inspections i LEFT JOIN gw_items g ON g.id = i.item_id LEFT JOIN gw_locations l ON l.id = i.location_id
    WHERE (i.status = 'entwurf' AND i.inspector_id = ?) OR (i.status = 'geprueft' AND i.approver_id = ?) ORDER BY i.created_at");
$q->execute([$user['id'], $user['id']]);
$tasks = $q->fetchAll();
$groups = ['bestaetigen' => ['Für dich zu bestätigen', 'check'], 'overdue' => ['Überfällig', 'alert'], 'never' => ['Noch nie geprüft', 'folder'], 'soon' => ['Bald fällig', 'calendar']];
$byState = array_fill_keys(['overdue', 'never', 'soon'], []);
foreach (gw_due(gw_settings()['soon_days']) as $d) $byState[gw_due_state($d['next_due'])][] = $d;
$byState = ['bestaetigen' => $tasks] + $byState;
$group = isset($groups[$_GET['gruppe'] ?? '']) ? $_GET['gruppe'] : (array_key_first(array_filter($byState)) ?? 'overdue');
$key = fn(array $d) => $group === 'bestaetigen' ? (string) $d['id'] : ($d['item_id'] ?? 'o' . $d['place_id']) . "-{$d['template_id']}";
$sel = null;
foreach ($byState[$group] as $d) if ($key($d) === (string) ($_GET['sel'] ?? '')) $sel = $d;

$title = $sel ? $sel['item'] : 'Offene Prüfungen';
$bare = true;
require __DIR__ . '/../../../admin.php';
$tools = [];
$detail = null;
if ($sel && $group === 'bestaetigen') {
    $tools[] = gw_full(true) ? ['check', $sel['status'] === 'entwurf' ? 'Als Prüfer bestätigen' : 'Freigeben', "pruefung.php?id={$sel['id']}"] : ['website', 'Öffnen', "pruefung.php?id={$sel['id']}"];
    $detail = ['title' => $sel['item'], 'back' => "faellig.php?gruppe=$group", 'html' => '<dl><dt>Protokoll</dt><dd>' . $h($sel['number']) . ($sel['version'] > 1 ? ' v' . $sel['version'] : '') . '</dd>'
        . '<dt>Prüfung</dt><dd>' . $h($sel['template_name']) . '</dd><dt>Geprüft am</dt><dd>' . gw_date($sel['performed_on']) . '</dd>'
        . ($sel['item_id'] ? '<dt>Gerät</dt><dd><a href="geraet.php?id=' . $sel['item_id'] . '">' . $h($sel['item']) . '</a></dd>' : '')
        . '<dt>Standort</dt><dd>' . $h(gw_location_path($sel['location_id']) ?: 'ohne Standort') . '</dd>'
        . '<dt>Zu tun</dt><dd>' . ($sel['status'] === 'entwurf' ? 'als Prüfer bestätigen' : 'freigeben') . '</dd></dl>'];
} elseif ($sel) {
    $place = $sel['item_id'] === null;
    if (gw_full(true)) $tools[] = ['check', $sel['is_external'] ? 'Ergebnis eintragen' : 'Prüfen', 'pruefung.php?' . ($place ? "ort={$sel['place_id']}" : "geraet={$sel['item_id']}") . "&vorlage={$sel['template_id']}"];
    $tools[] = $place ? ['pin', 'Zum Standort', gw_explore($sel['place_id'])] : ['package', 'Zum Gerät', "geraet.php?id={$sel['item_id']}"];
    $detail = ['title' => $sel['item'], 'back' => "faellig.php?gruppe=$group", 'html' => '<dl><dt>Prüfung</dt><dd>' . $h($sel['template']) . ($place ? ' (Standort samt Beladung)' : '') . '</dd>'
        . '<dt>Fällig</dt><dd>' . $h(gw_due_label($sel['next_due'])) . '</dd><dt>Frist</dt><dd>alle ' . (int) $sel['interval_months'] . ' Monate</dd>'
        . ($place ? '' : '<dt>Gerät</dt><dd><a href="geraet.php?id=' . $sel['item_id'] . '">' . $h($sel['item']) . '</a> ' . gw_status_badge($sel['status']) . '</dd>'
        . '<dt>Standort</dt><dd>' . $h(gw_location_path($sel['location_id']) ?: 'ohne Standort') . '</dd>') . '</dl>'
        . ($sel['is_external'] ? '<p class="extern">Nicht selbst prüfen: an ' . $h($sel['external_body'] ?: 'eine geeignete Stelle') . ' geben, dann das Ergebnis eintragen.</p>' : '')];
}
if (gw_full(true)) $tools[] = ['file-pen', 'Prüfung durchführen', 'durchfuehren.php?neu'];
$tools[] = ['folder', 'Prüfprotokolle', 'pruefungen.php'];
$tools[] = ['print', 'Prüfvorlagen', 'vorlagen.php'];
$dot = ['overdue' => 'defekt', 'soon' => 'mangel', 'never' => '', 'bestaetigen' => 'mangel'];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'tree' => ['label' => 'Gruppen', 'items' => array_map(fn($k) => [$groups[$k][0], "faellig.php?gruppe=$k", $groups[$k][1], 'count' => count($byState[$k]), 'current' => $k === $group], array_keys($groups))],
    'list' => ['label' => 'Prüfungen', 'title' => $groups[$group][0],
        'items' => array_map(fn($d) => [$d['item'], "faellig.php?gruppe=$group&sel=" . $key($d), null,
            'sub' => $group === 'bestaetigen' ? $d['number'] . ' · ' . $d['template_name'] : $d['template'] . ($d['is_external'] ? ' · extern' : ''),
            'meta' => $group === 'bestaetigen' ? ($d['status'] === 'entwurf' ? 'bestätigen' : 'freigeben') : gw_due_label($d['next_due']),
            'dot' => $dot[$group], 'selected' => $sel && $key($sel) === $key($d)], $byState[$group]),
        'empty' => $group === 'bestaetigen' ? 'Nichts für dich zu bestätigen.' : 'In dieser Gruppe ist nichts. In den nächsten ' . gw_settings()['soon_days'] . ' Tagen ist nichts weiter fällig.'],
    'detail' => $detail,
    'detailEmpty' => 'Prüfung wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
