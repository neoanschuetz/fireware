<?php
// Vorlagen für Dokumente: Liste; ?neu legt eine an (Fenster), ?id=… bearbeitet sie. Ausgabe/Rückgabe gelten für Inventur-Kategorien
// (bei der Rückgabe: keine = für alle), Erklärungen für eine Personengruppe, wahlweise mit Erneuerung. Jede Textänderung erhöht
// die Version; unterschriebene Dokumente behalten ihren Text.
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php', 'dokumente');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte neu laden.'); }
$db = db();
$tpl = isset($_GET['id']) ? doc_template((int) $_GET['id']) : null;
if (isset($_GET['id']) && !$tpl) { http_response_code(404); exit('Diese Vorlage gibt es nicht.'); }
$mode = $tpl ? 'edit' : (isset($_GET['neu']) ? 'new' : 'list');
$categories = gw_categories();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode !== 'list') {
    if (($_POST['action'] ?? '') === 'delete' && $tpl) {
        $q = $db->prepare('SELECT COUNT(*) FROM documents WHERE template_id = ?');
        $q->execute([$tpl['id']]);
        if ($q->fetchColumn() > 0) $error = 'Mit dieser Vorlage wurde schon unterschrieben. Statt sie zu löschen, bitte „aktiv“ abschalten.';
        else {
            $db->prepare('DELETE FROM doc_templates WHERE id = ?')->execute([$tpl['id']]);
            $_SESSION['flash'] = "Die Vorlage {$tpl['name']} ist gelöscht.";
            header('Location: vorlagen.php', true, 303);
            exit;
        }
    } else {
        $kind = isset(DOC_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : ($tpl['kind'] ?? 'issue');
        $f = [
            'kind' => $kind,
            'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120),
            'title' => mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 160),
            'body' => trim(str_replace("\r\n", "\n", (string) ($_POST['body'] ?? ''))),
            'target' => $kind === 'guardian' ? 'jugend' : (isset(DOC_TARGETS[$_POST['target'] ?? '']) ? $_POST['target'] : 'alle'),
            'renew_months' => in_array($kind, ['declaration', 'guardian'], true) && (int) ($_POST['renew'] ?? 0) > 0 ? min(240, (int) $_POST['renew']) : null,
            'active' => empty($_POST['active']) ? 0 : 1,
        ];
        $cats = in_array($kind, ['issue', 'return'], true) ? array_values(array_intersect(array_map('intval', (array) ($_POST['categories'] ?? [])), array_keys($categories))) : [];
        if ($f['name'] === '' || $f['title'] === '' || $f['body'] === '') $error = 'Bitte Name, Überschrift und Text ausfüllen.';
        else {
            try {
                if ($mode === 'new') {
                    $db->prepare('INSERT INTO doc_templates (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
                    $id = (int) $db->lastInsertId();
                } else {
                    $id = $tpl['id'];
                    $changed = $f['title'] !== $tpl['title'] || $f['body'] !== $tpl['body'];
                    $db->prepare('UPDATE doc_templates SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ($changed ? ', version = version + 1' : '') . ' WHERE id = ?')->execute([...array_values($f), $id]);
                }
                $db->prepare('DELETE FROM doc_template_categories WHERE template_id = ?')->execute([$id]);
                $q = $db->prepare('INSERT INTO doc_template_categories (template_id, category_id) VALUES (?, ?)');
                foreach ($cats as $c) $q->execute([$id, $c]);
                $_SESSION['flash'] = "Die Vorlage {$f['name']} ist gespeichert.";
                header("Location: vorlagen.php?id=$id", true, 303);
                exit;
            } catch (PDOException $e) {
                if ($e->errorInfo[1] !== 1062) throw $e;
                $error = 'Eine Vorlage mit diesem Namen gibt es schon.';
            }
        }
    }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Vorlagen', 'new' => 'Neue Vorlage', 'edit' => $tpl['name'] ?? ''][$mode];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($mode === 'list'): ?>
<?php
$list = $db->query('SELECT t.*, (SELECT COUNT(*) FROM documents d WHERE d.template_id = t.id) AS n,
    (SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR \', \') FROM doc_template_categories x JOIN gw_categories c ON c.id = x.category_id WHERE x.template_id = t.id) AS cats
    FROM doc_templates t ORDER BY FIELD(t.kind, \'issue\', \'return\', \'declaration\', \'guardian\'), t.name')->fetchAll();
?>
<p><a class="cta" href="?neu">Neue Vorlage</a></p>
<table class="users">
  <thead><tr><th>Vorlage</th><th>Art</th><th>Gilt für</th><th>Unterschrieben</th></tr></thead>
  <tbody>
<?php foreach ($list as $t): ?>
    <tr<?= $t['active'] ? '' : ' class="muted"' ?>><td><a href="?id=<?= $t['id'] ?>"><?= $h($t['name']) ?></a><?= $t['active'] ? '' : ' <small>(aus)</small>' ?></td><td><?= DOC_KINDS[$t['kind']] ?></td>
      <td><?= $h(in_array($t['kind'], ['issue', 'return'], true) ? ($t['cats'] ?? ($t['kind'] === 'return' ? 'alle Geräte' : 'nur von Hand wählbar')) : DOC_TARGETS[$t['target']] . ($t['renew_months'] ? ", alle {$t['renew_months']} Monate" : '')) ?></td>
      <td><?= $t['n'] ?></td></tr>
<?php endforeach ?>
  </tbody>
</table>
<?php else: ?>
<?php
$v = fn($k, $d = '') => $_POST[$k] ?? $tpl[$k] ?? $d;
$kind = $v('kind', 'issue');
$cats = array_map('intval', (array) ($_POST['categories'] ?? $tpl['categories'] ?? []));
?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <div class="pair"><label>Name<input name="name" required maxlength="120" value="<?= $h($v('name')) ?>" placeholder="z. B. Sorgfaltsvereinbarung Melder"></label>
    <label>Art<select name="kind"><?php foreach (DOC_KINDS as $k => $label): ?><option value="<?= $k ?>"<?= $k === $kind ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label></div>
  <label>Überschrift im Dokument<input name="title" required maxlength="160" value="<?= $h($v('title')) ?>"></label>
  <label>Text<textarea name="body" rows="10" required><?= $h($v('body')) ?></textarea></label>
  <div class="placeholders"><span class="muted">Einsetzen:</span>
<?php foreach (DOC_PLACEHOLDERS as $k => $label): ?>    <button type="button" class="chip" data-insert="{<?= $k ?>}" title="<?= $h($label) ?>">{<?= $k ?>}</button>
<?php endforeach ?>
  </div>
  <fieldset class="roles"><legend>Gilt für Kategorien <small class="muted">(bei Ausgabe und Rückgabe: wird dann automatisch vorgeschlagen)</small></legend>
<?php foreach ($categories as $cid => $cname): ?>    <label class="check"><input type="checkbox" name="categories[]" value="<?= $cid ?>"<?= in_array($cid, $cats, true) ? ' checked' : '' ?>> <?= $h($cname) ?></label>
<?php endforeach ?>
  </fieldset>
  <div class="pair"><label>Gilt für Personen <small class="muted">(bei Erklärungen)</small><select name="target"><?php foreach (DOC_TARGETS as $k => $label): ?><option value="<?= $k ?>"<?= $k === $v('target', 'alle') ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label>
    <label>Erneuern alle … Monate<input name="renew" type="number" min="0" max="240" value="<?= $h((string) ($v('renew_months') ?? '')) ?>" placeholder="leer = einmalig"></label></div>
  <label class="check"><input type="checkbox" name="active" value="1"<?= $v('active', 1) ? ' checked' : '' ?>> aktiv (wird vorgeschlagen und als Pflicht geprüft)</label>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="vorlagen.php">Abbrechen</a></p>
</form>
<?php if ($tpl): ?>
<h2>Vorschau <small class="muted">Version <?= $tpl['version'] ?>, mit Beispieldaten</small></h2>
<div class="doc-text"><h3><?= $h($tpl['title']) ?></h3><p><?= nl2br($h(doc_fill($tpl['body'], doc_sample()))) ?></p></div>
<form class="delete" method="post" onsubmit="return confirm('Vorlage löschen?')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Vorlage löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
