<?php
// Eine Person anlegen (?neu) oder einen Teil ihrer Akte bearbeiten (?id=…&teil=stamm|verein|dienst); Löschen.
// Angezeigt wird die Akte im Explorer (liste.php). Geräte ausgeben und zurücknehmen: pages/admin/dokumente/ausgabe.php, rueckgabe.php.
require __DIR__ . '/../../../mitglieder.php';
$user = mb_page('../../login.php');
$db = db();
$person = isset($_GET['id']) ? mb_person((int) $_GET['id']) : null;
if (isset($_GET['id']) && !$person) { http_response_code(404); exit('Diese Person gibt es nicht.'); }
$mode = $person ? 'edit' : 'new';
$tabs = array_diff_key(mb_tabs($person), ["dokumente" => 1]);
$part = $mode === 'new' ? 'neu' : (isset($tabs[$_GET['teil'] ?? '']) ? $_GET['teil'] : 'stamm');
// Dienst nur über „Mitglieder: Jugend“: Abteilung bleibt Kinder oder Jugend (in den aktiven Dienst übernimmt, wer „Mitglieder: Dienst“ hat)
$youthOnly = !mb_service_write();
$divisions = $youthOnly ? array_intersect_key(MB_DIVISIONS, array_flip(['kinder', 'jugend'])) : MB_DIVISIONS;
$serviceForm = $part === 'dienst' || ($part === 'neu' && (mb_service_write() || auth_can_write('jugend')));
if (!mb_tab_write($part === 'neu' ? 'neu' : $part, $person)) mb_deny_write();
$back = fn(int $id, string $tab = 'stamm') => "liste.php?id=$id" . ($tab !== 'stamm' ? "&tab=$tab" : '');
$error = null;

