<?php
// Start von FIREWARE als Cockpit: Begrüßung mit Schnellaktionen, „Für dich zu tun“, die nächsten Termine, die Bereiche
// (logic/apps.php, die der Angemeldete nutzen darf) mit einer Zahl, wo etwas ansteht, und der Stand der Fahrzeuge
require __DIR__ . '/../../auth.php';
$user = auth_require('../login.php');
$apps = array_filter(require __DIR__ . '/../../apps.php', fn($a) => ($a['can'] === null || auth_can($a['can'])) && $a['pages']()); // ohne sichtbare Unterpunkte keine Kachel
// Oben die Shortcuts: Rechnung einreichen (an den Kassier), Code scannen (Gerät oder Standort öffnen), Mangel melden (an den Gerätewart), Fahrt eintragen, Einsatz anlegen (mit Recht Einsätze),
// jeweils sofern der Bereich an ist
$quick = [];
if (fw_area_on('kasse')) $quick[] = ['kasse/einreichen.php', 'camera', 'Rechnung einreichen', 'Foto machen, Betrag eintragen – an den Kassier'];
if (fw_area_on('inventur') && auth_can('maengel')) $quick[] = ['geraete/scan.php', 'scan', 'Code scannen', 'QR-Code am Gerät oder Standort – öffnet es direkt'];
if (fw_area_on('inventur') && auth_can_write('maengel')) $quick[] = ['geraete/maengel.php?melden', 'alert', 'Mangel melden', 'Gerät mit QR-Code oder allgemein – an den Gerätewart'];
if (fw_area_on('fahrzeuge') && auth_can_write(['fahrzeuge', 'maengel', 'einsaetze'])) $quick[] = ['fahrzeuge/fahrt.php?neu', 'route', 'Fahrt eintragen', 'Fahrtenbuch: Fahrzeug, Anlass, km-Stand'];
if (fw_area_on('einsaetze') && auth_can_write('einsaetze')) $quick[] = ['einsaetze/einsatz.php?neu', 'flame', 'Einsatz anlegen', 'Stichwort, Ort, Fahrzeuge, Bericht'];
// Was steht an: die nächsten Termine (wie im eigenen Kalender-Abo) und der nächste Stammtisch mit seinem Wirt
$next = [];
if (fw_area_on('termine')) {
    require_once __DIR__ . '/../../termine.php';
    foreach (tm_next((int) $user['role_id']) as $d) $next[] = ['date' => $d['date'], 'time' => $d['time'], 'title' => $d['title'], 'place' => $d['place'],
        'href' => auth_can('termine') ? 'termine/index.php?id=' . $d['id'] : null];
}
$stammtisch = null;
if (fw_area_on('stammtisch') && auth_can('stammtisch')) {
    require_once __DIR__ . '/../../stammtisch.php';
    foreach (st_dates('kommend') as $d) if (!$d['cancelled']) { $stammtisch = $d; break; }
    if ($stammtisch) $next[] = ['date' => $stammtisch['date'], 'time' => $stammtisch['time'], 'title' => 'Stammtisch', 'place' => $stammtisch['place'],
        'href' => 'stammtisch/index.php?id=' . $stammtisch['id'], 'stammtisch' => $stammtisch];
}
usort($next, fn($a, $b) => [$a['date'], (string) $a['time']] <=> [$b['date'], (string) $b['time']]);
$waiting = 0;
if (fw_area_on('kasse') && auth_can('kasse')) { require_once __DIR__ . '/../../kasse.php'; $waiting = ks_receipts_open(); }
// Für dich zu tun: Berichte freigeben, eigene Berichte in Arbeit, Stammtisch ohne Wirt, eingereichte Rechnungen, offene ILS-Meldungen
$todo = []; // [Icon, Titel, Zeile darunter, Ziel, Stammtisch-Termin für „Ich übernehme“]
$db = db();
if (fw_area_on('inventur') && auth_can('geraete')) {
    require_once __DIR__ . '/../../geraete.php';
    $q = $db->prepare("SELECT template_name FROM gw_inspections WHERE status = 'geprueft' AND approver_id = ? ORDER BY created_at");
    $q->execute([$user['id']]);
    if ($names = $q->fetchAll(PDO::FETCH_COLUMN)) $todo[] = ['check', count($names) . (count($names) === 1 ? ' Prüfbericht' : ' Prüfberichte') . ' freigeben', implode(' · ', array_slice(array_unique($names), 0, 3)), 'geraete/faellig.php?gruppe=freigeben', null];
    $q = $db->prepare("SELECT template_name FROM gw_inspections WHERE status = 'entwurf' AND (inspector_id = ? OR created_by = ?) ORDER BY created_at");
    $q->execute([$user['id'], $user['id']]);
    if ($names = $q->fetchAll(PDO::FETCH_COLUMN)) $todo[] = ['edit', count($names) . (count($names) === 1 ? ' Prüfbericht' : ' Prüfberichte') . ' in Arbeit', implode(' · ', array_slice(array_unique($names), 0, 3)), 'geraete/faellig.php?gruppe=arbeit', null];
    if (auth_can_write('geraete') && ($ils = ils_todo())) $todo[] = ['siren', $ils . ($ils === 1 ? ' Meldung' : ' Meldungen') . ' an die ILS offen', 'Gerät oder Fahrzeug ab- bzw. wieder anmelden', 'geraete/ils.php', null];
}
if ($stammtisch && !$stammtisch['hosts']) $todo[] = ['beer', 'Stammtisch ' . date('d.m.', strtotime($stammtisch['date'])) . ': Wirt fehlt', implode(', ', array_filter([$stammtisch['place'], $stammtisch['time'] ? substr($stammtisch['time'], 0, 5) . ' Uhr' : ''])), 'stammtisch/index.php?id=' . $stammtisch['id'], $stammtisch];
if ($waiting) $todo[] = ['wallet', $waiting . ($waiting === 1 ? ' eingereichte Rechnung' : ' eingereichte Rechnungen'), 'warten auf die Buchung', 'kasse/eingereicht.php', null];
// Bereiche mit einer Zahl, wo es eine gibt; Fahrzeuge mit Stand
$pill = [];
if (fw_area_on('inventur') && auth_can('geraete')) {
    $over = count(array_filter(gw_due(0), fn($d) => gw_due_state($d['next_due']) === 'overdue'));
    if ($over) $pill['geraete'] = ['bad', $over . ($over === 1 ? ' Prüfung überfällig' : ' Prüfungen überfällig')];
}
$fleet = [];
if (fw_area_on('fahrzeuge') && auth_can(['fahrzeuge', 'maengel', 'einsaetze'])) {
    require_once __DIR__ . '/../../fahrzeuge.php';
    require_once __DIR__ . '/../../ils.php';
    $out = ils_vehicles_out();
    foreach (fz_all() as $v) if (!$v['archived']) $fleet[] = $v + ['out' => isset($out[(int) $v['id']])];
    $ready = count(array_filter($fleet, fn($v) => !$v['out']));
    if ($fleet) $pill['feuerwehr'] = $ready === count($fleet) ? ['ok', $ready . ($ready === 1 ? ' Fahrzeug einsatzbereit' : ' Fahrzeuge einsatzbereit')] : ['bad', (count($fleet) - $ready) . ' außer Dienst'];
}
$first = trim(strtok(trim((string) ($user['name'] ?? '')) ?: strtok((string) $user['email'], '@'), ' '));
$days = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
$monthNames = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
$flash = $_SESSION['flash'] ?? null; // z. B. nach „Ich übernehme“
unset($_SESSION['flash']);
$title = 'Start';
$bare = true;
require __DIR__ . '/../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$months = ['', 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
$takeover = fn(array $st) => '<form method="post" action="stammtisch/selbst.php">' . $token . '<input type="hidden" name="termin" value="' . $st['id'] . '"><input type="hidden" name="zurueck" value="start"><button type="submit" name="action" value="add" class="ghost">Ich übernehme</button></form>';
?>
<main class="page">
<?= $topNav ?>
<div class="content cockpit">
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
  <header class="cp-hello">
    <div><p class="cp-date"><?= $days[(int) date('w')] ?>, <?= date('j') ?>. <?= $monthNames[(int) date('n')] ?></p>
      <h1 class="lettering">Servus <?= $h($first) ?></h1>
      <p class="cp-sub"><?= $todo ? '<b>' . count($todo) . (count($todo) === 1 ? ' Sache wartet' : ' Dinge warten') . '</b> auf dich.' : 'Für dich ist gerade nichts offen.' ?></p></div>
