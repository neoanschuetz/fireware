<?php
// Regeln für Kontoauszüge: „Enthält die Gegenseite/der Verwendungszweck …, dann Kategorie … (und Mitglied …)“.
// Beim Einlesen (kontoauszug.php, ks_csv_prepare) greift die erste passende Regel nach den erkannten Beiträgen und vor den
// gelernten Vorschlägen. Ansehen mit Lesen, anlegen/löschen/sortieren mit Schreiben.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
$db = db();
$rules = ks_rules();
$cats = ks_categories();
$people = $db->query("SELECT p.id, CONCAT(p.last_name, ', ', p.first_name) FROM mb_people p WHERE p.club_kind <> '' ORDER BY p.last_name, p.first_name")->fetchAll(PDO::FETCH_KEY_PAIR);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ks_need_write();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $pattern = mb_substr(trim((string) ($_POST['pattern'] ?? '')), 0, 120);
        $field = isset(KS_RULE_FIELDS[$_POST['field'] ?? '']) ? $_POST['field'] : 'beides';
        $dir = in_array($_POST['direction'] ?? '', ['in', 'out'], true) ? $_POST['direction'] : '';
        $cat = (int) ($_POST['category'] ?? 0);
        $pid = (int) ($_POST['person'] ?? 0);
        if (mb_strlen($pattern) < 3) $error = 'Bitte mindestens drei Zeichen eingeben, die im Umsatz vorkommen (z. B. „Telekom“).';
        elseif (!isset($cats[$cat])) $error = 'Bitte die Kategorie wählen.';
        else {
            $db->prepare('INSERT INTO ks_rules (field, pattern, direction, category_id, person_id, sort) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$field, $pattern, $dir, $cat, isset($people[$pid]) ? $pid : null, count($rules) * 10]);
            ks_redirect('regeln.php', "Regel „{$pattern}“ angelegt. Sie greift beim nächsten Einlesen.");
        }
    } elseif ($action === 'delete') {
        $db->prepare('DELETE FROM ks_rules WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        ks_redirect('regeln.php', 'Regel gelöscht.');
    } elseif (in_array($action, ['up', 'down'], true)) {
        // Reihenfolge: mit dem Nachbarn tauschen, dann alle neu durchnummerieren
        $ids = array_column($rules, 'id');
        $i = array_search((int) ($_POST['id'] ?? 0), array_map('intval', $ids), true);
        $j = $action === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($ids[$j])) { [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
        $up = $db->prepare('UPDATE ks_rules SET sort = ? WHERE id = ?');
        foreach ($ids as $n => $id) $up->execute([$n * 10, $id]);
        ks_redirect('regeln.php');
    }
    http_response_code(422);
}

$flash = ks_flash();
$title = 'Regeln für Kontoauszüge';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$write = ks_write();
$dirs = ['' => 'Ein- und Ausgang', 'in' => 'nur Eingang (+)', 'out' => 'nur Ausgang (−)'];
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<p>Wiederkehrende Umsätze ordnet eine Regel beim <a href="kontoauszug.php">Einlesen des Kontoauszugs</a> automatisch einer Kategorie (und einem Mitglied) zu.
  Es greift die erste passende Regel von oben; erkannte Mitgliedsbeiträge gehen immer vor. Groß-/Kleinschreibung zählt nicht.</p>
<?php if ($rules): ?>
<ul class="rows rules">
<?php foreach ($rules as $n => $r): ?>
  <li><span><strong>„<?= $h($r['pattern']) ?>“</strong> in <?= $h(KS_RULE_FIELDS[$r['field']]) ?><?= $r['direction'] ? ' · ' . $h($dirs[$r['direction']]) : '' ?><br>
    <small>→ <?= $h($cats[$r['category_id']]['name'] ?? '(Kategorie gelöscht)') ?><?= $r['person_id'] && isset($people[$r['person_id']]) ? ' · Mitglied ' . $h($people[$r['person_id']]) : '' ?></small></span>
<?php if ($write): ?>
    <form method="post" class="inline"><?= $token ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <?php if ($n > 0): ?><button type="submit" name="action" value="up" class="link" title="Nach oben">↑</button><?php endif ?>
      <?php if ($n < count($rules) - 1): ?><button type="submit" name="action" value="down" class="link" title="Nach unten">↓</button><?php endif ?>
      <button type="submit" name="action" value="delete" class="link" onclick="return confirm('Regel löschen?')">löschen</button></form>
<?php endif ?>
  </li>
<?php endforeach ?>
</ul>
<?php else: ?><p class="muted">Noch keine Regel.</p><?php endif ?>
<?php if ($write): ?>
<h2>Neue Regel</h2>
<form class="form" method="post"><?= $token ?><input type="hidden" name="action" value="add">
  <div class="pair"><label>Wenn<select name="field"><?php foreach (KS_RULE_FIELDS as $k => $label): ?><option value="<?= $k ?>"<?= ($_POST['field'] ?? '') === $k ? ' selected' : '' ?>><?= $h($label) ?></option><?php endforeach ?></select></label>
    <label>enthält<input name="pattern" required minlength="3" maxlength="120" placeholder="z. B. Telekom, Stadtwerke, Gemeinde" value="<?= $h((string) ($_POST['pattern'] ?? '')) ?>"></label></div>
  <div class="pair"><label>Richtung<select name="direction"><?php foreach ($dirs as $k => $label): ?><option value="<?= $k ?>"><?= $h($label) ?></option><?php endforeach ?></select></label>
    <label>dann Kategorie<select name="category" required><option value="">bitte wählen</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"<?= (int) ($_POST['category'] ?? 0) === (int) $c['id'] ? ' selected' : '' ?>><?= $h($c['name']) ?></option><?php endforeach ?></select></label></div>
  <label>und Mitglied (freiwillig)<select name="person"><option value="">–</option><?php foreach ($people as $pid => $pname): ?><option value="<?= $pid ?>"><?= $h($pname) ?></option><?php endforeach ?></select></label>
  <p class="actions"><button type="submit" class="cta"><?= icon('plus') ?>Regel anlegen</button></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
