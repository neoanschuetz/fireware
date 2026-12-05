<?php
// Fahrzeug aus einer JSON-Datei anlegen (Format und Anleitung für einen KI-Agenten: logic/tools/fahrzeug-import.md).
// Erst Vorschau, dann Import. Jeder angelegte Standort und jedes Gerät bekommt einen eigenen QR-Code.
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$guide = __DIR__ . '/../../../tools/fahrzeug-import.md';
if (isset($_GET['anleitung'])) {
    header('Content-Type: text/markdown; charset=utf-8');
    header('Content-Disposition: attachment; filename="fahrzeug-import.md"');
    readfile($guide);
    exit;
}
gw_need_write(); // ein Fahrzeug importieren legt an: nur mit Schreiben

// Prüft die Datei; gibt [Fehlerliste, Zusammenfassung] zurück
function check(mixed $d): array {
    $errors = [];
    if (!is_array($d)) return [['Das ist kein gültiges JSON.'], null];
    $str = fn(mixed $v): string => is_string($v) || is_int($v) || is_float($v) ? trim((string) $v) : ''; // Namen sind Text, keine Listen
    $name = $str($d['fahrzeug'] ?? '');
    if ($name === '') $errors[] = '„fahrzeug“ fehlt.';
    $q = db()->prepare('SELECT COUNT(*) FROM gw_locations WHERE parent_id IS NULL AND name = ?');
    $q->execute([$name]);
    if ($q->fetchColumn()) $errors[] = "Ein Fahrzeug „{$name}“ gibt es schon. Bitte anders benennen oder das vorhandene löschen.";
    $sides = $d['seiten'] ?? null;
    if (!is_array($sides) || !$sides) $errors[] = '„seiten“ fehlt oder ist leer.';
    $n = ['seiten' => 0, 'faecher' => 0, 'geraete' => 0];
    foreach (is_array($sides) ? $sides : [] as $si => $s) {
        $n['seiten']++;
        if (!is_array($s)) { $errors[] = 'Seite ' . ($si + 1) . ' ist kein Objekt mit „name“ und „faecher“.'; continue; }
        if ($str($s['name'] ?? '') === '') $errors[] = 'Seite ' . ($si + 1) . ' hat keinen Namen.';
        foreach ((array) ($s['faecher'] ?? []) as $fi => $f) {
            $n['faecher']++;
            if (!is_array($f) || $str($f['name'] ?? '') === '') { $errors[] = 'Ein Fach auf Seite ' . ($si + 1) . ' hat keinen Namen.'; continue; }
            if (isset($f['lage']) && !gw_area($f['lage'])) $errors[] = "„lage“ von Fach {$f['name']} braucht vier Zahlen [x, y, Breite, Höhe], einen Punkt [[x, y]] oder mindestens drei Ecken [[x, y], …].";
            foreach ((array) ($f['geraete'] ?? []) as $g) {
                if (!is_array($g) || $str($g['name'] ?? '') === '') { $errors[] = "Ein Gerät in Fach {$f['name']} hat keinen Namen."; continue; }
                $n['geraete'] += max(1, min(50, (int) ($g['anzahl'] ?? 1)));
            }
        }
    }
    return [$errors, $n];
}

