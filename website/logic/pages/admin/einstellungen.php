<?php
// Erinnerungen und Benachrichtigungen aller Anwendungen (Inventur; Mitglieder, Dokumente und Fahrzeuge nur für den Admin). Empfänger sind Funktionen (Rollen),
// keine Personen: nach einer Neuwahl bekommt die neue Person automatisch alles, sobald ihr Konto die Rolle hat.
// Dazu der Startpunkt der Karte (mit Schreibrecht „Karte“): Marker in einer kleinen Karte ziehen oder Breite/Länge eintippen (logic/settings.js).
require __DIR__ . '/../../geraete.php';
require __DIR__ . '/../../dokumente.php';
require __DIR__ . '/../../fahrzeuge.php';
require __DIR__ . '/../../stammtisch.php';
require __DIR__ . '/../../karte.php';
// Abgeschaltete Bereiche (Admin › Bereiche) fehlen hier; ist die Inventur aus, kommt nur noch der Admin herein
$area = ['inventur' => fw_area_on('inventur'), 'mitglieder' => fw_area_on('mitglieder'), 'fahrzeuge' => fw_area_on('fahrzeuge'), 'stammtisch' => fw_area_on('stammtisch')];
$mapAdmin = fw_area_on('karte') && auth_can_write('karte');
$user = gw_page($area['inventur'] ? 'geraete' : 'benutzer');
gw_need_write($area['inventur'] ? 'geraete' : 'benutzer'); // Einstellungen ändern nur mit Schreibrecht auf die Inventur (bzw. als Admin)
$roles = roles();
$admin = auth_can_write('benutzer'); // Admin = darf Benutzer und Rollen ändern (bloßes Leserecht reicht nicht für Cron-Schlüssel und fremde Erinnerungen)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'run') {
        $n = gw_reminders(true) + ($admin ? mb_reminders(true) + doc_reminders(true) + fz_reminders(true) + st_reminders(true) : 0);
        gw_redirect('einstellungen.php#versand', $n ? "Erinnerung an $n Empfänger verschickt." : 'Nichts zu erinnern (oder kein Empfänger, oder die E-Mail ging nicht raus).');
    }
    if ($admin && in_array($_POST['action'] ?? '', ['cron_new', 'cron_off'], true)) {
        gw_setting_save('cron_key', $_POST['action'] === 'cron_new' ? bin2hex(random_bytes(24)) : '');
        gw_redirect('einstellungen.php#aufruf', $_POST['action'] === 'cron_new' ? 'Neue Adresse erzeugt. Die alte gilt nicht mehr – beim Cron-Dienst eintragen.' : 'Aufruf von außen ausgeschaltet.');
    }
    // Nur speichern, was auf der Seite stand: Felder abgeschalteter Bereiche fehlen und behalten ihren Wert
    if ($area['inventur']) {
        foreach (['soon_days' => [1, 365], 'remind_days' => [0, 365]] as $k => [$min, $max]) gw_setting_save($k, max($min, min($max, (int) ($_POST[$k] ?? 0))));
        foreach (['remind_roles', 'defect_roles', 'approver_roles'] as $k) gw_setting_save($k, array_values(array_intersect(array_map('intval', (array) ($_POST[$k] ?? [])), array_keys($roles))));
    }
    gw_setting_save('ils_roles', array_values(array_intersect(array_map('intval', (array) ($_POST['ils_roles'] ?? [])), array_keys($roles))));
    $portal = trim((string) ($_POST['ils_portal'] ?? ''));
    if (preg_match('~^https?://[^\s]+$~', $portal)) gw_setting_save('ils_portal', mb_substr($portal, 0, 200));
    gw_setting_save('ils_phone', mb_substr(trim((string) ($_POST['ils_phone'] ?? '')), 0, 40));
    if ($mapAdmin && ($pt = km_geom([km_num(km_str($_POST['map_lat'] ?? '')), km_num(km_str($_POST['map_lng'] ?? ''))], 'point'))) km_home_save($pt[0], $pt[1], (int) km_str($_POST['map_zoom'] ?? 15));
    if ($admin) {
        if ($area['mitglieder']) mb_setting_save('mb_resp_days', max(1, min(365, (int) ($_POST['mb_resp_days'] ?? 30))));
        mb_setting_save('doc_valid_days', max(1, min(365, (int) ($_POST['doc_valid_days'] ?? 30))));
        foreach (array_merge($area['mitglieder'] ? ['mb_resp_roles', 'mb_month_club_roles', 'mb_month_service_roles'] : [], ['doc_month_roles', 'doc_valid_roles']) as $k) mb_setting_save($k, array_values(array_intersect(array_map('intval', (array) ($_POST[$k] ?? [])), array_keys($roles))));
        if ($area['fahrzeuge']) {
            fz_setting_save('fz_hu_days', max(1, min(365, (int) ($_POST['fz_hu_days'] ?? 30))));
            fz_setting_save('fz_hu_roles', array_values(array_intersect(array_map('intval', (array) ($_POST['fz_hu_roles'] ?? [])), array_keys($roles))));
        }
        if ($area['stammtisch']) {
            st_setting_save('st_days', max(1, min(365, (int) ($_POST['st_days'] ?? 7))));
            st_setting_save('st_roles', array_values(array_intersect(array_map('intval', (array) ($_POST['st_roles'] ?? [])), array_keys($roles))));
        }
    }
    gw_redirect('einstellungen.php', 'Gespeichert.');
}
$s = gw_settings() + mb_settings() + doc_settings() + fz_settings() + st_settings();
$flash = gw_flash();
$title = 'Einstellungen';
require __DIR__ . '/../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';

