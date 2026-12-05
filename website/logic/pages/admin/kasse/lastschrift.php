<?php
// SEPA-Lastschrift der offenen Beiträge eines Jahres (?jahr=…), als Fenster: zeigt, wer eingezogen wird und wer nicht (warum),
// legt den Lauf an (Beiträge bezahlt, Sammelbuchung) und bietet die Datei für das Online-Banking an. ?lauf=…&xml lädt sie (erneut) herunter.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
ks_need_write();
$db = db();
if (isset($_GET['lauf'], $_GET['xml'])) {
    $q = $db->prepare('SELECT * FROM ks_sepa_runs WHERE id = ?');
    $q->execute([(int) $_GET['lauf']]);
    $run = $q->fetch();
    if (!$run) { http_response_code(404); exit('Diesen Lauf gibt es nicht.'); }
    fw_audit('export-sepa', 'kasse/lastschrift.php', (int) $run['id']);
    header('Content-Type: application/xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="SEPA-Lastschrift-' . $run['collect_date'] . '-' . $run['id'] . '.xml"');
    exit($run['xml']);
}
$year = max(2000, min(2100, (int) ($_GET['jahr'] ?? date('Y'))));
$set = ks_settings();
$missing = ks_sepa_missing();
$cand = ks_sepa_candidates($year);
$min = ks_collect_min();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $date = (string) ($_POST['date'] ?? '');
    $chosen = array_map('intval', (array) ($_POST['fees'] ?? []));
    $rows = array_values(array_filter($cand['ok'], fn($r) => in_array((int) $r['id'], $chosen, true)));
    $acc = ks_accounts()[(int) $set['ks_creditor_account']] ?? null;
    if ($missing) $error = 'Erst in den Einstellungen ergänzen: ' . implode(', ', $missing) . '.';
    elseif (!$rows) $error = 'Bitte mindestens ein Mitglied auswählen.';
    elseif (!fw_date($date) || $date < $min) $error = 'Der Einzug geht frühestens am ' . mb_date($min) . ' (Bankarbeitstag, Vorlauf der Bank).';
    elseif ($error = ks_date_problem($acc, $date)) {}
    else {
        $run = ks_sepa_run($year, $date, $rows);
        ks_redirect("beitraege.php?jahr=$year&lauf=$run", count($rows) . ' Lastschriften angelegt. Jetzt „SEPA-Datei“ herunterladen und im Online-Banking einreichen.');
    }
    http_response_code(422);
}

$title = "SEPA-Lastschrift $year";
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$chosen = isset($_POST['fees']) ? array_map('intval', (array) $_POST['fees']) : array_map(fn($r) => (int) $r['id'], $cand['ok']);
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($missing): ?>
<p class="hint overdue">Für die Lastschrift fehlt noch: <?= $h(implode(', ', $missing)) ?>. <a href="einrichtung.php?bereich=sepa">Zu den Einstellungen</a></p>
<?php endif ?>
<?php if (!$cand['ok'] && !$cand['skip']): ?>
<p>Keine offenen Beiträge <?= $year ?> mit Zahlweise „Lastschrift“. Die Zahlweise steht in den Zahlungsdaten des Mitglieds.</p>
<p class="actions"><a href="beitraege.php?jahr=<?= $year ?>">Schließen</a></p>
<?php else: ?>
<form class="form wide" method="post"><?= $token ?>
  <div class="pair"><label>Einzug am<input type="date" name="date" required min="<?= $min ?>" value="<?= $h($_POST['date'] ?? $min) ?>"><small>Frühestens <?= mb_date($min) ?>. Die Datei spätestens einen Bankarbeitstag vorher einreichen.</small></label>
    <p class="muted">Gläubiger: <?= $h($set['ks_creditor_name']) ?><br>Gläubiger-ID: <?= $h($set['ks_creditor_id'] ?: 'fehlt') ?><br>Einzug auf: <?= $h(ks_accounts()[(int) $set['ks_creditor_account']]['name'] ?? 'fehlt') ?></p></div>
<?php if ($cand['ok']): ?>
  <fieldset><legend><?= count($cand['ok']) ?> Lastschriften, zusammen <?= ks_eur(array_sum(array_column($cand['ok'], 'amount'))) ?></legend>
    <ul class="mini ks-pick">
<?php foreach ($cand['ok'] as $r): ?>      <li><label class="check"><input type="checkbox" name="fees[]" value="<?= $r['id'] ?>"<?= in_array((int) $r['id'], $chosen, true) ? ' checked' : '' ?>> <?= $h(mb_name($r, true)) ?></label>
        <span><?= ks_eur((int) $r['amount']) ?> · <?= $r['first_used'] ? 'Folge' : 'Erst' ?>lastschrift · <?= $h(substr(ks_iban_norm($r['iban']), 0, 4)) ?> … <?= $h(substr(ks_iban_norm($r['iban']), -4)) ?></span></li>
<?php endforeach ?>
    </ul></fieldset>
<?php endif ?>
<?php if ($cand['skip']): ?>
  <h2>Nicht dabei (<?= count($cand['skip']) ?>)</h2>
  <ul class="mini">
<?php foreach ($cand['skip'] as [$r, $why]): ?>    <li class="overdue"><a href="zahlung.php?person=<?= (int) $r['person_id'] ?>&amp;jahr=<?= $year ?>"><?= $h(mb_name($r, true)) ?></a><span><?= $h($why) ?></span></li>
<?php endforeach ?>
  </ul>
<?php endif ?>
  <p class="muted">Vorab informieren: Die Mitglieder müssen Betrag und Termin mindestens 14 Tage vorher erfahren (Vorabankündigung, z. B. per Rundschreiben oder in der Beitragsordnung), sofern nichts Kürzeres vereinbart ist.</p>
  <p class="actions"><button type="submit" class="cta"<?= $missing || !$cand['ok'] ? ' disabled' : '' ?>>Lastschrift anlegen</button><a href="beitraege.php?jahr=<?= $year ?>">Abbrechen</a></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
