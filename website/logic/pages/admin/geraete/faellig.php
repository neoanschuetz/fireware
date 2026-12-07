<?php
// Fällige Prüfungen als Explorer (fw_explorer): links Für dich freizugeben, In Arbeit (eigene Berichte), Überfällig, Noch nie geprüft,
// Bald fällig; in der Mitte die Einträge der Gruppe, rechts der gewählte mit „Prüfen“ bzw. „Öffnen“. Freizugebende lassen sich rechts
// alle auf einmal freigeben (POST action=approve). ?gruppe=freigeben|arbeit|overdue|never|soon, ?sel=… (Bericht-id bzw. Gerät-Vorlage
// wie 12-3, Standort-Vorlage o7-3).
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$write = gw_full(true);

// Gesammelt freigeben (nur eigene, nur aus „Wartet auf Freigabe“; Prüfer und Freigeber bleiben verschieden)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'approve') {
    $n = 0;
    $up = $db->prepare("UPDATE gw_inspections SET status = 'freigegeben', approved_at = NOW() WHERE id = ? AND status = 'geprueft' AND approver_id = ? AND inspector_id <> approver_id");
    foreach (array_map('intval', (array) ($_POST['ids'] ?? [])) as $iid) { $up->execute([$iid, $user['id']]); $n += $up->rowCount(); }
    gw_redirect('faellig.php?gruppe=freigeben', $n ? "$n Bericht" . ($n > 1 ? 'e' : '') . ' freigegeben. Sie sind jetzt fertig und gesperrt.' : 'Nichts freigegeben.');
}

