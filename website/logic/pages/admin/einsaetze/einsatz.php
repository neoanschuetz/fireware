<?php
// Einen Einsatz anlegen (?neu, optional &fahrzeug=… vorgewählt) oder bearbeiten (?id=…), als Fenster. Recht „Einsätze“.
// Fahrzeuge: die im Dienst und die schon eingetragenen. Fahrten im Fahrtenbuch verweisen auf den Einsatz (beim Löschen bleiben sie, ohne Verweis).
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../einsaetze.php';
$user = auth_require('../../login.php', 'einsaetze');
// Anlegen und Bearbeiten nur mit Schreiben; wer nur lesen darf, sieht Einsätze in der Liste (index.php)
if (!auth_can_write('einsaetze')) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$db = db();
$incident = isset($_GET['id']) ? ez_get((int) $_GET['id']) : null;
if (isset($_GET['id']) && !$incident) { http_response_code(404); exit('Diesen Einsatz gibt es nicht.'); }
$chosen = $incident['vehicle_ids'] ?? (isset($_GET['fahrzeug']) ? [(int) $_GET['fahrzeug']] : []);
$cars = array_filter($db->query('SELECT id, short, kind, archived FROM fz_vehicles ORDER BY archived, sort, short')->fetchAll(), fn($v) => !$v['archived'] || in_array($v['id'], $chosen, true));
$error = null;
$go = function (string $flash) {
    $_SESSION['flash'] = $flash;
    header('Location: index.php', true, 303);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'unimage' && $incident) {
        $db->prepare('DELETE FROM ez_images WHERE incident_id = ? AND image = ?')->execute([$incident['id'], (string) ($_POST['image'] ?? '')]);
        $go('Das Bild ist nicht mehr beim Einsatz (in der Galerie bleibt es).');
    }
    elseif (($_POST['action'] ?? '') === 'delete' && $incident) {
        $db->prepare('DELETE FROM ez_incidents WHERE id = ?')->execute([$incident['id']]);
        $go("{$incident['keyword']} ist gelöscht.");
    } else {
        $f = [
            'date' => fw_date($_POST['date'] ?? null) ?? '',
            'time' => fw_time($_POST['time'] ?? null),
            'keyword' => mb_substr(trim((string) ($_POST['keyword'] ?? '')), 0, 120),
            'place' => mb_substr(trim((string) ($_POST['place'] ?? '')), 0, 120),
            'text' => mb_substr(trim((string) ($_POST['text'] ?? '')), 0, 20000),
            'is_public' => ($_POST['public'] ?? '') === '1' ? 1 : 0,
        ];
        $chosen = array_values(array_intersect(array_map('intval', (array) ($_POST['vehicles'] ?? [])), array_column($cars, 'id')));
        if ($f['date'] === '' || $f['date'] > date('Y-m-d')) $error = 'Bitte das Datum eingeben (nicht in der Zukunft).';
        elseif ($f['keyword'] === '') $error = 'Bitte das Stichwort eingeben.';
        else {
            $db->beginTransaction();
            if ($incident) {
                $db->prepare('UPDATE ez_incidents SET date = ?, time = ?, keyword = ?, place = ?, text = ?, is_public = ? WHERE id = ?')->execute([...array_values($f), $incident['id']]);
                $id = $incident['id'];
                $db->prepare('DELETE FROM ez_incident_vehicles WHERE incident_id = ?')->execute([$id]);
            } else {
                $db->prepare('INSERT INTO ez_incidents (date, time, keyword, place, text, is_public, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([...array_values($f), $user['id']]);
                $id = (int) $db->lastInsertId();
            }
            $q = $db->prepare('INSERT INTO ez_incident_vehicles (incident_id, vehicle_id) VALUES (?, ?)');
            foreach ($chosen as $vid) $q->execute([$id, $vid]);
            $db->commit();
            $go("{$f['keyword']} ist gespeichert." . ($chosen && !$incident ? ' Fahrten bitte im Fahrtenbuch der Fahrzeuge eintragen.' : ''));
        }
    }
    http_response_code(422);
}

