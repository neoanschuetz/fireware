<?php
// Sammelprüfung: mehrere Geräte scannen (oder Code abtippen; ein Standort-Etikett holt alle Geräte darin), eine Prüfvorlage wählen
// und alle auf einmal als „in Ordnung“ prüfen. Je Gerät entsteht ein eigenes Protokoll (alle Prüfpunkte i.O., bestanden), der
// Angemeldete ist Prüfer und bestätigt gleich; die Freigabe bleibt beim Freigeber (Vier-Augen-Prinzip), der sie hier gesammelt erteilt.
// Geräte mit Mängeln nimmt man aus der Liste und prüft sie einzeln (pruefung.php).
// GET ?info=CODE: JSON mit den Geräten zum Code und ihren Prüfvorlagen (für die Liste im Browser)
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
gw_need_write();
$db = db();
$people = gw_users_with('geraete');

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
    $out = [];
    foreach ($ids as $iid) {
        $i = gw_item($iid);
        if (!$i || $i['status'] === 'ausgemustert') continue;
        $t = $db->prepare('SELECT t.id, t.name, it.next_due, t.is_external FROM gw_item_templates it JOIN gw_templates t ON t.id = it.template_id WHERE it.item_id = ? ORDER BY t.name');
        $t->execute([$iid]);
        $out[] = ['id' => $iid, 'name' => $i['name'], 'code' => gw_code('item', $iid), 'where' => gw_location_path($i['location_id']), 'status' => $i['status'],
            'templates' => array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'due' => $r['next_due'], 'state' => gw_due_state($r['next_due']), 'external' => (bool) $r['is_external']], $t->fetchAll())];
    }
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
    $q = $db->prepare('SELECT * FROM gw_templates WHERE id = ?');
    $q->execute([(int) ($_POST['template'] ?? 0)]);
    $template = $q->fetch() ?: null;
    $items = array_values(array_unique(array_map('intval', (array) ($_POST['items'] ?? []))));
    $date = (string) ($_POST['performed_on'] ?? '');
    $approver = (int) ($_POST['approver'] ?? 0);
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if (!$template) $error = 'Bitte die Prüfung wählen.';
    elseif (!$items) $error = 'Bitte zuerst Geräte scannen.';
    elseif (!preg_match('/^\d{4}-\d\d-\d\d$/', $date) || $date > date('Y-m-d')) $error = 'Bitte ein gültiges Prüfdatum eingeben (nicht in der Zukunft).';
    elseif (!isset($people[$user['id']])) $error = 'Prüfer kann nur sein, wer volles Recht auf die Inventur hat.';
    elseif (!isset($people[$approver]) || $approver === $user['id']) $error = 'Bitte einen Freigeber wählen (eine andere Person als du).';
    else {
        $has = $db->prepare("SELECT 1 FROM gw_item_templates it JOIN gw_items i ON i.id = it.item_id WHERE it.item_id = ? AND it.template_id = ? AND i.status <> 'ausgemustert'");
        $points = json_encode(array_map(fn($t) => ['text' => $t, 'state' => 'ok', 'note' => ''], array_values(array_filter(array_map('trim', explode("\n", $template['points'])), 'strlen'))), JSON_UNESCAPED_UNICODE);
        $next = date('Y-m-d', strtotime("$date +{$template['interval_months']} months"));
        $done = [];
        $skipped = 0;
        $db->beginTransaction();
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
            . '. Bestätigt, die Freigabe durch ' . gw_user_name($people[$approver]) . ' fehlt noch.' . ($skipped ? " $skipped ohne diese Prüfung übersprungen." : '') : 'Keins der Geräte hat diese Prüfung.');
    }
}

