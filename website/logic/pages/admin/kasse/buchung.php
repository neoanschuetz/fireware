<?php
// Eine Buchung anlegen (?neu, optional &konto=…) oder ändern (?id=…), als Fenster; ?umbuchung = Geld zwischen zwei Konten
// (z. B. Bargeld zur Bank). Ein Beleg lässt sich gleich mit hochladen (Dokument, Kategorie „Beleg“). Löschen ebenfalls hier.
// Buchungen eines abgeschlossenen Jahres ändert niemand mehr.
require __DIR__ . '/../../../kasse.php';
require __DIR__ . '/../../../dokumente.php';
$user = ks_page('../../login.php');
ks_need_write();
$db = db();
$booking = isset($_GET['id']) ? ks_booking((int) $_GET['id']) : null;
if (isset($_GET['id']) && !$booking) { http_response_code(404); exit('Diese Buchung gibt es nicht.'); }
if ($booking && ks_closed((int) substr($booking['date'], 0, 4))) { http_response_code(403); exit('Das Jahr ist abgeschlossen; die Buchung lässt sich nicht mehr ändern.'); }
$transfer = $booking ? (bool) $booking['transfer_id'] : isset($_GET['umbuchung']);
$pair = $booking && $transfer ? $db->query('SELECT * FROM ks_bookings WHERE transfer_id = ' . (int) $booking['transfer_id'] . ' ORDER BY amount')->fetchAll() : [];
$accounts = array_filter(ks_accounts(true), fn($a) => !$a['archived'] || ($booking && in_array($a['id'], array_merge([$booking['account_id']], array_column($pair, 'account_id')))));
if (!$accounts) { http_response_code(409); exit('Bitte zuerst unter „Konten und Einstellungen“ ein Konto anlegen.'); }
$cats = ks_categories();
// Aus „Eingereichte Rechnungen“ (eingereicht.php): ausgefüllt mit Betrag, Datum, Zweck und Einreicher; der Beleg hängt danach an der Buchung
$receipt = !$booking && isset($_REQUEST['einreichung']) ? ks_receipt((int) $_REQUEST['einreichung']) : null;
if ($receipt && $receipt['status'] !== 'eingereicht') { http_response_code(409); exit('Diese Rechnung ist schon erledigt.'); }
$receiptPerson = null;
if ($receipt) {
    $q = $db->prepare('SELECT id FROM mb_people WHERE user_id = ?');
    $q->execute([$receipt['user_id']]);
    $receiptPerson = (int) $q->fetchColumn() ?: null;
}
$people = $db->query("SELECT p.id, CONCAT(p.last_name, ', ', p.first_name) FROM mb_people p WHERE p.club_kind <> '' OR p.id = " . (int) ($booking['person_id'] ?? $receiptPerson ?? 0) . ' ORDER BY p.last_name, p.first_name')->fetchAll(PDO::FETCH_KEY_PAIR);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';
    if ($action === 'delete' && $booking) {
        ks_delete($booking);
        ks_redirect('index.php?jahr=' . substr($booking['date'], 0, 4), 'Beleg ' . ks_nr($booking) . ' ist gelöscht.' . ($booking['receipts'] ? ' Der Beleg bleibt in der Ablage (Dokumente › Allgemein).' : ''));
    }
    $date = (string) ($_POST['date'] ?? '');
    $amount = ks_parse_amount((string) ($_POST['amount'] ?? ''));
    $text = mb_substr(trim((string) ($_POST['text'] ?? '')), 0, 255);
    if ($amount === null || $amount <= 0) $error = 'Bitte den Betrag eingeben (z. B. 25,00).';
    elseif ($transfer) {
        $from = $accounts[(int) ($_POST['from'] ?? 0)] ?? null;
        $to = $accounts[(int) ($_POST['to'] ?? 0)] ?? null;
        if (!$from || !$to || $from['id'] === $to['id']) $error = 'Bitte zwei verschiedene Konten wählen.';
        else $error = ks_date_problem($from, $date) ?? ks_date_problem($to, $date);
        if (!$error) {
            if ($booking) {
                $db->beginTransaction();
                ks_update($pair[0], ['account_id' => $from['id'], 'date' => $date, 'amount' => -$amount, 'text' => $text]);
                ks_update($pair[1], ['account_id' => $to['id'], 'date' => $date, 'amount' => $amount, 'text' => $text]);
                $db->commit();
                $id = (int) $pair[0]['id'];
            } else $id = ks_transfer($from, $to, $date, $amount, $text !== '' ? $text : "Umbuchung {$from['name']} → {$to['name']}");
            ks_redirect("index.php?id=$id", 'Umbuchung gespeichert.');
        }
    } else {
        $bankAcc = $accounts[(int) ($_POST['account'] ?? 0)] ?? null;
        $f = [
            'account_id' => $bankAcc['id'] ?? 0, 'date' => $date, 'amount' => ($_POST['kind'] ?? '') === 'out' ? -$amount : $amount,
            'category_id' => isset($cats[(int) ($_POST['category'] ?? 0)]) ? (int) $_POST['category'] : null, 'text' => $text,
            'counterparty' => mb_substr(trim((string) ($_POST['counterparty'] ?? '')), 0, 160),
            'person_id' => isset($people[(int) ($_POST['person'] ?? 0)]) ? (int) $_POST['person'] : null,
        ];
        $file = $_FILES['receipt'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        if (!$bankAcc) $error = 'Bitte das Konto wählen.';
        elseif ($error = ks_date_problem($bankAcc, $date)) {}
        elseif (!$f['category_id']) $error = 'Bitte eine Kategorie wählen.';
        elseif ($file['error'] !== UPLOAD_ERR_NO_FILE && !isset(DC_TYPES[strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION))])) $error = 'Der Beleg muss ein PDF, Bild oder Office-Dokument sein.';
        else {
            // Buchung, Beleg aus der Einreichung und deren Status gelingen nur zusammen: sonst bucht ein zweiter Versuch doppelt
            $db->beginTransaction();
            try {
                if ($booking) { ks_update($booking, $f); $id = (int) $booking['id']; }
                else $id = ks_book($f);
                if ($receipt) {
                    // Die eingereichte Datei wird der Beleg der Buchung (gleiche Datei, keine Kopie)
                    $b = ks_booking($id);
                    dc_insert(['number' => '', 'source' => 'upload', 'file_name' => $receipt['file_name'], 'disk_name' => $receipt['disk_name'], 'size' => $receipt['size'],
                        'user_id' => $receipt['user_id'], 'title' => 'Beleg ' . ks_nr($b) . " {$receipt['text']}", 'category_id' => 9, 'booking_id' => $id]);
                    $db->prepare("UPDATE ks_receipts SET status = 'gebucht', booking_id = ?, handled_by = ?, handled_at = NOW() WHERE id = ?")->execute([$id, $user['id'], $receipt['id']]);
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
            $note = '';
            if ($receipt) {
                if ($receipt['email']) send_mail([$receipt['email']], 'FIREWARE Kasse: Rechnung gebucht', "Deine eingereichte Rechnung „{$receipt['text']}“ (" . ks_eur((int) $receipt['amount']) . ') ist gebucht'
                    . ($receipt['refund'] ? ' und wird dir erstattet.' : '.'));
                $note = ' Eingereichte Rechnung als Beleg abgelegt.';
            }
            if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
                $b = ks_booking($id);
                $r = dc_upload($file, ['title' => 'Beleg ' . ks_nr($b) . ($f['counterparty'] !== '' ? " {$f['counterparty']}" : ''), 'category_id' => 9, 'booking_id' => $id]);
                $note = is_int($r) ? ' Beleg abgelegt.' : " Der Beleg ging nicht: $r";
            }
            ks_redirect("index.php?id=$id", ($booking ? 'Gespeichert.' : 'Gebucht.') . $note);
        }
    }
    http_response_code(422);
}