$title = $incident ? 'Einsatz' : 'Neuer Einsatz';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $incident[$k] ?? $default;
$public = (int) $v('is_public', 0);
if (isset($_POST['public'])) $public = (int) $_POST['public'];
$keywords = $db->query('SELECT keyword FROM ez_incidents GROUP BY keyword ORDER BY COUNT(*) DESC, keyword LIMIT 40')->fetchAll(PDO::FETCH_COLUMN);
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <div class="pair"><label>Datum<input name="date" type="date" required max="<?= date('Y-m-d') ?>" value="<?= $h($v('date', date('Y-m-d'))) ?>"></label>
    <label>Alarm um<input name="time" type="time" value="<?= $h(substr((string) $v('time'), 0, 5)) ?>"></label></div>
  <label>Stichwort<input name="keyword" required maxlength="120" list="keywords" value="<?= $h($v('keyword')) ?>" placeholder="z. B. Brand Scheune, VU mit eingeklemmter Person"<?= $incident ? '' : ' autofocus' ?>></label>
  <datalist id="keywords"><?php foreach ($keywords as $k): ?><option value="<?= $h($k) ?>"><?php endforeach ?></datalist>
  <label>Ort<input name="place" maxlength="120" value="<?= $h($v('place')) ?>" placeholder="z. B. Mariakirchen, Kollbachstraße" aria-describedby="public-hint"></label>
<?php if ($cars): ?>
  <fieldset class="roles"><legend>Fahrzeuge</legend>
<?php foreach ($cars as $car): ?>    <label class="check"><input type="checkbox" name="vehicles[]" value="<?= $car['id'] ?>"<?= in_array($car['id'], $chosen, true) ? ' checked' : '' ?>> <?= $h($car['short']) ?></label>
<?php endforeach ?>
  </fieldset>
<?php endif ?>
  <label>Bericht<textarea name="text" rows="4" placeholder="Freiwillig. Steht bei öffentlichen Einsätzen auf der Website." aria-describedby="public-hint"><?= $h($v('text')) ?></textarea></label>
  <fieldset><legend>Sichtbar</legend>
    <label class="check"><input type="radio" name="public" value="0"<?= $public ? '' : ' checked' ?>> Intern – nur hier in FIREWARE</label>
    <label class="check"><input type="radio" name="public" value="1"<?= $public ? ' checked' : '' ?>> Öffentlich – auch auf der Website</label>
    <small class="muted" id="public-hint">Öffentlich: Ort, Bericht und Bilder ohne Namen, Hausnummern, Kennzeichen oder Verletzungen von Betroffenen; als Ort reicht der Ortsteil oder die Straße.</small>
  </fieldset>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="index.php">Abbrechen</a></p>
</form>
<?php if ($incident): $images = ez_images($incident['id']) ?>
<h2>Bilder<?php if (auth_can_write('galerie')): ?> <a class="add" data-dialog href="../galerie/waehlen.php?einsatz=<?= $incident['id'] ?>"><?= icon('plus') ?>Bilder hinzufügen</a><?php endif ?></h2>
<?php if ($images): ?>
<ul class="shots">
<?php foreach ($images as $img): ?>  <li><img src="<?= $h(gl_url($img['name'], '../../', true)) ?>" alt="" loading="lazy"><form method="post"><?= $token ?><input type="hidden" name="image" value="<?= $h($img['name']) ?>"><button type="submit" name="action" value="unimage" class="link">entfernen</button></form></li>
<?php endforeach ?>
</ul>
<?php else: ?><p class="muted">Keine Bilder.<?= auth_can_write('galerie') ? '' : ' Bilder hinzufügen kann, wer in der Galerie schreiben darf.' ?> Bei öffentlichen Einsätzen stehen sie auch auf der Website (dann keine erkennbaren Betroffenen, Kennzeichen oder Hausnummern); im Einsatzbericht immer.</p><?php endif ?>
<?php require_once __DIR__ . '/../../../dokumente.php' ?>
<h2>Dokumente<?php if (dc_can_edit('einsatz', $incident['id'])): ?> <a class="add" data-dialog href="../dokumente/bearbeiten.php?neu&amp;einsatz=<?= $incident['id'] ?>&amp;zurueck=einsatz"><?= icon('plus') ?>Hochladen</a><?php endif ?></h2>
<?= dc_mini(dc_list('d.incident_id = ?', [$incident['id']]), '../') ?>
<p><a class="more" href="pdf.php?id=<?= $incident['id'] ?>" target="_blank">Einsatzbericht als PDF</a></p>
<form class="delete" method="post" data-confirm="Einsatz löschen? Fahrten im Fahrtenbuch bleiben, nur ohne Verweis."><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Einsatz löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
