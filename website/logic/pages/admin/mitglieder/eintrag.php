<?php
// Ein Eintrag im Verlauf einer Person (Lehrgang, Dienstgrad, Atemschutz-Frist, Vereinsamt …): ?person=…&art=… legt an, ?id=… bearbeitet oder löscht.
// Nachweise (PDF/Bild) gibt es für Lehrgänge, Prüfungen, Ehrungen und Unterweisungen; Atemschutz-Eignung bewusst ohne (Gesundheitsdaten).
require __DIR__ . '/../../../mitglieder.php';
$user = mb_page('../../login.php');
$db = db();
$entry = null;
if (isset($_GET['id'])) {
    $q = $db->prepare('SELECT * FROM mb_entries WHERE id = ?');
    $q->execute([(int) $_GET['id']]);
    $entry = $q->fetch() ?: null;
}
$kind = $entry['kind'] ?? (string) ($_GET['art'] ?? '');
$person = mb_person((int) ($entry['person_id'] ?? $_GET['person'] ?? 0));
if (!isset(MB_KINDS[$kind]) || !$person || (isset($_GET['id']) && !$entry)) { http_response_code(404); exit('Diesen Eintrag gibt es nicht.'); }
[$label, $tab, $catalogKind, $plural] = MB_KINDS[$kind];
if (!isset(mb_tabs($person)[$tab])) auth_deny();
if (!mb_tab_write($tab, $person)) mb_deny_write();
$resp = in_array($kind, MB_RESPIRATORY, true);
$withFiles = in_array($kind, ['course', 'test', 'honor', 'club_honor', 'driver'], true);
$withPlace = in_array($kind, ['course', 'test'], true);
$range = in_array($kind, ['club_office', 'function'], true);
$catalog = $catalogKind ? mb_catalog($catalogKind) : [];
$suggest = MB_SUGGEST[$kind] ?? ($kind === 'driver' ? array_column(require __DIR__ . '/../../../vehicles.php', 'short') : []);
$back = "liste.php?id={$person['id']}" . ($tab !== 'stamm' ? "&tab=$tab" : '');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';
    if ($action === 'delete' && $entry) {
        mb_delete_files(mb_files($entry['id']));
        $db->prepare('DELETE FROM mb_entries WHERE id = ?')->execute([$entry['id']]);
        fw_audit('akte-geaendert', 'person', (int) $person['id']);
        $_SESSION['flash'] = "$label gelöscht.";
        header("Location: $back", true, 303);
        exit;
    }
    $day = fn($k) => fw_date($_POST[$k] ?? null);
    $f = [
        'catalog_id' => isset($catalog[(int) ($_POST['catalog'] ?? 0)]) ? (int) $_POST['catalog'] : null,
        'text' => mb_substr(trim((string) ($_POST['text'] ?? '')), 0, 160),
        'date_from' => $day('date_from'),
        'date_to' => $day('date_to'),
        'place' => $withPlace ? mb_substr(trim((string) ($_POST['place'] ?? '')), 0, 120) : '',
        'fit' => $kind === 'g26' ? (($_POST['fit'] ?? '1') === '0' ? 0 : 1) : null,
    ];
    // Ohne Angabe gilt die übliche Frist: G 26.3 unter 50 Jahren 36 Monate, sonst 12; Belastungsübung und Unterweisung jährlich
    if ($resp && $f['date_from'] && !$f['date_to'] && $f['fit'] !== 0) {
        $months = $kind === 'g26' && mb_years($person['birth_date'], $f['date_from']) !== null && mb_years($person['birth_date'], $f['date_from']) < 50 ? 36 : 12;
        $f['date_to'] = date('Y-m-d', strtotime($f['date_from'] . " +$months months"));
    }
    if ($catalogKind && !$f['catalog_id']) $errors[] = 'Bitte aus der Liste wählen.';
    elseif (!$catalogKind && !$resp && $f['text'] === '') $errors[] = 'Bitte eine Bezeichnung eingeben.';
    elseif (!$f['date_from']) $errors[] = 'Bitte ein Datum eingeben.';
    else {
        if ($entry) {
            $db->prepare('UPDATE mb_entries SET catalog_id = ?, text = ?, date_from = ?, date_to = ?, place = ?, fit = ?, reminded = IF(reminded <=> ?, reminded, NULL) WHERE id = ?')
                ->execute([...array_values($f), $f['date_to'], $entry['id']]);
            $id = $entry['id'];
            $remove = array_map('intval', (array) ($_POST['remove'] ?? []));
            mb_delete_files(array_filter(mb_files($id), fn($file) => in_array($file['id'], $remove, true)));
        } else {
            $db->prepare('INSERT INTO mb_entries (person_id, kind, catalog_id, text, date_from, date_to, place, fit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$person['id'], $kind, ...array_values($f)]);
            $id = (int) $db->lastInsertId();
        }
        $errors = $withFiles ? mb_add_files($id, $_FILES['files'] ?? []) : [];
        fw_audit('akte-geaendert', 'person', (int) $person['id']);
        $_SESSION['flash'] = "$label gespeichert." . ($errors ? ' ' . implode(' ', $errors) : '');
        header('Location: ' . ($errors ? "eintrag.php?id=$id" : $back), true, 303);
        exit;
    }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $label;
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$v = fn($k) => $_POST[$k] ?? $entry[$k] ?? '';
$files = $entry ? mb_files($entry['id']) : [];
?>
<p><a href="<?= $h($back) ?>"><?= $h(mb_name($person)) ?></a> · <?= $h($plural) ?></p>
<?php foreach ($errors as $e): ?><p class="error" role="alert"><?= $h($e) ?></p><?php endforeach ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<form class="form" method="post"<?= $withFiles ? ' enctype="multipart/form-data"' : '' ?>><?= $token ?><input type="hidden" name="action" value="save">
<?php if ($catalogKind): ?>
  <label><?= $h($label) ?><select name="catalog" required><option value="">bitte wählen</option>
<?php foreach ($catalog as $cid => $c): ?>    <option value="<?= $cid ?>"<?= (int) ($_POST['catalog'] ?? $entry['catalog_id'] ?? 0) === $cid ? ' selected' : '' ?>><?= $h($c['name'] . ($c['short'] !== '' ? " ({$c['short']})" : '')) ?></option>
<?php endforeach ?>
  </select><?php if (mb_service()): ?><small>Fehlt etwas? <a href="kataloge.php#<?= $catalogKind ?>">Kataloge</a></small><?php endif ?></label>
<?php endif ?>
<?php if (!$resp): ?>
  <label><?= $catalogKind ? ($kind === 'test' ? 'Art der Prüfung' : 'Zusatz') : 'Bezeichnung' ?><input name="text" maxlength="160" list="suggest" value="<?= $h($v('text')) ?>"<?= $catalogKind ? '' : ' required' ?>></label>
  <datalist id="suggest"><?php foreach ($suggest as $s): ?><option value="<?= $h($s) ?>"><?php endforeach ?></datalist>
<?php endif ?>
<?php if ($kind === 'g26'): $fit = (int) ($_POST['fit'] ?? $entry['fit'] ?? 1) ?>
  <fieldset><legend>Ergebnis</legend>
    <label class="check"><input type="radio" name="fit" value="1"<?= $fit ? ' checked' : '' ?>> geeignet</label>
    <label class="check"><input type="radio" name="fit" value="0"<?= $fit ? '' : ' checked' ?>> nicht geeignet</label>
    <small>Nur das Ergebnis, keine Befunde oder Diagnosen eintragen.</small>
  </fieldset>
<?php endif ?>
  <label><?= $range ? 'Von' : 'Am' ?><input type="date" name="date_from" required value="<?= $h($v('date_from')) ?>"></label>
<?php if ($range || $resp): ?>
  <label><?= $resp ? 'Gültig bis' : 'Bis' ?><input type="date" name="date_to" value="<?= $h($v('date_to')) ?>"><small><?= $resp ? 'Leer = übliche Frist (' . ($kind === 'g26' ? 'unter 50 Jahren 36 Monate, sonst 12' : '12 Monate') . ').' : 'Leer, solange es andauert.' ?></small></label>
<?php endif ?>
<?php if ($withPlace): ?>
  <label>Ort<input name="place" maxlength="120" value="<?= $h($v('place')) ?>" placeholder="<?= $kind === 'course' ? 'z. B. SFS Geretsried, Landkreis' : 'z. B. Gerätehaus' ?>"></label>
<?php endif ?>
<?php if ($withFiles): ?>
<?php if ($files): ?>
  <fieldset><legend>Nachweise</legend>
    <ul class="rows">
<?php foreach ($files as $file): ?>      <li><a href="../dokumente/datei.php?id=<?= $file['id'] ?>" target="_blank"><?= $h($file['name']) ?></a><label class="check"><input type="checkbox" name="remove[]" value="<?= $file['id'] ?>"> entfernen</label></li>
<?php endforeach ?>
    </ul>
  </fieldset>
<?php endif ?>
  <label><?= $files ? 'Weitere Nachweise' : 'Nachweis' ?><input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp"><small>PDF oder Foto der Urkunde.</small></label>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php if ($entry): ?>
<form class="delete" method="post" data-confirm="Eintrag löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Eintrag löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
