<?php
// Mängel: ?geraet=… meldet einen Mangel an einem Gerät, ?allgemein (&ort=…) einen ohne Gerät (Gerätehaus, Fahrzeug, …), ?melden fragt,
// welches von beiden (dürfen alle Kameraden). Ohne Parameter die Mängel als Explorer (fw_explorer):
// links Offen (nach Fahrzeug/Bereich) und Behoben, in der Mitte die Mängel, rechts der gewählte (?id=…) mit Erledigen. ?f=offen|behoben, ?ort=…
// Eine Meldung an einem Gerät setzt es auf "Mangel gemeldet" oder "nicht einsatzbereit"; jede Meldung benachrichtigt die eingestellten Funktionen.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$db = db();
$full = gw_full();
$itemId = isset($_GET['geraet']) ? (int) $_GET['geraet'] : null;
$item = $itemId ? gw_item($itemId) : null;
$general = isset($_GET['allgemein']);
$choose = isset($_GET['melden']);
if ($itemId && (!$item || $item['status'] === 'ausgemustert')) { http_response_code(404); exit('Dieses Gerät gibt es nicht (mehr).'); }
if (!$item && !$general && !$choose && !$full) auth_deny();
if ($item || $general || $choose) gw_need_write('maengel'); // Mangel melden braucht Schreiben auf „Mängel melden“
$fix = gw_full(true);             // erledigen, einsatzbereit umstellen
$error = null;
$locs = gw_locations();
$where = isset($locs[(int) ($_REQUEST['ort'] ?? 0)]) ? (int) $_REQUEST['ort'] : null; // allgemein: wo (freiwillig)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (($item || $general) && $action === 'report') {
        $text = mb_substr(trim((string) ($_POST['text'] ?? '')), 0, 4000);
        $unready = !empty($_POST['unready']) ? 1 : 0;
        if ($text === '') $error = 'Bitte kurz beschreiben, was nicht passt.';
        else {
            $db->prepare('INSERT INTO gw_defects (item_id, location_id, reported_by, text, unready) VALUES (?, ?, ?, ?, ?)')
                ->execute([$item ? $itemId : null, $item ? null : $where, $user['id'], $text, $unready]);
            $did = (int) $db->lastInsertId();
            $photoError = gw_save_photo($_FILES['photo'] ?? [], "mangel-$did");
            if (!$photoError && gw_photo_path("mangel-$did")) $db->prepare('UPDATE gw_defects SET photo = ? WHERE id = ?')->execute(["mangel-$did", $did]);
            if ($item) gw_refresh_status($itemId);
            $what = $item ? $item['name'] : 'Allgemein' . ($where ? ' – ' . gw_location_path($where) : '');
            gw_mail(gw_settings()['defect_roles'], ($unready ? 'NICHT EINSATZBEREIT: ' : 'Mangel: ') . $what,
                gw_user_name($user) . " meldet einen Mangel.\n\n" . ($item ? "Gerät: {$item['name']}\nOrt: " . (gw_location_path($item['location_id']) ?: '–') : "Allgemeiner Mangel (ohne Gerät)\nOrt: " . ($where ? gw_location_path($where) : '–'))
                . "\nEinsatzbereit: " . ($unready ? 'NEIN' : 'ja') . "\n\n$text\n\n" . gw_url($item ? "geraet.php?id=$itemId" : "maengel.php?id=$did"));
            $thanks = 'Danke, der Mangel ist gemeldet.' . ($photoError ? " Das Foto fehlt: $photoError" : '');
            gw_redirect($item ? "geraet.php?id=$itemId" : ($full ? "maengel.php?id=$did" : 'maengel.php?melden'), $thanks);
        }
    } elseif ($fix && in_array($action, ['resolve', 'unready', 'ready'], true)) {
        $q = $db->prepare('SELECT id, item_id FROM gw_defects WHERE id = ? AND resolved_at IS NULL');
        $q->execute([(int) ($_POST['id'] ?? 0)]);
        $defect = $q->fetch();
        if ($defect) {
            if ($action === 'resolve') $db->prepare('UPDATE gw_defects SET resolved_at = NOW(), resolved_by = ?, resolution = ? WHERE id = ?')->execute([$user['id'], trim((string) ($_POST['resolution'] ?? '')), (int) $_POST['id']]);
            else $db->prepare('UPDATE gw_defects SET unready = ? WHERE id = ?')->execute([$action === 'unready' ? 1 : 0, (int) $_POST['id']]);
            if ($defect['item_id']) gw_refresh_status((int) $defect['item_id']);
        }
        gw_redirect($action === 'resolve' ? 'maengel.php' : 'maengel.php?id=' . (int) $_POST['id'], $action === 'resolve' ? 'Als behoben markiert.' : 'Gespeichert.');
    }
    http_response_code(422);
}

