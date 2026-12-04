<?php
// Eingereichte Rechnungen (kasse/einreichen.php) für den Kassier: offene zuerst, mit Beleg, Betrag, Datum und wer.
// „Buchen“ öffnet die Buchung schon ausgefüllt (buchung.php?neu&einreichung=…); beim Speichern hängt der Beleg an der Buchung.
// „Ablehnen“ mit Begründung; das Mitglied bekommt jeweils eine E-Mail. ?id=… hebt eine hervor.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
ks_receipts_table();
$db = db();
$write = ks_write();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reject') {
    ks_need_write();
    $r = ks_receipt((int) ($_POST['id'] ?? 0));
    $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 500);
    if ($r && $r['status'] === 'eingereicht') {
        if ($note === '') ks_redirect("eingereicht.php?id={$r['id']}", 'Bitte kurz begründen, warum abgelehnt wird.');
        $db->prepare("UPDATE ks_receipts SET status = 'abgelehnt', note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?")->execute([$note, $user['id'], $r['id']]);
        if ($r['email']) send_mail([$r['email']], 'FIREWARE Kasse: Rechnung abgelehnt', "Deine eingereichte Rechnung „{$r['text']}“ (" . ks_eur((int) $r['amount']) . ") wurde nicht gebucht.\n\nBegründung: $note\n\nBei Fragen bitte beim Kassier melden.");
    }
    ks_redirect('eingereicht.php', 'Abgelehnt, das Mitglied ist benachrichtigt.');
}

$open = $db->query("SELECT r.*, u.name AS user_name, u.email FROM ks_receipts r LEFT JOIN users u ON u.id = r.user_id WHERE r.status = 'eingereicht' ORDER BY r.created_at")->fetchAll();
$done = $db->query("SELECT r.*, u.name AS user_name, u.email FROM ks_receipts r LEFT JOIN users u ON u.id = r.user_id WHERE r.status <> 'eingereicht' ORDER BY r.handled_at DESC LIMIT 30")->fetchAll();
$hl = (int) ($_GET['id'] ?? 0);
$flash = ks_flash();
$title = 'Eingereichte Rechnungen';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$who = fn(array $r) => $h($r['user_name'] ?: ($r['email'] ?? 'gelöschtes Konto'));
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<p>Rechnungen, die Mitglieder über „Rechnung einreichen“ geschickt haben. Buchen öffnet die Buchung schon ausgefüllt; der Beleg hängt danach an der Buchung.</p>
<?php if (!$open): ?><p class="muted">Nichts offen.</p><?php endif ?>
<ul class="receipts">
<?php foreach ($open as $r): ?>
  <li id="r<?= $r['id'] ?>"<?= $hl === (int) $r['id'] ? ' class="hl"' : '' ?>>
    <div><strong><?= $h($r['text']) ?></strong> <span class="ks-big out"><?= ks_eur((int) $r['amount']) ?></span>
      <small><?= date('d.m.Y', strtotime($r['date'])) ?> · von <?= $who($r) ?> · eingereicht <?= date('d.m.Y', strtotime($r['created_at'])) ?> · <?= $r['refund'] ? 'Auslage erstatten' : 'schon bezahlt' ?></small>
      <a href="einreichen.php?datei=<?= $r['id'] ?>" target="_blank"><?= icon('text') ?>Beleg ansehen (<?= $h($r['file_name']) ?>)</a></div>
<?php if ($write): ?>
    <div class="actions"><a class="cta" data-dialog href="buchung.php?neu&amp;einreichung=<?= $r['id'] ?>"><?= icon('check') ?>Buchen</a>
      <details><summary class="ghost">Ablehnen</summary><form method="post" class="form"><?= $token ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= $r['id'] ?>">
        <label>Warum?<input name="note" required maxlength="500" placeholder="z. B. privat, nicht für die Feuerwehr; doppelt eingereicht"></label>
        <button type="submit" class="ghost">Ablehnen und Bescheid geben</button></form></details></div>
<?php endif ?>
  </li>
<?php endforeach ?>
</ul>
<?php if ($done): ?>
<h2>Erledigt</h2>
<ul class="rows">
<?php foreach ($done as $r): ?>
  <li><span><a href="einreichen.php?datei=<?= $r['id'] ?>" target="_blank"><?= $h($r['text']) ?></a><br><small><?= ks_eur((int) $r['amount']) ?> · <?= $who($r) ?><?= $r['note'] !== '' ? ' · ' . $h($r['note']) : '' ?></small></span>
    <span><?= $r['status'] === 'gebucht' && $r['booking_id'] ? '<a href="index.php?id=' . (int) $r['booking_id'] . '">gebucht</a>' : $h(KS_RECEIPT_STATUS[$r['status']]) ?></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
