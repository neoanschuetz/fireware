<?php
// Karte als Explorer (fw_explorer, logic/karte.php): links Einsatz, Alle, die Filter und die Ebenen mit ihren Arten; in der Mitte die Karte
// (logic/karte.js) über der Liste; rechts das gewählte Objekt (?id=…) bzw. Ebene, Art oder Filter (?gruppe=ebene-N|art-N|filter-N).
// ?einsatz[=Einsatz-ID]: Einsatzansicht – Einsatzort setzen (Karte, Standort, Adresssuche, aus einem Einsatz), die Filter laufen ab dort.
// Dort lässt sich die Karte mit Fotos und Dokumenten der Objekte für ohne Netz ins Gerät laden (logic/ohnenetz.js, Service Worker sw.php).
// Recht „Karte“: Lesen = ansehen; Schreiben = Objekte anlegen (in die Karte tippen, objekt.php), Punkte ziehen, Linien/Flächen zeichnen
// (?zeichnen), Ebenen, Arten und Filter pflegen (ebene.php, art.php, filter.php, alle als Fenster). Den Startpunkt der Karte legt man unter Admin › Einstellungen fest.
require __DIR__ . '/../../../karte.php';
$user = auth_require('../../login.php', 'karte');
$write = auth_can_write('karte');
$layers = km_layers();
$kinds = km_kinds();
$objects = km_objects();
$filters = km_filters();
$files = km_files();

$einsatz = isset($_GET['einsatz']);
$incident = null;
if ($einsatz && (int) $_GET['einsatz'] && auth_can('einsaetze')) {
    $q = db()->prepare('SELECT id, date, keyword, place, lat, lng FROM ez_incidents WHERE id = ?');
    $q->execute([(int) $_GET['einsatz']]);
    if ($i = $q->fetch()) $incident = ['id' => (int) $i['id'], 'label' => date('d.m.Y', strtotime($i['date'])) . ' · ' . $i['keyword'], 'place' => $i['place'],
        'lat' => $i['lat'] === null ? null : (float) $i['lat'], 'lng' => $i['lng'] === null ? null : (float) $i['lng'], 'save' => auth_can_write('einsaetze')];
}
$group = $_GET['gruppe'] ?? 'alle';
[$gType, $gId] = array_pad(explode('-', $group, 2), 2, 0);
$gId = (int) $gId;
$selLayer = $gType === 'ebene' ? ($layers[$gId] ?? null) : null;
$selKind = $gType === 'art' ? ($kinds[$gId] ?? null) : null;
$selFilter = $gType === 'filter' ? ($filters[$gId] ?? null) : null;
if (!$selLayer && !$selKind && !$selFilter) $group = 'alle';
$inGroup = match (true) {
    $einsatz, $group === 'alle' => $objects,
    (bool) $selLayer => array_filter($objects, fn($o) => $kinds[$o['kind_id']]['layer_id'] === $selLayer['id']),
    (bool) $selKind => array_filter($objects, fn($o) => $o['kind_id'] === $selKind['id']),
    default => array_filter($objects, fn($o) => in_array($o['kind_id'], $selFilter['kinds'], true) && km_match($o, $selFilter['cond'])),
};
$sel = $objects[(int) ($_GET['id'] ?? 0)] ?? null;
$selK = $sel ? $kinds[$sel['kind_id']] : null;
$draw = $write && $sel && $selK['geometry'] !== 'point' && isset($_GET['zeichnen']);
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $sel ? $sel['label'] : ($einsatz ? 'Einsatz' : 'Karte');
$bare = true;
require __DIR__ . '/../../../admin.php';
$keep = $einsatz ? ['einsatz' => $incident['id'] ?? ''] : ['gruppe' => $group];
$url = fn(array $p = []) => 'index.php?' . http_build_query($p + $keep);
$chip = fn(array $k) => '<i class="map-chip ' . $k['geometry'] . '" style="--c:' . $h($k['color']) . '">' . ($k['geometry'] === 'point' ? $h($k['short']) : '') . '</i>';
$value = fn(array $o, array $f) => km_text($f, $o['vals'][$f['key']] ?? null);
$link = fn(array $o) => '<a href="' . $h($url(['id' => $o['id']])) . '">' . $h($o['label']) . '</a>';

