<?php
// Eine Erklärung (Datenschutz, Fotos, Verschwiegenheit …) oder das Einverständnis der Erziehungsberechtigten unterschreiben lassen,
// als Fenster (dialog.js). ?person=… und ?vorlage=…; ohne Vorlage wird sie im ersten Schritt gewählt. Danach zurück zur Akte
// (Reiter Dokumente) oder mit ?zurueck=ablage in die Ablage. Ohne ?person zuerst die Person wählen (aus der Ablage).
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte neu laden.'); }
if (!doc_can_sign()) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$db = db();
$personId = (int) ($_GET['person'] ?? 0);
$person = mb_person($personId);
// Aus der Ablage ohne Person: Person und Dokument in einem Schritt wählen (passt das Dokument nicht zur Person, kommt die Auswahl unten noch einmal)
if (!$person && !$personId && doc_manage()) {
    $title = 'Unterschreiben lassen';
    require __DIR__ . '/../../../admin.php';
    $people = array_filter($db->query('SELECT * FROM mb_people p WHERE ' . MB_CURRENT . ' ORDER BY last_name, first_name')->fetchAll(), fn($p) => mb_person((int) $p['id']) !== null);
    echo '<form class="form wide" method="get"><input type="hidden" name="zurueck" value="ablage"><label>Person<select name="person" required><option value="">wählen</option>';
    foreach ($people as $p) echo '<option value="' . $p['id'] . '">' . $h(mb_name($p, true)) . '</option>';
    echo '</select></label><label>Dokument<select name="vorlage" required><option value="">wählen</option>';
    foreach (doc_templates(['declaration', 'guardian']) as $tid => $t) echo '<option value="' . $tid . '">' . $h($t['name']) . ($t['kind'] === 'guardian' ? ' (nur Kinder und Jugend)' : '') . '</option>';
    echo '</select></label><p class="actions"><button type="submit" class="cta">Weiter</button><a href="index.php">Abbrechen</a></p></form>';
    require __DIR__ . '/../../../footer.php';
    exit;
}
if (!$person) { http_response_code(404); exit('Diese Person gibt es nicht.'); }
$youth = in_array($person['division'], ['kinder', 'jugend'], true);
$templates = array_filter(doc_templates(['declaration', 'guardian']), fn($t) => $t['kind'] === 'declaration' || $youth);
$template = $templates[(int) ($_GET['vorlage'] ?? 0)] ?? null;
// Minderjährige (nach Geburtsdatum, ohne Datum nach Abteilung) unterschreiben nicht selbst, sondern ihre Erziehungsberechtigten
$minor = $person['birth_date'] ? strtotime($person['birth_date'] . ' +18 years') > time() : $youth;
$byGuardian = $template && ($template['kind'] === 'guardian' || $minor);
$back = ($_GET['zurueck'] ?? '') === 'ablage' && doc_manage() ? "index.php?zu=person&id={$person['id']}" : "../mitglieder/liste.php?id={$person['id']}&tab=dokumente";
$guardian = mb_substr(trim((string) ($_POST['guardian'] ?? '')), 0, 160);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $template) {
    $signature = doc_signature($_POST['signature'] ?? null);
    if ($byGuardian && $guardian === '') $errors[] = 'Bitte den Namen der/des Erziehungsberechtigten eingeben.';
    elseif (empty($_POST['read'])) $errors[] = 'Bitte „Gelesen und einverstanden“ ankreuzen.';
    elseif (!$signature) $errors[] = 'Bitte unterschreiben.';
    else {
        $data = ['Person' => mb_name($person), 'Geboren' => mb_date($person['birth_date'])] + ($byGuardian ? ['Erziehungsberechtigte/r' => $guardian] : []);
        if ($template['renew_months']) $data['Gültig bis'] = date('d.m.Y', strtotime("+{$template['renew_months']} months"));
        doc_create(['template' => $template, 'person_id' => $person['id'], 'body' => doc_fill($template['body'], doc_vars($person, null, ['erziehungsberechtigter' => $guardian ?: '…'])),
            'data' => $data, 'signer_name' => $byGuardian ? $guardian : mb_name($person), 'signature' => $signature]);
        $_SESSION['flash'] = "{$template['name']} ist unterschrieben.";
        header("Location: $back", true, 303);
        exit;
    }
    http_response_code(422);
}

$title = $template ? $template['name'] : 'Dokument unterschreiben';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$open = array_column(array_map(fn($r) => ['id' => $r['template']['id'], 'label' => doc_state_label($r)], doc_required($person['id'], true)), 'label', 'id');
?>
<?php foreach ($errors as $e): ?><p class="error" role="alert"><?= $h($e) ?></p><?php endforeach ?>
<?php if (!$template): ?>
<form class="form" method="get"><input type="hidden" name="person" value="<?= $person['id'] ?>"><?php if (isset($_GET['zurueck'])): ?><input type="hidden" name="zurueck" value="<?= $h($_GET['zurueck']) ?>"><?php endif ?>
  <p>Für <strong><?= $h(mb_name($person)) ?></strong></p>
  <label>Dokument<select name="vorlage" required autofocus><option value="">wählen</option>
<?php foreach ($templates as $tid => $t): ?>    <option value="<?= $tid ?>"><?= $h($t['name']) ?><?= isset($open[$tid]) ? ' – ' . $open[$tid] : '' ?></option>
<?php endforeach ?>
  </select></label>
  <p class="actions"><button type="submit" class="cta">Weiter</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php else: ?>
<form class="form wide" method="post"><?= $token ?>
  <div class="doc-text"><h3><?= $h($template['title']) ?></h3><p><?= nl2br($h(doc_fill($template['body'], doc_vars($person, null, ['erziehungsberechtigter' => $guardian ?: '(Name unten)'])))) ?></p></div>
<?php if ($byGuardian): ?>
<?php if ($template['kind'] !== 'guardian'): ?>  <p class="muted"><?= $h(mb_name($person)) ?> ist minderjährig, deshalb unterschreiben die Erziehungsberechtigten.</p>
<?php endif ?>
  <label>Name der/des Erziehungsberechtigten<input name="guardian" required maxlength="160" value="<?= $h($guardian) ?>" autocomplete="off"></label>
<?php endif ?>
  <label class="check"><input type="checkbox" name="read" value="1" required> Gelesen und einverstanden</label>
  <div class="sign"><span class="turn">Tipp: Handy quer halten, dann ist das Feld größer.</span><canvas aria-label="Unterschrift"></canvas><input type="hidden" name="signature">
    <span><?= $byGuardian ? 'Erziehungsberechtigte/r' : $h(mb_name($person)) ?></span><button type="button" class="link" data-clear>Neu zeichnen</button></div>
  <p class="actions"><button type="submit" class="cta">Unterschreiben</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
