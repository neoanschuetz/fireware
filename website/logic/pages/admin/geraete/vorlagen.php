<?php
// Prüfvorlagen und Kategorien als Explorer (fw_explorer): links Vorlagen (nach Kategorie) und Kategorien, in der Mitte die Liste,
// rechts die gewählte (?vorlage=… bzw. ?kat=…). Anlegen/Bearbeiten als Fenster: ?neu, ?id=… (Vorlage), ?kategorie=neu|… (Kategorie).
// Eine Vorlage mit Kategorie gilt automatisch für alle Geräte dieser Kategorie; einzelnen Geräten lässt sie sich auch von Hand zuordnen.
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$tpl = null;
if ($id) {
    $q = $db->prepare('SELECT * FROM gw_templates WHERE id = ?');
    $q->execute([$id]);
    $tpl = $q->fetch() ?: null;
    if (!$tpl) { http_response_code(404); exit('Diese Vorlage gibt es nicht.'); }
}
$catEdit = isset($_GET['kategorie']) ? ($_GET['kategorie'] === 'neu' ? 0 : (int) $_GET['kategorie']) : null;
$mode = $tpl ? 'edit' : (isset($_GET['neu']) ? 'new' : ($catEdit !== null ? 'category' : 'list'));
if ($mode !== 'list') gw_need_write(); // Vorlagen und Kategorien ändern nur mit Schreiben
$write = gw_full(true);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save' && $mode !== 'list') {
        $f = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'category_id' => (int) ($_POST['category'] ?? 0) ?: null,
            'interval_months' => (int) ($_POST['interval'] ?? 0),
            'external' => empty($_POST['external']) ? 0 : 1,
            'external_body' => trim((string) ($_POST['external_body'] ?? '')),
            'points' => trim(implode("\n", array_filter(array_map('trim', preg_split('/\R/', (string) ($_POST['points'] ?? ''))), 'strlen'))),
        ];
        if ($f['name'] === '') $error = 'Bitte einen Namen eingeben.';
        elseif ($f['interval_months'] < 1 || $f['interval_months'] > 120) $error = 'Die Frist muss zwischen 1 und 120 Monaten liegen.';
        elseif ($f['external'] && $f['external_body'] === '') $error = 'Bitte angeben, wer diese Prüfung durchführen darf.';
        else {
            if ($mode === 'new') {
                $db->prepare('INSERT INTO gw_templates (name, category_id, interval_months, is_external, external_body, points) VALUES (?, ?, ?, ?, ?, ?)')->execute(array_values($f));
                $id = (int) $db->lastInsertId();
            } else {
                $db->prepare('UPDATE gw_templates SET name = ?, category_id = ?, interval_months = ?, is_external = ?, external_body = ?, points = ? WHERE id = ?')->execute([...array_values($f), $id]);
            }
            $db->prepare("INSERT IGNORE INTO gw_item_templates (item_id, template_id) SELECT id, ? FROM gw_items WHERE category_id = ? AND status <> 'ausgemustert'")->execute([$id, $f['category_id']]);
            gw_redirect("vorlagen.php?vorlage=$id", "Die Vorlage {$f['name']} ist gespeichert.");
        }
    } elseif ($action === 'delete' && $tpl) {
        $db->prepare('DELETE FROM gw_templates WHERE id = ?')->execute([$id]);
        gw_redirect('vorlagen.php', "Die Vorlage {$tpl['name']} ist gelöscht. Ihre Protokolle bleiben erhalten.");
    } elseif ($action === 'category-add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name !== '') $db->prepare('INSERT IGNORE INTO gw_categories (name) VALUES (?)')->execute([$name]);
        gw_redirect('vorlagen.php?ansicht=kategorien', $name !== '' ? "Die Kategorie $name ist angelegt." : null);
    } elseif ($action === 'category-rename') {
        $name = trim((string) ($_POST['name'] ?? ''));
        try {
            if ($name !== '') $db->prepare('UPDATE gw_categories SET name = ? WHERE id = ?')->execute([$name, (int) ($_POST['id'] ?? 0)]);
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            gw_redirect('vorlagen.php?ansicht=kategorien', 'Diese Kategorie gibt es schon.');
        }
        gw_redirect('vorlagen.php?kat=' . (int) ($_POST['id'] ?? 0), 'Umbenannt.');
    } elseif ($action === 'category-delete') {
        $db->prepare('DELETE FROM gw_categories WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        gw_redirect('vorlagen.php?ansicht=kategorien', 'Die Kategorie ist gelöscht; ihre Geräte haben jetzt keine.');
    }
    http_response_code(422);
}