<?php if ($quick): ?>    <ul class="cp-quick">
<?php foreach ($quick as [$href, $ic, $label, $sub]): ?>      <li><a href="<?= $h($href) ?>" title="<?= $h($sub) ?>"><?= icon($ic) ?><?= $h($label) ?></a></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </header>
  <div class="cp-cols">
    <div class="cp-main">
<?php if ($todo): ?>
      <section class="cp-box cp-todo"><h2>Für dich zu tun</h2><ul>
<?php foreach ($todo as [$ic, $label, $sub, $href, $st]): ?>        <li><span class="cp-ic"><?= icon($ic) ?></span><span class="cp-text"><a href="<?= $h($href) ?>"><?= $h($label) ?></a><small><?= $h($sub) ?></small></span><?= $st && !in_array($user['id'], array_column($st['hosts'], 'user_id'), true) ? $takeover($st) : '<span class="cp-go" aria-hidden="true">›</span>' ?></li>
<?php endforeach ?>
      </ul></section>
<?php endif ?>
<?php if ($next): ?>
      <section class="cp-box cp-agenda"><h2>Was steht an<?php if ((auth_can('termine') || auth_can('stammtisch')) && !$user['device']): ?> <a href="konto.php#kalender">Kalender abonnieren</a><?php endif ?></h2><ul>
