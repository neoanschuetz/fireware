<?php
// Sammelprüfung: mehrere Geräte scannen (oder Code abtippen; ein Standort-Etikett holt alle Geräte darin), eine Prüfvorlage wählen
// und alle auf einmal als „in Ordnung“ prüfen. Wählbar sind die Vorlagen der Geräte (Geräte ohne die gewählte werden übersprungen) und
// jede weitere Gerätevorlage: die hat noch keins der Geräte, sie wird dann allen zugeordnet. Je Gerät entsteht ein eigenes Protokoll (alle Prüfpunkte i.O., bestanden), der
// Angemeldete ist Prüfer und bestätigt gleich; die Freigabe bleibt beim Freigeber (Vier-Augen-Prinzip), der sie hier gesammelt erteilt.
// Geräte mit Mängeln nimmt man aus der Liste und prüft sie einzeln (pruefung.php).
// GET ?info=CODE: JSON mit den Geräten zum Code und ihren Prüfvorlagen (für die Liste im Browser).
// GET ?geraete=1,2,3&vorlage=…: mit diesen Geräten und dieser Vorlage beginnen (aus „Prüfung durchführen“)
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
gw_need_write();
$db = db();
$people = gw_users_with('geraete');

// Ein Gerät für die Liste im Browser: mit Code, Standort und seinen Gerätevorlagen samt Fälligkeit; ausgemustert = null
function sp_item(int $iid): ?array {
    $i = gw_item($iid);
    if (!$i || $i['status'] === 'ausgemustert') return null;
    $t = db()->prepare("SELECT t.id, t.name, it.next_due, t.is_external FROM gw_item_templates it JOIN gw_templates t ON t.id = it.template_id WHERE it.item_id = ? AND t.target = 'item' ORDER BY t.name");
    $t->execute([$iid]);
    return ['id' => $iid, 'name' => $i['name'], 'code' => gw_code('item', $iid), 'where' => gw_location_path($i['location_id']), 'status' => $i['status'],
        'templates' => array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'due' => $r['next_due'], 'state' => gw_due_state($r['next_due']), 'external' => (bool) $r['is_external']], $t->fetchAll())];
}

// ---------- Code nachschlagen (für das Skript unten) ----------
if (isset($_GET['info'])) {
    header('Content-Type: application/json; charset=utf-8');
    $code = gw_normalize_code((string) $_GET['info']);
    $q = $db->prepare('SELECT target, target_id FROM gw_codes WHERE code = ?');
    $q->execute([$code]);
    $c = $q->fetch();
    if (!$c || !$c['target']) exit(json_encode(['error' => "Code $code gehört zu keinem Gerät."], JSON_UNESCAPED_UNICODE));
    $ids = $c['target'] === 'item' ? [(int) $c['target_id']]
        : array_map('intval', $db->query("SELECT id FROM gw_items WHERE status <> 'ausgemustert' AND location_id IN (" . implode(',', gw_subtree((int) $c['target_id'])) . ') ORDER BY name')->fetchAll(PDO::FETCH_COLUMN));
    $out = array_values(array_filter(array_map('sp_item', $ids)));
    exit(json_encode(['place' => $c['target'] === 'location' ? gw_location_path((int) $c['target_id']) : null, 'items' => $out], JSON_UNESCAPED_UNICODE));
}

// ---------- Freigeben (der Freigeber, gesammelt) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'approve') {
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
    $n = 0;
    $up = $db->prepare("UPDATE gw_inspections SET status = 'freigegeben', approved_at = NOW() WHERE id = ? AND status = 'geprueft' AND approver_id = ?");
    foreach ($ids as $id) { $up->execute([$id, $user['id']]); $n += $up->rowCount(); }
    gw_redirect('sammelpruefung.php', $n ? "$n Prüfung" . ($n > 1 ? 'en' : '') . ' freigegeben. Die Protokolle sind jetzt gesperrt.' : 'Nichts freigegeben.');
}

