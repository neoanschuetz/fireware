<?php
// Interaktives 3D-Modell eines Fahrzeugs mit der Beladung aus der Inventur. ?ort=… Standort im Fahrzeug, ?geraet=… Gerät:
// das Fach öffnet sich und blinkt. Das Modell selbst steht in logic/modelle/<slug>.html; hier kommen nur die Daten dazu.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$item = isset($_GET['geraet']) ? gw_item((int) $_GET['geraet']) : null;
if ($item && $item['status'] === 'ausgemustert') $item = null;
$place = $item ? $item['location_id'] : ((int) ($_GET['ort'] ?? 0) ?: null);
$model = gw_model($place);

if (!$model) {
    http_response_code(404);
    $title = '3D-Modell';
    require __DIR__ . '/../../../admin.php';
    echo '<p>Für diesen Standort gibt es kein 3D-Modell.</p><p><a class="cta" href="' . $h(gw_explore($place, $item['id'] ?? null)) . '">Zurück</a></p>';
    require __DIR__ . '/../../../footer.php';
    return;
}

// Jedes Gerät einzeln mit seinem Code (ID auf dem Etikett), mit allem, was im Fach darunter liegt. Nur aktuelle Geräte:
// ein ausgetauschtes ist ausgemustert und fällt heraus, sein Nachfolger steht am selben Platz.
$comps = [];
foreach ($model['faecher'] as $name => $loc) {
    $ids = implode(',', array_map('intval', gw_subtree($loc)));
    $rows = db()->query(sprintf("SELECT i.id, i.name, i.status, i.serial, k.code FROM gw_items i
        LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id
        WHERE i.status <> 'ausgemustert' AND i.location_id IN (%s) ORDER BY i.name, i.id", $ids))->fetchAll();
    // Codes der Fächer (und der Plätze darin): ein gescanntes Fach-Etikett öffnet das Fach
    $codes = db()->query(sprintf("SELECT code FROM gw_codes WHERE target = 'location' AND target_id IN (%s)", $ids))->fetchAll(PDO::FETCH_COLUMN);
    $comps[$name] = ['ort' => $loc, 'codes' => $codes, 'items' => array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'status' => $r['status'],
        'code' => (string) $r['code'], 'serial' => $r['serial']], $rows)];
}
$vendor = gw_root_rel() . 'logic/vendor/';
$data = [
    'vehicle' => gw_locations()[$model['root']]['name'],
    'comps' => $comps,
    'focus' => ['comp' => $model['fach'], 'item' => $item['name'] ?? null, 'id' => $item ? (int) $item['id'] : null],
    'links' => ['item' => 'liste.php?geraet=', 'place' => 'liste.php?ort=', 'back' => gw_explore($place ?? $model['root'], $item['id'] ?? null),
        'scanner' => gw_root_rel() . 'logic/scanner.js', 'jsqr' => $vendor . 'jsqr/jsQR.js'], // QR-Scanner der Inventur
    'status' => GW_STATUS,
];

$html = (string) file_get_contents(__DIR__ . "/../../../modelle/{$model['slug']}.html");
// three.js aus logic/vendor/ statt von unpkg.com (wie beim Spiel): kein Abruf bei fremden Servern
$html = str_replace(['https://unpkg.com/three@0.170.0/build/three.module.js', 'https://unpkg.com/three@0.170.0/examples/jsm/'], [$vendor . 'three.module.min.js', $vendor], $html);
$inject = '<script>window.FW = ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ";</script>\n";
header('Cache-Control: private, no-store');
$at = strpos($html, '<script type="importmap">');
echo $at === false ? $html : substr_replace($html, $inject, $at, 0); // kein preg_replace: \ und $ in Gerätenamen blieben sonst nicht heil