<?php foreach ($next as $n): $st = $n['stammtisch'] ?? null; $mine = $st && in_array($user['id'], array_column($st['hosts'], 'user_id'), true); $ts = strtotime($n['date']) ?>
        <li><time class="cp-cal" datetime="<?= $h($n['date']) ?>"><b><?= date('j', $ts) ?></b><small><?= $months[(int) date('n', $ts)] ?></small></time>
          <span class="cp-text"><?= $n['href'] ? '<a href="' . $h($n['href']) . '">' . $h($n['title']) . '</a>' : '<strong>' . $h($n['title']) . '</strong>' ?>
            <small><?= implode(' · ', array_filter([['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) date('w', $ts)] . ($n['time'] ? ' ' . substr($n['time'], 0, 5) . ' Uhr' : ''), $h($n['place']),
                $st ? ($mine ? 'du bist Wirt' : ($st['hosts'] ? 'Wirt: ' . $h(st_host_names($st)) : '')) : ''])) ?></small></span>
<?php if ($st && !$st['hosts']): ?>          <span class="cp-flag">Wirt fehlt</span>
<?php endif ?>
        </li>
<?php endforeach ?>
      </ul></section>
<?php endif ?>
    </div>
    <aside class="cp-side">
<?php if ($apps): ?>
      <section class="cp-box cp-areas"><h2>Bereiche</h2><ul>
<?php foreach ($apps as $key => $a): $p = $pill[$key === 'feuerwehr' ? 'feuerwehr' : ($key === 'geraete' ? 'geraete' : '')] ?? null ?>
        <li><span class="cp-ic"><?= icon($a['icon'] ?? 'folder') ?></span><span class="cp-text"><a href="<?= $h($a['href'] ?? preg_replace('~index\.php$~', '', array_key_first($a['pages']()))) ?>"><?= $h($a['name']) ?></a><small><?= $h($a['text']) ?></small></span>
          <?= $p ? '<span class="cp-pill ' . $p[0] . '"><i></i>' . $h($p[1]) . '</span>' : '<span class="cp-go" aria-hidden="true">›</span>' ?></li>
<?php endforeach ?>
      </ul></section>
<?php else: ?><p>Für deine Rolle ist noch keine Anwendung freigeschaltet.</p><?php endif ?>
<?php if ($fleet): ?>
      <section class="cp-box cp-fleet"><h2>Fahrzeuge</h2><ul>
<?php foreach ($fleet as $v): ?>        <li><span class="cp-text"><a href="fahrzeuge/index.php?id=<?= (int) $v['id'] ?>" class="lettering"><?= $h($v['short']) ?></a><small><?= $v['hu_due'] ? 'HU ' . ($v['hu_due'] < date('Y-m-d') ? 'überfällig seit ' : 'fällig am ') . fz_date($v['hu_due']) : $h($v['kind']) ?></small></span>
          <span class="cp-pill <?= $v['out'] ? 'bad' : 'ok' ?>"><i></i><?= $v['out'] ? 'außer Dienst' : 'einsatzbereit' ?></span></li>
<?php endforeach ?>
      </ul></section>
<?php endif ?>
      <p class="quick"><button type="button" class="ghost" id="install" hidden><?= icon('install') ?>App installieren</button></p>
      <div class="install-ios" id="install-ios" hidden>
        <p><strong>Auf dem iPhone installieren:</strong> unten in Safari auf <em>Teilen</em> tippen (Quadrat mit Pfeil nach oben), dann <em>Zum Home-Bildschirm</em>. Danach startet FIREWARE mit eigenem Symbol im Vollbild.</p>
      </div>
    </aside>
  </div>
</div>
</main>
<script src="<?= $base ?>logic/installieren.js?v=<?= @filemtime(__DIR__ . '/../../installieren.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../footer.php'; ?>