$json = (string) ($_POST['json'] ?? '');
if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) $json = (string) file_get_contents($_FILES['file']['tmp_name']);
$data = $json !== '' ? json_decode($json, true) : null;
[$errors, $summary] = $json !== '' ? check($data) : [[], null];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import' && !$errors && $summary) {
    $withItems = !empty($_POST['items']);
    $db->beginTransaction();
    // Beschreibung „Fahrzeug“, „Seite“, „Fach“; lage = Bereich auf dem Foto der Seite in Prozent
    $add = function (?int $parent, string $description, string $name, int $sort, ?array $lage = null) use ($db): int {
        $area = gw_area($lage);
        $db->prepare('INSERT INTO gw_locations (parent_id, name, description, sort, area) VALUES (?, ?, ?, ?, ?)')->execute([$parent, $name, $description, $sort, $area ? json_encode($area) : null]);
        $id = (int) $db->lastInsertId();
        gw_assign_code('location', $id);
        return $id;
    };
    $vehicle = $add(null, 'Fahrzeug', trim($data['fahrzeug']), (int) $db->query("SELECT COALESCE(MAX(sort), 0) + 1 FROM gw_locations WHERE parent_id IS NULL")->fetchColumn());
    foreach ($data['seiten'] as $si => $s) {
        $side = $add($vehicle, 'Seite', trim($s['name']), $si + 1);
        foreach ((array) ($s['faecher'] ?? []) as $fi => $f) {
            $fach = $add($side, 'Fach', trim($f['name']), $fi + 1, $f['lage'] ?? null);
            if (!$withItems) continue;
            foreach ((array) ($f['geraete'] ?? []) as $g) {
                $cat = null;
                if (trim((string) ($g['kategorie'] ?? '')) !== '') {
                    $db->prepare('INSERT IGNORE INTO gw_categories (name) VALUES (?)')->execute([trim($g['kategorie'])]);
                    $q = $db->prepare('SELECT id FROM gw_categories WHERE name = ?');
                    $q->execute([trim($g['kategorie'])]);
                    $cat = (int) $q->fetchColumn();
                }
                for ($i = 0, $count = max(1, min(50, (int) ($g['anzahl'] ?? 1))); $i < $count; $i++) {
                    $db->prepare('INSERT INTO gw_items (name, category_id, location_id, manufacturer, serial, notes) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([trim($g['name']), $cat, $fach, trim((string) ($g['hersteller'] ?? '')), trim((string) ($g['seriennummer'] ?? '')), trim((string) ($g['notizen'] ?? ''))]);
                    $item = (int) $db->lastInsertId();
                    gw_assign_code('item', $item);
                    gw_attach_templates($item);
                }
            }
        }
    }
    $db->commit();
    gw_redirect(gw_explore($vehicle), 'Das Fahrzeug ist importiert. Etiketten gibt es unter QR-Etiketten.');
}

$title = 'Fahrzeug importieren';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php foreach ($errors as $e): ?><p class="error" role="alert"><?= $h($e) ?></p><?php endforeach ?>
<?php if ($summary && !$errors): ?>
<p class="lead">Vorschau: <?= $h($data['fahrzeug']) ?> mit <?= $summary['seiten'] ?> Seiten, <?= $summary['faecher'] ?> Fächern<?= $summary['geraete'] ? " und {$summary['geraete']} Geräten" : '' ?>.</p>
<ul class="tree">
<?php foreach ($data['seiten'] as $s): ?>  <li><?= $h($s['name']) ?><ul><?php foreach ((array) ($s['faecher'] ?? []) as $f): ?><li><?= $h($f['name']) ?><?php if (!empty($f['geraete'])): ?> <small class="muted"><?= $h(implode(', ', array_map(fn($g) => (($g['anzahl'] ?? 1) > 1 ? $g['anzahl'] . ' × ' : '') . $g['name'], $f['geraete']))) ?></small><?php endif ?></li><?php endforeach ?></ul></li>
<?php endforeach ?>
</ul>
<form method="post" class="form"><?= $token ?><input type="hidden" name="action" value="import"><input type="hidden" name="json" value="<?= $h($json) ?>">
<?php if ($summary['geraete']): ?>  <label class="check"><input type="checkbox" name="items" value="1" checked> Geräte mit anlegen</label><?php endif ?>
  <p class="actions"><button type="submit" class="cta">Importieren</button><a href="import.php">Andere Datei</a></p>
</form>
<?php else: ?>
<p>Neue Fahrzeuge lassen sich als Datei anlegen statt Fach für Fach. Die Datei kann ein KI-Agent nach der <a href="?anleitung">Bauanleitung</a> erzeugen (Beladeliste oder Fotos dazugeben).</p>
<form method="post" enctype="multipart/form-data" class="form wide"><?= $token ?><input type="hidden" name="action" value="preview">
  <label>JSON-Datei<input type="file" name="file" accept=".json,application/json"></label>
  <label>oder Inhalt einfügen<textarea name="json" rows="10" spellcheck="false" class="code"><?= $h($json) ?></textarea></label>
  <p><button type="submit" class="cta">Vorschau</button></p>
</form>
<details class="setup"><summary>Bauanleitung ansehen</summary><pre class="guide"><?= $h((string) file_get_contents($guide)) ?></pre></details>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
