<?php
// Prüfvorlagen und Gerätetypen (Tabelle gw_categories) als Explorer (fw_explorer): links Prüfvorlagen und Gerätetypen, in der Mitte
// die Liste, rechts die gewählte (?vorlage=… bzw. ?kat=…). Eine Vorlage anlegen (?anlegen, ?kopie=… als Kopie) und bearbeiten (?id=…)
// geht auf einer eigenen Seite (Vorschau der Prüfpunkte), einen Gerätetyp anlegen und umbenennen als Fenster (?kategorie=neu|…).
// „Gilt für“ einer Vorlage: Gerätetypen (neue Geräte des Typs bekommen die Prüfung automatisch), einzelne Geräte und Fahrzeuge bzw.
// Standorte (dort wird der Standort samt Beladung geprüft); daraus werden die Fälligkeiten abgeglichen (gw_sync_template).
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$copyOf = isset($_GET['kopie']) ? (int) $_GET['kopie'] : null;
$tpl = $source = null;
foreach (['tpl' => $id, 'source' => $copyOf] as $var => $tid) {
    if (!$tid) continue;
    $q = $db->prepare('SELECT * FROM gw_templates WHERE id = ?');
    $q->execute([$tid]);
    $$var = $q->fetch() ?: null;
    if (!$$var) { http_response_code(404); exit('Diese Vorlage gibt es nicht.'); }
}
$catEdit = isset($_GET['kategorie']) ? ($_GET['kategorie'] === 'neu' ? 0 : (int) $_GET['kategorie']) : null;
$mode = $tpl ? 'edit' : (isset($_GET['anlegen']) || $source ? 'new' : ($catEdit !== null ? 'category' : 'list'));
if ($mode !== 'list') gw_need_write(); // Vorlagen und Gerätetypen ändern nur mit Schreiben
$write = gw_full(true);
$error = null;
$categories = gw_categories();
// Fahrzeuge der Inventur stehen bei „Gilt für“ immer zur Wahl, andere Standorte, sobald sie gewählt sind
$vehiclePlaces = array_values(array_filter(array_map('intval', $db->query('SELECT location_id FROM fz_vehicles WHERE location_id IS NOT NULL AND archived = 0 ORDER BY sort, short')
    ->fetchAll(PDO::FETCH_COLUMN)), fn($l) => isset(gw_locations()[$l])));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save' && in_array($mode, ['new', 'edit'], true)) {
        $f = [
            'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120),
            'interval_months' => (int) ($_POST['interval'] ?? 0),
            'is_external' => empty($_POST['external']) ? 0 : 1,
            'external_body' => mb_substr(trim((string) ($_POST['external_body'] ?? '')), 0, 120),
            'points' => trim(str_replace("\r\n", "\n", (string) ($_POST['points'] ?? ''))),
        ];
        $cats = array_values(array_intersect(array_map('intval', (array) ($_POST['categories'] ?? [])), array_keys($categories)));
        $places = array_values(array_intersect(array_map('intval', (array) ($_POST['locations'] ?? [])), array_keys(gw_locations())));
        $items = array_map('intval', (array) ($_POST['items'] ?? []));
        $newCat = mb_substr(trim((string) ($_POST['new_category'] ?? '')), 0, 80);
        if ($f['name'] === '') $error = 'Bitte einen Namen eingeben.';
        elseif ($f['interval_months'] < 1 || $f['interval_months'] > 120) $error = 'Die Frist muss zwischen 1 und 120 Monaten liegen.';
        elseif ($f['is_external'] && $f['external_body'] === '') $error = 'Bitte angeben, wer diese Prüfung durchführt.';
        elseif (!gw_points($f['points'])) $error = 'Bitte mindestens einen Prüfpunkt eintragen.';
        else {
            $db->beginTransaction();
            if ($newCat !== '') {
                $db->prepare('INSERT IGNORE INTO gw_categories (name) VALUES (?)')->execute([$newCat]);
                $q = $db->prepare('SELECT id FROM gw_categories WHERE name = ?');
                $q->execute([$newCat]);
                $cats[] = (int) $q->fetchColumn();
            }
            if ($mode === 'new') {
                $db->prepare('INSERT INTO gw_templates (name, interval_months, is_external, external_body, points) VALUES (?, ?, ?, ?, ?)')->execute(array_values($f));
                $id = (int) $db->lastInsertId();
            } else {
                $db->prepare('UPDATE gw_templates SET name = ?, interval_months = ?, is_external = ?, external_body = ?, points = ? WHERE id = ?')->execute([...array_values($f), $id]);
            }
            // „Gilt für“ ersetzen, dann die Fälligkeiten abgleichen (bleibt etwas gewählt, bleibt seine Fälligkeit)
            $db->prepare('DELETE FROM gw_template_targets WHERE template_id = ?')->execute([$id]);
            $ins = fn(string $col, array $ids) => array_map(fn($v) => $db->prepare("INSERT IGNORE INTO gw_template_targets (template_id, $col) VALUES (?, ?)")->execute([$id, $v]), array_unique($ids));
            $ins('category_id', $cats);
            $ins('location_id', $places);
            $q = $db->prepare('SELECT id FROM gw_items WHERE id = ?');
            $ins('item_id', array_filter($items, function ($i) use ($q) { $q->execute([$i]); return (bool) $q->fetchColumn(); }));
            gw_sync_template($id);
            $db->commit();
            gw_redirect("vorlagen.php?vorlage=$id", "Die Vorlage {$f['name']} ist gespeichert.");
        }
    } elseif ($action === 'delete' && $tpl) {
        $db->prepare('DELETE FROM gw_templates WHERE id = ?')->execute([$id]);
        gw_redirect('vorlagen.php', "Die Vorlage {$tpl['name']} ist gelöscht. Ihre Berichte bleiben erhalten.");
    } elseif ($action === 'category-add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name !== '') $db->prepare('INSERT IGNORE INTO gw_categories (name) VALUES (?)')->execute([$name]);
        gw_redirect('vorlagen.php?ansicht=kategorien', $name !== '' ? "Der Gerätetyp $name ist angelegt." : null);
    } elseif ($action === 'category-rename') {
        $name = trim((string) ($_POST['name'] ?? ''));
        try {
            if ($name !== '') $db->prepare('UPDATE gw_categories SET name = ? WHERE id = ?')->execute([$name, (int) ($_POST['id'] ?? 0)]);
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            gw_redirect('vorlagen.php?ansicht=kategorien', 'Diesen Gerätetyp gibt es schon.');
        }
        gw_redirect('vorlagen.php?kat=' . (int) ($_POST['id'] ?? 0), 'Umbenannt.');
    } elseif ($action === 'category-delete') {
        $cid = (int) ($_POST['id'] ?? 0);
        $affected = $db->prepare('SELECT DISTINCT template_id FROM gw_template_targets WHERE category_id = ?');
        $affected->execute([$cid]);
        $tpls = $affected->fetchAll(PDO::FETCH_COLUMN);
        $db->prepare('DELETE FROM gw_categories WHERE id = ?')->execute([$cid]);
        foreach ($tpls as $t) gw_sync_template((int) $t);
        gw_redirect('vorlagen.php?ansicht=kategorien', 'Der Gerätetyp ist gelöscht; seine Geräte haben jetzt keinen.');
    }
    http_response_code(422);
}

