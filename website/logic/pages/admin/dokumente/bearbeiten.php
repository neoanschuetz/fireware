<?php
// Ein Dokument hochladen (?neu, vorbelegt mit ?person= / ?fahrzeug= / ?geraet= / ?einsatz= / ?buchung=) oder ändern (?id=…), als Fenster:
// Datei, Titel, Kategorie, wem es gehört, gültig bis, Notiz. Beim Ändern lässt sich die Datei ersetzen; Löschen ebenfalls hier.
// Unterschriebene Dokumente ändert niemand (nur für ungültig erklären). Rechte: dc_can_edit (Dokumente oder wer das Zugehörige pflegt).
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php');
$db = db();
$doc = isset($_GET['id']) ? doc_get((int) $_GET['id']) : null;
if (isset($_GET['id']) && (!$doc || $doc['source'] !== 'upload' || !doc_visible($doc))) { http_response_code(404); exit('Dieses Dokument gibt es nicht.'); }
$preset = ['person' => (int) ($_GET['person'] ?? 0), 'fahrzeug' => (int) ($_GET['fahrzeug'] ?? 0), 'geraet' => (int) ($_GET['geraet'] ?? 0), 'einsatz' => (int) ($_GET['einsatz'] ?? 0), 'buchung' => (int) ($_GET['buchung'] ?? 0)];
[$type, $tid] = $doc ? dc_target($doc) : (array_filter($preset) ? [array_key_first(array_filter($preset)), (int) current(array_filter($preset))] : ['allgemein', 0]);
if (!dc_can_edit($type, $tid)) auth_deny();
// Wohin es gehören kann: mit „Dokumente“ alles, sonst nur das Vorbelegte
$targets = ['allgemein:0' => ['Allgemein', 'Allgemein']];
if (doc_manage(true)) {
    foreach ($db->query("SELECT id, CONCAT(last_name, ', ', first_name) FROM mb_people ORDER BY last_name, first_name")->fetchAll(PDO::FETCH_KEY_PAIR) as $i => $n) if (mb_person($i)) $targets["person:$i"] = ['Personen', $n];
    foreach ($db->query('SELECT id, short FROM fz_vehicles ORDER BY archived, sort, short')->fetchAll(PDO::FETCH_KEY_PAIR) as $i => $n) $targets["fahrzeug:$i"] = ['Fahrzeuge', $n];
    foreach ($db->query("SELECT id, name FROM gw_items WHERE status <> 'ausgemustert' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR) as $i => $n) $targets["geraet:$i"] = ['Geräte', $n];
    foreach ($db->query("SELECT id, CONCAT(DATE_FORMAT(date, '%d.%m.%Y'), ' ', keyword) FROM ez_incidents ORDER BY date DESC LIMIT 200")->fetchAll(PDO::FETCH_KEY_PAIR) as $i => $n) $targets["einsatz:$i"] = ['Einsätze', $n];
} else {
    $targets = [];
}
$preTarget = "$type:$tid";
if (!isset($targets[$preTarget])) {
    $label = match ($type) {
        'person' => mb_name(mb_person($tid) ?? ['first_name' => '', 'last_name' => '?']),
        'fahrzeug' => (string) $db->query("SELECT short FROM fz_vehicles WHERE id = $tid")->fetchColumn(),
        'geraet' => (string) $db->query("SELECT name FROM gw_items WHERE id = $tid")->fetchColumn(),
        'einsatz' => (string) $db->query("SELECT CONCAT(DATE_FORMAT(date, '%d.%m.%Y'), ' ', keyword) FROM ez_incidents WHERE id = $tid")->fetchColumn(),
        'buchung' => (string) $db->query("SELECT CONCAT('Beleg ', YEAR(date), '-', LPAD(nr, 3, '0'), ' ', COALESCE(NULLIF(counterparty, ''), text)) FROM ks_bookings WHERE id = $tid")->fetchColumn(),
        default => 'Allgemein',
    };
    $targets = [$preTarget => [DC_TARGETS[$type], $label]] + $targets;
}
$categories = dc_my_categories();
$back = $_GET['zurueck'] ?? '';
$backUrl = match ($back) {
    'akte' => "../mitglieder/liste.php?id=$tid&tab=dokumente", 'fahrzeug' => "../fahrzeuge/index.php?id=$tid&tab=dokumente",
    'geraet' => "../geraete/liste.php?geraet=$tid", 'einsatz' => '../einsaetze/index.php', 'buchung' => "../kasse/index.php?id=$tid", default => null,
};
$error = null;
$go = function (string $flash, ?int $id) use ($backUrl) {
    $_SESSION['flash'] = $flash;
    header('Location: ' . ($backUrl ?? 'index.php' . ($id ? "?doc=$id" : '')), true, 303);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $to = (string) ($_POST['target'] ?? $preTarget);
    if (!isset($targets[$to])) $to = $preTarget;
    [$toType, $toId] = explode(':', $to) + [1 => 0];
    $f = [
        'title' => mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 160),
        'category_id' => isset($categories[(int) ($_POST['category'] ?? 0)]) ? (int) $_POST['category'] : 1,
        'note' => trim((string) ($_POST['note'] ?? '')) ?: null,
        'valid_until' => fw_date($_POST['valid_until'] ?? null),
        'person_id' => $toType === 'person' ? (int) $toId : null, 'vehicle_id' => $toType === 'fahrzeug' ? (int) $toId : null,
        'item_id' => $toType === 'geraet' ? (int) $toId : null, 'incident_id' => $toType === 'einsatz' ? (int) $toId : null,
        'booking_id' => $toType === 'buchung' ? (int) $toId : null,
    ];
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $doc) { dc_delete($doc); $go("„{$doc['title']}“ ist gelöscht.", null); }
    elseif (!$doc) {
        $r = dc_upload($_FILES['file'] ?? [], $f);
        if (is_int($r)) $go('Das Dokument ist abgelegt.', $r);
        $error = $r;
    } else {
        if ($f['title'] === '') $f['title'] = $doc['title'];
        // Neue Datei ersetzt die alte; eine Person bleibt beim Nachweis an ihrem Akteneintrag nur, solange sie dieselbe ist.
        // Die alte Datei geht erst, wenn der Datensatz gespeichert ist; scheitert das, verschwindet die neue wieder.
        if (($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $stored = dc_store($_FILES['file']['tmp_name'], $_FILES['file']['name']);
            if (is_string($stored)) $error = $stored;
            else [$f['disk_name'], $f['file_name'], $f['size']] = $stored;
        }
        if (!$error) {
            if ($f['valid_until'] !== $doc['valid_until']) $f['reminded'] = null;
            if ((int) $doc['person_id'] !== (int) $f['person_id']) $f['entry_id'] = null;
            try {
                $db->prepare('UPDATE documents SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $doc['id']]);
            } catch (Throwable $e) {
                if (isset($f['disk_name'])) @unlink(dc_dir() . '/' . basename($f['disk_name']));
                throw $e;
            }
            if (isset($f['disk_name']) && $doc['disk_name']) @unlink(dc_dir() . '/' . basename($doc['disk_name']));
            $go('Gespeichert.', (int) $doc['id']);
        }
    }
    http_response_code(422);
}

$title = $doc ? 'Dokument bearbeiten' : 'Dokument hochladen';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $doc[$k] ?? $default;
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$groups = [];
foreach ($targets as $key => [$group, $label]) $groups[$group][$key] = $label;
$chosen = (string) ($_POST['target'] ?? $preTarget);
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post" enctype="multipart/form-data"><?= $token ?><input type="hidden" name="action" value="save">
  <label><?= $doc ? 'Datei ersetzen' : 'Datei' ?><input name="file" type="file" accept="<?= '.' . implode(',.', array_keys(DC_TYPES)) ?>"<?= $doc ? '' : ' required' ?>>
    <small><?= $doc ? 'Jetzt: ' . $h($doc['file_name']) . ' (' . dc_size((int) $doc['size']) . '). Leer lassen, um sie zu behalten.' : 'PDF, Bild, Word, Excel oder Text.' ?></small></label>
  <label>Titel<input name="title" maxlength="160" value="<?= $h((string) $v('title')) ?>" placeholder="leer = Dateiname, z. B. Fahrzeugschein TSF-W"></label>
  <div class="pair"><label>Kategorie<select name="category"><?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>"<?= (int) $c['id'] === (int) $v('category_id', $v('category', ['fahrzeug' => 5, 'buchung' => 9][$type] ?? 1)) ? ' selected' : '' ?>><?= $h($c['name']) ?></option><?php endforeach ?></select></label>
    <label>Gültig bis<input name="valid_until" type="date" value="<?= $h((string) $v('valid_until')) ?>"><small>Leer = unbegrenzt. Sonst rechtzeitig Erinnerung.</small></label></div>
  <label>Gehört zu<select name="target"<?= count($targets) === 1 ? ' disabled' : '' ?>>
<?php foreach ($groups as $group => $options): ?>    <optgroup label="<?= $h($group) ?>"><?php foreach ($options as $key => $label): ?><option value="<?= $h($key) ?>"<?= $key === $chosen ? ' selected' : '' ?>><?= $h($label) ?></option><?php endforeach ?></optgroup>
<?php endforeach ?>
  </select></label>
  <label>Notiz<textarea name="note" rows="2"><?= $h((string) $v('note')) ?></textarea></label>
  <p class="actions"><button type="submit" class="cta"><?= $doc ? 'Speichern' : 'Ablegen' ?></button><a href="<?= $h($backUrl ?? 'index.php') ?>">Abbrechen</a></p>
</form>
<?php if ($doc): ?>
<form class="delete" method="post" data-confirm="Dokument mit Datei endgültig löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Dokument löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
