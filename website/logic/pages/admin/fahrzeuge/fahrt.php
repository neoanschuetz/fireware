<?php
// Eine Fahrt ins Fahrtenbuch eintragen (?neu&fahrzeug=…) oder ändern (?id=…), als Fenster. ?neu ohne Fahrzeug (Startseite) fragt zuerst danach.
// Eintragen darf jeder, der Fahrzeuge sieht; ändern und löschen nur, wer sie eingetragen hat, oder wer das Recht „Fahrzeuge“ hat.
// km-Stand zu Beginn ist der letzte km-Stand am Ende; der Fahrer ist die mit dem eigenen Konto verknüpfte Person.
require __DIR__ . '/../../../fahrzeuge.php';
require __DIR__ . '/../../../einsaetze.php';
require __DIR__ . '/../../../geraete.php';
$user = fz_page('../../login.php');
if (!auth_can_write(FZ_ANY)) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$db = db();
$trip = null;
if (isset($_GET['id'])) {
    $q = $db->prepare('SELECT * FROM fz_trips WHERE id = ?');
    $q->execute([(int) $_GET['id']]);
    $trip = $q->fetch() ?: null;
    if (!$trip) { http_response_code(404); exit('Diese Fahrt gibt es nicht.'); }
    if (!fz_manage() && $trip['created_by'] !== $user['id']) { http_response_code(403); exit('Ändern kann diese Fahrt nur, wer sie eingetragen hat.'); }
}
$vehicle = fz_vehicle((int) ($trip['vehicle_id'] ?? $_GET['fahrzeug'] ?? 0));
if (!$vehicle && !$trip && !isset($_GET['fahrzeug'])) {
    // Erst das Fahrzeug wählen; Adressen ab der Wurzel, weil das Fenster auch auf der Startseite aufgeht
    $title = 'Fahrt eintragen';
    require __DIR__ . '/../../../admin.php';
    $here = dirname((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
    $choices = array_filter(fz_all(), fn($v) => !$v['archived']);
    echo $choices ? '<p>Welches Fahrzeug?</p><ul class="big-choice">' . implode('', array_map(fn($v) => '<li><a data-dialog href="' . $h("$here/fahrt.php?neu&fahrzeug={$v['id']}") . '">'
        . icon('truck') . '<span><strong>' . $h($v['short']) . '</strong><small>' . $h(implode(' · ', array_filter([$v['kind'], $v['plate']]))) . '</small></span></a></li>', $choices)) . '</ul>'
        : '<p class="muted">Es gibt noch kein Fahrzeug.</p>';
    require __DIR__ . '/../../../footer.php';
    exit;
}
if (!$vehicle) { http_response_code(404); exit('Dieses Fahrzeug gibt es nicht.'); }
if (!$trip && $vehicle['archived']) { http_response_code(409); exit('Das Fahrzeug ist archiviert.'); }
$back = "index.php?id={$vehicle['id']}&tab=fahrten";
$drivers = fz_drivers();
// Einsätze der letzten 60 Tage mit diesem Fahrzeug zuerst, dazu der schon gewählte
$q = $db->prepare('SELECT e.id, e.date, e.keyword, e.place FROM ez_incidents e WHERE e.date >= CURDATE() - INTERVAL 60 DAY OR e.id = ? ORDER BY e.date DESC, e.id DESC');
$q->execute([$trip['incident_id'] ?? 0]);
$incidents = $q->fetchAll();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'delete' && $trip) {
        $db->prepare('DELETE FROM fz_trips WHERE id = ?')->execute([$trip['id']]);
        gw_redirect($back, 'Die Fahrt ist gelöscht.');
    }
    // km-Stand: ganze Zahl, Punkt oder Leerzeichen als Tausendertrenner erlaubt (12.345); sonst null (Kommazahl, Buchstaben)
    $kmValue = function (string $k): ?int {
        $v = str_replace(['.', ' ', "\u{a0}"], '', trim((string) ($_POST[$k] ?? '')));
        return preg_match('/^\d{1,7}$/', $v) ? (int) $v : null;
    };
    $f = [
        'date' => fw_date($_POST['date'] ?? null) ?? '',
        'driver_id' => isset($drivers[(int) ($_POST['driver_id'] ?? 0)]) ? (int) $_POST['driver_id'] : ($trip && (int) ($_POST['driver_id'] ?? 0) === $trip['driver_id'] ? $trip['driver_id'] : null),
        'purpose' => isset(FZ_PURPOSES[$_POST['purpose'] ?? '']) ? $_POST['purpose'] : '',
        'reason' => mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 255),
        'km_start' => $kmValue('km_start'),
        'km_end' => $kmValue('km_end'),
        'incident_id' => null,
    ];
    if ($f['purpose'] === 'einsatz' && in_array((int) ($_POST['incident_id'] ?? 0), array_column($incidents, 'id'), true)) $f['incident_id'] = (int) $_POST['incident_id'];
    if ($f['date'] === '' || $f['date'] > date('Y-m-d')) $error = 'Bitte ein Datum eingeben (nicht in der Zukunft).';
    elseif ($f['purpose'] === '') $error = 'Bitte den Anlass wählen.';
    elseif ($f['reason'] === '') $error = 'Bitte die Begründung eintragen: wohin und wozu.';
    elseif (!$f['driver_id']) $error = 'Bitte den Fahrer wählen.';
    elseif (trim((string) ($_POST['km_start'] ?? '')) === '' || trim((string) ($_POST['km_end'] ?? '')) === '') $error = 'Bitte beide km-Stände eintragen.';
    elseif ($f['km_start'] === null || $f['km_end'] === null) $error = 'Die km-Stände bitte als ganze Zahl eintragen (z. B. 12345 oder 12.345).';
    elseif ($f['km_end'] < $f['km_start']) $error = 'Der km-Stand am Ende ist kleiner als am Anfang.';
    elseif ($f['km_end'] - $f['km_start'] > 2000) $error = 'Mehr als 2.000 km auf einer Fahrt? Bitte die km-Stände prüfen.';
    else {
        if ($trip) {
            $db->prepare('UPDATE fz_trips SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $trip['id']]);
        } else {
            $db->prepare('INSERT INTO fz_trips (vehicle_id, created_by, ' . implode(', ', array_keys($f)) . ') VALUES (?, ?' . str_repeat(', ?', count($f)) . ')')->execute([$vehicle['id'], $user['id'], ...array_values($f)]);
        }
        gw_redirect($back, 'Die Fahrt ist eingetragen.');
    }
    http_response_code(422);
}

