<?php
// Fahrzeuge als Explorer: links die Fahrzeuge (im Dienst, darunter archiviert), rechts das gewählte mit Reitern
// Übersicht | Fahrtenbuch | Inventur | Einsätze | Dokumente | Website. Auf dem Handy eine Spalte. ?id=… Fahrzeug, ?tab=…
require __DIR__ . '/../../../fahrzeuge.php';
require __DIR__ . '/../../../einsaetze.php';
require __DIR__ . '/../../../geraete.php';
$user = fz_page('../../login.php');
fz_reminders();
$db = db();
$fleet = fz_all();
$outOfService = ils_vehicles_out(); // außer Dienst (logic/ils.php)
$vehicle = isset($_GET['id']) ? fz_vehicle((int) $_GET['id']) : null;
$tabs = ['uebersicht' => 'Übersicht', 'fahrten' => 'Fahrtenbuch', 'inventur' => 'Inventur', 'einsaetze' => 'Einsätze', 'dokumente' => 'Dokumente'] + (auth_can('fahrzeuge') ? ['website' => 'Website'] : []); // Website-Daten ansehen mit Lesen, ändern mit fz_manage()
foreach (['inventur', 'einsaetze'] as $area) if (!fw_area_on($area)) unset($tabs[$area]); // abgeschaltete Bereiche (Admin › Bereiche)
$tripWrite = auth_can_write(FZ_ANY); // Fahrten eintragen
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'uebersicht';
$link = fn(int $id, ?string $t = null) => 'index.php?' . http_build_query(array_filter(['id' => $id, 'tab' => $t && $t !== 'uebersicht' ? $t : null]));

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $vehicle ? $vehicle['short'] : 'Fahrzeuge';
$bare = true;
require __DIR__ . '/../../../admin.php';
$pane = $vehicle ? 'detail' : 'tree';

$tools = [];
if (fz_manage()) $tools[] = ['plus', 'Neues Fahrzeug', 'fahrzeug.php?neu'];
if ($vehicle && !$vehicle['archived'] && $tripWrite) $tools[] = ['route', 'Fahrt eintragen', "fahrt.php?neu&fahrzeug={$vehicle['id']}"];
if ($vehicle && !$vehicle['archived'] && ils_can_report()) $tools[] = isset($outOfService[$vehicle['id']])
    ? ['check', 'Wieder in Dienst', "ausfall.php?fahrzeug={$vehicle['id']}", false, true] : ['alert', 'Außer Dienst', "ausfall.php?fahrzeug={$vehicle['id']}", false, true];
if ($vehicle && fz_manage()) $tools[] = ['edit', 'Bearbeiten', "fahrzeug.php?id={$vehicle['id']}", false, true];
if ($vehicle && $vehicle['is_public']) $tools[] = ['website', 'Website-Seite', "../../fahrzeuge/{$vehicle['slug']}.php", true];
$km = $vehicle ? fz_km($vehicle['id']) : null;
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php if ($tools): ?>
<div class="toolbar" role="toolbar" aria-label="Werkzeuge">
<?php foreach ($tools as $t): [$icon, $label, $href] = $t ?>
  <a href="<?= $h($href) ?>"<?= !empty($t[3]) ? ' target="_blank"' : '' ?><?= !empty($t[4]) ? ' data-dialog' : '' ?> title="<?= $h($label) ?>"><?= icon($icon) ?><span><?= $h($label) ?></span></a>
<?php endforeach ?>
</div>
<?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<div class="explorer two" data-pane="<?= $pane ?>">

<nav class="pane tree-pane" aria-label="Fahrzeuge">
<?php foreach ([0 => 'Im Dienst', 1 => 'Archiviert'] as $archived => $group): $list = array_filter($fleet, fn($v) => (int) $v['archived'] === $archived) ?>
<?php if ($list): ?>
  <p class="group"><?= $group ?></p>
  <ul<?= $archived ? ' class="archived"' : '' ?>>
<?php foreach ($list as $v): $hu = $archived ? '' : fz_hu_state($v['hu_due']) ?>
    <li><a href="<?= $h($link($v['id'], $tab)) ?>"<?= $vehicle && $vehicle['id'] === $v['id'] ? ' aria-current="page"' : '' ?>><?= icon($archived ? 'archive' : 'truck') ?><span><?= $h($v['short']) ?></span>