// Berichte: zur Freigabe bei mir, in Arbeit bei mir (Name: Gerät, Standort bzw. die Prüfung eines Berichts über Geräte)
$q = $db->prepare("SELECT i.id, i.number, i.version, i.status, i.template_name, i.performed_on, i.item_id, i.location_id AS place,
    COALESCE(g.name, l.name, i.template_name) AS item, (SELECT COUNT(*) FROM gw_inspection_items x WHERE x.inspection_id = i.id) AS devices
    FROM gw_inspections i LEFT JOIN gw_items g ON g.id = i.item_id LEFT JOIN gw_locations l ON l.id = i.location_id
    WHERE (i.status = 'geprueft' AND i.approver_id = ?) OR (i.status = 'entwurf' AND (i.inspector_id = ? OR i.created_by = ?)) ORDER BY i.created_at");
$q->execute([$user['id'], $user['id'], $user['id']]);
$reports = $q->fetchAll();
$groups = ['freigeben' => ['Für dich freizugeben', 'check'], 'arbeit' => ['In Arbeit', 'edit'], 'overdue' => ['Überfällig', 'alert'], 'never' => ['Noch nie geprüft', 'folder'], 'soon' => ['Bald fällig', 'calendar']];
$byState = ['freigeben' => array_values(array_filter($reports, fn($r) => $r['status'] === 'geprueft')), 'arbeit' => array_values(array_filter($reports, fn($r) => $r['status'] === 'entwurf'))]
    + array_fill_keys(['overdue', 'never', 'soon'], []);
foreach (gw_due(gw_settings()['soon_days']) as $d) $byState[gw_due_state($d['next_due'])][] = $d;
$group = isset($groups[$_GET['gruppe'] ?? '']) ? $_GET['gruppe'] : (array_key_first(array_filter($byState)) ?? 'overdue');
$isReport = in_array($group, ['freigeben', 'arbeit'], true);
$key = fn(array $d) => $isReport ? (string) $d['id'] : ($d['item_id'] ?? 'o' . $d['place_id']) . "-{$d['template_id']}";
$sel = null;
foreach ($byState[$group] as $d) if ($key($d) === (string) ($_GET['sel'] ?? '')) $sel = $d;

$flash = gw_flash();
$title = $sel ? $sel['item'] : 'Fällige Prüfungen';
$bare = true;
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$tools = [];
$detail = null;
$what = fn(array $r) => $r['number'] . ($r['version'] > 1 ? ' v' . $r['version'] : '') . ' · ' . ($r['item_id'] || $r['place'] ? $r['template_name'] : ((int) $r['devices'] ? $r['devices'] . ((int) $r['devices'] === 1 ? ' Gerät' : ' Geräte') : $r['template_name']));
if ($sel && $isReport) {
    $tools[] = $write && $group === 'arbeit' ? ['edit', 'Weiter prüfen', "pruefung.php?id={$sel['id']}&bearbeiten"] : ['website', 'Öffnen', "pruefung.php?id={$sel['id']}"];
    $detail = ['title' => $sel['item'], 'back' => "faellig.php?gruppe=$group", 'html' => '<dl><dt>Bericht</dt><dd>' . $h($what($sel)) . '</dd>'
        . '<dt>Prüfung</dt><dd>' . $h($sel['template_name']) . '</dd><dt>Prüfdatum</dt><dd>' . gw_date($sel['performed_on']) . '</dd>'
        . '<dt>Zu tun</dt><dd>' . ($group === 'arbeit' ? 'weiter prüfen und abschließen' : 'ansehen und freigeben') . '</dd></dl>'];
} elseif ($group === 'freigeben' && $byState['freigeben'] && $write) {
    // Alle Freizugebenden auf einmal (wie früher in der Sammelprüfung)
    $detail = ['title' => 'Freigeben', 'back' => 'faellig.php?gruppe=freigeben', 'html' => '<form method="post">' . $token . '<input type="hidden" name="action" value="approve"><ul class="rows">'
        . implode('', array_map(fn($r) => '<li><label class="check"><input type="checkbox" name="ids[]" value="' . $r['id'] . '" checked> <span><strong>' . $h($r['item']) . '</strong><br><small>'
            . $h($what($r) . ' · ' . gw_date($r['performed_on'])) . '</small></span></label><a href="pruefung.php?id=' . $r['id'] . '">ansehen</a></li>', $byState['freigeben']))
        . '</ul><p class="actions"><button type="submit" class="cta">' . icon('check') . 'Ausgewählte freigeben</button></p></form>'];
} elseif ($sel) {
    $place = $sel['item_id'] === null;
    if ($write) {
        $tools[] = ['check', $sel['is_external'] ? 'Ergebnis eintragen' : 'Prüfen', 'pruefung.php?' . ($place ? "ort={$sel['place_id']}" : "geraet={$sel['item_id']}") . "&vorlage={$sel['template_id']}"];
        if (!$place) $tools[] = ['inventory', 'Alle Geräte dieser Prüfung', "pruefung.php?vorlage={$sel['template_id']}"];
    }
    $tools[] = $place ? ['pin', 'Zum Standort', gw_explore($sel['place_id'])] : ['package', 'Zum Gerät', "geraet.php?id={$sel['item_id']}"];
    $detail = ['title' => $sel['item'], 'back' => "faellig.php?gruppe=$group", 'html' => '<dl><dt>Prüfung</dt><dd>' . $h($sel['template']) . ($place ? ' (Standort samt Beladung)' : '') . '</dd>'
        . '<dt>Fällig</dt><dd>' . $h(gw_due_label($sel['next_due'])) . '</dd><dt>Frist</dt><dd>alle ' . (int) $sel['interval_months'] . ' Monate</dd>'
        . ($place ? '' : '<dt>Gerät</dt><dd><a href="geraet.php?id=' . $sel['item_id'] . '">' . $h($sel['item']) . '</a> ' . gw_status_badge($sel['status']) . '</dd>'
        . '<dt>Standort</dt><dd>' . $h(gw_location_path($sel['location_id']) ?: 'ohne Standort') . '</dd>') . '</dl>'
        . ($sel['is_external'] ? '<p class="extern">Prüft eine externe Stelle: ' . $h($sel['external_body'] ?: 'eine geeignete Stelle') . '. Danach das Ergebnis eintragen.</p>' : '')];
}
if ($write) $tools[] = ['file-pen', 'Prüfen', 'durchfuehren.php?neu'];
$tools[] = ['folder', 'Protokolle', 'pruefungen.php'];
$tools[] = ['print', 'Prüfvorlagen', 'vorlagen.php'];
$dot = ['overdue' => 'defekt', 'soon' => 'mangel', 'never' => '', 'freigeben' => 'mangel', 'arbeit' => ''];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Gruppen', 'items' => array_map(fn($k) => [$groups[$k][0], "faellig.php?gruppe=$k", $groups[$k][1], 'count' => count($byState[$k]), 'current' => $k === $group], array_keys($groups))],
    'list' => ['label' => 'Prüfungen', 'title' => $groups[$group][0],
        'items' => array_map(fn($d) => [$d['item'], "faellig.php?gruppe=$group&sel=" . $key($d), null,
            'sub' => $isReport ? $what($d) : $d['template'] . ($d['is_external'] ? ' · extern' : ''),
            'meta' => $isReport ? gw_date($d['performed_on']) : gw_due_label($d['next_due']),
            'dot' => $dot[$group], 'selected' => $sel && $key($sel) === $key($d)], $byState[$group]),
        'empty' => ['freigeben' => 'Nichts für dich freizugeben.', 'arbeit' => 'Kein Bericht in Arbeit.'][$group] ?? 'In dieser Gruppe ist nichts. In den nächsten ' . gw_settings()['soon_days'] . ' Tagen ist nichts weiter fällig.'],
    'detail' => $detail,
    'detailEmpty' => 'Prüfung wählen.',
    'pane' => $sel || ($group === 'freigeben' && $detail) ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
