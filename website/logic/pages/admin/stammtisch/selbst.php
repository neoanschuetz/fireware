<?php
// Sich selbst als Wirt eines Stammtischs ein- oder austragen (nur POST: termin=…, action=add|remove). Dafür genügt Lesen auf „Stammtisch“;
// darum hier kein auth_require mit Recht (das verlangte für POST Schreiben), sondern die Prüfung von Hand. Betrifft nur das eigene Konto.
// zurueck=start: danach zur Startseite (Knopf in „Was steht an“), sonst zum Termin.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../stammtisch.php';
$user = auth_require('../../login.php');
if (!auth_can('stammtisch')) auth_deny();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php', true, 303); exit; }
if (!auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte zurückgehen, neu laden und noch einmal versuchen.'); }
$entry = st_date((int) ($_POST['termin'] ?? 0));
if (!$entry) { http_response_code(404); exit('Diesen Termin gibt es nicht.'); }
if ($entry['date'] < date('Y-m-d')) {
    $flash = 'Der Termin ist vorbei.';
} elseif (($_POST['action'] ?? '') === 'remove') {
    $q = db()->prepare('DELETE FROM st_hosts WHERE date_id = ? AND user_id = ?');
    $q->execute([$entry['id'], $user['id']]);
    $flash = $q->rowCount() ? 'Du bist ausgetragen.' : 'Du warst nicht eingetragen.';
} elseif ($entry['cancelled']) {
    $flash = 'Für diesen Termin geht das nicht mehr.';
} else {
    st_add_host($entry['id'], null, $user['id']);
    $flash = 'Danke! Du bist als Wirt eingetragen.';
}
$_SESSION['flash'] = $flash;
header('Location: ' . (($_POST['zurueck'] ?? '') === 'start' ? '../' : 'index.php?id=' . $entry['id']), true, 303);
exit;