// Bausteine: Rollen als Schalter, Zahl mit Erklärung, Kopf einer Karte
$chips = function (string $name, string $legend, string $note = '') use ($roles, $s, $h): string {
    $out = '<fieldset class="chips"><legend>' . $h($legend) . '</legend>';
    foreach ($roles as $rid => $rname) $out .= '<label><input type="checkbox" name="' . $name . '[]" value="' . $rid . '"' . (in_array($rid, $s[$name], true) ? ' checked' : '') . '>' . $h($rname) . '</label>';
    return $out . ($note !== '' ? '<small>' . $h($note) . '</small>' : '') . '</fieldset>';
};
$number = fn(string $name, string $label, string $note, int $min = 1) => '<div class="field-row"><label><span>' . $h($label) . '</span><input type="number" name="' . $name . '" min="' . $min
    . '" max="365" value="' . (int) $s[$name] . '"></label><small>' . $h($note) . '</small></div>';
$on = fn(string ...$keys) => count(array_filter($keys, fn($k) => $s[$k]));
$sections = ($area['inventur'] ? ['inventur' => ['inventory', 'Inventur', [$on('remind_roles', 'defect_roles') . ' von 2 Meldungen an', $on('remind_roles', 'defect_roles') === 2 ? 'ok' : 'warn']]] : [])
    + ['ils' => ['siren', 'Leitstelle (ILS)', $s['ils_roles'] ? ['an', 'ok'] : ['niemand', 'warn']]];
if ($admin) $sections += ($area['mitglieder'] ? ['mitglieder' => ['users', 'Mitglieder', [$on('mb_resp_roles', 'mb_month_club_roles', 'mb_month_service_roles') . ' von 3 an', '']]] : [])
    + ['dokumente' => ['text', 'Dokumente', [$on('doc_month_roles', 'doc_valid_roles') . ' von 2 an', '']]]
    + ($area['fahrzeuge'] ? ['fahrzeuge' => ['truck', 'Fahrzeuge', $s['fz_hu_roles'] ? ['HU-Erinnerung an', 'ok'] : ['aus', '']]] : [])
    + ($area['stammtisch'] ? ['stammtisch' => ['beer', 'Stammtisch', $s['st_roles'] ? ['an', 'ok'] : ['aus', '']]] : []);
