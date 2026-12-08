<?php
// Interaktives 3D-Modell eines Fahrzeugs mit der Beladung aus der Inventur. ?ort=… Standort im Fahrzeug, ?geraet=… Gerät:
// das Fach öffnet sich und blinkt. Das Modell selbst steht in logic/modelle/<slug>.html; hier kommen nur die Daten dazu.
// ?ort=…&export (Fahrzeug-Standort, Schreibrecht): das Modell mit offenen Fächern als .glb an den Standort übernehmen, die Fächer
// werden darin markiert; danach zeigt der Explorer es wie jedes hochgeladene 3D-Modell.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$item = isset($_GET['geraet']) ? gw_item((int) $_GET['geraet']) : null;
if ($item && $item['status'] === 'ausgemustert') $item = null;
$place = $item ? $item['location_id'] : ((int) ($_GET['ort'] ?? 0) ?: null);
$model = gw_model($place);
$export = isset($_GET['export']) && $model && $model['root'] === $place;
if ($export) gw_need_write();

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
if ($export) $data += ['export' => true, 'upload' => ['url' => "orte.php?id=$place", 'token' => auth_token(), 'back' => gw_explore($place) . '&ansicht=3d']];

$html = (string) file_get_contents(__DIR__ . "/../../../modelle/{$model['slug']}.html");
// three.js aus logic/vendor/ statt von unpkg.com (wie beim Spiel): kein Abruf bei fremden Servern
$html = str_replace(['https://unpkg.com/three@0.170.0/build/three.module.js', 'https://unpkg.com/three@0.170.0/examples/jsm/'], [$vendor . 'three.module.min.js', $vendor], $html);
$inject = '<script>window.FW = ' . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ";</script>\n";
// Gerätekonto: Sperre nach Leerlauf und Wach-Ping wie auf allen FIREWARE-Seiten (logic/seite.js); die Seite hat kein style.css, daher die Sperre hier gestylt
if ($user['device']) $inject .= '<meta name="fw-lock" content="' . (int) ($_SESSION['idle'] ?? AUTH_DEVICE_IDLE * 60) . '" data-lock="' . gw_root_rel() . 'admin/geraet.php" data-ping="' . gw_root_rel()
    . 'admin/ping.php" data-started="' . (int) ($_SESSION['started'] ?? time()) . '">'
    . '<style>.fw-lock{position:fixed;inset:0;z-index:9999;display:grid;place-items:center;background:#191e28;color:#fff;font:16px system-ui,sans-serif}.fw-lock-box{width:min(20rem,90vw);text-align:center}'
    . '.pin-dots{display:flex;justify-content:center;gap:.9rem;margin:.5rem 0 1.2rem}.pin-dots i{width:1rem;height:1rem;border:2px solid currentColor;border-radius:50%}.pin-dots i.on{background:currentColor}'
    . '.pin-pad{display:grid;grid-template-columns:repeat(3,1fr);gap:.7rem}.pin-pad button{aspect-ratio:1.4;border:1px solid #556;background:transparent;color:inherit;font:600 1.8rem system-ui;cursor:pointer}</style>'
    . '<script src="' . gw_root_rel() . 'logic/seite.js?v=' . (@filemtime(__DIR__ . '/../../../seite.js') ?: 1) . '"></script>' . "\n";
header('Cache-Control: private, no-store');
$at = strpos($html, '<script type="importmap">');
$html = $at === false ? $html : substr_replace($html, $inject, $at, 0); // kein preg_replace: \ und $ in Gerätenamen blieben sonst nicht heil
if ($export) $html = str_replace('</body>', <<<'HTML'
<div id="fwExport" style="position:fixed;inset:auto 1rem 1rem;z-index:99;padding:.8rem 1rem;background:#191e28;color:#fff;font:600 1rem system-ui">3D-Modell wird übernommen …</div>
<script type="module">
import { GLTFExporter } from 'three/addons/exporters/GLTFExporter.js';
const note = document.getElementById('fwExport'), FW = window.FW;
try {
  if (!window.FW_EXPORT) await new Promise(ok => addEventListener('fw-export', ok, { once: true }));
  const X = window.FW_EXPORT;
  X.prepare();
  const glb = await new GLTFExporter().parseAsync(X.vehicle, { binary: true, onlyVisible: true });
  const fd = new FormData();
  fd.append('token', FW.upload.token);
  fd.append('action', 'model-import');
  fd.append('model', new Blob([glb], { type: 'model/gltf-binary' }), 'modell.glb');
  fd.append('markers', JSON.stringify(X.markers));
  const r = await fetch(FW.upload.url, { method: 'POST', body: fd });
  if (!r.ok) throw new Error((await r.json().catch(() => ({}))).error || 'Fehler ' + r.status);
  location.href = FW.upload.back;
} catch (e) {
  note.textContent = 'Übernehmen hat nicht geklappt: ' + e.message;
}
</script>
</body>
HTML, $html);
echo $html;