<?php if (isset($outOfService[$v['id']])): ?>      <i class="dot defekt" role="img" aria-label="außer Dienst" title="außer Dienst"></i>
<?php elseif ($hu): ?>      <i class="dot <?= $hu === 'soon' ? 'mangel' : 'defekt' ?>" role="img" aria-label="HU <?= $hu === 'soon' ? 'bald fällig' : 'überfällig' ?>" title="HU <?= $hu === 'soon' ? 'bald fällig' : 'überfällig' ?>"></i>
<?php endif ?>
    </a></li>
<?php endforeach ?>
  </ul>
<?php endif ?>
<?php endforeach ?>
<?php if (!$fleet): ?>  <p class="muted empty">Noch keine Fahrzeuge.</p>
<?php endif ?>
</nav>

<section class="pane detail-pane" aria-label="Fahrzeug">
<?php if ($vehicle): ?>
  <header class="pane-head">
    <a class="back" href="index.php?baum"><?= icon('back') ?><span>Fahrzeuge</span></a>
    <h1><?= $h($vehicle['short']) ?><?= $vehicle['kind'] !== '' ? ' – ' . $h($vehicle['kind']) : '' ?><?= $vehicle['archived'] ? ' <span class="status ausgemustert">Archiviert</span>' : '' ?></h1>
  </header>
  <nav class="tabs" aria-label="Teile">
<?php foreach ($tabs as $k => $label): ?>    <a href="<?= $h($link($vehicle['id'], $k)) ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $h($label) ?></a>
<?php endforeach ?>
  </nav>
  <div class="sheet">
<?php if ($tab === 'uebersicht'): $hu = fz_hu_state($vehicle['hu_due']) ?>
<?php if ($oos = $outOfService[$vehicle['id']] ?? null): $oosState = ils_state($oos) ?>    <p class="hint overdue">Außer Dienst seit <?= gw_date($oos['out_at'], true) ?><?= $oos['reason'] !== '' ? ': ' . $h($oos['reason']) : '' ?>.
      <?= $oosState === 'abmelden' ? 'Bei der ILS noch nicht abgemeldet (Status 6).' : 'Bei der ILS abgemeldet.' ?> <a href="../geraete/ils.php?id=<?= $oos['id'] ?>">ILS-Meldung</a></p>
<?php endif ?>
<?php if ($vehicle['archived']): ?>    <p class="hint">Archiviert: nicht mehr im Dienst. Auf der Website steht es unter „Historische Fahrzeuge“, Fahrten lassen sich nicht mehr eintragen.</p>
<?php elseif ($hu): ?>    <p class="hint <?= $hu ?>">HU <?= $hu === 'soon' ? 'bald fällig' : 'überfällig' ?>: <?= fz_date($vehicle['hu_due']) ?></p>
<?php endif ?>
    <dl>
      <dt>Kennung</dt><dd><?= $h($vehicle['callsign'] ?: '–') ?></dd>
      <dt>Fahrgestell</dt><dd><?= $h($vehicle['chassis'] ?: '–') ?></dd>
      <dt>Kennzeichen</dt><dd><?= $h($vehicle['plate'] ?: '–') ?></dd>
      <dt>Baujahr</dt><dd><?= $vehicle['built'] ?: '–' ?></dd>
      <dt>HU fällig</dt><dd><?= fz_date($vehicle['hu_due']) ?></dd>
      <dt>km-Stand</dt><dd><?= $km !== null ? number_format($km, 0, ',', '.') . ' km' : '–' ?><?= $km !== null ? ' <small class="muted">laut Fahrtenbuch</small>' : '' ?></dd>
<?php if (fw_area_on('inventur')): ?>      <dt>Inventur</dt><dd><?= $vehicle['location_id'] ? '<a href="../geraete/liste.php?ort=' . $vehicle['location_id'] . '">' . $h(gw_location_path($vehicle['location_id'])) . '</a>' : '<span class="muted">kein Standort verknüpft</span>' ?></dd>
<?php endif ?>
      <dt>Website</dt><dd><?= $vehicle['is_public'] ? 'öffentlich' : 'nicht auf der Website' ?></dd>
    </dl>
<?php $last = array_slice(fz_trips($vehicle['id']), 0, 3) ?>
<?php if ($last): ?>
    <h2>Letzte Fahrten</h2>
    <ul class="mini">
<?php foreach ($last as $t): ?>      <li><span><?= $h(FZ_PURPOSES[$t['purpose']]) ?>: <?= $h($t['reason']) ?></span><span><?= fz_date($t['date']) ?> · <?= number_format($t['km_end'] - $t['km_start'], 0, ',', '.') ?> km</span></li>
<?php endforeach ?>
    </ul>
<?php endif ?>

