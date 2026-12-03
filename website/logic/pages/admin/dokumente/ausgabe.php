<?php
// Ein Gerät an eine Person ausgeben, als Fenster (dialog.js). Aus der Akte kommt die Person (?person=…), aus der Inventur das Gerät
// (?geraet=…); was fehlt, wird im ersten Schritt gewählt. Vorgeschlagen wird die Ausgabe-Vorlage der Kategorie, wählbar ist jede
// andere oder keine. Mit Vorlage gilt das Gerät erst mit Unterschrift als ausgegeben.
// ?zurueck=akte|inventur bestimmt, wohin es danach geht.
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php');
if (!auth_can(['personal', 'geraete'])) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
if (!doc_can_issue()) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte neu laden.'); }
$db = db();
$back = ($_GET['zurueck'] ?? '') === 'akte' ? 'akte' : 'inventur';
$itemId = (int) ($_GET['geraet'] ?? $_POST['geraet'] ?? 0);
$personId = (int) ($_GET['person'] ?? $_POST['person'] ?? 0);
$q = $db->prepare("SELECT i.*, c.name AS category, k.code FROM gw_items i LEFT JOIN gw_categories c ON c.id = i.category_id
    LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id WHERE i.id = ? AND i.status <> 'ausgemustert'");
$q->execute([$itemId]);
$item = $q->fetch() ?: null;
$q = $db->prepare("SELECT * FROM mb_people WHERE id = ? AND division IN ('aktiv', 'jugend')");
$q->execute([$personId]);
$person = $q->fetch() ?: null;
$errors = [];
if ($item && $item['holder_id']) $errors[] = 'Das Gerät ist schon ausgegeben. Erst zurücknehmen.';

$templates = doc_templates(['issue']);
$chosen = $_SERVER['REQUEST_METHOD'] === 'POST' ? (int) ($_POST['vorlage'] ?? 0) : ($item ? doc_suggest('issue', $item['category_id']) : null);
$template = $chosen && isset($templates[$chosen]) ? $templates[$chosen] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $item && $person && !$errors) {
    $signature = doc_signature($_POST['signature'] ?? null);
    if ($template && empty($_POST['read'])) $errors[] = 'Bitte „Gelesen und einverstanden“ ankreuzen.';
    elseif ($template && !$signature) $errors[] = 'Bitte unterschreiben.';
    else {
        $db->beginTransaction();
        $q = $db->prepare('UPDATE gw_items SET holder_id = ? WHERE id = ? AND holder_id IS NULL');
        $q->execute([$person['id'], $item['id']]);
        if ($q->rowCount() !== 1) { $db->rollBack(); $errors[] = 'Das Gerät wurde gerade schon ausgegeben.'; }
        else {
            if ($template) doc_create(['template' => $template, 'person_id' => $person['id'], 'item_id' => $item['id'],
                'body' => doc_fill($template['body'], doc_vars($person, $item)),
                'data' => ['Person' => mb_name($person), 'Gerät' => $item['name'], 'Kategorie' => $item['category'] ?? '–', 'Seriennummer' => $item['serial'] !== '' ? $item['serial'] : '–', 'Code' => $item['code'] ?? '–'],
                'signer_name' => mb_name($person), 'signature' => $signature]);
            $db->commit();
            $_SESSION['flash'] = $item['name'] . ' ist an ' . mb_name($person) . ' ausgegeben' . ($template ? ', unterschrieben.' : '.');
            header('Location: ' . ($back === 'akte' ? "../mitglieder/liste.php?id={$person['id']}&tab=dienst" : "../geraete/liste.php?geraet={$item['id']}"), true, 303);
            exit;
        }
    }
    http_response_code(422);
}

$title = 'Gerät ausgeben';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php foreach ($errors as $e): ?><p class="error" role="alert"><?= $h($e) ?></p><?php endforeach ?>
<?php if (!$item || !$person): ?>
<form class="form" method="get"><input type="hidden" name="zurueck" value="<?= $back ?>">
<?php if ($item): ?>
  <input type="hidden" name="geraet" value="<?= $item['id'] ?>">
  <p><strong><?= $h($item['name']) ?></strong><?= $item['category'] ? ' · ' . $h($item['category']) : '' ?></p>
  <label>An wen?<select name="person" required autofocus><option value="">Person wählen</option>
