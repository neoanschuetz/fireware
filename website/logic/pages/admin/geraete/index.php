<?php
// Übersicht der Anwendung Inventur. Gerätewart & Co.: Kennzahlen, jede führt zur Liste dahinter (Offene Prüfungen, Mängel, Geräte, Inventuren).
// Alle anderen: scannen, suchen, eigene Mängelmeldungen.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$db = db();
if (gw_full()) {
    gw_reminders();
    $q = $db->prepare("SELECT COUNT(*) FROM gw_inspections WHERE (status = 'entwurf' AND inspector_id = ?) OR (status = 'geprueft' AND approver_id = ?)");
    $q->execute([$user['id'], $user['id']]);
    $tasks = (int) $q->fetchColumn();
    $due = array_fill_keys(['overdue', 'never', 'soon'], 0);
    foreach (gw_due(gw_settings()['soon_days']) as $d) $due[gw_due_state($d['next_due'])]++;
    [$defects, $unreadyDefects] = array_map('intval', $db->query('SELECT COUNT(*), COALESCE(SUM(unready), 0) FROM gw_defects WHERE resolved_at IS NULL')->fetch(PDO::FETCH_NUM));
    [$items, $unready] = array_map('intval', $db->query("SELECT COUNT(*), COALESCE(SUM(status = 'defekt'), 0) FROM gw_items WHERE status <> 'ausgemustert'")->fetch(PDO::FETCH_NUM));
    $ilsTodo = ils_todo();
    $labelsBad = count(gw_labels_to_replace());
    $lastInventory = $db->query('SELECT location_id, started_at FROM gw_inventories ORDER BY started_at DESC LIMIT 1')->fetch();
    $models = gw_model_list();
    // Zahl, Bezeichnung, Ziel, Hervorheben (rot) wenn etwas zu tun ist
    $figures = [
        [$tasks, $tasks === 1 ? 'Prüfung für dich zu bestätigen' : 'Prüfungen für dich zu bestätigen', 'faellig.php?gruppe=bestaetigen', $tasks > 0],
        [$due['overdue'], 'Prüfungen überfällig', 'faellig.php?gruppe=overdue', $due['overdue'] > 0],
        [$due['soon'], 'Prüfungen in den nächsten ' . gw_settings()['soon_days'] . ' Tagen', 'faellig.php?gruppe=soon', false],
        [$due['never'], 'Prüfungen noch nie gemacht', 'faellig.php?gruppe=never', false],
        [$unready, 'Geräte nicht einsatzbereit', 'liste.php?status=defekt', $unready > 0],
        [$defects, $defects === 1 ? 'offener Mangel' : 'offene Mängel', 'maengel.php', false],
        [$ilsTodo, $ilsTodo === 1 ? 'Meldung an die ILS offen' : 'Meldungen an die ILS offen', 'ils.php', $ilsTodo > 0],
        ...(gw_full(true) ? [[$labelsBad, $labelsBad === 1 ? 'Etikett zu tauschen' : 'Etiketten zu tauschen', 'etikett.php', $labelsBad > 0]] : []),
        [$items, 'Geräte im Bestand', 'liste.php', false],
    ];
} else {
    $q = $db->prepare("SELECT d.id, d.text, d.created_at, d.resolved_at, d.item_id, COALESCE(i.name, 'Allgemeiner Mangel') AS name FROM gw_defects d LEFT JOIN gw_items i ON i.id = d.item_id WHERE d.reported_by = ? ORDER BY d.created_at DESC LIMIT 20");
    $q->execute([$user['id']]);
    $mine = $q->fetchAll();
}
$flash = gw_flash();
$title = 'Inventur';
require __DIR__ . '/../../../admin.php';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<div class="quick">
  <a class="cta" href="scan.php"><?= icon('scan') ?>Code scannen</a>
  <form action="liste.php" role="search"><input name="q" type="search" placeholder="Gerät suchen, auch Wortteile" aria-label="Gerät suchen"></form>
</div>

<?php if (gw_full()): ?>
<ul class="figures">
<?php foreach ($figures as [$n, $label, $href, $alert]): ?>
  <li<?= $alert ? ' class="alert"' : '' ?>><a href="<?= $href ?>"><span class="lettering"><?= $n ?></span><?= $h($label) ?></a></li>
<?php endforeach ?>
  <li><a href="inventur.php"><span class="lettering"><?= $lastInventory ? date('d.m.', strtotime($lastInventory['started_at'])) : '–' ?></span><?= $lastInventory ? 'letzte Inventur: ' . $h(gw_location_path($lastInventory['location_id']) ?: 'alle Standorte') : 'noch keine Inventur' ?></a></li>
<?php foreach ($models as $m): ?>
  <li><a href="<?= $h(gw_glb_path(gw_locations()[$m['root']]['model']) ? gw_explore($m['root']) . '&ansicht=3d' : "modell.php?ort={$m['root']}") ?>"><span class="lettering">3D</span>Modell <?= $h($m['name']) ?> mit Beladung</a></li>
<?php endforeach ?>
</ul>

<?php else: ?>
<p>Gerät kaputt oder fehlt etwas? <a href="maengel.php?melden">Mangel melden</a>: Code am Gerät scannen oder allgemein beschreiben. Der Gerätewart bekommt Bescheid.</p>
<?php if ($mine): ?>
<h2>Deine Meldungen</h2>
<ul class="rows">
<?php foreach ($mine as $m): ?>
  <li><span><?= $m['item_id'] ? '<a href="geraet.php?id=' . $m['item_id'] . '"><strong>' . $h($m['name']) . '</strong></a>' : '<strong>' . $h($m['name']) . '</strong>' ?><br><small><?= $h(mb_strimwidth($m['text'], 0, 90, '…')) ?></small></span>
    <span class="muted"><?= gw_date($m['created_at']) ?> · <?= $m['resolved_at'] ? 'behoben' : 'offen' ?></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
