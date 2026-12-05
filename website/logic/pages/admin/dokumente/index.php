<?php
// Die Ablage als Explorer: links wem die Dokumente gehören (Allgemein, Personen, Fahrzeuge, Geräte, Einsätze) und „Läuft ab“,
// in der Mitte die Dokumente, rechts das gewählte. Hochgeladene und unterschriebene stehen nebeneinander.
// ?zu=allgemein|person|fahrzeug|geraet|einsatz|buchung (&id=…), ?ablauf, ?q=…, ?doc=… Recht „Dokumente“.
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php', 'dokumente');
doc_reminders();
$docs = dc_list();
$zu = isset(DC_TARGETS[$_GET['zu'] ?? '']) ? $_GET['zu'] : null;
$tid = (int) ($_GET['id'] ?? 0);
$expiring = isset($_GET['ablauf']);
$q = trim((string) ($_GET['q'] ?? ''));
$doc = isset($_GET['doc']) ? (array_values(array_filter($docs, fn($d) => $d['id'] === (int) $_GET['doc']))[0] ?? null) : null;
if ($doc && !$zu && !$expiring && $q === '') [$zu, $tid] = dc_target($doc);

// Baum: je Art die Ziele mit Anzahl
$tree = array_fill_keys(array_keys(DC_TARGETS), []);
foreach ($docs as $d) { [$t, $i] = dc_target($d); $tree[$t][$i] = [$i ? dc_target_label($d) : 'Allgemein', ($tree[$t][$i][1] ?? 0) + 1]; }
foreach ($tree as &$branch) uasort($branch, fn($a, $b) => strcasecmp($a[0], $b[0]));
unset($branch);
$soon = array_filter($docs, fn($d) => !$d['voided_at'] && dc_valid_state($d['valid_until']) !== '');

$list = $docs;
if ($q !== '') $list = array_filter($docs, fn($d) => mb_stripos(implode(' ', [$d['title'], $d['number'], $d['category'], dc_target_label($d), $d['file_name'], $d['signer_name']]), $q) !== false);
elseif ($expiring) $list = $soon;
elseif ($zu) $list = array_filter($docs, fn($d) => dc_target($d)[0] === $zu && (!$tid || dc_target($d)[1] === $tid));
$heading = $q !== '' ? "Suche „{$q}“" : ($expiring ? 'Läuft ab' : ($zu ? ($tid ? ($tree[$zu][$tid][0] ?? DC_TARGETS[$zu]) : DC_TARGETS[$zu]) : 'Alle Dokumente'));
$link = fn(array $p) => 'index.php?' . http_build_query(array_filter($p + ['zu' => $zu, 'id' => $tid ?: null, 'ablauf' => $expiring ? '' : null, 'q' => $q !== '' ? $q : null], fn($v) => $v !== null));

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $doc ? $doc['title'] : 'Dokumente';
$bare = true;
require __DIR__ . '/../../../admin.php';
$pane = $doc ? 'detail' : ($zu || $expiring || $q !== '' || isset($_GET['inhalt']) ? 'list' : 'tree');
if (isset($_GET['baum'])) $pane = 'tree';