// ---------- Alle gescannten als i.O. prüfen ----------
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'check') {
    $q = $db->prepare("SELECT * FROM gw_templates WHERE id = ? AND target = 'item'");
    $q->execute([(int) ($_POST['template'] ?? 0)]);
    $template = $q->fetch() ?: null;
    $items = array_values(array_unique(array_map('intval', (array) ($_POST['items'] ?? []))));
    $date = (string) ($_POST['performed_on'] ?? '');
    $approver = (int) ($_POST['approver'] ?? 0);
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if (!$template) $error = 'Bitte die Prüfung wählen.';
    elseif (!$items) $error = 'Bitte zuerst Geräte scannen.';
    elseif (!fw_date($date) || $date > date('Y-m-d')) $error = 'Bitte ein gültiges Prüfdatum eingeben (nicht in der Zukunft).';
    elseif (!isset($people[$user['id']])) $error = 'Prüfer kann nur sein, wer volles Recht auf die Inventur hat.';
    elseif (!isset($people[$approver]) || $approver === $user['id']) $error = 'Bitte einen Freigeber wählen (eine andere Person als du).';
    else {
        $has = $db->prepare("SELECT 1 FROM gw_item_templates it JOIN gw_items i ON i.id = it.item_id WHERE it.item_id = ? AND it.template_id = ? AND i.status <> 'ausgemustert'");
        $points = json_encode(array_map(fn($p) => isset($p['head']) ? $p : $p + ['state' => 'ok', 'note' => ''], gw_points($template['points'])), JSON_UNESCAPED_UNICODE);
        $next = date('Y-m-d', strtotime("$date +{$template['interval_months']} months"));
        $done = [];
        $skipped = 0;
        $db->beginTransaction();
        // Hat keins der Geräte die Vorlage, ist sie eine weitere: allen (aktiven) zuordnen
        $assignedNew = 0;
        $any = $db->prepare('SELECT COUNT(*) FROM gw_item_templates WHERE template_id = ? AND item_id IN (' . implode(',', $items) . ')');
        $any->execute([$template['id']]);
        if (!$any->fetchColumn()) {
            $add = $db->prepare("INSERT IGNORE INTO gw_item_templates (item_id, template_id) SELECT id, ? FROM gw_items WHERE id = ? AND status <> 'ausgemustert'");
            foreach ($items as $iid) { $add->execute([$template['id'], $iid]); $assignedNew += $add->rowCount(); }
        }
        $year = date('Y');
        $num = $db->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(number, 8) AS UNSIGNED)), 0) + 1 FROM gw_inspections WHERE number LIKE ? FOR UPDATE');
        $ins = $db->prepare("INSERT INTO gw_inspections (number, version, item_id, template_id, template_name, performed_on, performed_by, result, points, notes, status, inspector_id, approver_id, inspector_confirmed_at, created_by)
            VALUES (?, 1, ?, ?, ?, ?, ?, 'bestanden', ?, ?, 'geprueft', ?, ?, NOW(), ?)");
        $due = $db->prepare('UPDATE gw_item_templates SET next_due = ?, reminded = NULL WHERE item_id = ? AND template_id = ?');
        foreach ($items as $iid) {
            $has->execute([$iid, $template['id']]);
            if (!$has->fetchColumn()) { $skipped++; continue; }
            $num->execute(["P-$year-%"]);
            $number = sprintf('P-%s-%04d', $year, $num->fetchColumn());
            $ins->execute([$number, $iid, $template['id'], $template['name'], $date, $template['is_external'] ? $template['external_body'] : '', $points, $notes, $user['id'], $approver, $user['id']]);
            $due->execute([$next, $iid, $template['id']]);
            $done[] = ['number' => $number, 'name' => gw_item($iid)['name'] ?? ''];
        }
        $db->commit();
        if ($done) {
            send_mail([$people[$approver]['email']], 'FIREWARE Inventur: ' . count($done) . ' Prüfungen freigeben', gw_user_name($user) . ' hat ' . count($done) . " Geräte geprüft ({$template['name']}, alle in Ordnung) und bestätigt. Bitte prüfen und freigeben:\n\n"
                . implode("\n", array_map(fn($d) => "{$d['number']}  {$d['name']}", $done)) . "\n\nAlle auf einmal freigeben: " . gw_url('sammelpruefung.php#freigabe'));
        }
        gw_redirect('sammelpruefung.php?fertig', count($done) ? count($done) . ' Gerät' . (count($done) > 1 ? 'e' : '') . " geprüft ({$template['name']}): {$done[0]['number']}" . (count($done) > 1 ? ' bis ' . end($done)['number'] : '')
            . '. Bestätigt, die Freigabe durch ' . gw_user_name($people[$approver]) . ' fehlt noch.' . ($assignedNew ? " Die Prüfung gilt jetzt für diese $assignedNew Gerät" . ($assignedNew > 1 ? 'e' : '') . '.' : '')
            . ($skipped ? " $skipped ohne diese Prüfung übersprungen." : '') : 'Keins der Geräte hat diese Prüfung.');
    }
}