// Für mich freizugeben (als Freigeber)
$q = $db->prepare("SELECT x.id, x.number, x.template_name, x.performed_on, i.name, x.inspector_id FROM gw_inspections x JOIN gw_items i ON i.id = x.item_id
    WHERE x.status = 'geprueft' AND x.approver_id = ? ORDER BY x.number");
$q->execute([$user['id']]);
$toApprove = $q->fetchAll();
$approverDefault = array_values(array_filter(array_keys($people), fn($id) => $id !== $user['id'] && in_array($people[$id]['role_id'], gw_settings()['approver_roles'], true)))[0]
    ?? array_values(array_filter(array_keys($people), fn($id) => $id !== $user['id']))[0] ?? 0;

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
  <ul class="rows bulk-list" id="list"></ul>
  <p class="muted" id="empty">Noch kein Gerät gescannt.</p>
  <div class="form" id="what" hidden>
    <label>Prüfung<select name="template" id="template" required></select></label>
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
<script>
{
  const KEY = 'fw-sammelpruefung', list = document.getElementById('list'), note = document.getElementById('note'), sel = document.getElementById('template');
  let items = []; // [{id, name, code, where, status, templates:[{id,name,due,state,external}]}]
  try { items = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch {}
<?php if (isset($_GET['fertig'])): ?>  items = []; // nach dem Speichern beginnt eine neue Liste
<?php endif ?>
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
  const DUE = {overdue: 'überfällig', soon: 'bald fällig', never: 'noch nie geprüft', ok: ''};
  function render() {
    try { sessionStorage.setItem(KEY, JSON.stringify(items)); } catch {}
    // Prüfungen, die mindestens eins der Geräte hat; vorgewählt die, die die meisten haben (bei Gleichstand die fälligste)
    const count = new Map();
    for (const it of items) for (const t of it.templates) { const c = count.get(t.id) || {t, n: 0, due: false}; c.n++; c.due ||= t.state !== 'ok'; count.set(t.id, c); }
    const keep = sel.value;
    const opts = [...count.values()].sort((a, b) => b.n - a.n || b.due - a.due || a.t.name.localeCompare(b.t.name));
    sel.innerHTML = opts.map(o => `<option value="${o.t.id}">${esc(o.t.name)}${o.t.external ? ' (extern)' : ''} – ${o.n} von ${items.length}</option>`).join('');
    if (keep && count.has(+keep)) sel.value = keep;
    const tid = +sel.value;
    let n = 0;
    // Geräte mit der gewählten Prüfung oben, übersprungene darunter
    const order = items.map((it, i) => [it, i]).sort(([a], [b]) => !a.templates.some(t => t.id === tid) - !b.templates.some(t => t.id === tid));
    list.innerHTML = order.map(([it, i]) => {
      const t = it.templates.find(t => t.id === tid), ok = !!t;
      if (ok) n++;
      return `<li class="${ok ? '' : 'skip'}"><span><strong>${esc(it.name)}</strong>${it.status !== 'ok' ? ' <em class="bad">' + (it.status === 'defekt' ? 'nicht einsatzbereit' : 'mit Mangel') + '</em>' : ''}<br><small>${esc(it.code || '')} · ${esc(it.where || '')}${ok ? (DUE[t.state] ? ' · ' + DUE[t.state] : '') : ' · hat diese Prüfung nicht, wird übersprungen'}</small></span>`
        + `<span>${ok ? `<input type="hidden" name="items[]" value="${it.id}"><a href="pruefung.php?geraet=${it.id}&amp;vorlage=${tid}" target="_blank">einzeln</a> ` : ''}<button type="button" class="link" data-del="${i}">entfernen</button></span></li>`;
    }).join('');
    document.getElementById('empty').hidden = items.length > 0;
    document.getElementById('what').hidden = !opts.length;
    document.querySelector('#go span').textContent = n === 1 ? '1 Gerät als i.O. prüfen' : `${n} Geräte als i.O. prüfen`;
    document.getElementById('go').disabled = !n;
  }
  async function add(raw) {
    const m = raw.match(/[?&]c=([A-Za-z0-9]+)/) || raw.trim().match(/^([A-Za-z0-9]{6,12})$/);
    if (!m) { note.textContent = 'Das ist kein Code der Inventur.'; return; }
    const r = await (await fetch('sammelpruefung.php?info=' + encodeURIComponent(m[1]))).json();
    if (r.error) { note.textContent = r.error; return; }
    let added = 0;
    for (const it of r.items) if (!items.some(x => x.id === it.id)) { items.push(it); added++; }
    note.textContent = r.place ? `${r.place}: ${added} Geräte dazu` + (r.items.length > added ? ` (${r.items.length - added} waren schon drin)` : '') + '.'
      : added ? `Dazu: ${r.items[0].name}.` : `${r.items[0]?.name ?? 'Gerät'} ist schon in der Liste.`;
    render();
  }
  sel.addEventListener('change', render);
  list.addEventListener('click', e => { const b = e.target.closest('[data-del]'); if (b) { items.splice(+b.dataset.del, 1); render(); } });
  document.getElementById('clear').addEventListener('click', () => { if (confirm('Liste leeren?')) { items = []; render(); } });
  document.getElementById('manual').addEventListener('submit', e => { e.preventDefault(); const f = document.getElementById('code'); add(f.value); f.value = ''; });
  document.getElementById('bulk').addEventListener('submit', e => {
    const n = list.querySelectorAll('input[name="items[]"]').length;
    if (!confirm(`${n} Geräte mit „${sel.selectedOptions[0].text.replace(/ – .*/, '')}“ als in Ordnung prüfen? Alle Prüfpunkte werden „in Ordnung“.`)) e.preventDefault();
  });
  let stop = null;
  document.getElementById('cam').addEventListener('click', async () => {
    const box = document.getElementById('scanner');
    if (stop) { stop(); stop = null; box.hidden = true; return; }
    box.hidden = false; note.textContent = 'Kamera wird gestartet …';
    try { stop = await startScanner(box, add, '../../logic/vendor/jsqr/jsQR.js'); note.textContent = 'Codes nacheinander ins Bild halten.'; }
    catch (e) { box.hidden = true; note.textContent = !window.isSecureContext ? 'Die Kamera geht nur über HTTPS. Den Code bitte abtippen.' : 'Die Kamera ließ sich nicht öffnen. Den Code bitte abtippen.'; }
  });
  render();
}
</script>
<?php require __DIR__ . '/../../../footer.php'; ?>
