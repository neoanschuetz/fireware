<?php
// Ein ausgegebenes Gerät zurücknehmen, als Fenster (dialog.js): Zustand, Rückgabeprotokoll (vorgeschlagen nach Kategorie,
// sonst das allgemeine; wählbar oder keins), Unterschrift der Person und des Annehmenden. Beschädigt oder verloren
// erzeugt eine Mängelmeldung in der Inventur. ?geraet=…, ?zurueck=akte|inventur
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php');
if (!auth_can(['personal', 'geraete'])) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
if (!doc_can_issue()) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte neu laden.'); }
$db = db();
$back = ($_GET['zurueck'] ?? '') === 'akte' ? 'akte' : 'inventur';
$q = $db->prepare("SELECT i.*, c.name AS category, k.code FROM gw_items i LEFT JOIN gw_categories c ON c.id = i.category_id
    LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id WHERE i.id = ? AND i.holder_id IS NOT NULL");
$q->execute([(int) ($_GET['geraet'] ?? $_POST['geraet'] ?? 0)]);
$item = $q->fetch() ?: null;
if (!$item) { http_response_code(404); exit('Dieses Gerät ist nicht ausgegeben.'); }
$q = $db->prepare('SELECT * FROM mb_people WHERE id = ?');
$q->execute([$item['holder_id']]);
$person = $q->fetch();
$receiver = $user['name'] !== '' ? $user['name'] : $user['email'];
$templates = doc_templates(['return']);
$chosen = $_SERVER['REQUEST_METHOD'] === 'POST' ? (int) ($_POST['vorlage'] ?? 0) : doc_suggest('return', $item['category_id']);
$template = $chosen && isset($templates[$chosen]) ? $templates[$chosen] : null;
$condition = isset(DOC_CONDITIONS[$_POST['zustand'] ?? '']) ? $_POST['zustand'] : 'ok';
$note = mb_substr(trim((string) ($_POST['bemerkung'] ?? '')), 0, 300);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sign1 = doc_signature($_POST['signature'] ?? null);
    $sign2 = doc_signature($_POST['signature2'] ?? null);
    if ($condition !== 'ok' && $note === '') $errors[] = 'Bitte kurz beschreiben, was beschädigt ist oder wie es verloren ging.';
    elseif ($template && (!$sign1 || !$sign2)) $errors[] = 'Bitte beide unterschreiben lassen.';
    else {
        $state = DOC_CONDITIONS[$condition] . ($note !== '' ? " – $note" : '');
        $db->beginTransaction();
        $db->prepare('UPDATE gw_items SET holder_id = NULL WHERE id = ?')->execute([$item['id']]);
        if ($template) doc_create(['template' => $template, 'person_id' => $person['id'], 'item_id' => $item['id'],
            'body' => doc_fill($template['body'], doc_vars($person, $item, ['zustand' => $state])),
            'data' => ['Person' => mb_name($person), 'Gerät' => $item['name'], 'Kategorie' => $item['category'] ?? '–', 'Seriennummer' => $item['serial'] !== '' ? $item['serial'] : '–', 'Code' => $item['code'] ?? '–', 'Zustand' => $state],
            'signer_name' => mb_name($person), 'signature' => $sign1, 'second_name' => $receiver, 'second_signature' => $sign2]);
        if ($condition !== 'ok') {
            $db->prepare('INSERT INTO gw_defects (item_id, reported_by, text, unready) VALUES (?, ?, ?, ?)')
                ->execute([$item['id'], $user['id'], 'Bei der Rückgabe von ' . mb_name($person) . ': ' . $state, $condition === 'verloren' ? 1 : 0]);
            gw_refresh_status($item['id']);
        }
        $db->commit();
        $_SESSION['flash'] = $item['name'] . ' ist zurückgenommen' . ($condition !== 'ok' ? ', Mangel gemeldet.' : '.');
        header('Location: ' . ($back === 'akte' ? "../mitglieder/liste.php?id={$person['id']}&tab=dienst" : "../geraete/liste.php?geraet={$item['id']}"), true, 303);
        exit;
    }
    http_response_code(422);
}

$title = 'Gerät zurücknehmen';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php foreach ($errors as $e): ?><p class="error" role="alert"><?= $h($e) ?></p><?php endforeach ?>
<form class="form wide" method="post" action="rueckgabe.php?zurueck=<?= $back ?>"><?= $token ?><input type="hidden" name="geraet" value="<?= $item['id'] ?>">
  <dl class="data">
    <dt>Gerät</dt><dd><?= $h($item['name']) ?><?= $item['serial'] !== '' ? ' <span class="muted">· ' . $h($item['serial']) . '</span>' : '' ?></dd>
    <dt>Von</dt><dd><?= $h(mb_name($person)) ?></dd>
  </dl>
  <fieldset class="roles"><legend>Zustand</legend>
<?php foreach (DOC_CONDITIONS as $k => $label): ?>    <label class="check"><input type="radio" name="zustand" value="<?= $k ?>"<?= $k === $condition ? ' checked' : '' ?>> <?= $label ?></label>
<?php endforeach ?>
  </fieldset>
  <label>Bemerkung<input name="bemerkung" maxlength="300" value="<?= $h($note) ?>" placeholder="bei Schaden oder Verlust: was genau"><small>Bei „beschädigt“ oder „verloren“ entsteht daraus eine Mängelmeldung.</small></label>
  <label>Dokument<select name="vorlage" data-doc-select>
    <option value="">ohne Dokument</option>
<?php foreach ($templates as $tid => $t): ?>    <option value="<?= $tid ?>"<?= $template && $template['id'] === $tid ? ' selected' : '' ?>><?= $h($t['name']) ?></option>
<?php endforeach ?>
  </select></label>
  <div data-needs-doc>
<?php foreach ($templates as $tid => $t): ?>    <div class="doc-text" data-for="<?= $tid ?>"<?= $template && $template['id'] === $tid ? '' : ' hidden' ?>><h3><?= $h($t['title']) ?></h3><p><?= nl2br($h(doc_fill($t['body'], doc_vars($person, $item, ['zustand' => '(wie oben angegeben)'])))) ?></p></div>
<?php endforeach ?>
    <div class="signs">
      <div class="sign"><canvas aria-label="Unterschrift <?= $h(mb_name($person)) ?>"></canvas><input type="hidden" name="signature">
        <span><?= $h(mb_name($person)) ?></span><button type="button" class="link" data-clear>Neu zeichnen</button></div>
      <div class="sign"><canvas aria-label="Unterschrift <?= $h($receiver) ?>"></canvas><input type="hidden" name="signature2">
        <span><?= $h($receiver) ?> (nimmt an)</span><button type="button" class="link" data-clear>Neu zeichnen</button></div>
    </div>
  </div>
  <p class="actions"><button type="submit" class="cta">Zurücknehmen</button><a href="../mitglieder/liste.php">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; ?>
