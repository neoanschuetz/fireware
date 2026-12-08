<?php
// Anmeldung eines Gerätekontos mit PIN (Migration 0018). ?k=Schlüssel (Einrichtungslink aus Admin › Benutzer) wählt das Konto vor; das Gerät
// merkt sich den Schlüssel im Cookie, login.php leitet dann hierher. Das Manifest (manifest.php?k=…) startet die installierte App mit
// diesem Link, weil die Home-Bildschirm-App auf dem iPad eigene Cookies hat. Ohne gültigen Schlüssel keine PIN-Anmeldung.
// Ziffernblock: logic/pin.js (ohne JavaScript tippt man die PIN ins Feld).
require __DIR__ . '/../../auth.php';
$key = is_string($_GET['k'] ?? null) ? $_GET['k'] : (is_string($_COOKIE[AUTH_DEVICE_COOKIE] ?? null) ? $_COOKIE[AUTH_DEVICE_COOKIE] : null);
$device = auth_device($key);
$error = null;
// Bei jedem Aufruf neu setzen: Browser halten Cookies teils nur 400 Tage
if ($device) auth_device_cookie($key);
// Nur ein ungültig gewordenes Cookie löschen (neuer Link beim Admin), nicht wegen eines falschen Links in der Adresse
elseif (is_string($_COOKIE[AUTH_DEVICE_COOKIE] ?? null) && !auth_device($_COOKIE[AUTH_DEVICE_COOKIE])) auth_device_cookie('');
$me = auth_user();
// ?sperre: aus dem Sperrbildschirm (logic/seite.js) – immer die PIN abfragen, auch wenn die Sitzung noch gilt
if ($me && $device && $me['id'] === (int) $device['id'] && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['sperre'])) { header('Location: ' . auth_next('./'), true, 303); exit; }
// „Dieses Gerät vergessen“ (z. B. der Admin hat den Link nur am eigenen PC ausprobiert): Cookie weg, normale Anmeldung
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'forget' && auth_token_ok()) { auth_device_cookie(''); header('Location: ../login.php?konto', true, 303); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $device) {
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    else {
        // Ein anderes angemeldetes Konto ersetzt erst die richtige PIN (auth_start beginnt eine neue Sitzung)
        $error = auth_pin_login($device, preg_replace('/\D/', '', (string) ($_POST['pin'] ?? '')));
        if (!$error) { $_SESSION['device_key'] = $key; header('Location: ' . auth_next('./'), true, 303); exit; } // für das Manifest (admin.php)
    }
    http_response_code(401);
}
$title = $device ? $device['name'] : 'Gerät';
// Installierbar mit vorausgewähltem Konto
$head = $device ? '<link rel="manifest" href="manifest.php?k=' . htmlspecialchars($key) . '"><meta name="theme-color" content="#191e28">'
    . '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">'
    . '<meta name="apple-mobile-web-app-title" content="' . htmlspecialchars($device['name']) . '"><link rel="apple-touch-icon" href="../assets/app/icon-180.png">' : '';
require __DIR__ . '/../../header.php';
?>
<?php if (!$device): ?>
<p class="error" role="alert">Dieser Geräte-Link gilt nicht (mehr). Den Admin unter Admin › Benutzer um den aktuellen Einrichtungslink bitten.</p>
<p><a href="../login.php?konto">Mit E-Mail und Passwort anmelden</a></p>
<?php else: ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form pin-form" method="post" data-pin>
  <input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <label>PIN<input name="pin" type="password" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="off" required autofocus data-pin-field></label>
  <div class="pin-dots" aria-hidden="true" data-pin-dots hidden><i></i><i></i><i></i><i></i><i></i><i></i></div>
  <div class="pin-pad" data-pin-pad hidden>
<?php foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $n): ?>    <button type="button" data-digit="<?= $n ?>"><?= $n ?></button>
<?php endforeach ?>
    <button type="button" data-clear aria-label="Alles löschen">C</button><button type="button" data-digit="0">0</button><button type="button" data-back aria-label="Letzte Ziffer löschen">⌫</button>
  </div>
  <p class="actions pin-submit"><button type="submit" class="cta">Anmelden</button></p>
</form>
<form class="pin-other" method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>"><a href="../login.php?konto">Mit eigenem Konto anmelden</a> ·
  <button type="submit" name="action" value="forget" class="link" data-confirm="Dieses Gerät vergessen? Danach öffnet sich wieder die normale Anmeldung, bis jemand den Einrichtungslink erneut öffnet.">Dieses Gerät vergessen</button></form>
<script src="../logic/pin.js?v=<?= @filemtime(__DIR__ . '/../../pin.js') ?: 1 ?>" defer></script>
<?php endif ?>
<?php require __DIR__ . '/../../footer.php'; ?>