<?php elseif ($tab === 'fahrten'): $trips = fz_trips($vehicle['id']) ?>
    <h2>Fahrtenbuch<?php if (!$vehicle['archived'] && $tripWrite): ?> <a class="add" data-dialog href="fahrt.php?neu&amp;fahrzeug=<?= $vehicle['id'] ?>"><?= icon('plus') ?>Fahrt eintragen</a><?php endif ?></h2>
<?php if ($trips): ?>
    <table class="log-table">
      <thead><tr><th>Datum</th><th>Anlass und Begründung</th><th class="opt">Fahrer</th><th class="num opt">km-Stand</th><th class="num">km</th></tr></thead>
      <tbody>
<?php foreach ($trips as $t): $mine = fz_manage() || ($tripWrite && $t['created_by'] === $user['id']) ?>
        <tr><td><?= $mine ? '<a data-dialog href="fahrt.php?id=' . $t['id'] . '">' . fz_date($t['date']) . '</a>' : fz_date($t['date']) ?></td>
          <td><strong><?= $h(FZ_PURPOSES[$t['purpose']]) ?></strong><?= $t['keyword'] ? ' <small class="muted">(' . $h($t['keyword']) . ')</small>' : '' ?><br><?= $h($t['reason']) ?></td>
          <td class="opt"><?= $h($t['driver'] ?? '–') ?></td>
          <td class="num opt"><?= number_format($t['km_start'], 0, ',', '.') ?> – <?= number_format($t['km_end'], 0, ',', '.') ?></td>
          <td class="num"><?= number_format($t['km_end'] - $t['km_start'], 0, ',', '.') ?></td></tr>
<?php endforeach ?>
      </tbody>
    </table>
    <p class="muted">Zusammen <?= number_format(array_sum(array_map(fn($t) => $t['km_end'] - $t['km_start'], $trips)), 0, ',', '.') ?> km in <?= count($trips) ?> Fahrt<?= count($trips) === 1 ? '' : 'en' ?>.</p>
<?php else: ?>    <p class="muted">Noch keine Fahrten eingetragen.</p>
<?php endif ?>

<?php elseif ($tab === 'inventur'): ?>
<?php if ($vehicle['location_id']):
    $ids = gw_subtree($vehicle['location_id']);
    $items = $db->query("SELECT id, name, status, location_id FROM gw_items WHERE status <> 'ausgemustert' AND location_id IN (" . implode(',', array_map('intval', $ids)) . ') ORDER BY FIELD(status, "defekt", "mangel", "ok"), name')->fetchAll();
    $count = array_count_values(array_column($items, 'status'));
    $due = array_filter(gw_due(gw_settings()['soon_days']), fn($d) => in_array((int) ($d['location_id'] ?? 0), $ids, true) || in_array($d['item_id'], array_column($items, 'id'), true));
?>
    <p><a class="more" href="../geraete/liste.php?ort=<?= $vehicle['location_id'] ?>"><?= $h(gw_location_path($vehicle['location_id'])) ?> in der Inventur öffnen</a></p>
    <dl>
      <dt>Geräte</dt><dd><?= count($items) ?></dd>
      <dt>Einsatzbereit</dt><dd><?= $count['ok'] ?? 0 ?></dd>
      <dt>Mit Mangel</dt><dd><?= $count['mangel'] ?? 0 ?></dd>
      <dt>Nicht einsatzbereit</dt><dd><?= $count['defekt'] ?? 0 ?></dd>
      <dt>Prüfungen fällig</dt><dd><?= count($due) ?></dd>
    </dl>
<?php $bad = array_filter($items, fn($i) => $i['status'] !== 'ok') ?>
<?php if ($bad): ?>
    <h2>Nicht in Ordnung</h2>
    <ul class="mini">
<?php foreach ($bad as $i): ?>      <li><a href="../geraete/liste.php?geraet=<?= $i['id'] ?>"><?= $h($i['name']) ?></a><span><?= gw_status_badge($i['status']) ?></span></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php if ($due): ?>
    <h2>Fällige Prüfungen</h2>
    <ul class="mini">
<?php foreach ($due as $d): ?>      <li class="<?= gw_due_state($d['next_due']) === 'overdue' ? 'overdue' : '' ?>"><a href="../geraete/<?= $d['item_id'] !== null ? 'liste.php?geraet=' . $d['item_id'] : 'liste.php?ort=' . $d['place_id'] ?>"><?= $h($d['item']) ?></a><span><?= $h($d['template']) ?>, <?= $h(gw_due_label($d['next_due'])) ?></span></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php else: ?>
    <p class="muted">Mit diesem Fahrzeug ist noch kein Standort der Inventur verknüpft.<?= fz_manage() ? ' Unter „Bearbeiten“ einen wählen; ein neues Fahrzeug samt Fächern lässt sich unter Inventur › Geräte › Fahrzeug importieren anlegen.' : '' ?></p>
