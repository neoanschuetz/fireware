<?php
// Ein Gerät bearbeiten (?id=…&bearbeiten: Daten, Prüfungen, Tauschen, Ausmustern) oder anlegen (?neu, optional &code=… freier
// Vorrats-Code, &ort=…). Angezeigt wird ein Gerät im Explorer (liste.php); ?id=… ohne bearbeiten leitet dorthin.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$db = db();
$full = gw_full();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$item = $id ? gw_item($id) : null;
if ($id && !$item) { http_response_code(404); exit('Dieses Gerät gibt es nicht.'); }
$mode = $item ? 'edit' : 'new';
if ($item && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['bearbeiten'])) {
    header('Location: ' . gw_explore($item['location_id'], $id), true, 303);
    exit;
}
if (!$full) auth_deny();
gw_need_write(); // Anlegen und Bearbeiten nur mit Schreiben
$freeCode = $mode === 'new' && isset($_GET['code']) ? gw_normalize_code((string) $_GET['code']) : null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$full) auth_deny();
    $action = $_POST['action'] ?? 'save';
    if ($action === 'save') {
        $f = [
            // Längen wie die Spalten, Gerätetyp (Kategorie) und Standort nur, wenn es sie gibt
            'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 160),
            'category_id' => isset(gw_categories()[(int) ($_POST['category'] ?? 0)]) ? (int) $_POST['category'] : null,
            'location_id' => isset(gw_locations()[(int) ($_POST['location'] ?? 0)]) ? (int) $_POST['location'] : null,
            'manufacturer' => mb_substr(trim((string) ($_POST['manufacturer'] ?? '')), 0, 120),
            'serial' => mb_substr(trim((string) ($_POST['serial'] ?? '')), 0, 120),
            'notes' => mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 10000),
            'ils' => ($_POST['ils'] ?? '') === '1' ? 1 : 0,
        ];
        $newCategory = mb_substr(trim((string) ($_POST['new_category'] ?? '')), 0, 80);
        if ($f['name'] === '') $error = 'Bitte einen Namen eingeben.';
        else {
            if ($newCategory !== '') {
                $db->prepare('INSERT INTO gw_categories (name) VALUES (?) ON DUPLICATE KEY UPDATE name = VALUES(name)')->execute([$newCategory]);
                $q = $db->prepare('SELECT id FROM gw_categories WHERE name = ?');
                $q->execute([$newCategory]);
                $f['category_id'] = (int) $q->fetchColumn();
            }
            if ($mode === 'new') {
                $db->prepare('INSERT INTO gw_items (name, category_id, location_id, manufacturer, serial, notes, ils) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute(array_values($f));
                $id = (int) $db->lastInsertId();
                gw_assign_code('item', $id, $freeCode);
            } else {
                $db->prepare('UPDATE gw_items SET name = ?, category_id = ?, location_id = ?, manufacturer = ?, serial = ?, notes = ?, ils = ? WHERE id = ?')->execute([...array_values($f), $id]);
            }
            gw_sync_item($id); // Prüfungen des Gerätetyps
            ils_sync_item($id); // gerade als alarmierungsrelevant markiert und schon defekt: gleich abmelden
            gw_redirect(gw_explore($f['location_id'], $id), $mode === 'new' ? 'Das Gerät ist angelegt.' : 'Gespeichert.');
        }
    } elseif ($item && $action === 'delete') {
        $q = $db->prepare('SELECT (SELECT COUNT(*) FROM gw_inspections WHERE item_id = ?) + (SELECT COUNT(*) FROM gw_inspection_items WHERE item_id = ?)
            + (SELECT COUNT(*) FROM gw_defects WHERE item_id = ?) + (SELECT COUNT(*) FROM gw_items WHERE predecessor_id = ?)');
        $q->execute([$id, $id, $id, $id]);
        if ($q->fetchColumn() > 0) $error = 'Das Gerät hat schon Prüfungen, Mängel oder einen Nachfolger. Statt es zu löschen, bitte ausmustern: dann bleibt die Geschichte erhalten.';
        else {
            $db->prepare('DELETE FROM gw_codes WHERE target = \'item\' AND target_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM gw_items WHERE id = ?')->execute([$id]);
            gw_redirect('liste.php', "{$item['name']} ist gelöscht.");
        }
    } elseif ($item && $action === 'retire') {
        $db->prepare("UPDATE gw_items SET status = 'ausgemustert', retired_at = NOW(), location_id = NULL WHERE id = ?")->execute([$id]);
        $ils = ils_item_retired($id);
        gw_redirect('liste.php?archiv&geraet=' . $id, 'Das Gerät ist ausgemustert und bleibt im Archiv.' . ($ils ? " $ils" : ''));
    } elseif ($item && $action === 'replace' && $item['status'] !== 'ausgemustert') {
        // Tausch bei Defekt: Ersatz bekommt immer einen neuen Code und den Verweis aufs Vorgerät; das alte geht ins Archiv
        $db->beginTransaction();
        $db->prepare('INSERT INTO gw_items (name, category_id, location_id, manufacturer, serial, notes, ils, predecessor_id) VALUES (?, ?, ?, ?, ?, \'\', ?, ?)')
            ->execute([$item['name'], $item['category_id'], $item['location_id'], $item['manufacturer'], trim((string) ($_POST['serial'] ?? '')), $item['ils'], $id]);
        $new = (int) $db->lastInsertId();
        $code = gw_normalize_code((string) ($_POST['code'] ?? ''));
        gw_assign_code('item', $new, $code !== '' ? $code : null);
        // Prüfungen: die des Gerätetyps kommen von selbst, einzeln zugeordnete Vorlagen gelten auch für das Ersatzgerät
        $db->prepare('INSERT IGNORE INTO gw_template_targets (template_id, item_id) SELECT template_id, ? FROM gw_template_targets WHERE item_id = ?')->execute([$new, $id]);
        gw_sync_item($new);
        $db->prepare('DELETE FROM gw_template_targets WHERE item_id = ?')->execute([$id]);
        $db->prepare('UPDATE gw_defects SET resolved_at = NOW(), resolved_by = ?, resolution = ? WHERE item_id = ? AND resolved_at IS NULL')->execute([$user['id'], 'Gerät ausgetauscht', $id]);
        $db->prepare("UPDATE gw_items SET status = 'ausgemustert', retired_at = NOW(), location_id = NULL WHERE id = ?")->execute([$id]);
        $db->commit();
        ils_sync_item($id); // war es bei der ILS abgemeldet: Ersatz ist da, wieder anmelden
        gw_redirect(gw_explore($item['location_id'], $new), 'Das Ersatzgerät ist angelegt. Bitte das neue Etikett drucken und aufkleben; das alte Gerät ist ausgemustert.');
    } elseif ($item && $action === 'template-add') {
        // Die Vorlage gilt dann auch für dieses einzelne Gerät („Gilt für“ der Vorlage)
        $q = $db->prepare('SELECT id FROM gw_templates WHERE id = ?');
        $q->execute([(int) ($_POST['template'] ?? 0)]);
        if ($tid = $q->fetchColumn()) gw_target_add((int) $tid, 'item', $id);
        gw_redirect("geraet.php?id=$id&bearbeiten#pruefungen");
    } elseif ($item && $action === 'template-remove') {
        // Nur einzeln zugeordnete lassen sich hier entfernen; über den Gerätetyp geltende ändert man in der Vorlage
        $tid = (int) ($_POST['template'] ?? 0);
        $db->prepare('DELETE FROM gw_template_targets WHERE template_id = ? AND item_id = ?')->execute([$tid, $id]);
        gw_sync_template($tid);
        $q = $db->prepare('SELECT 1 FROM gw_item_templates WHERE item_id = ? AND template_id = ?');
        $q->execute([$id, $tid]);
        gw_redirect("geraet.php?id=$id&bearbeiten#pruefungen", $q->fetchColumn() ? 'Diese Prüfung gilt über den Gerätetyp; ändern lässt sich das in der Prüfvorlage.' : null);
    } elseif ($item && $action === 'due') {
        $date = (string) ($_POST['next_due'] ?? '');
        $db->prepare('UPDATE gw_item_templates SET next_due = ?, reminded = NULL WHERE item_id = ? AND template_id = ?')
            ->execute([fw_date($date), $id, (int) ($_POST['template'] ?? 0)]);
        gw_redirect("geraet.php?id=$id&bearbeiten#pruefungen", 'Die Fälligkeit ist gesetzt.');
    }
    http_response_code(422);
}