$flash = gw_flash();
// Mangel melden: mit QR-Code am Gerät (scannen) oder allgemein
if ($choose) {
    $title = 'Mangel melden';
    require __DIR__ . '/../../../admin.php';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<p>Wo ist der Mangel?</p>
<ul class="big-choice">
  <li><a href="scan.php?mangel"><?= icon('scan') ?><span><strong>An einem Gerät mit QR-Code</strong><small>Etikett scannen, dann beschreiben</small></span></a></li>
  <li><a href="maengel.php?allgemein"><?= icon('alert') ?><span><strong>Allgemein, ohne Gerät</strong><small>z. B. Gerätehaus, Fahrzeug, fehlendes Material</small></span></a></li>
</ul>
<p class="muted">Gerät ohne lesbares Etikett? <a href="liste.php">In der Inventur suchen</a> und dort „Mangel melden“.</p>
<?php
    require __DIR__ . '/../../../footer.php';
    exit;
}
if (!$item && !$general) {
    // Explorer: Bereich = oberster Standort (Fahrzeug, Gerätehaus …) des Geräts bzw. des allgemeinen Mangels
    $top = function (?int $lid) use ($locs): int { while ($lid !== null && isset($locs[$lid]) && $locs[$lid]['parent_id'] !== null) $lid = $locs[$lid]['parent_id']; return (int) $lid; };
    $cols = "d.*, COALESCE(i.name, 'Allgemeiner Mangel') AS item, COALESCE(i.location_id, d.location_id) AS location_id, u.name AS reporter, u.email";
    $open = $db->query("SELECT $cols FROM gw_defects d LEFT JOIN gw_items i ON i.id = d.item_id LEFT JOIN users u ON u.id = d.reported_by
        WHERE d.resolved_at IS NULL ORDER BY d.unready DESC, d.created_at")->fetchAll();
    $fixed = $db->query("SELECT $cols, r.name AS resolver FROM gw_defects d LEFT JOIN gw_items i ON i.id = d.item_id
        LEFT JOIN users u ON u.id = d.reported_by LEFT JOIN users r ON r.id = d.resolved_by WHERE d.resolved_at IS NOT NULL ORDER BY d.resolved_at DESC LIMIT 50")->fetchAll();
    $sel = null;
    foreach ([...$open, ...$fixed] as $d) if ((int) $d['id'] === (int) ($_GET['id'] ?? 0)) $sel = $d;
    $f = ($_GET['f'] ?? '') === 'behoben' || ($sel && $sel['resolved_at']) ? 'behoben' : 'offen';
    $area = isset($_GET['ort']) && ((int) $_GET['ort'] === 0 || isset($locs[(int) $_GET['ort']])) ? (int) $_GET['ort'] : null; // 0 = ohne Standort, unbekannte = alle
    $areas = [];
    foreach ($open as $d) { $t = $top($d['location_id']); $areas[$t] = ($areas[$t] ?? 0) + 1; }
    $list = $f === 'behoben' ? $fixed : ($area === null ? $open : array_values(array_filter($open, fn($d) => $top($d['location_id']) === $area)));
    $title = $sel ? $sel['item'] : 'Mängel';
    $bare = true;
    require __DIR__ . '/../../../admin.php';
    $token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
    $keep = $f === 'behoben' ? 'f=behoben' : ($area !== null ? "ort=$area" : '');
    $tools = [];
    $detail = null;
    if ($sel) {
        if ($sel['item_id']) $tools[] = ['package', 'Zum Gerät', "geraet.php?id={$sel['item_id']}"];
        $html = '<p>' . ($sel['resolved_at'] ? '<span class="status ok">Behoben</span>' : ($sel['unready'] ? gw_status_badge('defekt') : gw_status_badge('mangel'))) . '</p>'
            . '<p class="note">' . nl2br($h($sel['text'])) . '</p>'
            . '<dl><dt>Gerät</dt><dd>' . ($sel['item_id'] ? '<a href="geraet.php?id=' . $sel['item_id'] . '">' . $h($sel['item']) . '</a>' : 'keins (allgemeiner Mangel)') . '</dd>'
            . '<dt>Standort</dt><dd>' . $h(gw_location_path($sel['location_id']) ?: 'ohne Standort') . '</dd>'
            . '<dt>Gemeldet</dt><dd>' . gw_date($sel['created_at'], true) . ', ' . $h($sel['reporter'] ?: ($sel['email'] ?? 'gelöschter Benutzer')) . '</dd>'
            . ($sel['resolved_at'] ? '<dt>Behoben</dt><dd>' . gw_date($sel['resolved_at'], true) . ($sel['resolver'] ? ', ' . $h($sel['resolver']) : '') . '</dd>'
                . ($sel['resolution'] ? '<dt>Was gemacht</dt><dd>' . $h($sel['resolution']) . '</dd>' : '') : '') . '</dl>'
            . ($sel['photo'] ? '<a href="foto.php?mangel=' . $sel['id'] . '" target="_blank"><img class="thumb" src="foto.php?mangel=' . $sel['id'] . '" alt="Foto zum Mangel" loading="lazy"></a>' : '');
        if ($fix && !$sel['resolved_at']) $html .= '<h2>Erledigen</h2><form class="form" method="post">' . $token . '<input type="hidden" name="id" value="' . $sel['id'] . '">'
            . '<label>Was wurde gemacht?<input name="resolution" maxlength="500" placeholder="z. B. Dichtung getauscht"></label>'
            . '<p class="actions"><button type="submit" name="action" value="resolve" class="cta">Behoben</button>'
            . '<button type="submit" name="action" value="' . ($sel['unready'] ? 'ready' : 'unready') . '" class="ghost">' . ($sel['unready'] ? 'Doch einsatzbereit' : 'Nicht einsatzbereit') . '</button></p></form>';
        $detail = ['title' => $sel['item'], 'back' => 'maengel.php' . ($keep ? "?$keep" : ''), 'html' => $html];
    }
    $tools[] = ['alert', 'Fällige Prüfungen', 'faellig.php'];
    $areaItems = [];
    foreach ($areas as $t => $n) $areaItems[] = [$t ? $locs[$t]['name'] : 'ohne Standort', "maengel.php?ort=$t", $t ? 'folder' : 'package', 'count' => $n, 'current' => $f === 'offen' && $area === $t];
    usort($areaItems, fn($a, $b) => strcasecmp($a[0], $b[0]));
    echo '<main class="page explorer-page">' . $topNav . fw_explorer([
        'tools' => $tools,
        'flash' => $flash,
        'tree' => ['label' => 'Mängel', 'items' => [
            ['Offen', 'maengel.php', 'alert', 'count' => count($open), 'current' => $f === 'offen' && $area === null, 'children' => $areaItems],
            ['Behoben', 'maengel.php?f=behoben', 'check', 'count' => count($fixed), 'current' => $f === 'behoben', 'sep' => true],
        ]],
        'list' => ['label' => 'Mängel', 'title' => $f === 'behoben' ? 'Zuletzt behoben' : ($area === null ? 'Offene Mängel' : ($area ? $locs[$area]['name'] : 'ohne Standort')),
            'items' => array_map(fn($d) => [$d['item'], 'maengel.php?' . ($keep ? "$keep&" : '') . "id={$d['id']}", null,
                'sub' => mb_strimwidth($d['text'], 0, 70, '…'), 'meta' => gw_date($d['resolved_at'] ?? $d['created_at']),
                'dot' => $d['resolved_at'] ? '' : ($d['unready'] ? 'defekt' : 'mangel'), 'dotTitle' => $d['unready'] ? 'nicht einsatzbereit' : 'Mangel',
                'selected' => $sel && (int) $sel['id'] === (int) $d['id']], $list),
            'empty' => $f === 'behoben' ? 'Noch nichts behoben.' : 'Keine offenen Mängel.'],
        'detail' => $detail,
        'detailEmpty' => 'Mangel wählen.',
        'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
    ]) . '</main>';
    require __DIR__ . '/../../../footer.php';
    exit;
}
$title = 'Mangel melden';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($item): ?>
<p class="lead"><?= $h($item['name']) ?></p>
<p class="muted"><?= $h(gw_location_path($item['location_id']) ?: 'ohne Standort') ?></p>
<?php else: ?>
<p class="lead">Allgemeiner Mangel</p>
<p class="muted">Ohne Gerät, z. B. am Gerätehaus, an einem Fahrzeug oder fehlendes Material.</p>
<?php endif ?>
<form class="form" method="post" enctype="multipart/form-data"><?= $token ?><input type="hidden" name="action" value="report">
  <label>Was ist los?<textarea name="text" rows="4" required placeholder="<?= $item ? 'z. B. Kupplung undicht, Schlauch hat ein Loch, fehlt im Fach' : 'z. B. Rolltor klemmt, Licht in der Halle defekt, Warnwesten fehlen' ?>"><?= $h((string) ($_POST['text'] ?? '')) ?></textarea></label>
<?php if (!$item): ?>  <label>Wo? (freiwillig)<select name="ort"><option value="">– nicht zuzuordnen –</option><?= gw_location_options($where) ?></select></label>
<?php endif ?>
  <label class="check"><input type="checkbox" name="unready" value="1"<?= !empty($_POST['unready']) ? ' checked' : '' ?>> <?= $item ? 'Gerät ist nicht einsatzbereit' : 'Dringend: etwas ist nicht einsatzbereit (z. B. Fahrzeug)' ?></label>
  <label><?= icon('camera') ?>Foto (freiwillig)<input type="file" name="photo" accept="image/*"></label><?php /* ohne capture: das Handy bietet Kamera oder schon gemachte Fotos an */ ?>
  <p class="actions"><button type="submit" class="cta">Mangel melden</button><a href="<?= $item ? "geraet.php?id=$itemId" : 'maengel.php?melden' ?>">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; ?>
