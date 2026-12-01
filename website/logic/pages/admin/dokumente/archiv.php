<?php
// Alle unterschriebenen Dokumente: Suche nach Nummer, Person, Gerät oder Vorlage, Filter nach Art; PDF, für ungültig erklären
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php', 'dokumente');
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$q = trim((string) ($_GET['q'] ?? ''));
$kind = isset(DOC_KINDS[$_GET['art'] ?? '']) ? $_GET['art'] : '';
$sql = "SELECT d.*, CONCAT(p.last_name, ', ', p.first_name) AS person FROM documents d JOIN mb_people p ON p.id = d.person_id WHERE 1";
$args = [];
if ($q !== '') { $sql .= " AND CONCAT_WS(' ', d.number, d.title, d.signer_name, p.first_name, p.last_name, d.data) LIKE ?"; $args[] = '%' . addcslashes($q, '%_\\') . '%'; }
if ($kind !== '') { $sql .= ' AND d.kind = ?'; $args[] = $kind; }
$stmt = db()->prepare($sql . ' ORDER BY d.signed_at DESC LIMIT 300');
$stmt->execute($args);
$docs = $stmt->fetchAll();
$title = 'Archiv';
require __DIR__ . '/../../../admin.php';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<form class="filters" method="get">
  <input name="q" type="search" value="<?= $h($q) ?>" placeholder="Nummer, Person, Gerät, Dokument" aria-label="Suche">
  <select name="art" aria-label="Art" onchange="this.form.submit()"><option value="">alle Arten</option>
<?php foreach (DOC_KINDS as $k => $label): ?>    <option value="<?= $k ?>"<?= $k === $kind ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach ?>
  </select>
</form>
<?php if ($docs): ?>
<table class="users docs">
  <thead><tr><th>Nummer</th><th>Datum</th><th>Dokument</th><th>Person</th><th>Gerät</th><th></th></tr></thead>
  <tbody>
<?php foreach ($docs as $d): $data = json_decode($d['data'], true) ?: [] ?>
    <tr<?= $d['voided_at'] ? ' class="void" title="Ungültig: ' . $h($d['void_reason']) . '"' : '' ?>><td><a href="pdf.php?id=<?= $d['id'] ?>" target="_blank"><?= $h($d['number']) ?></a></td><td><?= mb_date($d['signed_at']) ?></td>
      <td><?= $h($d['title']) ?></td><td><a href="../mitglieder/liste.php?id=<?= $d['person_id'] ?>&amp;tab=dokumente"><?= $h($d['person']) ?></a></td><td><?= $h($data['Gerät'] ?? '') ?></td>
      <td><?= $d['voided_at'] ? 'ungültig' : '<a data-dialog href="ungueltig.php?id=' . $d['id'] . '">ungültig …</a>' ?></td></tr>
<?php endforeach ?>
  </tbody>
</table>
<?php else: ?><p class="muted">Nichts gefunden.</p><?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