$flash = gw_flash();
$code = $item ? gw_code('item', $id) : null;
$title = $item ? $item['name'] : 'Neues Gerät';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php $v = fn($k) => $_POST[$k] ?? $item[$k] ?? '' ?>
<?php if ($freeCode): ?><p>Neues Gerät für den Code <strong><?= $h($freeCode) ?></strong>.</p><?php endif ?>
<form class="form" method="post">
  <?= $token ?><input type="hidden" name="action" value="save">
  <label>Name<input name="name" required maxlength="160" value="<?= $h($v('name')) ?>" placeholder="z. B. Mehrzweckleine, Atemschutzgerät PA 1"<?= $mode === 'new' ? ' autofocus' : '' ?>></label>
  <label>Gerätetyp<select name="category"><option value="">keiner</option>
<?php foreach (gw_categories() as $cid => $cname): ?>      <option value="<?= $cid ?>"<?= (int) ($_POST['category'] ?? $item['category_id'] ?? 0) === $cid ? ' selected' : '' ?>><?= $h($cname) ?></option>
<?php endforeach ?>
  </select><small>Prüfvorlagen für diesen Gerätetyp gelten automatisch.</small></label>
  <label>Oder neuer Gerätetyp<input name="new_category" maxlength="80" placeholder="z. B. Druckschlauch"></label>
  <label>Standort<select name="location"><option value="">ohne Standort</option><?= gw_location_options((int) ($_POST['location'] ?? $item['location_id'] ?? $_GET['ort'] ?? 0) ?: null) ?></select></label>
  <label>Hersteller<input name="manufacturer" maxlength="120" value="<?= $h($v('manufacturer')) ?>"></label>
  <label>Seriennummer<input name="serial" maxlength="120" value="<?= $h($v('serial')) ?>"></label>
  <label>Notizen<textarea name="notes" rows="3"><?= $h($v('notes')) ?></textarea></label>
  <label class="check"><input type="checkbox" name="ils" value="1"<?= ($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['ils'] ?? '') === '1' : !empty($item['ils'])) ? ' checked' : '' ?>> Für die ILS alarmierungsrelevant</label>
  <small>Die Leitstelle alarmiert nach diesem Gerät (z. B. Atemschutz, Stromerzeuger, Wärmebildkamera). Ist es nicht einsatzbereit, erinnert FIREWARE ans Ab- und wieder Anmelden.</small>
  <p class="actions"><button type="submit" class="cta"><?= $mode === 'new' ? 'Anlegen' : 'Speichern' ?></button><a href="<?= $h($item ? gw_explore($item['location_id'], $id) : gw_explore((int) ($_GET['ort'] ?? 0) ?: null)) ?>">Abbrechen</a></p>