$tools = $write ? [['plus', 'Neues Objekt', 'objekt.php?neu' . ($selKind ? "&art={$selKind['id']}" : '')]] : [];
$detail = null;
if ($sel) {
    $k = $selK;
    if ($write) {
        $tools[] = ['edit', 'Bearbeiten', "objekt.php?id={$sel['id']}", false, true];
        if ($k['geometry'] !== 'point' && !$draw) $tools[] = ['route', $k['geometry'] === 'line' ? 'Verlauf zeichnen' : 'Umriss zeichnen', $url(['id' => $sel['id'], 'zeichnen' => 1])];
    }
    $rows = '<dt>Art</dt><dd>' . $chip($k) . ' ' . $h($k['name']) . '</dd><dt>Ebene</dt><dd>' . $h($layers[$k['layer_id']]['name']) . '</dd>';
    foreach ($k['def'] as $f) {
        $v = $value($sel, $f);
        if ($v === '') continue;
        $rows .= '<dt>' . $h($f['label']) . '</dt><dd>' . ($f['type'] === 'verweis' && isset($objects[(int) $sel['vals'][$f['key']]]) ? $link($objects[(int) $sel['vals'][$f['key']]]) : $h($v)) . '</dd>';
    }
    if ($sel['geom'] && $k['geometry'] === 'line') $rows .= '<dt>Länge</dt><dd>ca. ' . km_meters(km_length($sel['geom'])) . '</dd>';
    if ($sel['geom'] && $k['geometry'] === 'area') $rows .= '<dt>Fläche</dt><dd>ca. ' . number_format(km_area($sel['geom']), 0, ',', '.') . ' m² · Umfang ' . km_meters(km_length($sel['geom'], true)) . '</dd>';
    if ($k['geometry'] === 'point' && $sel['lat'] !== null) $rows .= '<dt>Koordinaten</dt><dd>' . number_format($sel['lat'], 6, '.', '') . ', ' . number_format($sel['lng'], 6, '.', '') . '</dd>';
    // Verweise: Objekte, die auf dasselbe zeigen (z. B. Hydranten an derselben Leitung), und Objekte, die auf dieses zeigen
    $related = '';
    foreach ($k['def'] as $f) {
        if ($f['type'] !== 'verweis' || !($to = (int) ($sel['vals'][$f['key']] ?? 0)) || !isset($objects[$to])) continue;
        $same = array_filter($objects, fn($o) => $o['id'] !== $sel['id'] && (int) ($o['vals'][$f['key']] ?? 0) === $to);
        if ($same) $related .= '<h2>Ebenfalls an ' . $h($objects[$to]['label']) . '</h2><ul class="mini">' . implode('', array_map(fn($o) => '<li>' . $link($o) . '<span>' . $h($kinds[$o['kind_id']]['name']) . '</span></li>', $same)) . '</ul>';
    }
    $incoming = array_filter($objects, function ($o) use ($sel, $kinds) {
        foreach ($kinds[$o['kind_id']]['def'] as $f) if ($f['type'] === 'verweis' && (int) ($o['vals'][$f['key']] ?? 0) === $sel['id']) return true;
        return false;
    });
    if ($incoming) $related .= '<h2>Verweisen hierher</h2><ul class="mini">' . implode('', array_map(fn($o) => '<li>' . $link($o) . '<span>' . $h($kinds[$o['kind_id']]['name']) . '</span></li>', $incoming)) . '</ul>';
    $html = ($sel['photo'] && gw_photo_path($sel['photo']) ? '<a href="foto.php?id=' . $sel['id'] . '" target="_blank"><img class="map-photo" src="foto.php?id=' . $sel['id'] . '&amp;v=' . strtotime($sel['updated_at']) . '" alt="Foto: ' . $h($sel['label']) . '"></a>' : '')
        . ($draw ? '<p class="hint">In die Karte tippen setzt Punkte. Ein Tipp auf einen vorhandenen Punkt oder ein Objekt dockt dort an' . ($k['geometry'] === 'line' ? ' (Abzweig, Ring schließen)' : '') . '. Punkte lassen sich ziehen; langer Druck oder Rechtsklick löscht einen. „Neuer ' . ($k['geometry'] === 'line' ? 'Strang' : 'Umriss') . '“ beginnt den nächsten. Fertig: „Speichern“ in der Karte.</p>' : '')
        . ($sel['geom'] ? '' : '<p class="hint">Noch nicht gezeichnet.' . ($write ? ' „' . ($k['geometry'] === 'line' ? 'Verlauf' : 'Umriss') . ' zeichnen“ in der Werkzeugleiste.' : '') . '</p>')
        . '<dl>' . $rows . '</dl>'
        . ($sel['note'] !== '' ? '<h2>Hinweis</h2><p class="note">' . nl2br($h($sel['note'])) . '</p>' : '')
        . (isset($files[$sel['id']]) ? '<h2>Dokumente</h2><ul class="mini">' . implode('', array_map(fn($f) => '<li><a href="datei.php?id=' . $f['id'] . '">' . $h($f['title']) . '</a><span>'
            . strtoupper($h(pathinfo($f['file_name'], PATHINFO_EXTENSION))) . ' · ' . km_size($f['size']) . '</span></li>', $files[$sel['id']])) . '</ul>' : '')
        . ($sel['lat'] !== null ? '<p class="actions"><a class="cta" href="https://www.google.com/maps/dir/?api=1&amp;destination=' . $sel['lat'] . ',' . $sel['lng'] . '" target="_blank" rel="noopener">' . icon('route') . 'Navigation</a>'
            . '<a class="ghost" href="https://www.openstreetmap.org/?mlat=' . $sel['lat'] . '&amp;mlon=' . $sel['lng'] . '#map=18/' . $sel['lat'] . '/' . $sel['lng'] . '" target="_blank" rel="noopener">OpenStreetMap</a></p>' : '')
        . ($write && $k['geometry'] === 'point' ? '<p class="hint">Verschieben: den Marker in der Karte ziehen.</p>' : '')
        . $related;
    $detail = ['title' => $sel['label'], 'back' => $url(['inhalt' => 1]), 'html' => $html];
} elseif ($einsatz) {
    $detail = null;
} elseif ($selLayer) {
    if ($write) $tools[] = ['edit', 'Ebene bearbeiten', "ebene.php?id={$selLayer['id']}", false, true];
    $lk = array_filter($kinds, fn($k) => $k['layer_id'] === $selLayer['id']);
    $roles = array_intersect_key(roles(), array_flip(access_roles('ebene', $selLayer['id'])));
    $detail = ['title' => $selLayer['name'], 'back' => $url(['inhalt' => 1]), 'html' => '<dl><dt>Arten</dt><dd>' . ($lk ? implode(', ', array_map(fn($k) => $h($k['name']), $lk)) : '–') . '</dd>'
        . '<dt>Objekte</dt><dd>' . count($inGroup) . '</dd><dt>Sichtbar für</dt><dd>' . ($roles ? $h(implode(', ', $roles)) : 'alle mit Recht „Karte“') . '</dd></dl>'
        . ($write ? '<p class="actions"><a class="ghost" href="art.php?neu&amp;ebene=' . $selLayer['id'] . '">' . icon('plus') . 'Neue Art in dieser Ebene</a></p>' : '')];
} elseif ($selKind) {
    if ($write) $tools[] = ['edit', 'Art bearbeiten', "art.php?id={$selKind['id']}", false, true];
    $detail = ['title' => $selKind['name'], 'back' => $url(['inhalt' => 1]), 'html' => '<dl><dt>Ebene</dt><dd>' . $h($layers[$selKind['layer_id']]['name']) . '</dd><dt>Geometrie</dt><dd>' . $chip($selKind) . ' ' . KM_GEOMS[$selKind['geometry']] . '</dd>'
        . '<dt>Objekte</dt><dd>' . count($inGroup) . '</dd></dl><h2>Felder</h2>'
        . ($selKind['def'] ? '<ul class="mini">' . implode('', array_map(fn($f) => '<li><span>' . $h($f['label']) . '</span><span>' . KM_TYPES[$f['type']]
            . ($f['unit'] !== '' ? ' (' . $h($f['unit']) . ')' : '') . ($f['options'] ? ': ' . $h(implode(', ', $f['options'])) : '') . ($f['ref'] ? ' auf ' . $h(implode(', ', $f['ref'])) : '') . '</span></li>', $selKind['def'])) . '</ul>' : '<p class="muted">Keine eigenen Felder.</p>')];
} elseif ($selFilter) {
    if ($write) $tools[] = ['edit', 'Filter bearbeiten', "filter.php?id={$selFilter['id']}", false, true];
    $detail = ['title' => $selFilter['name'], 'back' => $url(['inhalt' => 1]), 'html' => '<dl><dt>Arten</dt><dd>' . ($selFilter['kinds'] ? implode(', ', array_map(fn($id) => $h($kinds[$id]['name']), $selFilter['kinds'])) : '–') . '</dd>'
        . '<dt>Bedingungen</dt><dd>' . ($selFilter['cond'] ? implode('<br>', array_map(fn($c) => $h($c['text']), $selFilter['cond'])) : 'keine') . '</dd>'
        . '<dt>Umkreis</dt><dd>' . ($selFilter['radius'] ? km_meters($selFilter['radius']) : '–') . '</dd><dt>Anzahl</dt><dd>' . ($selFilter['max_hits'] ?: '–') . '</dd>'
        . '<dt>Im Einsatz</dt><dd>' . ($selFilter['auto'] ? 'gleich angewandt' : 'zum Zuschalten') . '</dd><dt>Treffer</dt><dd>' . count($inGroup) . '</dd></dl>'
        . '<p class="hint">Umkreis und Anzahl gelten in der Einsatzansicht ab dem Einsatzort; hier stehen alle Treffer.</p>'
        . '<p class="actions"><a class="cta" href="index.php?einsatz=">' . icon('siren') . 'Zur Einsatzansicht</a></p>'];
}
$tools[] = ['pin', 'Mein Standort', '#standort'];
if (!$einsatz) $tools[] = ['install', 'Für ohne Netz speichern', 'index.php?einsatz=#ohne-netz'];