$title = ($trip ? 'Fahrt ändern' : 'Fahrt eintragen') . ': ' . $vehicle['short'];
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $trip[$k] ?? $default;
$km = fz_km($vehicle['id']);
$driver = (int) $v('driver_id', fz_me() ?? 0);
$purpose = $v('purpose', isset($_GET['einsatz']) ? 'einsatz' : '');
$incident = (int) $v('incident_id', (int) ($_GET['einsatz'] ?? 0));
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <div class="pair"><label>Datum<input name="date" type="date" required max="<?= date('Y-m-d') ?>" value="<?= $h($v('date', date('Y-m-d'))) ?>"></label>
    <label>Fahrer<select name="driver_id" required><option value="">wählen</option>
<?php if ($trip && $trip['driver_id'] && !isset($drivers[$trip['driver_id']])): ?>      <option value="<?= $trip['driver_id'] ?>" selected><?= $h((string) $db->query("SELECT CONCAT(last_name, ', ', first_name) FROM mb_people WHERE id = {$trip['driver_id']}")->fetchColumn()) ?></option>
<?php endif ?>
<?php foreach ($drivers as $id => $name): ?>      <option value="<?= $id ?>"<?= $id === $driver ? ' selected' : '' ?>><?= $h($name) ?></option>
<?php endforeach ?>
    </select></label></div>
  <fieldset><legend>Anlass</legend>
<?php foreach (FZ_PURPOSES as $k => $label): ?>    <label class="check"><input type="radio" name="purpose" value="<?= $k ?>" required<?= $k === $purpose ? ' checked' : '' ?>> <?= $h($label) ?></label>
<?php endforeach ?>
  </fieldset>
<?php if ($incidents): ?>
  <label>Einsatz<select name="incident_id"><option value="">– nur bei Anlass Einsatz –</option>
<?php foreach ($incidents as $e): ?>    <option value="<?= $e['id'] ?>"<?= $e['id'] === $incident ? ' selected' : '' ?>><?= $h(ez_label($e)) ?></option>
<?php endforeach ?>
  </select><small>Einsätze der letzten 60 Tage.</small></label>
<?php endif ?>
  <label>Begründung<input name="reason" required maxlength="255" value="<?= $h($v('reason')) ?>" placeholder="z. B. Brandeinsatz Hauptstraße, Übungsabend Gerätekunde, Reifenwechsel Werkstatt Huber"></label>
  <div class="pair"><label>km-Stand Beginn<input name="km_start" inputmode="numeric" required value="<?= $h((string) $v('km_start', $km ?? '')) ?>"<?= $km !== null && !$trip ? ' title="Letzter Stand im Fahrtenbuch"' : '' ?>></label>
    <label>km-Stand Ende<input name="km_end" inputmode="numeric" required value="<?= $h((string) $v('km_end')) ?>"></label></div>
  <p class="actions"><button type="submit" class="cta"><?= $trip ? 'Speichern' : 'Eintragen' ?></button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php if ($trip): ?>
<form class="delete" method="post" data-confirm="Diese Fahrt löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Fahrt löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