$home = $mapAdmin ? km_home() : null;
if ($mapAdmin) $sections['karte'] = ['pin', 'Karte', $home['set'] ? ['Startpunkt gesetzt', 'ok'] : ['Startpunkt fehlt', 'warn']];
$lastRun = $s['last_reminder_run'] ?? '';
$sections['versand'] = ['send', 'Versand', $lastRun ? ['zuletzt ' . gw_date($lastRun), $lastRun >= date('Y-m-d', strtotime('-1 day')) ? 'ok' : 'warn'] : ['noch nie', 'warn']];
if ($admin) $sections['aufruf'] = ['clock', 'Aufruf von außen', $s['cron_key'] !== '' ? ['an', 'ok'] : ['aus', '']];
$head = fn(string $id, string $text) => '<header>' . icon($sections[$id][0]) . '<h2>' . $h($sections[$id][1]) . '</h2>'
    . ($sections[$id][2] ? '<span class="pill ' . $sections[$id][2][1] . '">' . $h($sections[$id][2][0]) . '</span>' : '') . '<p>' . $text . '</p></header>';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<div class="settings">
<aside class="settings-side">
  <div class="profile">
    <span class="avatar" aria-hidden="true"><?= icon('bell') ?></span>
    <div><strong>Erinnerungen</strong><span>Empfänger sind Funktionen (Rollen), keine Personen: Nach einer Neuwahl bekommt die neue Person alles, sobald ihr Konto die Rolle hat.</span></div>
  </div>
  <nav class="settings-nav" aria-label="Bereiche">
<?php foreach ($sections as $id => [$ic, $label, $st]): ?>
    <a href="#<?= $id ?>"><?= icon($ic) ?><span><?= $h($label) ?></span><?= $st ? '<i class="dot ' . $st[1] . '" role="img" aria-label="' . $h($st[0]) . '" title="' . $h($st[0]) . '"></i>' : '' ?></a>
<?php endforeach ?>
  </nav>
</aside>

<div class="panels">
<form class="panels" method="post"><?= $token ?>
<?php if ($area['inventur']): ?>
<section class="panel" id="inventur">
  <?= $head('inventur', 'Fällige Prüfungen und gemeldete Mängel an Geräten.') ?>
  <div class="panel-body">
    <?= $number('soon_days', 'Als „bald fällig“ zeigen ab', 'Tage vor der Fälligkeit') ?>
    <?= $number('remind_days', 'Erinnerung per E-Mail', 'Tage vor der Fälligkeit, einmal je Fälligkeit', 0) ?>
    <?= $chips('remind_roles', 'Erinnerungen an Prüfungen gehen an') ?>
    <?= $chips('defect_roles', 'Mängelmeldungen gehen an') ?>
    <?= $chips('approver_roles', 'Als Freigeber vorgeschlagen', 'Auswählbar bleibt bei jeder Prüfung jeder mit vollem Zugriff auf die Inventur.') ?>
  </div>
</section>
<?php endif ?>
<section class="panel" id="ils">
  <?= $head('ils', 'Fällt ein alarmierungsrelevantes Gerät oder ein Fahrzeug aus, muss es bei der Leitstelle ab- und danach wieder angemeldet werden (Inventur › ILS-Meldungen).') ?>
  <div class="panel-body">
    <?= $chips('ils_roles', 'Ab- und Anmelde-Erinnerungen gehen an', 'Am besten die Funktionen, die im EUS-Portal meldeberechtigt sind.') ?>
    <div class="field-row text"><label><span>EUS-Portal</span><input type="url" name="ils_portal" maxlength="200" value="<?= $h($s['ils_portal']) ?>"></label><small>Dort werden Geräte unter „Fahrzeuge/Geräte“ ab- und angemeldet.</small></div>
    <div class="field-row text"><label><span>Einsatzzentrale</span><input type="tel" name="ils_phone" maxlength="40" value="<?= $h($s['ils_phone']) ?>"></label><small>Für Fahrzeuge, die länger als 24 Stunden außer Dienst sind.</small></div>
  </div>
