<?php
// Rechnung einreichen: jedes angemeldete Mitglied fotografiert oder lädt eine Rechnung hoch (Betrag, Datum, wofür, Auslage erstatten?),
// der Kassier bekommt eine E-Mail und bucht sie unter Kasse › Eingereichte Rechnungen. Darunter der Stand der eigenen Einreichungen.
// ?datei=… zeigt die eigene Datei (der Kassier sieht alle über eingereicht.php).
require __DIR__ . '/../../../kasse.php';
require __DIR__ . '/../../../dokumente.php';
require_once __DIR__ . '/../../../geraete.php'; // gw_url für den Link in der E-Mail
$user = auth_require('../../login.php');
$db = db();

if (isset($_GET['datei'])) {
    $r = ks_receipt((int) $_GET['datei']);
    if (!$r || ((int) $r['user_id'] !== (int) $user['id'] && !auth_can('kasse'))) { http_response_code(404); exit('Diese Datei gibt es nicht.'); }
    $path = dc_dir() . '/' . basename($r['disk_name']);
    if (!is_file($path)) { http_response_code(404); exit('Die Datei fehlt.'); }
    fw_audit('dokument-abruf', 'beleg', (int) $_GET['datei']);
    header('Content-Type: ' . (DC_TYPES[strtolower(pathinfo($r['file_name'], PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Content-Disposition: inline; filename="' . str_replace('"', '', $r['file_name']) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte neu laden und noch einmal versuchen.'); }
    $amount = ks_parse_amount((string) ($_POST['amount'] ?? ''));
    $date = (string) ($_POST['date'] ?? '');
    $text = mb_substr(trim((string) ($_POST['text'] ?? '')), 0, 255);
    $file = $_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE];
    // Obergrenze offener Einreichungen je Benutzer: jede Einreichung belegt Speicher und mailt alle Kassiere
    $q = $db->prepare("SELECT COUNT(*) FROM ks_receipts WHERE user_id = ? AND status = 'eingereicht'");
    $q->execute([$user['id']]);
    $open = (int) $q->fetchColumn();
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $error = 'Bitte ein Foto der Rechnung machen oder die Datei auswählen.';
    elseif ($file['error'] !== UPLOAD_ERR_OK) $error = 'Die Datei ist zu groß oder kam nicht vollständig an.';
    elseif ($amount === null || $amount <= 0) $error = 'Bitte den Betrag eingeben (z. B. 24,90).';
    elseif (!fw_date($date) || $date > date('Y-m-d')) $error = 'Bitte das Rechnungsdatum eingeben (nicht in der Zukunft).';
    elseif ($text === '') $error = 'Bitte kurz angeben, wofür (z. B. Getränke Übungsabend).';
    elseif ($open >= KS_RECEIPTS_OPEN) $error = 'Du hast schon ' . KS_RECEIPTS_OPEN . ' Rechnungen eingereicht, die noch nicht gebucht sind. Bitte warten, bis der Kassier sie bearbeitet hat.';
    else {
        $stored = dc_store($file['tmp_name'], (string) $file['name']);
        if (is_string($stored)) $error = $stored;
        else {
            [$disk, $name, $size] = $stored;
            $refund = !empty($_POST['refund']) ? 1 : 0;
            $db->prepare('INSERT INTO ks_receipts (user_id, date, amount, text, refund, file_name, disk_name, size) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$user['id'], $date, $amount, $text, $refund, $name, $disk, $size]);
            $id = (int) $db->lastInsertId();
            $who = $user['name'] ?: $user['email'];
            ks_mail_treasurers("FIREWARE Kasse: Rechnung von $who eingereicht", "$who hat eine Rechnung eingereicht.\n\nWofür: $text\nBetrag: " . ks_eur($amount) . "\nDatum: " . date('d.m.Y', strtotime($date))
                . "\nAuslage erstatten: " . ($refund ? 'ja' : 'nein (schon bezahlt)') . "\n\nBuchen oder ablehnen:\n" . preg_replace('~geraete/$~', 'kasse/', gw_url('')) . "eingereicht.php?id=$id");
            $_SESSION['flash'] = 'Danke, die Rechnung ist beim Kassier.';
            header('Location: einreichen.php', true, 303);
            exit;
        }
    }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$q = $db->prepare('SELECT * FROM ks_receipts WHERE user_id = ? ORDER BY created_at DESC LIMIT 30');
$q->execute([$user['id']]);
$mine = $q->fetchAll();
$title = 'Rechnung einreichen';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, string $d = '') => $h((string) ($_POST[$k] ?? $d));
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<p>Rechnung oder Kassenzettel für die Feuerwehr? Foto machen, Betrag eintragen, abschicken. Der Kassier bucht sie und erstattet dir die Auslage.</p>
<form class="form" method="post" enctype="multipart/form-data"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <label><?= icon('camera') ?>Foto oder Datei der Rechnung<input type="file" name="file" required accept="image/*,.pdf"></label>
  <div class="pair"><label>Betrag in €<input name="amount" required inputmode="decimal" placeholder="0,00" value="<?= $v('amount') ?>"></label>
    <label>Rechnungsdatum<input name="date" type="date" required max="<?= date('Y-m-d') ?>" value="<?= $v('date', date('Y-m-d')) ?>"></label></div>
  <label>Wofür?<input name="text" required maxlength="255" placeholder="z. B. Getränke Übungsabend, Ersatzteil Pumpe" value="<?= $v('text') ?>"></label>
  <label class="check"><input type="checkbox" name="refund" value="1"<?= $_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['refund']) ? ' checked' : '' ?>> Ich habe es selbst bezahlt, bitte erstatten</label>
  <p class="actions"><button type="submit" class="cta"><?= icon('send') ?>Einreichen</button><a href="../">Abbrechen</a></p>
</form>
<?php if ($mine): ?>
<h2>Deine Einreichungen</h2>
<ul class="rows">
<?php foreach ($mine as $r): ?>
  <li><span><a href="?datei=<?= $r['id'] ?>" target="_blank"><strong><?= $h($r['text']) ?></strong></a><br><small><?= ks_eur((int) $r['amount']) ?> · <?= date('d.m.Y', strtotime($r['date'])) ?><?= $r['status'] === 'abgelehnt' && $r['note'] !== '' ? ' · ' . $h($r['note']) : '' ?></small></span>
    <span class="pill <?= $r['status'] === 'gebucht' ? 'ok' : ($r['status'] === 'abgelehnt' ? 'warn' : '') ?>"><?= KS_RECEIPT_STATUS[$r['status']] ?></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
