<?php
// Alle Prüfprotokolle, neueste zuerst; filtern nach Stand. Offene Fälligkeiten stehen unter faellig.php.
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$step = (string) ($_GET['stand'] ?? '');
$sql = 'SELECT p.id, p.number, p.version, p.template_name, p.performed_on, p.result, p.status, i.id AS item_id, i.name AS item
    FROM gw_inspections p JOIN gw_items i ON i.id = p.item_id';
$args = [];
if (isset(GW_STEPS[$step])) { $sql .= ' WHERE p.status = ?'; $args[] = $step; }
$q = db()->prepare($sql . ' ORDER BY p.performed_on DESC, p.number DESC, p.version DESC LIMIT 300');
$q->execute($args);
$rows = $q->fetchAll();
$title = 'Prüfprotokolle';
require __DIR__ . '/../../../admin.php';
?>
<form class="filters">
  <select name="stand" aria-label="Stand" onchange="this.form.submit()"><option value="">alle</option>
<?php foreach (GW_STEPS as $k => $label): ?>    <option value="<?= $k ?>"<?= $step === $k ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach ?>
  </select>
</form>
<?php if ($rows): ?>
<table class="users">
  <thead><tr><th>Nummer</th><th>Gerät und Prüfung</th><th>Datum</th><th>Ergebnis</th><th>Stand</th></tr></thead>
  <tbody>
<?php foreach ($rows as $r): ?>
    <tr><td><a href="pruefung.php?id=<?= $r['id'] ?>"><?= $h($r['number']) ?><?= $r['version'] > 1 ? ' v' . $r['version'] : '' ?></a></td>
      <td><a href="geraet.php?id=<?= $r['item_id'] ?>"><?= $h($r['item']) ?></a> · <?= $h($r['template_name']) ?></td>
      <td><?= gw_date($r['performed_on']) ?></td><td><?= GW_RESULTS[$r['result']] ?></td><td><?= GW_STEPS[$r['status']] ?></td></tr>
<?php endforeach ?>
  </tbody>
</table>
<?php else: ?><p class="muted">Noch keine Protokolle. Geprüft wird vom Gerät oder von den offenen Prüfungen aus.</p><?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