</section>
<?php if ($admin): ?>
<?php if ($area['mitglieder']): ?>
<section class="panel" id="mitglieder">
  <?= $head('mitglieder', 'Atemschutz-Fristen und der Monatsüberblick. Keine Rolle gewählt = diese Erinnerung ist aus.') ?>
  <div class="panel-body">
    <?= $number('mb_resp_days', 'Atemschutz-Fristen melden ab', 'Tage vor Ablauf von G 26.3, Belastungsübung und Unterweisung, einmal je Frist') ?>
    <?= $chips('mb_resp_roles', 'Atemschutz-Fristen gehen an') ?>
    <?= $chips('mb_month_club_roles', 'Geburtstage und Vereinsjubiläen gehen an', 'Am Monatsersten für den Folgemonat.') ?>
    <?= $chips('mb_month_service_roles', 'Dienstjubiläen und Altersgrenzen gehen an', 'Am Monatsersten für den Folgemonat.') ?>
  </div>
</section>
<?php endif ?>
<section class="panel" id="dokumente">
  <?= $head('dokumente', 'Fehlende Pflicht-Unterschriften und ablaufende Dokumente (z. B. Prüfbericht, Versicherung). Keine Rolle gewählt = aus.') ?>
  <div class="panel-body">
    <?= $chips('doc_month_roles', 'Fehlende und ablaufende Unterschriften gehen an', 'Einmal im Monat, Liste aller offenen Pflichtdokumente.') ?>
    <?= $number('doc_valid_days', 'Ablaufende Dokumente melden ab', 'Tage vor „gültig bis“, einmal je Ablaufdatum') ?>
    <?= $chips('doc_valid_roles', 'Ablaufende Dokumente gehen an') ?>
  </div>
</section>
<?php if ($area['fahrzeuge']): ?>
<section class="panel" id="fahrzeuge">
  <?= $head('fahrzeuge', 'Hauptuntersuchung der Fahrzeuge. Keine Rolle gewählt = aus.') ?>
  <div class="panel-body">
    <?= $number('fz_hu_days', 'HU melden ab', 'Tage vor der Fälligkeit, einmal je Fälligkeit') ?>
    <?= $chips('fz_hu_roles', 'HU-Erinnerung geht an') ?>
  </div>
</section>
<?php endif ?>
<?php if ($area['stammtisch']): ?>
<section class="panel" id="stammtisch">
  <?= $head('stammtisch', 'Stammtisch-Termine, für die sich noch kein Wirt eingetragen hat. Keine Rolle gewählt = aus.') ?>
  <div class="panel-body">
    <?= $number('st_days', '„Wirt fehlt“ melden ab', 'Tage vor dem Termin, einmal je Termin (erneut, wenn ein Wirt wieder abspringt)') ?>
    <?= $chips('st_roles', '„Wirt fehlt“ geht an') ?>
  </div>
</section>
<?php endif ?>
<?php endif ?>
<?php if ($mapAdmin): ?>
<section class="panel" id="karte">
  <?= $head('karte', 'Wo sich die Karte öffnet (Feuerwehr › Karte), z. B. am Gerätehaus. Den roten Marker ziehen oder in die Karte tippen und passend zoomen; der Zoom wird mitgespeichert.') ?>
  <div class="panel-body">
    <div class="map-home" data-home-map aria-label="Startpunkt der Karte"></div>
    <div class="field-row text"><label><span>Breite</span><input name="map_lat" inputmode="decimal" value="<?= $h((string) $home['lat']) ?>" data-home-lat></label><small>Nord, z. B. 48.5355</small></div>
    <div class="field-row text"><label><span>Länge</span><input name="map_lng" inputmode="decimal" value="<?= $h((string) $home['lng']) ?>" data-home-lng></label><small>Ost, z. B. 12.8640</small></div>
    <input type="hidden" name="map_zoom" value="<?= $home['zoom'] ?>" data-home-zoom>
