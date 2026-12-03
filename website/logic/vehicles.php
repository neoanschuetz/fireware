<?php
// Die Fahrzeuge für Website, Menü, Übungs-/Einsatzliste und Akte. Gepflegt werden sie in FIREWARE (Anwendung Fahrzeuge,
// Tabellen fz_vehicles/fz_images, Bilder aus der Galerie gl_images); hier nur gelesen, ohne Anmeldung (die Website setzt keine Cookies).
// Schlüssel = slug (Adresse /fahrzeuge/<slug>.php). short: Kürzel, kind: Fahrzeugart, callsign: Kennung im Funk (null = keine),
// name: Fahrgestell, retired: archiviert, public: auf der Website, images: Name in der Galerie => Bildbeschreibung
// (assets/galerie/<name>.jpg und <name>-klein.jpg, das erste steht groß oben), credit: Bildquellen, die des ersten Bildes zuerst.
// Ohne Datenbank eine leere Liste, damit die Website trotzdem erscheint.
require_once __DIR__ . '/db.php';
if (!function_exists('vehicles')) {
    function vehicles(): array {
        static $out;
        if ($out !== null) return $out;
        try {
            $images = [];
            foreach (db()->query('SELECT f.vehicle_id, g.name, g.alt FROM fz_images f JOIN gl_images g ON g.name = f.image ORDER BY f.sort, g.name') as $i) $images[$i['vehicle_id']][$i['name']] = $i['alt'];
            $out = [];
            foreach (db()->query('SELECT * FROM fz_vehicles ORDER BY archived, sort, short') as $v) {
                $out[$v['slug']] = ['id' => $v['id'], 'short' => $v['short'], 'kind' => $v['kind'], 'callsign' => $v['callsign'] ?: null, 'name' => $v['chassis'],
                    'text' => $v['text'], 'retired' => (bool) $v['archived'], 'public' => (bool) $v['is_public'], 'images' => $images[$v['id']] ?? [],
                    'credit' => array_values(array_filter(array_map('trim', explode(',', $v['credit'])), 'strlen'))];
            }
        } catch (Throwable) {
            $out = [];
        }
        return $out;
    }
}
return vehicles();
