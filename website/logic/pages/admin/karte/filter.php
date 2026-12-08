<?php
// Einen gespeicherten Filter der Karte anlegen (?neu) oder bearbeiten und löschen (?id=…), als Fenster. Schreiben „Karte“.
// Arten, Bedingungen als Text (km_conds: je Zeile „Feld Vergleich Wert“), Umkreis und Anzahl (gelten in der Einsatzansicht ab dem
// Einsatzort), Felder für die Ergebnisliste, „im Einsatz gleich anwenden“. Felder in Bedingungen und Liste müssen in einer der Arten vorkommen.
require __DIR__ . '/../../../karte.php';
$user = auth_require('../../login.php', 'karte');
km_require_write();
$db = db();
$layers = km_layers();
$kinds = km_kinds();
$entry = null;
if (isset($_GET['id'])) {
    $q = $db->prepare('SELECT * FROM map_filters WHERE id = ?');
    $q->execute([(int) $_GET['id']]);
    $entry = $q->fetch() ?: null;
    if (!$entry || !isset(km_filters()[(int) $entry['id']])) { http_response_code(404); exit('Diesen Filter gibt es nicht.'); }
}
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $picked = array_values(array_intersect(array_map('intval', (array) ($_POST['kinds'] ?? [])), array_keys($kinds)));
    // Arten anderer (für mich unsichtbarer) Ebenen bleiben im Filter erhalten
    $hidden = $entry ? array_diff(array_map('intval', array_filter(explode(',', $entry['kinds']))), array_keys($kinds)) : [];
    $f = [
        'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80),
        'kinds' => implode(',', array_merge($picked, $hidden)),
        'conds' => trim(str_replace("\r", '', (string) ($_POST['conds'] ?? ''))),
        'radius' => ($r = (int) km_num($_POST['radius'] ?? '')) > 0 ? min($r, 50000) : null,
        'max_hits' => ($m = (int) km_num($_POST['max_hits'] ?? '')) > 0 ? min($m, 500) : null,
        'list_fields' => mb_substr(trim((string) ($_POST['list_fields'] ?? '')), 0, 300),
        'auto' => ($_POST['auto'] ?? '') === '1' ? 1 : 0,
        'sort' => max(-999, min(999, (int) ($_POST['sort'] ?? 0))),
    ];
    $parsed = km_conds($f['conds']);
    $known = array_keys(KM_SPECIAL);
    foreach ($picked as $id) foreach ($kinds[$id]['def'] as $d) $known[] = $d['key'];
    $unknown = array_diff(array_merge(array_column($parsed['conds'], 'field'), array_filter(array_map('km_key', explode(',', $f['list_fields'])), 'strlen')), $known);
    // Werte passend zum Feldtyp (in jeder gewählten Art, die das Feld hat; Name, Art, Ebene, Hinweis sind Text)
    $typeErrors = [];
    foreach ($parsed['conds'] as $c) {
        $defs = isset(KM_SPECIAL[$c['field']]) ? [['type' => 'text', 'options' => []]] : [];
        foreach ($picked as $id) foreach ($kinds[$id]['def'] as $d) if ($d['key'] === $c['field']) $defs[] = $d;
        foreach ($defs as $d) if ($msg = km_cond_check($c, $d)) { $typeErrors[] = $msg; break; }
    }
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $entry) {
        $db->prepare('DELETE FROM map_filters WHERE id = ?')->execute([$entry['id']]);
        km_go('index.php', "Der Filter „{$entry['name']}“ ist gelöscht.");
    } elseif ($f['name'] === '') $error = 'Bitte einen Namen eingeben, z. B. „Nächste Löschwasserstellen“.';
    elseif (!$picked) $error = 'Bitte mindestens eine Art wählen.';
    elseif ($parsed['errors']) $error = 'Bedingungen: ' . implode(' ', $parsed['errors']);
    elseif ($typeErrors) $error = 'Bedingungen: ' . implode(' ', array_unique($typeErrors));
    elseif ($unknown) $error = 'Diese Felder gibt es in den gewählten Arten nicht: ' . implode(', ', $unknown) . '. Möglich sind: ' . implode(', ', array_unique($known)) . '.';
    else {
        try {
            if ($entry) $db->prepare('UPDATE map_filters SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $entry['id']]);
            else $db->prepare('INSERT INTO map_filters (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
            km_go('index.php?gruppe=filter-' . ($entry['id'] ?? $db->lastInsertId()), $entry ? 'Gespeichert.' : "Der Filter „{$f['name']}“ ist angelegt.");
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Einen Filter mit diesem Namen gibt es schon.';
        }
    }
    http_response_code(422);
}
$title = $entry ? 'Filter bearbeiten' : 'Neuer Filter';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $entry[$k] ?? $default;
$chosen = $_SERVER['REQUEST_METHOD'] === 'POST' ? array_map('intval', (array) ($_POST['kinds'] ?? [])) : array_map('intval', array_filter(explode(',', (string) ($entry['kinds'] ?? ''))));
$fieldNames = [];
foreach ($kinds as $k) foreach ($k['def'] as $d) $fieldNames[$d['key']] = $d['label'];
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <div class="pair"><label>Name<input name="name" required maxlength="80" value="<?= $h((string) $v('name')) ?>" placeholder="z. B. Nächste Löschwasserstellen"></label>
    <label>Reihenfolge<input name="sort" type="number" min="-999" max="999" value="<?= $h((string) $v('sort', 0)) ?>"></label></div>
  <fieldset class="pick" data-pick><legend>Arten <span data-pick-count></span></legend>
    <input type="search" placeholder="Art filtern" aria-label="Arten filtern" data-pick-filter>
    <div class="pick-list">
<?php foreach ($layers as $l): foreach (array_filter($kinds, fn($k) => $k['layer_id'] === $l['id']) as $k): ?>      <label><input type="checkbox" name="kinds[]" value="<?= $k['id'] ?>"<?= in_array($k['id'], $chosen, true) ? ' checked' : '' ?>><span><?= $h($k['name']) ?></span><small><?= $h($l['name']) ?> · <?= KM_GEOMS[$k['geometry']] ?></small></label>
<?php endforeach; endforeach ?>
    </div>
  </fieldset>
  <label>Bedingungen <small>(je Zeile eine, alle müssen passen; leer = alle Objekte der Arten)</small><textarea name="conds" rows="4" spellcheck="false" placeholder="Zustand ≠ Außer Betrieb&#10;Ruhedruck ≥ 3&#10;Zuletzt geprüft älter als 12 Monate"><?= $h((string) $v('conds')) ?></textarea></label>
  <details class="map-help"><summary>Wie schreibe ich Bedingungen?</summary>
    <ul>
      <li>Vergleiche: <b>=</b>, <b>≠</b> (oder !=), <b>≥</b> (>=), <b>≤</b> (<=), <b>&gt;</b>, <b>&lt;</b>, <b>enthält</b>, <b>ist leer</b>, <b>ist nicht leer</b>, <b>älter als</b> / <b>jünger als</b> (bei Datum, z. B. „12 Monate“, „30 Tage“, „2 Jahre“; ohne Datum gilt „älter als“)</li>
      <li>Felder: Name, Art, Ebene, Hinweis<?= $fieldNames ? ', ' . $h(implode(', ', $fieldNames)) : '' ?></li>
      <li>≥, ≤, &gt;, &lt; vergleichen Zahlen und Daten (Datum als 31.12.2026).</li>
    </ul>
  </details>
  <div class="pair"><label>Umkreis im Einsatz <small>(m, leer = unbegrenzt)</small><input name="radius" inputmode="numeric" value="<?= $h((string) $v('radius')) ?>" placeholder="z. B. 500"></label>
    <label>Höchstens <small>(Treffer, die nächsten zuerst)</small><input name="max_hits" inputmode="numeric" value="<?= $h((string) $v('max_hits')) ?>" placeholder="z. B. 5"></label></div>
  <label>Felder in der Ergebnisliste <small>(mit Komma)</small><input name="list_fields" maxlength="300" value="<?= $h((string) $v('list_fields')) ?>" placeholder="z. B. Ruhedruck, Inhalt, Zustand"></label>
  <label class="check"><input type="checkbox" name="auto" value="1"<?= $v('auto') ? ' checked' : '' ?>> Im Einsatz gleich anwenden</label>
  <p class="actions"><button type="submit" class="cta"><?= $entry ? 'Speichern' : 'Anlegen' ?></button><a href="index.php">Abbrechen</a></p>
</form>
<?php if ($entry): ?>
<form class="delete" method="post" data-confirm="Filter „<?= $h($entry['name']) ?>“ löschen?"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>"><button type="submit" name="action" value="delete" class="ghost">Filter löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
