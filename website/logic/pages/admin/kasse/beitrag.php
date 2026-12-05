<?php
// Fenster für Beiträge: ?anlegen=Jahr legt die Beiträge eines Jahres an (Beitragslauf, nur die noch fehlenden);
// ?id=… ein Beitrag: bar/per Überweisung bezahlt (bucht eine Einnahme), erlassen, Betrag ändern, wieder öffnen, Rücklastschrift.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
ks_need_write();
$db = db();
$set = ks_settings();
$runYear = isset($_GET['anlegen']) ? max(2000, min(2100, (int) $_GET['anlegen'])) : null;
$fee = isset($_GET['id']) ? ks_fee((int) $_GET['id']) : null;
if (!$runYear && !$fee) { http_response_code(404); exit('Diesen Beitrag gibt es nicht.'); }
$back = $fee ? "beitraege.php?jahr={$fee['year']}&person={$fee['person_id']}" : "beitraege.php?jahr=$runYear";
$accounts = ks_accounts();
$error = null;
// Im abgeschlossenen Jahr bleibt der Beitrag, wie er ist; nur Bezahlen geht noch (die Buchung liegt dann im offenen Jahr)
$locked = $fee && ks_closed((int) $fee['year']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $date = (string) ($_POST['date'] ?? date('Y-m-d'));
    if ($runYear && ks_closed($runYear)) $error = "Das Jahr $runYear ist abgeschlossen.";
    elseif ($runYear) {
        [$n, $sum] = ks_fee_run($runYear);
        ks_redirect("beitraege.php?jahr=$runYear&status=offen", $n ? "$n Beiträge für $runYear angelegt (" . ks_eur($sum) . ').' : 'Es fehlte kein Beitrag.');
    }
    if ($error) {}
    elseif ($locked && $action !== 'pay') $error = "Das Jahr {$fee['year']} ist abgeschlossen; der Beitrag lässt sich nicht mehr ändern.";
    elseif ($action === 'pay' && $fee['status'] === 'offen') {
        $bankAcc = $accounts[(int) ($_POST['account'] ?? 0)] ?? null;
        if (!$bankAcc) $error = 'Bitte das Konto wählen.';
        elseif (!($error = ks_date_problem($bankAcc, $date))) {
            ks_fee_pay($fee, $bankAcc, $date);
            ks_redirect($back, 'Als bezahlt gebucht.');
        }
    } elseif ($action === 'waive' && $fee['status'] === 'offen') {
        $db->prepare("UPDATE ks_fees SET status = 'erlassen', note = ? WHERE id = ?")->execute([mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255), $fee['id']]);
        ks_redirect($back, 'Beitrag erlassen.');
    } elseif ($action === 'amount' && $fee['status'] === 'offen') {
        $amount = ks_parse_amount((string) ($_POST['amount'] ?? ''));
        if ($amount === null || $amount <= 0) $error = 'Bitte einen Betrag eingeben.';
        else {
            $db->prepare('UPDATE ks_fees SET amount = ? WHERE id = ?')->execute([$amount, $fee['id']]);
            ks_redirect($back, 'Betrag geändert.');
        }
    } elseif ($action === 'reopen' && ($fee['status'] === 'erlassen' || ($fee['status'] === 'bezahlt' && !$fee['booking_id']))) {
        $db->prepare("UPDATE ks_fees SET status = 'offen', paid_on = NULL WHERE id = ?")->execute([$fee['id']]);
        ks_redirect($back, 'Beitrag ist wieder offen.');
    } elseif ($action === 'return' && $fee['run_id'] && $fee['status'] === 'bezahlt') {
        $acc = ks_accounts(true)[(int) $set['ks_creditor_account']] ?? null;
        $error = $acc ? ks_date_problem($acc, $date) : (!fw_date($date) ? 'Bitte ein gültiges Datum eingeben.' : (ks_closed((int) substr($date, 0, 4)) ? 'Das Jahr ' . substr($date, 0, 4) . ' ist abgeschlossen.' : null));
        if ($error) {}
        else {
            ks_fee_return($fee, $date);
            ks_redirect($back, 'Rücklastschrift gebucht; der Beitrag ist wieder offen. Bankgebühren dafür als Ausgabe „Kontoführung“ buchen.');
        }
    } elseif ($action === 'delete' && $fee['status'] !== 'bezahlt') {
        $db->prepare('DELETE FROM ks_fees WHERE id = ?')->execute([$fee['id']]);
        ks_redirect("beitraege.php?jahr={$fee['year']}", 'Beitrag gelöscht.');
    } else $error = 'Das geht bei diesem Beitrag nicht.';
    http_response_code(422);
}

