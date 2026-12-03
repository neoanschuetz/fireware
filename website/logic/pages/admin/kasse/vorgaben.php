<?php
// Vorgaben der Kasse als Fenster: ?teil=beitraege (Jahresbeitrag je Mitgliedsart, Verwendungszweck) oder ?teil=sepa
// (Zahlungsempfänger, Gläubiger-ID, Einzugskonto). Angezeigt werden sie in einrichtung.php.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
ks_need_write();
$part = ($_GET['teil'] ?? '') === 'sepa' ? 'sepa' : 'beitraege';
$back = "einrichtung.php?bereich=$part";
$set = ks_settings();
$banks = array_filter(ks_accounts(), fn($a) => $a['kind'] === 'bank');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($part === 'beitraege') {
        $fees = [];
        foreach (array_keys(MB_CLUB) as $k) {
            $fees[$k] = ks_parse_amount((string) ($_POST["fee_$k"] ?? '0'));
            if ($fees[$k] === null || $fees[$k] < 0) $error = 'Bitte für „' . MB_CLUB[$k] . '“ einen Betrag eingeben (0 = beitragsfrei).';
        }
        if (!$error) {
            foreach ($fees as $k => $c) ks_setting_save("ks_fee_$k", $c);
            ks_setting_save('ks_fee_text', mb_substr(trim((string) ($_POST['fee_text'] ?? '')), 0, 140) ?: 'Mitgliedsbeitrag {jahr}');
            ks_redirect($back, 'Beitragssätze gespeichert.');
        }
    } else {
        $cid = ks_iban_norm((string) ($_POST['creditor_id'] ?? ''));
        $acc = (int) ($_POST['creditor_account'] ?? 0);
        if ($cid !== '' && !ks_creditor_id_ok($cid)) $error = 'Die Gläubiger-ID stimmt nicht (Prüfziffer). Sie sieht aus wie DE98ZZZ09999999999.';
        else {
            ks_setting_save('ks_creditor_name', mb_substr(trim((string) ($_POST['creditor_name'] ?? '')), 0, 70));
            ks_setting_save('ks_creditor_id', $cid);
            ks_setting_save('ks_creditor_account', isset($banks[$acc]) ? $acc : 0);
            ks_redirect($back, 'Lastschrift-Daten gespeichert.');
        }
    }
    http_response_code(422);
}

$title = $part === 'sepa' ? 'SEPA-Lastschrift' : 'Beitragssätze';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$v = fn(string $post, string $setting) => $_POST[$post] ?? $set[$setting];
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?>
<?php if ($part === 'beitraege'): ?>
<?php foreach (MB_CLUB as $k => $label): ?>
  <label><?= $h($label) ?> (€ pro Jahr)<input name="fee_<?= $k ?>" inputmode="decimal" value="<?= $h($_POST["fee_$k"] ?? number_format((int) $set["ks_fee_$k"] / 100, 2, ',', '')) ?>"></label>
<?php endforeach ?>
  <label>Verwendungszweck<input name="fee_text" maxlength="140" value="<?= $h($v('fee_text', 'ks_fee_text')) ?>"><small>Steht auf dem Kontoauszug der Mitglieder; {jahr} wird ersetzt.</small></label>
<?php else: ?>
  <label>Zahlungsempfänger<input name="creditor_name" maxlength="70" value="<?= $h($v('creditor_name', 'ks_creditor_name')) ?>"><small>So, wie der Verein bei der Bank heißt.</small></label>
  <label>Gläubiger-ID<input name="creditor_id" maxlength="35" value="<?= $h($v('creditor_id', 'ks_creditor_id')) ?>" placeholder="DE00ZZZ00000000000"></label>
  <label>Einzug auf<select name="creditor_account"><option value="0">– Bankkonto wählen –</option>
<?php foreach ($banks as $a): ?><option value="<?= $a['id'] ?>"<?= (int) ($_POST['creditor_account'] ?? $set['ks_creditor_account']) === (int) $a['id'] ? ' selected' : '' ?>><?= $h($a['name']) ?></option><?php endforeach ?>
  </select><small>Das Konto braucht eine IBAN (Konto bearbeiten).</small></label>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; ?>