$title = $transfer ? ($booking ? 'Umbuchung' : 'Neue Umbuchung') : ($booking ? 'Beleg ' . ks_nr($booking) : 'Neue Buchung');
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $default;
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$amountValue = $v('amount', $booking ? number_format(abs((int) $booking['amount']) / 100, 2, ',', '') : ($receipt ? number_format((int) $receipt['amount'] / 100, 2, ',', '') : ''));
$dateValue = $v('date', $booking['date'] ?? $receipt['date'] ?? date('Y-m-d'));
// Vorschläge aus der Einreichung für Text, Gegenseite und Mitglied
$pre =$receipt ? ['text' => $receipt['text'], 'counterparty' => $receipt['user_name'] ?: $receipt['email'], 'person_id' => $receiptPerson] : [];
$active = array_filter($accounts, fn($a) => !$a['archived'] || ($booking && (int) $a['id'] === (int) $booking['account_id']));
$accountSelect = function (string $name, int $chosen) use ($accounts, $h) {
    $out = '<select name="' . $name . '" required>';
    foreach ($accounts as $a) $out .= '<option value="' . $a['id'] . '"' . ((int) $a['id'] === $chosen ? ' selected' : '') . '>' . $h($a['name']) . '</option>';
    return $out . '</select>';
};
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($receipt): ?><p class="hint">Eingereichte Rechnung von <strong><?= $h($receipt['user_name'] ?: $receipt['email']) ?></strong><?= $receipt['refund'] ? ', Auslage erstatten' : '' ?>.
  <a href="einreichen.php?datei=<?= $receipt['id'] ?>" target="_blank">Beleg ansehen</a> – er wird beim Buchen angehängt.</p><?php endif ?>
