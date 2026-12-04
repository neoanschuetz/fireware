<?php
// Zahlungsdaten eines Mitglieds (?person=…), als Fenster: Zahlweise, Bankverbindung, SEPA-Mandat, eigener Jahresbeitrag.
// Stehen nur in der Kasse (ks_members), nicht in der Kartei.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
ks_need_write();
$db = db();
$q = $db->prepare('SELECT * FROM mb_people WHERE id = ?');
$q->execute([(int) ($_GET['person'] ?? 0)]);
$person = $q->fetch();
if (!$person) { http_response_code(404); exit('Diese Person gibt es nicht.'); }
$m = ks_member((int) $person['id']);
$back = 'beitraege.php?person=' . (int) $person['id'] . (isset($_GET['jahr']) ? '&jahr=' . (int) $_GET['jahr'] : '');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = [
        'method' => isset(KS_METHODS[$_POST['method'] ?? '']) ? $_POST['method'] : 'ueberweisung',
        'holder' => mb_substr(trim((string) ($_POST['holder'] ?? '')), 0, 70),
        'iban' => ks_iban_norm((string) ($_POST['iban'] ?? '')),
        'bic' => strtoupper(preg_replace('/\s/', '', (string) ($_POST['bic'] ?? ''))),
        'mandate_ref' => mb_substr(trim((string) ($_POST['mandate_ref'] ?? '')), 0, 35),
        'mandate_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['mandate_date'] ?? '')) ? $_POST['mandate_date'] : null,
        'fee' => trim((string) ($_POST['fee'] ?? '')) === '' ? null : ks_parse_amount((string) $_POST['fee']),
        'note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255),
    ];
    if ($f['iban'] !== '' && !ks_iban_ok($f['iban'])) $error = 'Die IBAN stimmt nicht (Prüfziffer). Bitte noch einmal abschreiben.';
    elseif ($f['bic'] !== '' && !ks_bic_ok($f['bic'])) $error = 'Die BIC stimmt nicht (8 oder 11 Zeichen). Für deutsche Konten kann sie leer bleiben.';
    elseif ($f['fee'] !== null && $f['fee'] < 0) $error = 'Der Beitrag darf nicht negativ sein.';
    elseif ($f['method'] === 'lastschrift' && ($f['iban'] === '' || $f['mandate_ref'] === '' || !$f['mandate_date'])) $error = 'Für die Lastschrift braucht es IBAN, Mandatsreferenz und das Datum, an dem das Mandat unterschrieben wurde.';
    elseif ($f['mandate_ref'] !== '' && !preg_match("~^[A-Za-z0-9+?/:().,'-]+$~", $f['mandate_ref'])) $error = 'Die Mandatsreferenz darf nur Buchstaben (ohne Umlaute), Ziffern und + ? / - : ( ) . , \' enthalten, keine Leerzeichen.';
    else {
        $dup = $db->prepare('SELECT 1 FROM ks_members WHERE mandate_ref = ? AND mandate_ref <> \'\' AND person_id <> ?');
        $dup->execute([$f['mandate_ref'], $person['id']]);
        if ($dup->fetchColumn()) $error = 'Diese Mandatsreferenz hat schon ein anderes Mitglied.';
    }
    if (!$error) {
        // Neue Bankverbindung oder neues Mandat: die nächste Lastschrift ist wieder eine Erstlastschrift
        if (empty($m['new']) && ($f['iban'] !== $m['iban'] || $f['mandate_ref'] !== $m['mandate_ref'])) $f['first_used'] = null;
        $cols = array_keys($f);
        $db->prepare('INSERT INTO ks_members (person_id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ') ON DUPLICATE KEY UPDATE '
            . implode(', ', array_map(fn($c) => "$c = VALUES($c)", $cols)))->execute([$person['id'], ...array_values($f)]);
        ks_redirect($back, 'Zahlungsdaten gespeichert.');
    }
    http_response_code(422);
}

$title = 'Zahlungsdaten: ' . mb_name($person);
require __DIR__ . '/../../../admin.php';
$v = fn(string $k) => $_POST[$k] ?? $m[$k] ?? '';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$rate = (int) (ks_settings()['ks_fee_' . $person['club_kind']] ?? 0);
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?>
  <fieldset><legend>Zahlt per</legend>
<?php foreach (KS_METHODS as $k => $label): ?>    <label class="check"><input type="radio" name="method" value="<?= $k ?>"<?= $v('method') === $k ? ' checked' : '' ?>> <?= $h($label) ?></label>
<?php endforeach ?>
  </fieldset>
  <label>IBAN<input name="iban" maxlength="42" autocomplete="off" spellcheck="false" value="<?= $h($v('iban') !== '' ? ks_iban_format($v('iban')) : '') ?>" placeholder="DE00 0000 0000 0000 0000 00"></label>
  <div class="pair"><label>Kontoinhaber<input name="holder" maxlength="70" value="<?= $h($v('holder')) ?>" placeholder="leer = <?= $h(mb_name($person)) ?>"><small>Bei Kindern meist ein Elternteil.</small></label>
    <label>BIC<input name="bic" maxlength="11" value="<?= $h($v('bic')) ?>" placeholder="nur für Konten im Ausland nötig"></label></div>
  <div class="pair"><label>Mandatsreferenz<input name="mandate_ref" maxlength="35" value="<?= $h($v('mandate_ref') !== '' ? $v('mandate_ref') : (($v('method') === 'lastschrift' || !empty($m['new'])) ? ks_mandate_ref((int) $person['id']) : '')) ?>"></label>
    <label>Mandat unterschrieben am<input name="mandate_date" type="date" value="<?= $h((string) $v('mandate_date')) ?>"></label></div>
  <p class="muted">Das unterschriebene Mandat (Papier) aufbewahren, am besten als Dokument in der Akte ablegen. Eine Lastschrift ohne gültiges Mandat kann das Mitglied bis zu 13 Monate zurückholen.</p>
  <label>Eigener Jahresbeitrag in €<input name="fee" inputmode="decimal" value="<?= $h(isset($_POST['fee']) ? $_POST['fee'] : ($m['fee'] !== null ? number_format($m['fee'] / 100, 2, ',', '') : '')) ?>" placeholder="leer = Satz <?= ks_eur($rate) ?>">
    <small>Nur, wenn das Mitglied einen anderen Betrag zahlt als den Satz seiner Mitgliedsart (z. B. Familienbeitrag, freiwillig mehr). Gilt für neu angelegte Beiträge.</small></label>
  <label>Notiz<input name="note" maxlength="255" value="<?= $h($v('note')) ?>"></label>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; ?>
