<?php
// Fahrzeug außer Dienst melden bzw. wieder in Dienst (?fahrzeug=…), als Fenster. Für die Leitstelle (logic/ils.php): abmelden per
// Funkstatus 6, anmelden per Status 2, über 24 Stunden zusätzlich anrufen. Wer es gleich erledigt, hakt es hier mit ab;
// sonst bekommen die Zuständigen (Einstellungen › ILS) eine E-Mail und der Fall steht unter Inventur › ILS-Meldungen.
require __DIR__ . '/../../../fahrzeuge.php';
require __DIR__ . '/../../../geraete.php';
$user = fz_page('../../login.php');
if (!ils_can_report()) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben auf Fahrzeuge oder Inventur.'); }
$vehicle = fz_vehicle((int) ($_GET['fahrzeug'] ?? 0));
if (!$vehicle) { http_response_code(404); exit('Dieses Fahrzeug gibt es nicht.'); }
if ($vehicle['archived']) { http_response_code(409); exit('Das Fahrzeug ist archiviert.'); }
$open = ils_open_case(null, (int) $vehicle['id']);
$back = "index.php?id={$vehicle['id']}";
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent = ($_POST['sent'] ?? '') === '1';
    if (!$open) {
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reason === '') $error = 'Bitte kurz den Grund eintragen.';
        else {
            ils_vehicle_out((int) $vehicle['id'], $reason, ($_POST['long'] ?? '') === '1', $sent, $user['id']);
            $_SESSION['flash'] = "{$vehicle['short']} ist außer Dienst." . ($sent ? '' : ' Bitte Status 6 senden; die Zuständigen haben eine E-Mail bekommen.');
            header("Location: $back", true, 303);
            exit;
        }
    } else {
        ils_vehicle_back((int) $vehicle['id'], $sent, $user['id']);
        $_SESSION['flash'] = "{$vehicle['short']} ist wieder in Dienst." . ($sent || !$open['off_at'] ? '' : ' Bitte Status 2 senden; die Zuständigen haben eine E-Mail bekommen.');
        header("Location: $back", true, 303);
        exit;
    }
    http_response_code(422);
}

$title = $open ? "{$vehicle['short']} wieder in Dienst" : "{$vehicle['short']} außer Dienst";
require __DIR__ . '/../../../admin.php';
$s = gw_settings();
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if (!$open): ?>
<form class="form wide" method="post"><?= $token ?>
  <p>Die Leitstelle alarmiert das Fahrzeug dann nicht mehr. Abgemeldet wird per <strong>Funkstatus 6</strong>.</p>
  <label>Grund<input name="reason" required maxlength="255" value="<?= $h((string) ($_POST['reason'] ?? '')) ?>" placeholder="z. B. Werkstatt, Pumpe defekt, HU" autofocus></label>
  <label class="check"><input type="checkbox" name="long" value="1"<?= !empty($_POST['long']) ? ' checked' : '' ?>> Voraussichtlich länger als 24 Stunden</label>
  <small>Dann zusätzlich die Einsatzzentrale anrufen: <?= $h($s['ils_phone']) ?>.</small>
  <label class="check"><input type="checkbox" name="sent" value="1"<?= !empty($_POST['sent']) ? ' checked' : '' ?>> Status 6 ist schon gesendet (und ggf. angerufen)</label>
  <small>Sonst bekommen die Zuständigen eine E-Mail, und es steht unter Inventur › ILS-Meldungen, bis es jemand abhakt.</small>
  <p class="actions"><button type="submit" class="cta">Außer Dienst melden</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php else: ?>
<form class="form wide" method="post"><?= $token ?>
  <p>Außer Dienst seit <?= gw_date($open['out_at'], true) ?><?= $open['reason'] !== '' ? ': ' . $h($open['reason']) : '' ?>.
    <?= $open['off_at'] ? 'Bei der ILS abgemeldet. Angemeldet wird per <strong>Funkstatus 2</strong> – das ist Pflicht.' : 'Bei der ILS noch nicht als abgemeldet abgehakt.' ?></p>
<?php if ($open['off_at']): ?>
  <label class="check"><input type="checkbox" name="sent" value="1"> Status 2 ist schon gesendet</label>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta">Wieder in Dienst</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