<form class="form wide" method="post" enctype="multipart/form-data"><?= $token ?><input type="hidden" name="action" value="save"><?php if ($receipt): ?><input type="hidden" name="einreichung" value="<?= $receipt['id'] ?>"><?php endif ?>
<?php if ($transfer):
    $fromId = (int) $v('from', $pair[0]['account_id'] ?? (array_values(array_filter($active, fn($a) => $a['kind'] === 'bar'))[0]['id'] ?? array_key_first($active)));
    $toId = (int) $v('to', $pair[1]['account_id'] ?? (array_values(array_filter($active, fn($a) => (int) $a['id'] !== $fromId))[0]['id'] ?? 0)); ?>
  <div class="pair"><label>Von Konto<?= $accountSelect('from', $fromId) ?></label><label>An Konto<?= $accountSelect('to', $toId) ?></label></div>
  <div class="pair"><label>Datum<input name="date" type="date" required value="<?= $h($dateValue) ?>"></label>
    <label>Betrag in €<input name="amount" required inputmode="decimal" value="<?= $h($amountValue) ?>" placeholder="0,00" autofocus></label></div>
  <label>Text<input name="text" maxlength="255" value="<?= $h($v('text', $booking['text'] ?? '')) ?>" placeholder="z. B. Bareinzahlung Kameradschaftsabend"></label>
  <p class="muted">Eine Umbuchung ist weder Einnahme noch Ausgabe und braucht keinen Beleg (der Einzahlungsbeleg kann trotzdem bei der Buchung abgelegt werden).</p>
<?php else:
    $kind = $v('kind', $booking && $booking['amount'] < 0 ? 'out' : (!$booking && isset($_GET['einnahme']) ? 'in' : ($booking ? 'in' : 'out')));
    $counterparties = $db->query("SELECT counterparty FROM ks_bookings WHERE counterparty <> '' GROUP BY counterparty ORDER BY MAX(date) DESC LIMIT 80")->fetchAll(PDO::FETCH_COLUMN); ?>
  <fieldset><legend>Art</legend>
    <label class="check"><input type="radio" name="kind" value="in"<?= $kind === 'in' ? ' checked' : '' ?>> Einnahme</label>
    <label class="check"><input type="radio" name="kind" value="out"<?= $kind === 'out' ? ' checked' : '' ?>> Ausgabe</label></fieldset>
  <div class="pair"><label>Betrag in €<input name="amount" required inputmode="decimal" value="<?= $h($amountValue) ?>" placeholder="0,00"<?= $booking ? '' : ' autofocus' ?>></label>
    <label>Datum<input name="date" type="date" required value="<?= $h($dateValue) ?>"></label></div>
  <div class="pair"><label>Konto<?= $accountSelect('account', (int) $v('account', $booking['account_id'] ?? ($_GET['konto'] ?? array_key_first($active)))) ?></label>
    <label>Kategorie<select name="category" required><option value="">bitte wählen</option>
<?php foreach (KS_SPHERES as $sk => $sname): $group = array_filter($cats, fn($c) => $c['sphere'] === $sk); if (!$group) continue ?>
      <optgroup label="<?= $h($sname) ?>"><?php foreach ($group as $c): ?><option value="<?= $c['id'] ?>"<?= (int) $v('category', $booking['category_id'] ?? 0) === (int) $c['id'] ? ' selected' : '' ?>><?= $h($c['name']) ?></option><?php endforeach ?></optgroup>
<?php endforeach ?>
    </select></label></div>
  <label>Empfänger / Zahler<input name="counterparty" maxlength="160" list="counterparties" value="<?= $h($v('counterparty', $booking['counterparty'] ?? $pre['counterparty'] ?? '')) ?>" placeholder="z. B. Getränke Huber, Gemeinde Mariakirchen"></label>
  <datalist id="counterparties"><?php foreach ($counterparties as $c): ?><option value="<?= $h($c) ?>"><?php endforeach ?></datalist>
  <label>Mitglied<select name="person"><option value="">–</option><?php foreach ($people as $pid => $pname): ?><option value="<?= $pid ?>"<?= (int) $v('person', $booking['person_id'] ?? $pre['person_id'] ?? 0) === (int) $pid ? ' selected' : '' ?>><?= $h($pname) ?></option><?php endforeach ?></select>
    <small>Bei „Mitgliedsbeiträge“: bezahlt den offenen Beitrag des Mitglieds mit genau diesem Betrag.</small></label>
  <label>Text<input name="text" maxlength="255" value="<?= $h($v('text', $booking['text'] ?? $pre['text'] ?? '')) ?>" placeholder="Verwendungszweck, z. B. Getränke Florianstag"></label>
  <label>Beleg<input name="receipt" type="file" accept="<?= '.' . implode(',.', array_keys(DC_TYPES)) ?>"><small><?= $booking && $booking['receipts'] ? 'Schon ' . (int) $booking['receipts'] . ' Beleg(e) abgelegt; ein weiterer kommt dazu.' : 'Rechnung, Quittung oder Foto davon. Geht auch später.' ?></small></label>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta"><?= $booking ? 'Speichern' : 'Buchen' ?></button><a href="<?= $booking ? 'index.php?id=' . (int) $booking['id'] : 'index.php' ?>">Abbrechen</a></p>
</form>
<?php if ($booking): ?>
<form class="delete" method="post" data-confirm="<?= $transfer ? 'Umbuchung (beide Seiten)' : 'Buchung' ?> löschen? Die Belegnummer bleibt frei. Ein damit bezahlter Beitrag ist danach wieder offen."><?= $token ?>
  <button type="submit" name="action" value="delete" class="ghost"><?= $transfer ? 'Umbuchung löschen' : 'Buchung löschen' ?></button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