// Werkzeuge: Hochladen (für das, was links gewählt ist), Unterschreiben lassen (bei einer Person), Vorlagen, Kategorien; beim Dokument Öffnen/Bearbeiten/Ungültig
$preset = $zu && $zu !== 'allgemein' && $tid ? [$zu => $tid] : [];
// Hochladen und Unterschreiben nur mit Schreibrecht (Dokumente, bzw. das Recht dessen, wozu es gehört)
$tools = ($preset ? dc_can_edit(array_key_first($preset), (int) current($preset)) : doc_manage(true)) ? [['plus', 'Hochladen', 'bearbeiten.php?' . http_build_query(['neu' => ''] + $preset)]] : [];
if (doc_can_sign()) $tools[] = ['file-pen', 'Unterschreiben lassen', 'unterschreiben.php' . ($zu === 'person' && $tid ? "?person=$tid&zurueck=ablage" : '?zurueck=ablage'), false, true];
if ($doc) {
    $tools[] = ['website', 'Öffnen', $doc['source'] === 'signed' ? "pdf.php?id={$doc['id']}" : "datei.php?id={$doc['id']}", true];
    if ($doc['source'] === 'upload' && dc_can_edit(...dc_target($doc))) $tools[] = ['edit', 'Bearbeiten', "bearbeiten.php?id={$doc['id']}", false, true];
    if ($doc['source'] === 'signed' && !$doc['voided_at'] && doc_manage(true)) $tools[] = ['alert', 'Ungültig erklären', "ungueltig.php?id={$doc['id']}", false, true];
}
$tools[] = ['print', 'Vorlagen', 'vorlagen.php'];
$tools[] = ['folder', 'Kategorien', 'kategorien.php'];
$icons = ['allgemein' => 'folder', 'person' => 'users', 'fahrzeug' => 'truck', 'geraet' => 'package', 'einsatz' => 'siren', 'buchung' => 'wallet'];
?>
<main class="page explorer-page">
<?= $topNav ?>
<div class="toolbar" role="toolbar" aria-label="Werkzeuge">
<?php foreach ($tools as $t): [$icon, $label, $href] = $t ?>
  <a href="<?= $h($href) ?>"<?= !empty($t[3]) ? ' target="_blank"' : '' ?><?= !empty($t[4]) ? ' data-dialog' : '' ?> title="<?= $h($label) ?>"><?= icon($icon) ?><span><?= $h($label) ?></span></a>
<?php endforeach ?>
  <form class="find" action="index.php" role="search"><?= icon('search') ?><input name="q" type="search" value="<?= $h($q) ?>" placeholder="Dokument suchen" aria-label="Dokument suchen"></form>
</div>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<div class="explorer" data-pane="<?= $pane ?>">

<nav class="pane tree-pane" aria-label="Ablage">
  <ul>
    <li><a href="index.php?inhalt"<?= !$zu && !$expiring && $q === '' ? ' aria-current="page"' : '' ?>><?= icon('folder') ?><span>Alle</span><small><?= count($docs) ?></small></a></li>
<?php foreach (DC_TARGETS as $key => $label): $branch = $tree[$key]; $isOpen = $zu === $key ?>
    <li class="<?= $isOpen ? 'open' : '' ?>"><a href="index.php?zu=<?= $key ?>"<?= $isOpen && !$tid ? ' aria-current="page"' : '' ?>><?= icon($icons[$key]) ?><span><?= $label ?></span><small><?= array_sum(array_column($branch, 1)) ?></small></a>
<?php if ($isOpen && $key !== 'allgemein' && $branch): ?>
      <ul>
<?php foreach ($branch as $bid => [$bname, $n]): ?>        <li><a href="index.php?zu=<?= $key ?>&amp;id=<?= $bid ?>"<?= $tid === $bid ? ' aria-current="page"' : '' ?>><?= icon('folder') ?><span><?= $h($bname) ?></span><small><?= $n ?></small></a></li>
<?php endforeach ?>
      </ul>
<?php endif ?>
    </li>
<?php endforeach ?>
    <li class="sep"><a href="index.php?ablauf"<?= $expiring ? ' aria-current="page"' : '' ?>><?= icon('alert') ?><span>Läuft ab</span><small><?= count($soon) ?></small></a></li>
  </ul>
</nav>

<section class="pane list-pane" aria-label="Dokumente">
  <header class="pane-head">
    <a class="back" href="index.php?baum"><?= icon('back') ?><span>Ablage</span></a>
    <h1><?= $h($heading) ?></h1>
  </header>
  <ul class="entries">
<?php foreach ($list as $d): $state = $d['voided_at'] ? '' : dc_valid_state($d['valid_until']) ?>
    <li class="<?= $doc && $doc['id'] === $d['id'] ? 'selected' : '' ?><?= $d['voided_at'] ? ' void' : '' ?>"><a href="<?= $h($link(['doc' => $d['id']])) ?>">