$flash = gw_flash();
$categories = gw_categories();
if ($mode === 'list') {
    $list = $db->query('SELECT t.*, c.name AS category, (SELECT COUNT(*) FROM gw_item_templates x WHERE x.template_id = t.id) AS n FROM gw_templates t LEFT JOIN gw_categories c ON c.id = t.category_id ORDER BY t.name')->fetchAll();
    $catCount = array_map('intval', $db->query('SELECT category_id, COUNT(*) FROM gw_items WHERE category_id IS NOT NULL AND status <> "ausgemustert" GROUP BY category_id')->fetchAll(PDO::FETCH_KEY_PAIR));
    $view = ($_GET['ansicht'] ?? '') === 'kategorien' || isset($_GET['kat']) ? 'kategorien' : 'vorlagen';
    $filterCat = isset($_GET['nach']) ? (int) $_GET['nach'] : null;   // Vorlagen einer Kategorie (0 = einzelne Geräte)
    $selTpl = null;
    foreach ($list as $t) if ((int) $t['id'] === (int) ($_GET['vorlage'] ?? 0)) $selTpl = $t;
    $selCat = isset($_GET['kat'], $categories[(int) $_GET['kat']]) ? (int) $_GET['kat'] : null;
    $title = $selTpl ? $selTpl['name'] : ($selCat ? $categories[$selCat] : 'Prüfvorlagen');
    $bare = true;
    require __DIR__ . '/../../../admin.php';
    $tools = [];
    $detail = null;
    if ($selTpl) {
        if ($write) $tools[] = ['edit', 'Bearbeiten', "vorlagen.php?id={$selTpl['id']}", false, true];
        $points = array_filter(preg_split('/\R/', $selTpl['points']), 'strlen');
        $detail = ['title' => $selTpl['name'], 'back' => 'vorlagen.php' . ($filterCat !== null ? "?nach=$filterCat" : ''), 'html' => '<dl><dt>Frist</dt><dd>alle ' . (int) $selTpl['interval_months'] . ' Monate</dd>'
            . '<dt>Gilt für</dt><dd>' . $h($selTpl['category'] ? 'Kategorie ' . $selTpl['category'] : 'einzelne Geräte (von Hand zugeordnet)') . '</dd>'
            . '<dt>Geräte</dt><dd>' . (int) $selTpl['n'] . '</dd>'
            . ($selTpl['is_external'] ? '<dt>Prüft</dt><dd class="extern">extern: ' . $h($selTpl['external_body']) . '</dd>' : '<dt>Prüft</dt><dd>Gerätewart</dd>') . '</dl>'
            . '<h2>Prüfpunkte</h2>' . ($points ? '<ul class="mini">' . implode('', array_map(fn($pt) => '<li><span>' . $h($pt) . '</span></li>', $points)) . '</ul>' : '<p class="muted">Keine Prüfpunkte.</p>')];
    } elseif ($selCat) {
        if ($write) $tools[] = ['edit', 'Umbenennen / Löschen', "vorlagen.php?kategorie=$selCat", false, true];
        $usedBy = array_filter($list, fn($t) => (int) $t['category_id'] === $selCat);
        $detail = ['title' => $categories[$selCat], 'back' => 'vorlagen.php?ansicht=kategorien', 'html' => '<dl><dt>Geräte</dt><dd>' . ($catCount[$selCat] ?? 0) . '</dd>'
            . '<dt>Vorlagen</dt><dd>' . count($usedBy) . '</dd></dl>'
            . ($usedBy ? '<h2>Gilt automatisch</h2><ul class="mini">' . implode('', array_map(fn($t) => '<li><a href="vorlagen.php?vorlage=' . $t['id'] . '">' . $h($t['name']) . '</a><span>alle ' . (int) $t['interval_months'] . ' Monate</span></li>', $usedBy)) . '</ul>' : '')];
    }
    if ($write) {
        $tools[] = ['plus', 'Neue Vorlage', '?neu'];
        $tools[] = ['folder-plus', 'Neue Kategorie', 'vorlagen.php?kategorie=neu', false, true];
    }
    // Baum: Vorlagen mit Unterpunkten je Kategorie, die Vorlagen hat; dann Kategorien
    $byCat = [];
    foreach ($list as $t) { $c = (int) $t['category_id']; $byCat[$c] = ($byCat[$c] ?? 0) + 1; }
    $children = [];
    foreach ($byCat as $c => $n) $children[] = [$c ? $categories[$c] : 'einzelne Geräte', "vorlagen.php?nach=$c", 'folder', 'count' => $n, 'current' => $view === 'vorlagen' && $filterCat === $c];
    usort($children, fn($a, $b) => strcasecmp($a[0], $b[0]));
    $shown = $filterCat === null ? $list : array_values(array_filter($list, fn($t) => (int) $t['category_id'] === $filterCat));
    $items = $view === 'kategorien'
        ? array_map(fn($cid) => [$categories[$cid], "vorlagen.php?kat=$cid", 'folder', 'meta' => ($catCount[$cid] ?? 0) . ' Geräte', 'selected' => $selCat === $cid], array_keys($categories))
        : array_map(fn($t) => [$t['name'], 'vorlagen.php?' . ($filterCat !== null ? "nach=$filterCat&" : '') . "vorlage={$t['id']}", null,
            'sub' => $t['category'] ?? 'einzelne Geräte', 'meta' => $t['interval_months'] . ' Mon. · ' . $t['n'] . ' Geräte',
            'dot' => $t['is_external'] ? 'mangel' : '', 'dotTitle' => 'extern: ' . $t['external_body'], 'selected' => $selTpl && (int) $selTpl['id'] === (int) $t['id']], $shown);
    echo '<main class="page explorer-page">' . $topNav . fw_explorer([
        'tools' => $tools,
        'flash' => $flash,
        'tree' => ['label' => 'Vorlagen', 'items' => [
            ['Prüfvorlagen', 'vorlagen.php', 'print', 'count' => count($list), 'current' => $view === 'vorlagen' && $filterCat === null, 'children' => $children],
            ['Kategorien', 'vorlagen.php?ansicht=kategorien', 'folder', 'count' => count($categories), 'current' => $view === 'kategorien', 'sep' => true],
        ]],
        'list' => ['label' => 'Liste', 'title' => $view === 'kategorien' ? 'Kategorien' : ($filterCat === null ? 'Prüfvorlagen' : ($filterCat ? $categories[$filterCat] : 'einzelne Geräte')),
            'items' => $items, 'empty' => $view === 'kategorien' ? 'Noch keine Kategorien.' : 'Noch keine Vorlagen. Beispiel: „Sichtprüfung Schläuche“, Kategorie Schläuche, 12 Monate, Prüfpunkte je Zeile.'],
        'detail' => $detail,
        'detailEmpty' => $view === 'kategorien' ? 'Kategorie wählen.' : 'Vorlage wählen.',
        'pane' => $detail ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
    ]) . '</main>';
    require __DIR__ . '/../../../footer.php';
    exit;
}
$title = ['new' => 'Neue Prüfvorlage', 'edit' => 'Prüfvorlage', 'category' => $catEdit ? 'Kategorie' : 'Neue Kategorie'][$mode];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($mode === 'category'): ?>
<?php if ($catEdit && isset($categories[$catEdit])): ?>
<form class="form" method="post"><?= $token ?><input type="hidden" name="id" value="<?= $catEdit ?>">
  <label>Name<input name="name" value="<?= $h($categories[$catEdit]) ?>" required maxlength="80"></label>
  <p class="actions"><button type="submit" name="action" value="category-rename" class="cta">Umbenennen</button><a href="vorlagen.php?kat=<?= $catEdit ?>">Abbrechen</a></p>
