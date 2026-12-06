<?php
// Wirte eines Stammtischs eintragen (Fenster, ?termin=…) und austragen (POST action=remove, host=…). Recht „Stammtisch“ mit Schreiben.
// Ein Wirt ist eine Person aus der Kartei oder ein fremder Name (Gast); mehrere je Termin. Sich selbst trägt man über selbst.php ein.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../stammtisch.php';
$user = auth_require('../../login.php', 'stammtisch');
if (!auth_can_write('stammtisch')) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$db = db();
$entry = st_date((int) ($_GET['termin'] ?? 0));
if (!$entry) { http_response_code(404); exit('Diesen Termin gibt es nicht.'); }
$back = 'index.php?id=' . $entry['id'];
$go = function (string $flash) use ($back) {
    $_SESSION['flash'] = $flash;
    header("Location: $back", true, 303);
    exit;
};
$error = null;
// Wählbar aus der Kartei: aktiver Dienst und Vereinsmitglieder (keine Kinder und Jugendlichen, keine ehemaligen); ist die Kartei
// abgeschaltet (Admin › Bereiche), nur Gäste
$people = fw_area_on('mitglieder') ? $db->query("SELECT id, first_name, last_name FROM mb_people
    WHERE (division = 'aktiv' AND service_until IS NULL) OR (club_kind <> '' AND club_until IS NULL) ORDER BY last_name, first_name")->fetchAll() : [];
$names = array_column(array_map(fn($p) => ['id' => (int) $p['id'], 'n' => "{$p['last_name']}, {$p['first_name']}"], $people), 'n', 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'remove') {
        $q = $db->prepare('DELETE FROM st_hosts WHERE id = ? AND date_id = ?');
        $q->execute([(int) ($_POST['host'] ?? 0), $entry['id']]);
        $go($q->rowCount() ? 'Ausgetragen.' : 'Dieser Wirt war schon ausgetragen.');
    } else {
        $person = (int) ($_POST['person'] ?? 0);
        $guest = mb_substr(trim((string) ($_POST['guest'] ?? '')), 0, 120);
        if ($entry['cancelled']) $error = 'Der Termin ist abgesagt.';
        elseif ($person && !isset($names[$person])) $error = 'Diese Person gibt es nicht.';
        elseif (!$person && $guest === '') $error = 'Bitte eine Person wählen oder einen Namen eintragen.';
        elseif ($person && $guest !== '') $error = 'Bitte entweder eine Person wählen oder einen Namen eintragen, nicht beides.';
        else {
            st_add_host($entry['id'], $person ?: null, null, $person ? '' : $guest);
            $go(($person ? $names[$person] : $guest) . ' ist als Wirt eingetragen.');
        }
    }
    http_response_code(422);
}

$title = 'Wirt eintragen';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<p class="lead">Stammtisch <?= $h(st_label($entry)) ?><?= $entry['hosts'] ? ' · bisher: ' . $h(st_host_names($entry)) : '' ?></p>
<form class="form" method="post"><?= $token ?><input type="hidden" name="action" value="add">
<?php if ($names): ?>
  <label>Aus der Kartei<select name="person" autofocus><option value="">– Person wählen –</option>
<?php foreach ($names as $pid => $n): ?>    <option value="<?= $pid ?>"<?= (int) ($_POST['person'] ?? 0) === $pid ? ' selected' : '' ?>><?= $h($n) ?></option>
<?php endforeach ?>
  </select><small>Aktiver Dienst und Vereinsmitglieder.</small></label>
<?php endif ?>
  <label><?= $names ? 'Oder ein Gast' : 'Name' ?> (nicht in der Kartei)<input name="guest" maxlength="120" value="<?= $h((string) ($_POST['guest'] ?? '')) ?>" placeholder="Vor- und Nachname"></label>
  <p class="actions"><button type="submit" class="cta">Eintragen</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; ?>