$flash = gw_flash();
if ($mode === 'list') {
    $list = $db->query('SELECT t.*, (SELECT COUNT(*) FROM gw_item_templates x WHERE x.template_id = t.id) AS items, (SELECT COUNT(*) FROM gw_location_templates y WHERE y.template_id = t.id) AS places
        FROM gw_templates t ORDER BY t.name')->fetchAll();
    $targets = gw_targets();
    $empty = ['category' => [], 'item' => [], 'location' => []];
    $catCount = array_map('intval', $db->query('SELECT category_id, COUNT(*) FROM gw_items WHERE category_id IS NOT NULL AND status <> "ausgemustert" GROUP BY category_id')->fetchAll(PDO::FETCH_KEY_PAIR));
    $view = ($_GET['ansicht'] ?? '') === 'kategorien' || isset($_GET['kat']) ? 'kategorien' : 'vorlagen';
    $selTpl = null;
    foreach ($list as $t) if ((int) $t['id'] === (int) ($_GET['vorlage'] ?? 0)) $selTpl = $t;
    $selCat = isset($_GET['kat'], $categories[(int) $_GET['kat']]) ? (int) $_GET['kat'] : null;
    $title = $selTpl ? $selTpl['name'] : ($selCat ? $categories[$selCat] : 'Prüfvorlagen');
    $bare = true;
    require __DIR__ . '/../../../admin.php';
    $count = fn(array $t) => implode(' · ', array_filter([$t['items'] ? $t['items'] . ' Gerät' . ($t['items'] == 1 ? '' : 'e') : '', $t['places'] ? $t['places'] . ($t['places'] == 1 ? ' Standort' : ' Standorte') : ''])) ?: 'noch nichts';
    $tools = [];
    $detail = null;
    if ($selTpl) {
        $tg = $targets[$selTpl['id']] ?? $empty;
        if ($write) {
            $tools[] = ['edit', 'Bearbeiten', "vorlagen.php?id={$selTpl['id']}"];
            $tools[] = ['copy', 'Kopieren', "vorlagen.php?kopie={$selTpl['id']}"];
        }
        $points = gw_points($selTpl['points']);
        $detail = ['title' => $selTpl['name'], 'back' => 'vorlagen.php', 'html' => '<dl><dt>Frist</dt><dd>alle ' . (int) $selTpl['interval_months'] . ' Monate</dd>'
            . '<dt>Prüft</dt><dd>' . ($selTpl['is_external'] ? '<span class="extern">extern: ' . $h($selTpl['external_body']) . '</span>' : 'Gerätewart') . '</dd>'
            . ($tg['category'] ? '<dt>Gerätetypen</dt><dd>' . $h(implode(', ', $tg['category'])) . '</dd>' : '')
            . ($tg['location'] ? '<dt>Standorte</dt><dd>' . $h(implode(', ', $tg['location'])) . ' <small class="muted">samt Beladung</small></dd>' : '')
            . ($tg['item'] ? '<dt>Einzelne Geräte</dt><dd>' . $h(implode(', ', $tg['item'])) . '</dd>' : '')
            . '<dt>Gilt zusammen für</dt><dd>' . $h($count($selTpl)) . '</dd></dl>'
            . '<h2>Prüfpunkte</h2><ul class="mini">' . implode('', array_map(fn($pt) => isset($pt['head']) ? '<li class="head"><strong>' . $h($pt['text']) . '</strong></li>'
                : '<li><span>' . $h($pt['text']) . '</span>' . (isset($pt['hint']) ? '<small>' . $h($pt['hint']) . '</small>' : '') . '</li>', $points)) . '</ul>'];
    } elseif ($selCat) {
        if ($write) $tools[] = ['edit', 'Umbenennen / Löschen', "vorlagen.php?kategorie=$selCat", false, true];
        $usedBy = array_filter($list, fn($t) => isset(($targets[$t['id']] ?? $empty)['category'][$selCat]));
        $detail = ['title' => $categories[$selCat], 'back' => 'vorlagen.php?ansicht=kategorien', 'html' => '<dl><dt>Geräte</dt><dd><a href="liste.php?q=' . rawurlencode($categories[$selCat]) . '">' . ($catCount[$selCat] ?? 0) . '</a></dd></dl>'
            . '<h2>Prüfungen</h2>' . ($usedBy ? '<ul class="mini">' . implode('', array_map(fn($t) => '<li><a href="vorlagen.php?vorlage=' . $t['id'] . '">' . $h($t['name']) . '</a><span>alle ' . (int) $t['interval_months'] . ' Monate</span></li>', $usedBy)) . '</ul>'
                : '<p class="muted">Noch keine Prüfvorlage gilt für diesen Gerätetyp.</p>')];
    }
    if ($write) {
        $tools[] = ['plus', 'Neue Vorlage', 'vorlagen.php?anlegen'];
        $tools[] = ['folder-plus', 'Neuer Gerätetyp', 'vorlagen.php?kategorie=neu', false, true];
    }
    $items = $view === 'kategorien'
        ? array_map(fn($cid) => [$categories[$cid], "vorlagen.php?kat=$cid", 'folder', 'meta' => ($catCount[$cid] ?? 0) . ' Geräte', 'selected' => $selCat === $cid], array_keys($categories))
        : array_map(fn($t) => [$t['name'], "vorlagen.php?vorlage={$t['id']}", null, 'sub' => gw_targets_label($targets[$t['id']] ?? $empty),
            'meta' => $t['interval_months'] . ' Mon. · ' . $count($t), 'dot' => $t['is_external'] ? 'mangel' : '', 'dotTitle' => 'extern: ' . $t['external_body'],
            'selected' => $selTpl && (int) $selTpl['id'] === (int) $t['id']], $list);
    echo '<main class="page explorer-page">' . $topNav . fw_explorer([
        'tools' => $tools,
        'flash' => $flash,
        'tree' => ['label' => 'Vorlagen', 'items' => [
            ['Prüfvorlagen', 'vorlagen.php', 'print', 'count' => count($list), 'current' => $view === 'vorlagen'],
            ['Gerätetypen', 'vorlagen.php?ansicht=kategorien', 'folder', 'count' => count($categories), 'current' => $view === 'kategorien', 'sep' => true],
        ]],
        'list' => ['label' => 'Liste', 'title' => $view === 'kategorien' ? 'Gerätetypen' : 'Prüfvorlagen',
            'items' => $items, 'empty' => $view === 'kategorien' ? 'Noch keine Gerätetypen.' : 'Noch keine Vorlagen. Beispiel: „Sichtprüfung Schläuche“, gilt für den Gerätetyp Schläuche, alle 12 Monate.'],
        'detail' => $detail,
        'detailEmpty' => $view === 'kategorien' ? 'Gerätetyp wählen.' : 'Vorlage wählen.',
        'pane' => $detail ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
    ]) . '</main>';
    require __DIR__ . '/../../../footer.php';
    exit;
}
$title = ['new' => $source ? 'Prüfvorlage kopieren' : 'Neue Prüfvorlage', 'edit' => 'Prüfvorlage bearbeiten', 'category' => $catEdit ? 'Gerätetyp' : 'Neuer Gerätetyp'][$mode];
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
<form class="delete" method="post" data-confirm="Gerätetyp <?= $h($categories[$catEdit]) ?> löschen? Seine Geräte haben dann keinen, und Prüfungen, die über den Typ galten, fallen für sie weg."><?= $token ?><input type="hidden" name="id" value="<?= $catEdit ?>"><button type="submit" name="action" value="category-delete" class="ghost">Gerätetyp löschen</button></form>
<?php else: ?>
<form class="form" method="post"><?= $token ?><input type="hidden" name="action" value="category-add">
  <label>Name<input name="name" required maxlength="80" placeholder="z. B. Druckschlauch, Leiter, Atemschutzgerät" autofocus></label>
  <p class="actions"><button type="submit" class="cta">Anlegen</button><a href="vorlagen.php?ansicht=kategorien">Abbrechen</a></p>
</form>
<?php endif ?>
<?php else: ?>
<?php
$base0 = $tpl ?? $source;
$v = fn(string $k, $d = '') => $_POST[$k] ?? $base0[$k] ?? $d;
$tg = $tpl ? gw_targets($tpl['id']) : ['category' => [], 'item' => [], 'location' => []];
$selCats = $_POST ? array_map('intval', (array) ($_POST['categories'] ?? [])) : array_keys($tg['category']);
$selPlaces = $_POST ? array_map('intval', (array) ($_POST['locations'] ?? [])) : array_keys($tg['location']);
$selItems = $_POST ? array_map('intval', (array) ($_POST['items'] ?? [])) : array_keys($tg['item']);
// Alle Standorte als Baum (eingerückt), Fahrzeuge markiert; alle aktiven Geräte nach Standort (dazu einzeln gewählte, auch ausgemusterte)
$placeTree = [];
$walk = function (?int $parent, int $depth) use (&$walk, &$placeTree) {
    foreach (gw_children($parent) as $l) { $placeTree[] = [$l['id'], $l['name'], $depth]; $walk($l['id'], $depth + 1); }
};
$walk(null, 0);
$deviceList = $db->query("SELECT i.id, i.name, i.serial, i.location_id, c.name AS category FROM gw_items i LEFT JOIN gw_categories c ON c.id = i.category_id
    WHERE i.status <> 'ausgemustert' OR i.id IN (" . implode(',', array_merge([0], $selItems)) . ')')->fetchAll();
foreach ($deviceList as &$d) $d['where'] = gw_location_path($d['location_id']) ?: 'ohne Standort';
unset($d);
usort($deviceList, fn($a, $b) => [$a['where'], $a['name']] <=> [$b['where'], $b['name']]);
$pointsText = (string) $v('points', $source ? $source['points'] : "## Allgemein\n- ");
?>
<form class="form wide template-form" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Name<input name="name" required maxlength="120" value="<?= $h($_POST['name'] ?? ($source ? $source['name'] . ' (Kopie)' : ($tpl['name'] ?? ''))) ?>" placeholder="z. B. Jahresprüfung Leitern, Jahresprüfung TSF-W"<?= $tpl ? '' : ' autofocus' ?>></label>
  <div class="pair"><label>Frist in Monaten<input name="interval" type="number" min="1" max="120" required list="fristen" value="<?= $h((string) ($_POST['interval'] ?? $base0['interval_months'] ?? 12)) ?>"></label>
    <label>Wer prüft<select name="external"><option value="">der Gerätewart</option><option value="1"<?= ($_POST ? !empty($_POST['external']) : !empty($base0['is_external'])) ? ' selected' : '' ?>>eine externe Stelle</option></select></label></div>
  <datalist id="fristen"><option value="6"><option value="12"><option value="24"><option value="36"></datalist>
  <label class="for-external">Externe Stelle<input name="external_body" maxlength="120" value="<?= $h($v('external_body')) ?>" placeholder="z. B. Atemschutzwerkstatt, Elektrofachkraft, Hersteller"></label>

  <h2>Gilt für</h2>
  <fieldset class="chips"><legend>Gerätetypen <small>(neue Geräte dieses Typs bekommen die Prüfung automatisch)</small></legend>
<?php foreach ($categories as $cid => $cname): ?>    <label><input type="checkbox" name="categories[]" value="<?= $cid ?>"<?= in_array($cid, $selCats, true) ? ' checked' : '' ?>><?= $h($cname) ?></label>
<?php endforeach ?>
  </fieldset>
  <label>Neuer Gerätetyp<input name="new_category" maxlength="80" value="<?= $h((string) ($_POST['new_category'] ?? '')) ?>" placeholder="falls oben keiner passt, z. B. Druckschlauch"></label>
  <fieldset class="pick" data-pick><legend>Fahrzeuge und Standorte <small>(geprüft wird der Standort samt Beladung)</small> <span data-pick-count></span></legend>
    <input type="search" placeholder="Standort filtern" aria-label="Standorte filtern" data-pick-filter>
    <div class="pick-list">
<?php foreach ($placeTree as [$lid, $lname, $depth]): ?>      <label style="--d:<?= $depth ?>"><input type="checkbox" name="locations[]" value="<?= $lid ?>"<?= in_array($lid, $selPlaces, true) ? ' checked' : '' ?>><span><?= $h($lname) ?></span><?= in_array($lid, $vehiclePlaces, true) ? '<small>Fahrzeug</small>' : '' ?></label>
<?php endforeach ?>
    </div>
  </fieldset>
  <fieldset class="pick" data-pick><legend>Einzelne Geräte <small>(zusätzlich zu den Gerätetypen)</small> <span data-pick-count></span></legend>
    <input type="search" placeholder="Gerät filtern: Name, Seriennummer, Standort" aria-label="Geräte filtern" data-pick-filter>
    <div class="pick-list">
<?php foreach ($deviceList as $d): ?>      <label><input type="checkbox" name="items[]" value="<?= $d['id'] ?>"<?= in_array((int) $d['id'], $selItems, true) ? ' checked' : '' ?>><span><?= $h($d['name']) ?></span><small><?= $h(implode(' · ', array_filter([$d['serial'], $d['where']]))) ?></small></label>
<?php endforeach ?>
    </div>
  </fieldset>

  <h2>Prüfpunkte</h2>
  <div class="md-edit">
    <label>Markdown<textarea name="points" rows="16" spellcheck="true" data-points><?= $h($pointsText) ?></textarea>
      <small><code>## Bereifung</code> ist eine Zwischenüberschrift, jede andere Zeile ein Prüfpunkt (mit oder ohne <code>-</code>). <code>*kursiv*</code> am Zeilenende ist ein Hinweis, z. B. <code>- Profiltiefe *Soll 8 mm*</code>; beim Prüfen gibt es dazu ein Feld für den Ist-Wert.</small></label>
    <div class="md-preview"><span class="label">Vorschau</span><ul class="mini" data-preview>
<?php foreach (gw_points($pointsText) as $pt): ?>      <?= isset($pt['head']) ? '<li class="head"><strong>' . $h($pt['text']) . '</strong></li>' : '<li><span>' . $h($pt['text']) . '</span>' . (isset($pt['hint']) ? '<small>' . $h($pt['hint']) . '</small>' : '') . '</li>' ?>

<?php endforeach ?>
    </ul></div>
  </div>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="vorlagen.php<?= $tpl ? '?vorlage=' . $tpl['id'] : '' ?>">Abbrechen</a></p>
</form>
<?php if ($tpl): ?>
<form class="delete" method="post" data-confirm="Vorlage löschen? Fälligkeiten dazu verschwinden, Berichte bleiben."><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Vorlage löschen</button></form>
<?php endif ?>
<script src="<?= $base ?>logic/vorlage.js?v=<?= @filemtime(__DIR__ . '/../../../vorlage.js') ?: 1 ?>"></script>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