</form>
<form class="delete" method="post" onsubmit="return confirm('Kategorie <?= $h($categories[$catEdit]) ?> löschen? Ihre Geräte haben dann keine.')"><?= $token ?><input type="hidden" name="id" value="<?= $catEdit ?>"><button type="submit" name="action" value="category-delete" class="ghost">Kategorie löschen</button></form>
<?php else: ?>
<form class="form" method="post"><?= $token ?><input type="hidden" name="action" value="category-add">
  <label>Name<input name="name" required maxlength="80" placeholder="z. B. Atemschutz" autofocus></label>
  <p class="actions"><button type="submit" class="cta">Anlegen</button><a href="vorlagen.php?ansicht=kategorien">Abbrechen</a></p>
</form>
<?php endif ?>
<?php else: ?>
<?php $v = fn($k, $d = '') => $_POST[$k] ?? $tpl[$k] ?? $d ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Name<input name="name" required maxlength="120" value="<?= $h($v('name')) ?>" placeholder="z. B. Jahresprüfung Leitern"></label>
  <label>Gilt automatisch für Kategorie<select name="category"><option value="">keine (nur von Hand zugeordnet)</option>
<?php foreach ($categories as $cid => $cname): ?>    <option value="<?= $cid ?>"<?= (int) ($_POST['category'] ?? $tpl['category_id'] ?? 0) === $cid ? ' selected' : '' ?>><?= $h($cname) ?></option>
<?php endforeach ?>
  </select></label>
  <label>Frist in Monaten<input name="interval" type="number" min="1" max="120" required value="<?= $h((string) $v('interval_months', $_POST['interval'] ?? 12)) ?>"></label>
  <label class="check"><input type="checkbox" name="external" value="1"<?= ($_POST['external'] ?? $tpl['is_external'] ?? 0) ? ' checked' : '' ?>> Darf der Gerätewart nicht selbst prüfen (z. B. elektrisch, druckführend)</label>
  <label>Wer prüft dann?<input name="external_body" maxlength="120" value="<?= $h($v('external_body')) ?>" placeholder="z. B. Elektrofachkraft, Atemschutzwerkstatt, Hersteller"></label>
  <label>Prüfpunkte<textarea name="points" rows="8" placeholder="Ein Prüfpunkt je Zeile"><?= $h($v('points')) ?></textarea><small>Ein Prüfpunkt je Zeile. Jeder wird bei der Prüfung mit „in Ordnung“, „nicht in Ordnung“ oder „entfällt“ bewertet.</small></label>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="vorlagen.php<?= $tpl ? '?vorlage=' . $tpl['id'] : '' ?>">Abbrechen</a></p>
</form>
<?php if ($tpl): ?>
<form class="delete" method="post" onsubmit="return confirm('Vorlage löschen? Fälligkeiten dazu verschwinden, Protokolle bleiben.')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Vorlage löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
