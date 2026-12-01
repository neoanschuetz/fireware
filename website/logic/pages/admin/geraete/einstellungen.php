<?php
// Erinnerungen und Benachrichtigungen aller Anwendungen (Inventur; Mitglieder nur für den Admin). Empfänger sind Funktionen (Rollen),
// keine Personen: nach einer Neuwahl bekommt die neue Person automatisch alles, sobald ihr Konto die Rolle hat.
require __DIR__ . '/../../../geraete.php';
require __DIR__ . '/../../../dokumente.php';
$user = gw_page('geraete');
$roles = roles();
$admin = auth_can('benutzer');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'run') {
        $n = gw_reminders(true) + ($admin ? mb_reminders(true) + doc_reminders(true) : 0);
        gw_redirect('einstellungen.php', $n ? "Erinnerung an $n Empfänger verschickt." : 'Nichts zu erinnern (oder kein Empfänger, oder die E-Mail ging nicht raus).');
    }
    foreach (['soon_days' => [1, 365], 'remind_days' => [0, 365]] as $k => [$min, $max]) gw_setting_save($k, max($min, min($max, (int) ($_POST[$k] ?? 0))));
    foreach (['remind_roles', 'defect_roles', 'approver_roles'] as $k) gw_setting_save($k, array_values(array_intersect(array_map('intval', (array) ($_POST[$k] ?? [])), array_keys($roles))));
    if ($admin) {
        mb_setting_save('mb_resp_days', max(1, min(365, (int) ($_POST['mb_resp_days'] ?? 30))));
        foreach (['mb_resp_roles', 'mb_month_club_roles', 'mb_month_service_roles', 'doc_month_roles'] as $k) mb_setting_save($k, array_values(array_intersect(array_map('intval', (array) ($_POST[$k] ?? [])), array_keys($roles))));
    }
    gw_redirect('einstellungen.php', 'Gespeichert.');
}
$s = gw_settings() + mb_settings() + doc_settings();
$flash = gw_flash();
$title = 'Einstellungen';
require __DIR__ . '/../../../admin.php';
$boxes = function (string $name) use ($roles, $s, $h) {
    foreach ($roles as $rid => $rname) echo '<label class="check"><input type="checkbox" name="' . $name . '[]" value="' . $rid . '"' . (in_array($rid, $s[$name], true) ? ' checked' : '') . '> ' . $h($rname) . '</label>';
};
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<form class="form wide" method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <label>Als „bald fällig“ zeigen ab<input type="number" name="soon_days" min="1" max="365" value="<?= $s['soon_days'] ?>"><small>Tage vor der Fälligkeit</small></label>
  <label>Erinnerung per E-Mail<input type="number" name="remind_days" min="0" max="365" value="<?= $s['remind_days'] ?>"><small>Tage vor der Fälligkeit, einmal je Fälligkeit</small></label>
  <fieldset class="roles"><legend>Erinnerungen an Prüfungen gehen an</legend><?php $boxes('remind_roles') ?></fieldset>
  <fieldset class="roles"><legend>Mängelmeldungen gehen an</legend><?php $boxes('defect_roles') ?></fieldset>
  <fieldset class="roles"><legend>Als Freigeber vorgeschlagen</legend><?php $boxes('approver_roles') ?><small>Auswählbar bleibt bei jeder Prüfung jeder mit vollem Zugriff auf die Inventur.</small></fieldset>
<?php if ($admin): ?>
  <h2>Mitglieder</h2>
  <label>Atemschutz-Fristen melden ab<input type="number" name="mb_resp_days" min="1" max="365" value="<?= $s['mb_resp_days'] ?>"><small>Tage vor Ablauf von G 26.3, Belastungsübung und Unterweisung, einmal je Frist</small></label>
  <fieldset class="roles"><legend>Atemschutz-Fristen gehen an</legend><?php $boxes('mb_resp_roles') ?></fieldset>
  <fieldset class="roles"><legend>Monatsüberblick Geburtstage und Vereinsjubiläen geht an</legend><?php $boxes('mb_month_club_roles') ?><small>Am Monatsersten für den Folgemonat.</small></fieldset>
  <fieldset class="roles"><legend>Monatsüberblick Dienstjubiläen und Altersgrenzen geht an</legend><?php $boxes('mb_month_service_roles') ?><small>Keine Rolle gewählt = diese Erinnerung ist aus.</small></fieldset>
  <h2>Dokumente</h2>
  <fieldset class="roles"><legend>Fehlende und ablaufende Unterschriften gehen an</legend><?php $boxes('doc_month_roles') ?><small>Einmal im Monat, Liste aller offenen Pflichtdokumente.</small></fieldset>
<?php endif ?>
  <p><button type="submit" class="cta">Speichern</button></p>
</form>
<h2>Versand</h2>
<p>Die App verschickt Erinnerungen einmal am Tag. Am zuverlässigsten per Cronjob auf dem Server (täglich morgens):
  <code>php logic/tools/erinnerungen.php</code>. Ohne Cronjob läuft es, sobald jemand die Übersicht öffnet.<?= $s['last_reminder_run'] ? ' Zuletzt: ' . gw_date($s['last_reminder_run']) . '.' : '' ?></p>
<form method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>"><button type="submit" name="action" value="run" class="ghost">Jetzt prüfen und verschicken</button></form>
<?php require __DIR__ . '/../../../footer.php'; ?>