// Für mich freizugeben (als Freigeber)
$q = $db->prepare("SELECT x.id, x.number, x.template_name, x.performed_on, COALESCE(i.name, l.name) AS name, x.inspector_id FROM gw_inspections x
    LEFT JOIN gw_items i ON i.id = x.item_id LEFT JOIN gw_locations l ON l.id = x.location_id
    WHERE x.status = 'geprueft' AND x.approver_id = ? ORDER BY x.number");
$q->execute([$user['id']]);
$toApprove = $q->fetchAll();
$approverDefault = array_values(array_filter(array_keys($people), fn($id) => $id !== $user['id'] && in_array($people[$id]['role_id'], gw_settings()['approver_roles'], true)))[0]
    ?? array_values(array_filter(array_keys($people), fn($id) => $id !== $user['id']))[0] ?? 0;

// Vorbelegt aus „Prüfung durchführen“: diese Geräte (höchstens 200) und diese Vorlage
$startItems = isset($_GET['geraete']) ? array_values(array_filter(array_map('sp_item', array_slice(array_unique(array_map('intval', explode(',', (string) $_GET['geraete']))), 0, 200)))) : null;
$startTemplate = isset($_GET['vorlage']) ? (int) $_GET['vorlage'] : 0;

$flash = gw_flash();
$title = 'Sammelprüfung';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($toApprove): ?>
<section id="freigabe" class="bulk-approve">
  <h2>Für dich freizugeben (<?= count($toApprove) ?>)</h2>
  <form method="post"><?= $token ?><input type="hidden" name="action" value="approve">
    <ul class="rows">
<?php foreach ($toApprove as $a): ?>      <li><label class="check"><input type="checkbox" name="ids[]" value="<?= $a['id'] ?>" checked> <span><strong><?= $h($a['name']) ?></strong><br><small><?= $h($a['number']) ?> · <?= $h($a['template_name']) ?> · <?= gw_date($a['performed_on']) ?> · <?= $h(gw_user_name($people[$a['inspector_id']] ?? null)) ?></small></span></label>
        <a href="pruefung.php?id=<?= $a['id'] ?>">ansehen</a></li>
<?php endforeach ?>
    </ul>
    <p class="actions"><button type="submit" class="cta"><?= icon('check') ?>Ausgewählte freigeben</button></p>
  </form>
</section>
<?php endif ?>

<h2>Geräte scannen</h2>
<p>Gerät für Gerät scannen. Ein Fach- oder Standort-Etikett holt alle Geräte darin. Geräte mit Mängeln wieder herausnehmen und einzeln prüfen.</p>
<div class="scanner" id="scanner" hidden></div>
<p class="muted" id="note" aria-live="polite"></p>
<div class="quick">
  <button type="button" class="ghost" id="cam"><?= icon('scan') ?>Kamera</button>
  <form class="inline-form" id="manual"><input id="code" maxlength="60" placeholder="Code abtippen, z. B. K7Q2M9XW" aria-label="Code" autocapitalize="characters" autocomplete="off"><button type="submit" class="ghost">Hinzufügen</button></form>
</div>

<form method="post" id="bulk"><?= $token ?><input type="hidden" name="action" value="check">
  <ul class="rows bulk-list" id="list"<?= $startItems !== null ? ' data-start="' . $h(json_encode($startItems, JSON_UNESCAPED_UNICODE)) . '" data-chosen="' . $startTemplate . '"' : '' ?>></ul>
  <p class="muted" id="empty">Noch kein Gerät gescannt.</p>
  <div class="form" id="what" hidden>
    <label>Prüfung<select name="template" id="template" required data-all="<?= $h(json_encode(array_map(fn($t) => ['id' => (int) $t['id'], 'name' => $t['name'], 'external' => (bool) $t['is_external']],
        $db->query("SELECT id, name, is_external FROM gw_templates WHERE target = 'item' ORDER BY name")->fetchAll()), JSON_UNESCAPED_UNICODE)) ?>"></select>
      <small id="template-note" hidden>Diese Prüfung hat noch keins der Geräte: sie gilt danach für alle in der Liste, mit Frist.</small></label>
    <div class="field-row"><label><span>Prüfdatum</span><input type="date" name="performed_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label></div>
    <label>Freigeber<select name="approver" required>
<?php foreach ($people as $pid => $p): if ($pid === $user['id']) continue ?>      <option value="<?= $pid ?>"<?= $pid === $approverDefault ? ' selected' : '' ?>><?= $h(gw_user_name($p)) ?></option>
<?php endforeach ?>    </select></label>
    <label>Bemerkung (für alle Protokolle, freiwillig)<input name="notes" maxlength="500"></label>
    <p class="muted">Prüfer bist du. Jedes Gerät bekommt ein eigenes Protokoll: alle Prüfpunkte in Ordnung, Ergebnis bestanden, von dir bestätigt.</p>
    <p class="actions"><button type="submit" class="cta" id="go"><?= icon('check') ?><span>Alle i.O.</span></button><button type="button" class="link" id="clear">Liste leeren</button></p>
  </div>
</form>
<script src="../../logic/scanner.js"></script>
<script src="<?= $base ?>logic/sammelpruefung.js?v=<?= @filemtime(__DIR__ . '/../../../sammelpruefung.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../../footer.php'; ?>