// Daten für logic/karte.js: alle sichtbaren Objekte (die Einsatzansicht sucht in allen), dazu welche in der Gruppe liegen
$show = function (array $o) use ($kinds) {
    $out = [];
    foreach (array_keys(KM_SPECIAL) as $key) $out[$key] = km_text(['type' => 'text'], km_get($o, $key)[0]);
    foreach ($kinds[$o['kind_id']]['def'] as $f) $out[$f['key']] = km_text($f, $o['vals'][$f['key']] ?? null);
    return $out;
};
$map = [
    'layers' => array_values(array_map(fn($l) => ['id' => $l['id'], 'name' => $l['name']], $layers)),
    'kinds' => array_map(fn($k) => ['id' => $k['id'], 'layer' => $k['layer_id'], 'name' => $k['name'], 'geometry' => $k['geometry'], 'short' => $k['short'], 'color' => $k['color'],
        'dashed' => $k['dashed'], 'def' => array_map(fn($f) => ['key' => $f['key'], 'label' => $f['label'], 'type' => $f['type']], $k['def'])], $kinds),
    'objects' => array_values(array_map(fn($o) => ['id' => $o['id'], 'kind' => $o['kind_id'], 'label' => $o['label'], 'geom' => $o['geom'], 'lat' => $o['lat'], 'lng' => $o['lng'],
        'vals' => $o['vals'], 'show' => $show($o), 'href' => $url(['id' => $o['id']]),
        'photo' => $o['photo'] && gw_photo_path($o['photo']) ? 'foto.php?id=' . $o['id'] . '&v=' . strtotime($o['updated_at']) : null,
        'files' => array_map(fn($f) => ['title' => $f['title'], 'url' => 'datei.php?id=' . $f['id'], 'type' => strtoupper(pathinfo($f['file_name'], PATHINFO_EXTENSION)), 'size' => km_size($f['size'])], $files[$o['id']] ?? [])], $objects)),
    'visible' => array_keys($inGroup),
    'filters' => array_values(array_map(fn($f) => ['id' => $f['id'], 'name' => $f['name'], 'kinds' => $f['kinds'], 'cond' => $f['cond'], 'radius' => $f['radius'],
        'max' => $f['max_hits'], 'fields' => $f['fields'], 'auto' => $f['auto']], $filters)),
    'selected' => $sel['id'] ?? null,
    'draw' => $draw ? $sel['id'] : null,
    'write' => $write,
    'einsatz' => $einsatz,
    'incident' => $incident,
    'add' => 'objekt.php?neu' . ($selKind && $selKind['geometry'] === 'point' ? "&art={$selKind['id']}" : ''),
    'back' => $url(['inhalt' => 1]),
    'token' => auth_token(),
    'home' => km_home(),
];