$date = function (string $k): ?string {
    $v = trim((string) ($_POST[$k] ?? ''));
    return fw_date($v);
};
$text = fn(string $k, int $max = 120) => mb_substr(trim((string) ($_POST[$k] ?? '')), 0, $max);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';
    if ($action === 'delete' && $person) {
        if (!mb_can_delete($person)) auth_deny('Löschen trifft die ganze Akte: dafür fehlt das Recht zum Schreiben in einem ihrer Teile (Verein oder Dienst).');
        $_SESSION['flash'] = mb_delete_person($person['id']) === 'anonymisiert'
            ? mb_name($person) . ' ist anonymisiert: Akte und persönliche Daten sind gelöscht, Beiträge und Buchungen bleiben (Aufbewahrungspflicht).'
            : mb_name($person) . ' ist mit der ganzen Akte gelöscht.';
        header('Location: liste.php', true, 303);
        exit;
    }
    $f = [];
    if ($part === 'neu' || $part === 'stamm') {
        $f += ['first_name' => $text('first_name', 80), 'last_name' => $text('last_name', 80), 'birth_date' => $date('birth_date'), 'street' => $text('street'),
            'zip' => $text('zip', 10), 'city' => $text('city', 80), 'phone' => $text('phone', 40), 'mobile' => $text('mobile', 40), 'email' => $text('email', 254),
            'notes' => trim((string) ($_POST['notes'] ?? ''))];
        if (auth_can_write('benutzer')) $f['user_id'] = (int) ($_POST['user_id'] ?? 0) ?: null;
        if ($f['first_name'] === '' || $f['last_name'] === '') $error = 'Bitte Vor- und Nachnamen eingeben.';
        elseif ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $error = 'Die E-Mail-Adresse stimmt nicht.';
    }
    if (($part === 'neu' && mb_club_write()) || $part === 'verein') {
        $f += ['club_kind' => isset(MB_CLUB[$_POST['club_kind'] ?? '']) ? $_POST['club_kind'] : '', 'club_since' => $date('club_since')];
        if ($part === 'verein') $f['club_until'] = $date('club_until');
    }
    if ($serviceForm) {
        $f += ['division' => isset($divisions[$_POST['division'] ?? '']) ? $_POST['division'] : '', 'service_since' => $date('service_since')];
        // Leer wäre die Person für den Jugendwart verschwunden (und aus seiner Löschsperre heraus); beim Anlegen ohne Verein greift die Prüfung unten
        if ($youthOnly && $f['division'] === '' && ($part === 'dienst' || !mb_club_write())) $error = 'Bitte Kinder- oder Jugendfeuerwehr wählen.';
        if ($part === 'dienst') $f += ['service_until' => $date('service_until'), 'licence' => $text('licence', 60), 'size_jacket' => $text('size_jacket', 10),
            'size_trousers' => $text('size_trousers', 10), 'size_boots' => $text('size_boots', 10), 'size_gloves' => $text('size_gloves', 10), 'size_helmet' => $text('size_helmet', 10)];
    }
    // Ohne Zugehörigkeit, die der Anlegende sieht, wäre die Person für ihn gleich wieder verschwunden
    if (!$error && $part === 'neu' && !(mb_club() && mb_service()) && ($f['club_kind'] ?? '') === '' && ($f['division'] ?? '') === '') $error = 'Bitte angeben, ob die Person Vereinsmitglied oder im Feuerwehrdienst ist.';
    if (!$error && $f) {
        try {
            if ($mode === 'new') {
                $f['notes'] ??= '';
                $db->prepare('INSERT INTO mb_people (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
                $id = (int) $db->lastInsertId();
            } else {
                $id = $person['id'];
                $db->prepare('UPDATE mb_people SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $id]);
            }
            fw_audit($mode === 'new' ? 'person-angelegt' : 'person-geaendert', 'person', $id);
            $_SESSION['flash'] = $mode === 'new' ? 'Die Person ist angelegt.' : 'Gespeichert.';
            header('Location: ' . $back($id, $part === 'neu' ? 'stamm' : $part), true, 303);
            exit;
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Dieses Konto ist schon einer anderen Person zugeordnet.';
        }
    }
    http_response_code(422);
}

$title = $mode === 'new' ? 'Neue Person' : mb_name($person) . ' – ' . $tabs[$part];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$v = fn($k) => $_POST[$k] ?? $person[$k] ?? '';
$select = function (string $name, array $options, ?string $empty) use ($v, $h) { // $empty null: Pflichtauswahl ohne Leerwert
    $out = '<select name="' . $name . '"' . ($empty === null ? ' required' : '') . '>' . ($empty === null ? '' : '<option value="">' . $h($empty) . '</option>');
    foreach ($options as $k => $label) $out .= '<option value="' . $k . '"' . ((string) $v($name) === (string) $k ? ' selected' : '') . '>' . $h($label) . '</option>';
    return $out . '</select>';
};
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
<?php if ($part === 'neu' || $part === 'stamm'): ?>
  <div class="pair"><label>Vorname<input name="first_name" required maxlength="80" value="<?= $h($v('first_name')) ?>"<?= $mode === 'new' ? ' autofocus' : '' ?>></label>
    <label>Nachname<input name="last_name" required maxlength="80" value="<?= $h($v('last_name')) ?>"></label></div>
  <label>Geburtsdatum<input type="date" name="birth_date" value="<?= $h($v('birth_date')) ?>"></label>
  <label>Straße und Hausnummer<input name="street" maxlength="120" value="<?= $h($v('street')) ?>" autocomplete="off"></label>
  <div class="pair"><label>PLZ<input name="zip" maxlength="10" inputmode="numeric" value="<?= $h($v('zip')) ?>"></label>
    <label>Ort<input name="city" maxlength="80" value="<?= $h($v('city')) ?>"></label></div>
  <div class="pair"><label>Telefon<input name="phone" type="tel" maxlength="40" value="<?= $h($v('phone')) ?>"></label>
    <label>Mobil<input name="mobile" type="tel" maxlength="40" value="<?= $h($v('mobile')) ?>"></label></div>
  <label>E-Mail<input name="email" type="email" maxlength="254" value="<?= $h($v('email')) ?>"></label>
<?php if (auth_can_write('benutzer')): $accounts = $db->query("SELECT id, email FROM users ORDER BY email")->fetchAll(PDO::FETCH_KEY_PAIR) ?>
  <label>FIREWARE-Konto<?= $select('user_id', $accounts, 'keines') ?><small>Optional. Verknüpft die Person mit ihrem Login.</small></label>
<?php endif ?>
  <label>Notiz<textarea name="notes" rows="3"><?= $h($v('notes')) ?></textarea></label>
<?php endif ?>
<?php if (($part === 'neu' && mb_club_write()) || $part === 'verein'): ?>
  <div class="pair"><label>Vereinsmitglied<?= $select('club_kind', MB_CLUB, 'nein') ?></label>
    <label>Eingetreten am<input type="date" name="club_since" value="<?= $h($v('club_since')) ?>"></label></div>
<?php if ($part === 'verein'): ?>  <label>Ausgetreten am<input type="date" name="club_until" value="<?= $h($v('club_until')) ?>"><small>Leer lassen, solange die Person Mitglied ist. Ausgetretene stehen unter „Ehemalige“.</small></label>
<?php endif ?>
<?php endif ?>
<?php if ($serviceForm): ?>
  <div class="pair"><label>Feuerwehrdienst<?= $select('division', $divisions, $youthOnly && ($part === 'dienst' || !mb_club_write()) ? null : 'nein') ?></label>
    <label>Im Dienst seit<input type="date" name="service_since" value="<?= $h($v('service_since')) ?>"></label></div>
<?php if ($part === 'dienst'): ?>
  <label>Ausgeschieden am<input type="date" name="service_until" value="<?= $h($v('service_until')) ?>"></label>
  <label>Führerscheinklassen<input name="licence" maxlength="60" value="<?= $h($v('licence')) ?>" placeholder="z. B. B, BE, C1, C"></label>
  <fieldset><legend>Größen</legend>
    <div class="sizes">
<?php foreach (['size_jacket' => 'Jacke', 'size_trousers' => 'Hose', 'size_boots' => 'Stiefel', 'size_gloves' => 'Handschuhe', 'size_helmet' => 'Helm'] as $k => $label): ?>
      <label><?= $label ?><input name="<?= $k ?>" maxlength="10" value="<?= $h($v($k)) ?>"></label>
<?php endforeach ?>
    </div>
  </fieldset>
<?php endif ?>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta"><?= $mode === 'new' ? 'Anlegen' : 'Speichern' ?></button><a href="<?= $person ? $h($back($person['id'], $part)) : 'liste.php' ?>">Abbrechen</a></p>
</form>
<?php if ($person && $part === 'stamm' && mb_can_delete($person)): ?>
<form class="delete" method="post" data-confirm="<?= $h(mb_name($person)) ?> mit der ganzen Akte endgültig löschen? Hat die Person Beiträge oder Buchungen, bleiben diese anonymisiert erhalten. Für Ausgetretene stattdessen das Austrittsdatum setzen."><?= $token ?>
  <button type="submit" name="action" value="delete" class="ghost">Person löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