<?php foreach ($db->query("SELECT id, CONCAT(last_name, ', ', first_name) FROM mb_people WHERE division IN ('aktiv', 'jugend') ORDER BY last_name, first_name")->fetchAll(PDO::FETCH_KEY_PAIR) as $pid => $pname): ?>    <option value="<?= $pid ?>"><?= $h($pname) ?></option>
<?php endforeach ?>
  </select></label>
<?php else: ?>
  <input type="hidden" name="person" value="<?= (int) ($person['id'] ?? $personId) ?>">
<?php if ($person): ?>  <p>An <strong><?= $h(mb_name($person)) ?></strong></p>
<?php endif ?>
  <label>Welches Gerät?<select name="geraet" required autofocus><option value="">Gerät wählen</option>
<?php $group = false; foreach ($db->query("SELECT i.id, i.name, c.name AS category FROM gw_items i LEFT JOIN gw_categories c ON c.id = i.category_id WHERE i.holder_id IS NULL AND i.status <> 'ausgemustert' ORDER BY c.name IS NULL, c.name, i.name") as $i): ?>
<?php if ($group !== $i['category']): ?><?= $group !== false ? '</optgroup>' : '' ?><optgroup label="<?= $h($i['category'] ?? 'ohne Kategorie') ?>"><?php $group = $i['category']; endif ?>
    <option value="<?= $i['id'] ?>"><?= $h($i['name']) ?></option>
<?php endforeach ?><?= $group !== false ? '</optgroup>' : '' ?>
  </select></label>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta">Weiter</button><a href="../mitglieder/liste.php">Abbrechen</a></p>
</form>
<?php elseif (!$errors || $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
<form class="form wide" method="post" action="ausgabe.php?zurueck=<?= $back ?>"><?= $token ?>
  <input type="hidden" name="geraet" value="<?= $item['id'] ?>"><input type="hidden" name="person" value="<?= $person['id'] ?>">
  <dl class="data">
    <dt>Gerät</dt><dd><?= $h($item['name']) ?><?= $item['serial'] !== '' ? ' <span class="muted">· ' . $h($item['serial']) . '</span>' : '' ?></dd>
    <dt>An</dt><dd><?= $h(mb_name($person)) ?></dd>
  </dl>
  <label>Dokument<select name="vorlage" data-doc-select>
    <option value="">ohne Dokument</option>
<?php foreach ($templates as $tid => $t): ?>    <option value="<?= $tid ?>"<?= $template && $template['id'] === $tid ? ' selected' : '' ?>><?= $h($t['name']) ?></option>
<?php endforeach ?>
  </select><?php if ($template && !isset($_POST['vorlage'])): ?><small>Vorgeschlagen für die Kategorie <?= $h($item['category']) ?>.</small><?php endif ?></label>
  <div data-needs-doc>
<?php foreach ($templates as $tid => $t): ?>    <div class="doc-text" data-for="<?= $tid ?>"<?= $template && $template['id'] === $tid ? '' : ' hidden' ?>><h3><?= $h($t['title']) ?></h3><p><?= nl2br($h(doc_fill($t['body'], doc_vars($person, $item)))) ?></p></div>
<?php endforeach ?>
    <label class="check"><input type="checkbox" name="read" value="1" required> Gelesen und einverstanden</label>
    <div class="sign"><canvas aria-label="Unterschrift <?= $h(mb_name($person)) ?>"></canvas><input type="hidden" name="signature">
      <span><?= $h(mb_name($person)) ?></span><button type="button" class="link" data-clear>Neu zeichnen</button></div>
  </div>
  <p class="actions"><button type="submit" class="cta">Ausgeben</button><a href="../mitglieder/liste.php">Abbrechen</a></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