$title = $runYear ? "Beiträge $runYear anlegen" : 'Beitrag ' . $fee['year'] . ': ' . mb_name($fee);
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($runYear): [$n, $sum] = ks_fee_run($runYear, true) ?>
<p>Für alle, die <?= $runYear ?> Vereinsmitglied sind und noch keinen Beitrag für <?= $runYear ?> haben, wird ein offener Beitrag angelegt:
  <strong><?= $n ?> Beiträge, zusammen <?= ks_eur($sum) ?></strong>.</p>
<ul class="mini">
<?php foreach (MB_CLUB as $k => $label): ?>  <li><span><?= $h($label) ?></span><span><?= ks_eur((int) $set["ks_fee_$k"]) ?></span></li>
<?php endforeach ?>
</ul>
<p class="muted">Eigene Beträge aus den Zahlungsdaten gehen vor. Beitrag 0 € = kein Beitrag. Später Eingetretene: einfach noch einmal anlegen, es kommen nur die fehlenden dazu.</p>
<form class="form wide" method="post"><?= $token ?>
  <p class="actions"><button type="submit" class="cta"<?= $n ? '' : ' disabled' ?>>Anlegen</button><a href="<?= $h($back) ?>">Abbrechen</a> <a href="einrichtung.php?bereich=beitraege">Sätze ändern</a></p>
</form>
<?php else: ?>
<dl class="ks-facts"><dt>Betrag</dt><dd><?= ks_eur((int) $fee['amount']) ?></dd><dt>Stand</dt><dd><?= $h(KS_FEE_STATUS[$fee['status']]) ?><?= $fee['paid_on'] ? ' am ' . mb_date($fee['paid_on']) : '' ?><?= $fee['run_id'] ? ' per Lastschrift' : '' ?></dd>
<?php if ($fee['note'] !== ''): ?><dt>Notiz</dt><dd><?= $h($fee['note']) ?></dd><?php endif ?></dl>
<?php if ($fee['status'] === 'offen'): ?>
<?php if ($accounts): ?>
<h2>Bezahlt</h2>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="pay">
  <div class="pair"><label>Konto<select name="account"><?php foreach ($accounts as $a): ?><option value="<?= $a['id'] ?>"><?= $h($a['name']) ?></option><?php endforeach ?></select></label>
    <label>Am<input type="date" name="date" required value="<?= date('Y-m-d') ?>"></label></div>
  <p class="actions"><button type="submit" class="cta">Als bezahlt buchen</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
  <p class="muted">Bucht eine Einnahme „Mitgliedsbeiträge“ über <?= ks_eur((int) $fee['amount']) ?>. Kam das Geld per Überweisung, ist „Kontoauszug einlesen“ bequemer: dort wird der Beitrag erkannt.</p>
</form>
<?php endif ?>
<?php if (!$locked): ?>
<h2>Betrag ändern</h2>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="amount">
  <div class="pair"><label>Betrag in €<input name="amount" inputmode="decimal" value="<?= number_format($fee['amount'] / 100, 2, ',', '') ?>"></label><span></span></div>
  <p class="actions"><button type="submit" class="ghost">Ändern</button></p>
</form>
<h2>Erlassen</h2>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="waive">
  <label>Grund<input name="note" maxlength="255" placeholder="z. B. Vorstandsbeschluss vom …"></label>
  <p class="actions"><button type="submit" class="ghost">Erlassen</button></p>
</form>
<?php endif ?>
<?php elseif ($fee['status'] === 'bezahlt' && $fee['run_id'] && !$locked): ?>
<h2>Rücklastschrift</h2>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="return">
  <label>Zurückgebucht am<input type="date" name="date" required value="<?= date('Y-m-d') ?>"></label>
  <p class="actions"><button type="submit" class="ghost" data-confirm="Rücklastschrift buchen? Der Beitrag wird wieder offen.">Rücklastschrift buchen</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php elseif ($fee['status'] === 'bezahlt'): ?>
<p>Bezahlt mit <a href="index.php?id=<?= (int) $fee['booking_id'] ?>">dieser Buchung</a>. Wer das zurücknehmen will, löscht oder ändert die Buchung; der Beitrag ist dann wieder offen.</p>
<?php endif ?>
<?php if ($locked): ?>
<p class="muted">Das Jahr <?= (int) $fee['year'] ?> ist abgeschlossen; der Beitrag lässt sich nicht mehr ändern.</p>
<?php elseif ($fee['status'] === 'erlassen'): ?>
<form method="post"><?= $token ?><button type="submit" name="action" value="reopen" class="ghost">Wieder öffnen</button></form>
<?php endif ?>
<?php if ($fee['status'] !== 'bezahlt' && !$locked): ?>
<form class="delete" method="post" data-confirm="Beitrag löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Beitrag löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
