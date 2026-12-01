<?php
// Pflichtdokumente (Erklärungen, Erziehungsberechtigte), die fehlen, abgelaufen sind oder in den nächsten Wochen ablaufen:
// eine Zeile je Person, eine Spalte je Vorlage. Ein Klick auf den Stand öffnet das Unterschreiben als Fenster.
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php', 'dokumente');
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$templates = doc_templates(['declaration', 'guardian']);
$state = isset($_GET['stand']) && in_array($_GET['stand'], ['missing', 'expired', 'soon'], true) ? $_GET['stand'] : null;
$people = $cells = [];
foreach (doc_required(null, true) as $r) {
    if ($state && $r['state'] !== $state) continue;
    $people[$r['person']['id']] = $r['person'];
    $cells[$r['person']['id']][$r['template']['id']] = $r;
}
uasort($people, fn($a, $b) => [$a['last_name'], $a['first_name']] <=> [$b['last_name'], $b['first_name']]);
$used = array_intersect_key($templates, array_flip(array_merge([], ...array_map('array_keys', $cells ?: [[]]))));
$short = ['missing' => 'fehlt', 'expired' => 'abgelaufen', 'soon' => 'läuft ab'];
$title = 'Offene Dokumente';
require __DIR__ . '/../../../admin.php';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<p class="filters-inline"><a href="offen.php"<?= $state ? '' : ' class="on"' ?>>Alle</a>
<?php foreach ($short as $k => $label): ?><a href="?stand=<?= $k ?>"<?= $state === $k ? ' class="on"' : '' ?>><?= $label ?></a>
<?php endforeach ?><span class="muted"><?= count($people) ?> Personen</span></p>
<?php if ($people): ?>
<div class="wide-table">
<table class="users matrix">
  <thead><tr><th>Person</th><?php foreach ($used as $t): ?><th><?= $h($t['name']) ?></th><?php endforeach ?></tr></thead>
  <tbody>
<?php foreach ($people as $pid => $p): ?>
    <tr><td><a href="../mitglieder/liste.php?id=<?= $pid ?>&amp;tab=dokumente"><?= $h(mb_name($p, true)) ?></a></td>
<?php foreach ($used as $tid => $t): $r = $cells[$pid][$tid] ?? null ?>
      <td><?php if ($r): ?><a data-dialog class="<?= $r['state'] ?>" href="unterschreiben.php?person=<?= $pid ?>&amp;vorlage=<?= $tid ?>&amp;zurueck=offen" title="<?= $h(doc_state_label($r)) ?> – jetzt unterschreiben"><?= $short[$r['state']] ?></a><?php endif ?></td>
<?php endforeach ?>
    </tr>
<?php endforeach ?>
  </tbody>
</table>
</div>
<?php else: ?><p class="muted">Alles unterschrieben.</p><?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
