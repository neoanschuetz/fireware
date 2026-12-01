<?php
// Inventur je Standort (Fahrzeugfach, Raum, Regal, ein ganzes Fahrzeug) oder über alle Standorte: beim Start wird festgehalten, was dort sein soll.
// Dann scannen oder abhaken; am Ende zeigt die App, was fehlt und was unerwartet dazugekommen ist.
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$inv = null;
if ($id) {
    $q = $db->prepare('SELECT * FROM gw_inventories WHERE id = ?');
    $q->execute([$id]);
    $inv = $q->fetch() ?: null;
    if (!$inv) { http_response_code(404); exit('Diese Inventur gibt es nicht.'); }
}
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'start') {
        $all = ($_POST['ort'] ?? '') === 'alle'; // alle Standorte, auch Geräte ohne Standort
        $loc = $all ? null : (int) ($_POST['ort'] ?? 0);
        if (!$all && !isset(gw_locations()[$loc])) $error = 'Bitte einen Standort wählen.';
        else {
            // Eine offene Inventur am selben Standort wird fortgesetzt statt doppelt angelegt
            $q = $db->prepare('SELECT id FROM gw_inventories WHERE location_id <=> ? AND finished_at IS NULL');
            $q->execute([$loc]);
            if ($open = $q->fetchColumn()) gw_redirect("inventur.php?id=$open", 'Hier läuft schon eine Inventur, sie geht weiter.');
            $db->beginTransaction();
            $db->prepare('INSERT INTO gw_inventories (location_id, started_by) VALUES (?, ?)')->execute([$loc, $user['id']]);
            $new = (int) $db->lastInsertId();
            $db->prepare("INSERT INTO gw_inventory_items (inventory_id, item_id, expected) SELECT ?, id, 1 FROM gw_items WHERE status <> 'ausgemustert'" . ($all ? '' : ' AND location_id IN (' . implode(',', gw_subtree($loc)) . ')'))
                ->execute([$new]);
            $db->commit();
            gw_redirect("inventur.php?id=$new");
        }
    } elseif ($inv && !$inv['finished_at'] && $action === 'toggle') {
        $db->prepare('UPDATE gw_inventory_items SET found = ? WHERE inventory_id = ? AND item_id = ?')->execute([empty($_POST['found']) ? 0 : 1, $id, (int) ($_POST['item'] ?? 0)]);
        exit(json_encode(['ok' => true]));
    } elseif ($inv && !$inv['finished_at'] && $action === 'scan') {
        $code = gw_normalize_code((string) ($_POST['code'] ?? ''));
        $q = $db->prepare("SELECT i.id, i.name, i.location_id, i.status FROM gw_codes c JOIN gw_items i ON i.id = c.target_id WHERE c.code = ? AND c.target = 'item'");
        $q->execute([$code]);
        $item = $q->fetch();
        header('Content-Type: application/json');
        if (!$item) exit(json_encode(['error' => "Code $code gehört zu keinem Gerät."]));
        $db->prepare('INSERT INTO gw_inventory_items (inventory_id, item_id, expected, found) VALUES (?, ?, 0, 1) AS n ON DUPLICATE KEY UPDATE found = 1')->execute([$id, $item['id']]);
        $q = $db->prepare('SELECT expected FROM gw_inventory_items WHERE inventory_id = ? AND item_id = ?');
        $q->execute([$id, $item['id']]);
        exit(json_encode(['id' => $item['id'], 'name' => $item['name'], 'expected' => (bool) $q->fetchColumn(), 'where' => gw_location_path($item['location_id']) ?: 'ohne Standort']));
    } elseif ($inv && !$inv['finished_at'] && $action === 'finish') {
        $found = array_map('intval', (array) ($_POST['found'] ?? []));
        $db->prepare('UPDATE gw_inventory_items SET found = 0 WHERE inventory_id = ? AND expected = 1')->execute([$id]);
        if ($found) $db->prepare('UPDATE gw_inventory_items SET found = 1 WHERE inventory_id = ? AND item_id IN (' . implode(',', $found) . ')')->execute([$id]);
        $db->prepare('UPDATE gw_inventories SET finished_at = NOW() WHERE id = ?')->execute([$id]);
        gw_redirect("inventur.php?id=$id");
    } elseif ($inv && $action === 'move') {
        // Unerwartet gefundene Geräte an den Standort der Inventur (oder einen darin) umbuchen
        $target = (int) ($_POST['target'] ?? $inv['location_id']);
        if (in_array($target, gw_subtree($inv['location_id']), true)) {
            $ids = array_map('intval', (array) ($_POST['items'] ?? []));
            $q = $db->prepare('UPDATE gw_items SET location_id = ? WHERE id = ? AND id IN (SELECT item_id FROM gw_inventory_items WHERE inventory_id = ? AND expected = 0)');
            foreach ($ids as $i) $q->execute([$target, $i, $id]);
            gw_redirect("inventur.php?id=$id", count($ids) === 1 ? 'Das Gerät ist umgebucht.' : count($ids) . ' Geräte sind umgebucht.');
        }
    }
    http_response_code(422);
}

