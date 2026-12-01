<?php
// Offene Prüfungen: was der Angemeldete bestätigen oder freigeben muss, dann überfällige, nie geprüfte und bald fällige Prüfungen
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$q = $db->prepare("SELECT i.id, i.number, i.version, i.status, g.name AS item FROM gw_inspections i JOIN gw_items g ON g.id = i.item_id
    WHERE (i.status = 'entwurf' AND i.inspector_id = ?) OR (i.status = 'geprueft' AND i.approver_id = ?) ORDER BY i.created_at");
$q->execute([$user['id'], $user['id']]);
$tasks = $q->fetchAll();
$groups = ['overdue' => 'Überfällig', 'never' => 'Noch nie geprüft', 'soon' => 'Bald fällig'];
$byState = array_fill_keys(array_keys($groups), []);
foreach (gw_due(gw_settings()['soon_days']) as $d) $byState[gw_due_state($d['next_due'])][] = $d;
$title = 'Offene Prüfungen';
require __DIR__ . '/../../../admin.php';
?>
<?php if ($tasks): ?>
<h2 id="bestaetigen">Für dich zu bestätigen</h2>
<ul class="rows">
<?php foreach ($tasks as $t): ?>
  <li><a href="pruefung.php?id=<?= $t['id'] ?>"><strong><?= $h($t['number']) ?><?= $t['version'] > 1 ? ' v' . $t['version'] : '' ?></strong> <?= $h($t['item']) ?></a>
    <span><?= $t['status'] === 'entwurf' ? 'als Prüfer bestätigen' : 'freigeben' ?></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php foreach ($groups as $state => $label): if (!$byState[$state]) continue ?>
<h2 id="<?= $state ?>"><?= $label ?></h2>
<ul class="rows due">
<?php foreach ($byState[$state] as $d): ?>
  <li class="<?= $state ?>">
    <span><a href="geraet.php?id=<?= $d['item_id'] ?>"><strong><?= $h($d['item']) ?></strong></a> · <?= $h($d['template']) ?>
      <?php if ($d['is_external']): ?><br><small class="extern">Nicht selbst prüfen: an <?= $h($d['external_body'] ?: 'eine geeignete Stelle') ?> geben</small><?php endif ?></span>
    <span><?= $h(gw_due_label($d['next_due'])) ?> <a class="link" href="pruefung.php?geraet=<?= $d['item_id'] ?>&amp;vorlage=<?= $d['template_id'] ?>"><?= $d['is_external'] ? 'Ergebnis eintragen' : 'Prüfen' ?></a></span>
  </li>
<?php endforeach ?>
</ul>
<?php endforeach ?>
<?php if (!$tasks && !array_filter($byState)): ?>
<p>Alles erledigt: in den nächsten <?= gw_settings()['soon_days'] ?> Tagen ist keine Prüfung fällig.</p>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