$tree = [['Einsatz', 'index.php?einsatz=', 'siren', 'current' => $einsatz], ['Alle', 'index.php', 'pin', 'count' => count($objects), 'current' => !$einsatz && $group === 'alle']];
$tree[] = ['Filter', $filters ? 'index.php?gruppe=filter-' . array_key_first($filters) : ($write ? 'filter.php?neu' : 'index.php'), 'search', 'sep' => true,
    'children' => array_merge(array_map(fn($f) => [$f['name'], "index.php?gruppe=filter-{$f['id']}", 'search', 'current' => !$einsatz && $group === "filter-{$f['id']}"], array_values($filters)),
        $write ? [['Neuer Filter', 'filter.php?neu', 'plus']] : [])];
foreach ($layers as $l) {
    $lk = array_filter($kinds, fn($k) => $k['layer_id'] === $l['id']);
    $tree[] = [$l['name'], "index.php?gruppe=ebene-{$l['id']}", 'folder', 'sep' => true, 'current' => !$einsatz && $group === "ebene-{$l['id']}",
        'count' => count(array_filter($objects, fn($o) => $kinds[$o['kind_id']]['layer_id'] === $l['id'])),
        'children' => array_merge(array_map(fn($k) => [$k['name'], "index.php?gruppe=art-{$k['id']}", 'shape', 'count' => count(array_filter($objects, fn($o) => $o['kind_id'] === $k['id'])),
            'current' => !$einsatz && $group === "art-{$k['id']}"], array_values($lk)), $write ? [['Neue Art', "art.php?neu&ebene={$l['id']}", 'plus']] : [])];
}
if ($write) $tree[] = ['Neue Ebene', 'ebene.php?neu', 'folder-plus', 'sep' => true];