$flash = gw_flash();
$title = $inv ? 'Inventur ' . ($inv['location_id'] ? gw_locations()[$inv['location_id']]['name'] : 'aller Standorte') : 'Inventur';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if (!$inv): ?>
<form class="inline-form" method="post" data-dialog-part><?= $token ?><input type="hidden" name="action" value="start">
  <select name="ort" required aria-label="Standort"<?= isset($_GET['neu']) ? ' autofocus' : '' ?>><option value="">Standort wählen</option><option value="alle">Alle Standorte</option><?= gw_location_options(isset($_GET['ort']) ? (int) $_GET['ort'] : null) ?></select>
  <button type="submit" class="cta">Inventur starten</button>
</form>
<?php $list = $db->query('SELECT v.*, (SELECT COUNT(*) FROM gw_inventory_items x WHERE x.inventory_id = v.id AND x.expected = 1 AND x.found = 0) AS missing,
    (SELECT COUNT(*) FROM gw_inventory_items x WHERE x.inventory_id = v.id AND x.expected = 0) AS extra FROM gw_inventories v ORDER BY v.started_at DESC LIMIT 50')->fetchAll() ?>
<?php if ($list): ?>
<h2>Bisherige Inventuren</h2>
<ul class="rows">
<?php foreach ($list as $v): ?>  <li><a href="?id=<?= $v['id'] ?>"><strong><?= $h(gw_location_path($v['location_id']) ?: 'Alle Standorte') ?></strong></a>
    <span class="muted"><?= gw_date($v['started_at']) ?> · <?= $v['finished_at'] ? ($v['missing'] ? $v['missing'] . ($v['missing'] == 1 ? ' fehlt' : ' fehlen') : 'vollständig') . ($v['extra'] ? ", {$v['extra']} unerwartet" : '') : 'läuft noch' ?></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php else: ?>
<?php
$q = $db->prepare('SELECT x.item_id, x.expected, x.found, i.name, i.location_id FROM gw_inventory_items x JOIN gw_items i ON i.id = x.item_id WHERE x.inventory_id = ? ORDER BY i.location_id, i.name');
$q->execute([$id]);
$rows = $q->fetchAll();
?>
<p class="muted"><?= $h(gw_location_path($inv['location_id']) ?: 'Alle Standorte') ?> · begonnen <?= gw_date($inv['started_at'], true) ?><?= $inv['finished_at'] ? ' · abgeschlossen ' . gw_date($inv['finished_at'], true) : '' ?></p>
<?php if (!$inv['finished_at']): ?>
<p class="actions"><button type="button" class="cta" id="scan"><?= icon('scan') ?>Scannen</button><span id="note" class="muted" aria-live="polite">Scannen oder abhaken.</span></p>
<div class="scanner" id="scanner" hidden></div>
<form method="post" id="sheet"><?= $token ?>
  <ul class="checklist" id="checklist">
<?php foreach ($rows as $r): ?>
    <li<?= $r['expected'] ? '' : ' class="extra"' ?>><label><input type="checkbox" name="found[]" value="<?= $r['item_id'] ?>"<?= $r['found'] ? ' checked' : '' ?>> <?= $h($r['name']) ?></label>
      <small class="muted"><?= $r['expected'] ? $h(gw_location_path($r['location_id'])) : 'unerwartet, eigentlich: ' . $h(gw_location_path($r['location_id']) ?: 'ohne Standort') ?></small></li>
<?php endforeach ?>
  </ul>
<?php if (!$rows): ?>  <p class="muted">Hier sollte laut App nichts liegen. Was gefunden wird, einfach scannen.</p><?php endif ?>
  <p><button type="submit" name="action" value="finish" class="cta" onclick="return confirm('Inventur abschließen? Was nicht abgehakt ist, gilt als fehlend.')">Inventur abschließen</button></p>
</form>
<script src="../../logic/scanner.js"></script>
<script>
{
  const sheet = document.getElementById('sheet'), note = document.getElementById('note'), list = document.getElementById('checklist');
  const post = data => { const f = new FormData(); f.append('token', sheet.token.value); for (const k in data) f.append(k, data[k]); return fetch(location.href, {method: 'POST', body: f}); };
  // Jeder Haken wird sofort gespeichert, damit nichts verloren geht, wenn das Handy die Seite neu lädt
  list.addEventListener('change', e => post({action: 'toggle', item: e.target.value, found: e.target.checked ? 1 : ''}));
  let stop = null;
  document.getElementById('scan').addEventListener('click', async () => {
    const box = document.getElementById('scanner');
    if (stop) { stop(); stop = null; box.hidden = true; return; }
    box.hidden = false;
    try {
      stop = await startScanner(box, async text => {
        const r = await (await post({action: 'scan', code: text})).json();
        if (r.error) { note.textContent = r.error; return; }
        let box = list.querySelector(`input[value="${r.id}"]`);
        if (!box) {
          const li = document.createElement('li');
          li.className = 'extra';
          li.innerHTML = `<label><input type="checkbox" name="found[]" value="${r.id}"> </label><small class="muted"></small>`;
          li.querySelector('label').append(r.name);
          li.querySelector('small').textContent = 'unerwartet, eigentlich: ' + r.where;
          list.prepend(li);
          box = li.querySelector('input');
        }
        box.checked = true;
        box.closest('li').classList.remove('flash'); void box.offsetWidth; box.closest('li').classList.add('flash');
        note.textContent = (r.expected ? '✓ ' : 'Unerwartet: ') + r.name;
      }, '../../logic/vendor/jsqr/jsQR.js');
    } catch (e) { box.hidden = true; note.textContent = 'Die Kamera ließ sich nicht öffnen. Bitte abhaken.'; }
  });
}
</script>
<?php else: ?>
<?php
$missing = array_filter($rows, fn($r) => $r['expected'] && !$r['found']);
$extra = array_filter($rows, fn($r) => !$r['expected']);
$ok = count(array_filter($rows, fn($r) => $r['expected'] && $r['found']));
?>
<p class="lead"><?= $ok ?> von <?= $ok + count($missing) ?> Geräten da<?= $missing ? ', ' . count($missing) . (count($missing) === 1 ? ' fehlt' : ' fehlen') : ', vollständig' ?><?= $extra ? ', ' . count($extra) . ' unerwartet' : '' ?>.</p>
<?php if ($missing): ?>
<h2>Fehlt</h2>
<ul class="rows"><?php foreach ($missing as $r): ?><li><a href="geraet.php?id=<?= $r['item_id'] ?>"><?= $h($r['name']) ?></a><span class="muted"><?= $h(gw_location_path($r['location_id'])) ?> · <a href="maengel.php?geraet=<?= $r['item_id'] ?>">als Mangel melden</a></span></li><?php endforeach ?></ul>
<?php endif ?>
<?php if ($extra): ?>
<h2>Unerwartet dazugekommen</h2>
<form method="post"><?= $token ?><input type="hidden" name="action" value="move">
  <ul class="checklist"><?php foreach ($extra as $r): ?><li><label><input type="checkbox" name="items[]" value="<?= $r['item_id'] ?>" checked> <?= $h($r['name']) ?></label><small class="muted">laut App: <?= $h(gw_location_path($r['location_id']) ?: 'ohne Standort') ?></small></li><?php endforeach ?></ul>
  <p class="inline-form"><select name="target" aria-label="Neuer Standort"><?php foreach (gw_subtree($inv['location_id']) as $lid): ?><option value="<?= $lid ?>"><?= $h(gw_location_path($lid)) ?></option><?php endforeach ?></select>
    <button type="submit" class="ghost">Hierher umbuchen</button></p>
</form>
<?php endif ?>
<p><a href="inventur.php">Alle Inventuren</a></p>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