<?php if ($state): ?>      <i class="dot <?= $state === 'soon' ? 'mangel' : 'defekt' ?>" role="img" aria-label="<?= $state === 'soon' ? 'läuft bald ab' : 'abgelaufen' ?>" title="<?= $state === 'soon' ? 'läuft bald ab' : 'abgelaufen' ?>"></i>
<?php endif ?>
      <?= icon($d['source'] === 'signed' ? 'file-pen' : 'text') ?><span><?= $h($d['title']) ?> <small><?= $h($d['category']) ?><?= $zu && $tid ? '' : ' · ' . $h(dc_target_label($d)) ?></small></span><small><?= mb_date($d['signed_at'] ?? $d['created_at']) ?></small></a></li>
<?php endforeach ?>
  </ul>
<?php if (!$list): ?><p class="muted empty"><?= $q !== '' ? 'Nichts gefunden.' : 'Hier liegt noch nichts.' ?></p><?php endif ?>
</section>

<section class="pane detail-pane" aria-label="Dokument">
<?php if ($doc): $state = $doc['voided_at'] ? '' : dc_valid_state($doc['valid_until']); [$type, $target] = dc_target($doc) ?>
  <header class="pane-head">
    <a class="back" href="<?= $h($link(['inhalt' => ''])) ?>"><?= icon('back') ?><span>Liste</span></a>
    <h1><?= $h($doc['title']) ?></h1>
  </header>
  <div class="sheet">
<?php if ($doc['voided_at']): ?>    <p class="hint overdue">Ungültig seit <?= mb_date($doc['voided_at']) ?>: <?= $h($doc['void_reason']) ?></p>
<?php elseif ($state): ?>    <p class="hint <?= $state ?>"><?= $state === 'soon' ? 'Läuft bald ab' : 'Abgelaufen' ?>: gültig bis <?= mb_date($doc['valid_until']) ?></p>
<?php endif ?>
    <dl>
      <dt>Kategorie</dt><dd><?= $h($doc['category']) ?></dd>
<?php $goto = ['person' => "../mitglieder/liste.php?id=$target&tab=dokumente", 'fahrzeug' => "../fahrzeuge/index.php?id=$target&tab=dokumente", 'geraet' => "../geraete/liste.php?geraet=$target", 'einsatz' => '../einsaetze/', 'buchung' => "../kasse/index.php?id=$target"][$type] ?? null ?>
      <dt>Gehört zu</dt><dd><?= $goto ? '<a href="' . $h($goto) . '">' . $h(dc_target_label($doc)) . '</a>' : 'Allgemein' ?></dd>
<?php if ($doc['source'] === 'signed'): ?>
      <dt>Unterschrieben</dt><dd><?= $h($doc['signer_name']) ?>, <?= date('d.m.Y, H:i', strtotime($doc['signed_at'])) ?></dd>
<?php if ($doc['second_name']): ?>      <dt>Angenommen</dt><dd><?= $h($doc['second_name']) ?></dd>
<?php endif ?>
<?php else: ?>
      <dt>Datei</dt><dd><a href="datei.php?id=<?= $doc['id'] ?>" target="_blank"><?= $h($doc['file_name']) ?></a> <small class="muted"><?= dc_size((int) $doc['size']) ?></small></dd>
      <dt>Abgelegt</dt><dd><?= date('d.m.Y', strtotime($doc['created_at'])) ?></dd>
<?php endif ?>
<?php if ($doc['valid_until']): ?>      <dt>Gültig bis</dt><dd><?= mb_date($doc['valid_until']) ?></dd>
<?php endif ?>
      <dt>Nummer</dt><dd><?= $h($doc['number']) ?></dd>
<?php if ($doc['user_name'] || $doc['user_email']): ?>      <dt>Erfasst von</dt><dd><?= $h($doc['user_name'] ?: $doc['user_email']) ?></dd>
<?php endif ?>
    </dl>
<?php if ($doc['note']): ?>    <p class="note"><?= nl2br($h($doc['note'])) ?></p>
<?php endif ?>
  </div>
<?php else: ?>
  <p class="muted empty">Dokument wählen.</p>
<?php endif ?>
</section>
</div>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