$listTitle = $einsatz ? ($incident ? 'Einsatz ' . $incident['label'] : 'Einsatz') : ($selLayer['name'] ?? $selKind['name'] ?? $selFilter['name'] ?? 'Alle');
$entries = $einsatz ? [] : array_map(function ($o) use ($kinds, $chip, $url, $value, $selFilter, $sel, $h) {
    $k = $kinds[$o['kind_id']];
    $fields = $selFilter && $selFilter['fields'] ? array_values(array_filter(array_map(fn($key) => km_get($o, $key)[1] ? [$key, km_get($o, $key)] : null, $selFilter['fields']))) : [];
    $sub = $fields ? array_map(fn($x) => km_text($x[1][1], $x[1][0]), $fields) : array_slice(array_filter(array_map(fn($f) => $value($o, $f), $k['def']), 'strlen'), 0, 2);
    return [$o['label'], $url(['id' => $o['id']]), 'html' => $chip($k) . ' ' . $h($o['label']), 'sub' => implode(' · ', array_filter([$o['label'] !== $k['name'] ? $k['name'] : '', ...$sub], 'strlen')),
        'meta' => $o['geom'] ? '' : 'nicht gezeichnet', 'selected' => $sel && $sel['id'] === $o['id']];
}, array_values($inGroup));
?>
<link rel="stylesheet" href="<?= $base ?>logic/vendor/leaflet/leaflet.css">
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Karte', 'items' => $tree],
    'list' => ['label' => 'Objekte', 'title' => $listTitle,
        'html' => '<div class="map-canvas" data-map="' . $h(json_encode($map, JSON_UNESCAPED_UNICODE)) . '" aria-label="Karte"></div>' . ($einsatz ? '<section class="map-einsatz" data-einsatz aria-label="Einsatzansicht"></section>' : ''),
        'items' => $entries,
        'empty' => $einsatz ? '' : (!$layers ? ($write ? 'Zuerst links „Neue Ebene“ anlegen (z. B. Wasser), darin Arten (z. B. Unterflurhydrant), dann Objekte in die Karte setzen.' : 'Noch nichts auf der Karte.')
            : ($group === 'alle' ? ($write ? 'Noch keine Objekte. In die Karte tippen legt eins an.' : 'Noch nichts auf der Karte.') : 'Hier ist nichts.'))],
    'detail' => $detail,
    'detailEmpty' => $einsatz ? 'Ein Objekt in der Karte oder in den Ergebnissen wählen.' : 'Ein Objekt in der Karte oder der Liste wählen.' . ($write ? ' In die Karte tippen legt ein neues an.' : ''),
    // auf dem Handy: zeichnen, Einsatz und ?inhalt (Zurück aus einem Datenblatt) zeigen die Karte mit Liste
    'pane' => $draw || (($einsatz || isset($_GET['inhalt'])) && !$sel) ? 'list' : ($sel || $selLayer || $selKind || $selFilter ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list')),
]) ?>
</main>
<script src="<?= $base ?>logic/vendor/leaflet/leaflet.js?v=1.9.4" defer></script>
<script src="<?= $base ?>logic/karte.js?v=<?= @filemtime(__DIR__ . '/../../../karte.js') ?: 1 ?>" defer></script>
<?php if ($einsatz): ?><script src="<?= $base ?>logic/ohnenetz.js?v=<?= @filemtime(__DIR__ . '/../../../ohnenetz.js') ?: 1 ?>" defer></script>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