</form>
<?php if ($mode === 'edit'): ?>
<?php
$checks = gw_due(null, $id);
$other = array_diff_key($db->query('SELECT id, name FROM gw_templates ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR), array_flip(array_column($checks, 'template_id')));
$single = $db->prepare('SELECT template_id FROM gw_template_targets WHERE item_id = ?');
$single->execute([$id]);
$single = array_map('intval', $single->fetchAll(PDO::FETCH_COLUMN));
?>
<h2 id="pruefungen">Prüfungen</h2>
<?php if ($checks): ?>
<ul class="rows">
<?php foreach ($checks as $c): ?>
  <li><span><strong><?= $h($c['template']) ?></strong> · alle <?= $c['interval_months'] ?> Monate</span>
    <form method="post" class="inline-form"><?= $token ?><input type="hidden" name="template" value="<?= $c['template_id'] ?>">
      <label>Fällig am <input type="date" name="next_due" value="<?= $h($c['next_due'] ?? '') ?>"></label><button type="submit" name="action" value="due" class="link">Setzen</button>
<?php if (in_array((int) $c['template_id'], $single, true)): ?>      <button type="submit" name="action" value="template-remove" class="link" data-confirm="Diese Prüfung gilt dann nicht mehr für das Gerät.">Entfernen</button>
<?php else: ?>      <small class="muted">über den Gerätetyp</small>
<?php endif ?>    </form></li>
<?php endforeach ?>
</ul>
<?php else: ?><p class="muted">Für dieses Gerät gilt noch keine Prüfung.</p><?php endif ?>
<?php if ($other && $item['status'] !== 'ausgemustert'): ?>
<form method="post" class="inline-form"><?= $token ?><input type="hidden" name="action" value="template-add">
  <select name="template" aria-label="Prüfvorlage"><?php foreach ($other as $tid => $tname): ?><option value="<?= $tid ?>"><?= $h($tname) ?></option><?php endforeach ?></select>
  <button type="submit" class="ghost">Prüfung hinzufügen</button></form>
<?php endif ?>
<?php if ($item['status'] !== 'ausgemustert'): ?>
<h2>Tauschen oder ausmustern</h2>
<details class="setup">
  <summary>Gerät tauschen (bei Defekt)</summary>
  <p>Das Ersatzgerät übernimmt Name, Gerätetyp, Standort und Prüfungen, bekommt aber immer einen neuen Code und einen Verweis auf dieses Gerät. Dieses wird ausgemustert und bleibt im Archiv.</p>
  <form class="form" method="post"><?= $token ?><input type="hidden" name="action" value="replace">
    <label>Seriennummer des Ersatzgeräts<input name="serial" maxlength="120"></label>
    <label>Vorrats-Code<input name="code" maxlength="60" placeholder="leer = neuer Code"><small>Ist schon ein blanko gedrucktes Etikett aufgeklebt, hier dessen Code eingeben.</small></label>
    <p><button type="submit" class="cta">Ersatzgerät anlegen</button></p>
  </form>
</details>
<form method="post" data-confirm="<?= $h($item['name']) ?> ausmustern? Es bleibt mit allen Protokollen im Archiv."><?= $token ?>
  <button type="submit" name="action" value="retire" class="ghost">Ohne Ersatz ausmustern</button></form>
<?php endif ?>
<form class="delete" method="post" data-confirm="<?= $h($item['name']) ?> wirklich löschen? Nur für versehentlich angelegte Geräte.">
  <?= $token ?><button type="submit" name="action" value="delete" class="ghost">Gerät löschen</button>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
