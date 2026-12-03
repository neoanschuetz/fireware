<?php
// Meldungen an die Leitstelle (logic/ils.php) als Explorer: links nach Stand (Abmelden, Abgemeldet, Wieder anmelden, Erledigt),
// in der Mitte die Fälle, rechts der gewählte mit dem, was zu tun ist, und den Haken „abgemeldet“ / „wieder angemeldet“.
// Sehen: Inventur oder Fahrzeuge (lesen); abhaken: eins davon mit Schreiben. ?stand=…, ?id=…
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
if (!auth_can(['geraete', 'fahrzeuge'])) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
$report = ils_can_report();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$report) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
    $id = (int) ($_POST['id'] ?? 0);
    $what = $_POST['action'] ?? '';
    $ok = in_array($what, ['off', 'on'], true) && ils_mark($id, $what, $user['id']);
    gw_redirect("ils.php?id=$id", $ok ? ($what === 'off' ? 'Als bei der ILS abgemeldet abgehakt.' : 'Als wieder angemeldet abgehakt. Der Fall ist erledigt.') : 'Das war schon erledigt.');
}
$cases = ils_cases();
$stateOf = array_combine(array_column($cases, 'id'), array_map('ils_state', $cases));
$stand = isset(ILS_STATES[$_GET['stand'] ?? '']) ? $_GET['stand'] : null;
$sel = null;
if (isset($_GET['id'])) foreach ($cases as $c) if ((int) $c['id'] === (int) $_GET['id']) $sel = $c;
if ($sel && !$stand) $stand = $stateOf[$sel['id']];
$counts = array_count_values($stateOf);
$stand ??= !($counts['abmelden'] ?? 0) && ($counts['anmelden'] ?? 0) ? 'anmelden' : 'abmelden';
$list = array_values(array_filter($cases, fn($c) => $stateOf[$c['id']] === $stand));
$flash = gw_flash();
$title = $sel ? ils_label($sel) : 'ILS-Meldungen';
$bare = true;
require __DIR__ . '/../../../admin.php';

$settings = gw_settings();
$when = fn(?string $d) => $d ? gw_date($d, true) : '–';
$icons = ['abmelden' => 'alert', 'abgemeldet' => 'clock', 'anmelden' => 'send', 'erledigt' => 'check'];
$detail = null;
if ($sel) {
    $state = $stateOf[$sel['id']];
    $target = $sel['vehicle_id'] ? '../fahrzeuge/index.php?id=' . $sel['vehicle_id'] : gw_explore($sel['location_id'] ? (int) $sel['location_id'] : null, (int) $sel['item_id']) . ($sel['item_status'] === 'ausgemustert' ? '&archiv' : '');
    $html = '<p><span class="status ' . ['abmelden' => 'defekt', 'abgemeldet' => 'mangel', 'anmelden' => 'defekt', 'erledigt' => 'ok'][$state] . '">' . ILS_STATES[$state] . '</span></p>';
    if (in_array($state, ['abmelden', 'anmelden'], true)) {
        $html .= '<p class="hint">' . $h(ils_howto($sel, $state === 'anmelden')) . '</p>';
        $portal = $sel['vehicle_id'] ? '' : '<a class="ghost" href="' . $h($settings['ils_portal']) . '" target="_blank" rel="noopener">EUS-Portal öffnen</a>';
        if ($report) $html .= '<form method="post"><input type="hidden" name="token" value="' . $h(auth_token()) . '"><input type="hidden" name="id" value="' . $sel['id'] . '">'
            . '<p class="actions"><button type="submit" name="action" value="' . ($state === 'abmelden' ? 'off' : 'on') . '" class="cta">'
            . ($state === 'abmelden' ? 'Bei der ILS abgemeldet' : 'Bei der ILS wieder angemeldet') . '</button>' . $portal . '</p></form>';
        elseif ($portal) $html .= '<p class="actions">' . $portal . '</p>';
    } elseif ($state === 'abgemeldet') {
        $html .= '<p class="muted">Bei der ILS abgemeldet. Sobald ' . ($sel['vehicle_id'] ? 'das Fahrzeug wieder in Dienst gemeldet ist' : 'der Mangel behoben oder das Gerät getauscht ist')
            . ', kommt der Fall unter „Wieder anmelden“.</p>';
    }
    $html .= '<dl><dt>' . ($sel['vehicle_id'] ? 'Fahrzeug' : 'Gerät') . '</dt><dd><a href="' . $h($target) . '">' . $h(ils_label($sel)) . '</a></dd>'
        . ($sel['reason'] !== '' ? '<dt>Grund</dt><dd>' . $h($sel['reason']) . '</dd>' : '')
        . ($sel['vehicle_id'] ? '<dt>Dauer</dt><dd>' . ($sel['long_term'] ? 'länger als 24 Stunden' : 'unter 24 Stunden') . '</dd>' : '')
        . '<dt>Ausfall seit</dt><dd>' . $when($sel['out_at']) . '</dd>'
        . '<dt>Abgemeldet</dt><dd>' . ($sel['off_at'] ? $when($sel['off_at']) . ($sel['off_name'] ? ', ' . $h($sel['off_name']) : '') : '–') . '</dd>'
        . '<dt>Wieder bereit</dt><dd>' . $when($sel['back_at']) . ($sel['note'] !== '' ? ' (' . $h($sel['note']) . ')' : '') . '</dd>'
        . '<dt>Angemeldet</dt><dd>' . match (true) {
            $sel['note'] === 'Ausgemustert' => 'nicht mehr nötig: ausgemustert, dauerhafter Wegfall über die Kreisbrandinspektion',
            $sel['on_at'] && $sel['off_at'] => $when($sel['on_at']) . ($sel['on_name'] ? ', ' . $h($sel['on_name']) : ''),
            $state === 'erledigt' => 'nicht nötig, war nie abgemeldet',
            default => '–',
        } . '</dd></dl>';
    $detail = ['title' => ils_label($sel), 'back' => "ils.php?stand=$state", 'html' => $html];
}
$tools = [['website', 'EUS-Portal', $settings['ils_portal'], true]];
if (auth_can_write('geraete')) $tools[] = ['settings', 'Empfänger', '../einstellungen.php#ils'];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'ILS-Meldungen', 'items' => array_map(fn($k) => [ILS_STATES[$k], "ils.php?stand=$k", $icons[$k], 'count' => $counts[$k] ?? 0, 'current' => $stand === $k], array_keys(ILS_STATES))],
    'list' => ['label' => 'Fälle', 'title' => ILS_STATES[$stand], 'back' => 'ils.php?baum',
        'items' => array_map(fn($c) => [ils_label($c), 'ils.php?id=' . $c['id'], $c['vehicle_id'] ? 'truck' : 'package',
            'sub' => $c['reason'], 'meta' => gw_date($c['out_at']),
            'dot' => in_array($stand, ['abmelden', 'anmelden'], true) ? 'defekt' : '', 'dotTitle' => 'zu tun',
            'selected' => $sel && (int) $sel['id'] === (int) $c['id']], $list),
        'empty' => ['abmelden' => 'Nichts abzumelden.', 'abgemeldet' => 'Nichts bei der ILS abgemeldet.', 'anmelden' => 'Nichts wieder anzumelden.', 'erledigt' => 'Noch nichts erledigt.'][$stand]],
    'detail' => $detail,
    'detailEmpty' => 'Fall wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