<?php endif ?>

<?php elseif ($tab === 'einsaetze'): $calls = ez_list(auth_can('einsaetze'), $vehicle['id']) // ohne Recht „Einsätze“ nur die öffentlichen, wie auf der Website ?>
    <h2>Einsätze<?php if (auth_can_write('einsaetze')): ?> <a class="add" data-dialog href="../einsaetze/einsatz.php?neu&amp;fahrzeug=<?= $vehicle['id'] ?>"><?= icon('plus') ?>Neuer Einsatz</a><?php endif ?></h2>
<?php if ($calls): ?>
    <ul class="mini">
<?php foreach ($calls as $c): ?>      <li><?= auth_can_write('einsaetze') ? '<a data-dialog href="../einsaetze/einsatz.php?id=' . $c['id'] . '">' . $h($c['keyword']) . '</a>' : '<span>' . $h($c['keyword']) . '</span>' ?><span><?= fz_date($c['date']) ?><?= $c['place'] !== '' ? ' · ' . $h($c['place']) : '' ?><?= auth_can('einsaetze') ? ' · <a href="../einsaetze/pdf.php?id=' . $c['id'] . '" target="_blank">PDF</a>' : '' ?></span></li>
<?php endforeach ?>
    </ul>
<?php else: ?>    <p class="muted">Bei noch keinem Einsatz eingetragen.</p>
<?php endif ?>

<?php elseif ($tab === 'dokumente'): require_once __DIR__ . '/../../../dokumente.php' ?>
    <h2>Dokumente<?php if (dc_can_edit('fahrzeug', $vehicle['id'])): ?> <a class="add" data-dialog href="../dokumente/bearbeiten.php?neu&amp;fahrzeug=<?= $vehicle['id'] ?>&amp;zurueck=fahrzeug"><?= icon('plus') ?>Hochladen</a><?php endif ?></h2>
    <?= dc_mini(dc_list('d.vehicle_id = ?', [$vehicle['id']]), '../') ?>
    <p class="muted">Fahrzeugschein, Prüfberichte, Versicherung … Mit „gültig bis“ kommt rechtzeitig eine Erinnerung.</p>

<?php else: $images = fz_images($vehicle['id']) ?>
    <dl>
      <dt>Auf der Website</dt><dd><?= $vehicle['is_public'] ? '<a href="../../fahrzeuge/' . $h($vehicle['slug']) . '.php" target="_blank">fahrzeuge/' . $h($vehicle['slug']) . '.php</a>' : 'nein' ?></dd>
      <dt>Text</dt><dd><?= $vehicle['text'] !== '' ? nl2br($h($vehicle['text'])) : '–' ?></dd>
      <dt>Bildquellen</dt><dd><?= $h($vehicle['credit'] ?: '–') ?></dd>
    </dl>
    <h2>Bilder<?php if (fz_manage() && auth_can_write('galerie')): ?> <a class="add" data-dialog href="../galerie/waehlen.php?fahrzeug=<?= $vehicle['id'] ?>"><?= icon('plus') ?>Bilder hinzufügen</a><?php endif ?></h2>
<?php if ($images): ?>
    <ul class="shots">
<?php foreach ($images as $i => $img): ?>      <li><?= fz_manage() ? '<a data-dialog href="bild.php?fahrzeug=' . $vehicle['id'] . '&amp;bild=' . $h($img['name']) . '">' : '' ?><img src="<?= $h(gl_url($img['name'], '../../', true)) ?>" alt="" loading="lazy"><?= fz_manage() ? '</a>' : '' ?><span><?= $i === 0 ? '<strong>Titelbild</strong> · ' : '' ?><?= $h($img['alt'] ?: 'ohne Beschreibung') ?></span></li>
<?php endforeach ?>
    </ul>
<?php else: ?>    <p class="muted">Noch keine Bilder. Das erste Bild steht groß oben und in der Übersicht der Website.<?= fz_manage() && auth_can_write('galerie') ? '' : ' Bilder hinzufügen kann, wer Fahrzeuge und Galerie bearbeiten darf.' ?></p>
<?php endif ?>
<?php endif ?>
  </div>
<?php else: ?>
  <p class="muted empty">Fahrzeug wählen.</p>
<?php endif ?>
</section>
</div>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