<?php if (!$home['set']): ?>    <small class="muted">Noch nicht festgelegt: die Karte öffnet sich an einem geschätzten Punkt.</small>
<?php endif ?>
  </div>
</section>
<?php endif ?>
<div class="save-bar"><button type="submit" class="cta"><?= icon('check') ?>Speichern</button><span>Gilt für alle Bereiche oben.</span></div>
</form>

<section class="panel" id="versand">
  <?= $head('versand', 'Die App verschickt Erinnerungen einmal am Tag. Am zuverlässigsten per Cron-Dienst' . ($admin ? ' (unten)' : '') . ' oder per Cronjob auf dem Server: <code>php logic/tools/erinnerungen.php</code>. Sonst läuft es erst, sobald jemand die Übersicht öffnet.') ?>
  <div class="panel-body">
    <form method="post"><?= $token ?><button type="submit" name="action" value="run" class="ghost"><?= icon('send') ?>Jetzt prüfen und verschicken</button></form>
  </div>
</section>
<?php if ($admin): ?>
<section class="panel" id="aufruf">
<?php if ($s['cron_key'] !== ''): $cronUrl = preg_replace('~admin/geraete/$~', '', gw_url('')) . 'cron.php?key=' . $s['cron_key']; ?>
  <?= $head('aufruf', 'Diese Adresse bei einem Cron-Dienst (z. B. cron-job.org) eintragen, täglich morgens. Wer sie kennt, kann nur die Erinnerungen auslösen; trotzdem nicht weitergeben. Kann der Dienst Kopfzeilen senden, besser ohne <code>?key=…</code> aufrufen und den Schlüssel als Kopfzeile <code>X-Cron-Key</code> mitgeben (dann steht er in keinem Zugriffs-Log). '
      . ($s['cron_last'] ? 'Letzter Aufruf: <strong>' . $h(gw_date(substr($s['cron_last'], 0, 10)) . substr($s['cron_last'], 10)) . '</strong>.' : 'Noch nie aufgerufen.')) ?>
  <div class="panel-body">
    <div class="copy-field"><input type="text" readonly value="<?= $h($cronUrl) ?>" data-select aria-label="Adresse für den Cron-Dienst">
      <button type="button" class="ghost" data-copy><?= icon('copy') ?><span>Kopieren</span></button></div>
    <form class="actions-row" method="post"><?= $token ?>
      <button type="submit" name="action" value="cron_new" class="ghost" data-confirm="Neue Adresse erzeugen? Die alte gilt danach nicht mehr.">Neue Adresse erzeugen</button>
      <button type="submit" name="action" value="cron_off" class="ghost" data-confirm="Aufruf von außen ausschalten?">Ausschalten</button></form>
  </div>
<?php else: ?>
  <?= $head('aufruf', 'Für Webspace ohne Cronjob: Ein Cron-Dienst ruft jeden Morgen eine geheime Adresse auf und löst damit die Erinnerungen aus.') ?>
  <div class="panel-body">
    <form method="post"><?= $token ?><button type="submit" name="action" value="cron_new" class="cta"><?= icon('plus') ?>Adresse erzeugen</button></form>
  </div>
<?php endif ?>
</section>
<?php endif ?>
</div>
</div>
<?php if ($mapAdmin): ?><link rel="stylesheet" href="../logic/vendor/leaflet/leaflet.css"><script src="../logic/vendor/leaflet/leaflet.js?v=1.9.4"></script>
<?php endif ?><script src="../logic/settings.js?v=<?= @filemtime(__DIR__ . '/../../settings.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../footer.php'; ?>
