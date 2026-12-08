<?php
// Die Anwendungen von FIREWARE. Jede erscheint unter „Start“ (mit 'icon' aus icons.php) und als ein Punkt in der Kopfzeile,
// wenn der Angemeldete die Berechtigung 'can' hat (Spalte roles.permissions, siehe logic/migrations/); 'can' => null: jeder Angemeldete.
// 'href' ist ihr Ordner ab pages/admin/ (fehlt er, führt „Start“ zum ersten Unterpunkt). 'can' darf eine Liste sein (eine davon reicht). 'pages' liefert ihre Unterpunkte (Pfad ab pages/admin/ => Name),
// die in der Kopfzeile als Menü aufklappen; eine Gruppe ist Pfad => [Name, [Pfad => Name]] wie in header.php,
// mit true als drittem Wert öffnet der Punkt in einem neuen Tab (auch ohne Unterpunkte: [Name, [], true]).
// 'navAs' ordnet Seiten ohne eigenen Unterpunkt einem zu.
// Eine neue Anwendung: Ordner unter pages/admin/ anlegen, hier eintragen, Seiten wie pages/admin/jugendfeuerwehr/index.php beginnen.
// Seiten abgeschalteter Bereiche (Admin › Bereiche, FW_AREAS in auth.php) fallen unten heraus; bleibt nichts, fehlt die Anwendung.
// Alles in einer Funktion: die Datei wird in den Seiten eingebunden, ihre Variablen dürfen dort nichts überschreiben.
return (function (): array {
$apps = [
    // Feuerwehr: Einsätze ('einsaetze'), Fahrzeuge als Mittelpunkt (Übersicht, Fahrtenbuch, Inventur, Einsätze, Dokumente, Website;
    // sehen und Fahrten eintragen alle Kameraden mit 'maengel', pflegen 'fahrzeuge'), Jugendfeuerwehr ('uebungen': Übungen, Videos)
    // Karte ('karte') und die Spiele (Sortierspiel mit 'spiel', aus mit der Inventur; 3D-Fahrzeugkunde MTW jeder Angemeldete)
    'feuerwehr' => [
        'name' => 'Feuerwehr',
        'icon' => 'siren',
        'text' => 'Einsätze, Fahrzeuge mit Fahrtenbuch, Karte, Jugendfeuerwehr und Sortierspiel',
        'can' => null,
        'pages' => fn() => (auth_can('einsaetze') ? ['einsaetze/index.php' => 'Einsätze'] : [])
            + (auth_can(['fahrzeuge', 'maengel', 'einsaetze']) ? ['fahrzeuge/index.php' => 'Fahrzeuge'] : [])
            + (auth_can('karte') ? ['karte/index.php' => 'Karte'] : [])
            + (auth_can('uebungen') ? ['jugendfeuerwehr/index.php' => ['Jugendfeuerwehr', ['jugendfeuerwehr/index.php' => 'Übungen', 'jugendfeuerwehr/videos.php' => 'Videos']]] : [])
            + (auth_can('spiel') ? ['spiel/index.php' => ['Spiele', ['spiel/index.php' => 'Sortierspiel', 'spiel/mtw.php' => 'Fahrzeugkunde MTW (3D)']]]
                : ['spiel/mtw.php' => 'Fahrzeugkunde MTW (3D)']),
        'navAs' => ['einsaetze/einsatz.php' => 'einsaetze/index.php', 'einsaetze/pdf.php' => 'einsaetze/index.php',
            'fahrzeuge/fahrzeug.php' => 'fahrzeuge/index.php', 'fahrzeuge/fahrt.php' => 'fahrzeuge/index.php', 'fahrzeuge/ausfall.php' => 'fahrzeuge/index.php', 'fahrzeuge/bild.php' => 'fahrzeuge/index.php',
            'jugendfeuerwehr/datei.php' => 'jugendfeuerwehr/index.php', 'spiel/mtw-foto.php' => 'spiel/mtw.php', 'spiel/spiel.php' => 'spiel/index.php', 'karte/objekt.php' => 'karte/index.php', 'karte/art.php' => 'karte/index.php', 'karte/ebene.php' => 'karte/index.php', 'karte/filter.php' => 'karte/index.php', 'karte/foto.php' => 'karte/index.php'],
    ],
    // Verwaltung: Inhalte (Textseiten 'inhalte', Galerie 'galerie', Dokumente 'dokumente'), Termine ('termine'), Stammtisch ('stammtisch':
    // Lesen = sehen und sich selbst als Wirt eintragen, Schreiben = verwalten), Kasse ('kasse') und Mitglieder
    // ('mitglieder', 'personal', Jugendwart mit 'jugend' nur Kinder und Jugend). Jeder sieht die Unterpunkte, für die er das Recht hat.
    // Die Übungs-/Einsatzliste ist ein PDF (neuer Tab): alle drei für den Dienst, der Jugendwart nur die der Jugend.
    // Unterschrieben wird in Akte und Inventur (dokumente/ausgabe, rueckgabe, unterschreiben.php als Fenster); diese prüfen ihre Rechte selbst.
    'verwaltung' => [
        'name' => 'Verwaltung',
        'icon' => 'folder',
        'text' => 'Mitglieder, Termine, Stammtisch, Kasse, Textseiten, Galerie und Dokumente',
        'can' => ['inhalte', 'galerie', 'dokumente', 'termine', 'stammtisch', 'mitglieder', 'personal', 'jugend', 'kasse'],
        'pages' => function () {
            $content = (auth_can('inhalte') ? ['inhalte/index.php' => 'Textseiten'] : []) + (auth_can('galerie') ? ['galerie/index.php' => 'Galerie'] : [])
                + (auth_can('dokumente') ? ['dokumente/index.php' => 'Dokumente'] : []);
            $members = ['mitglieder/liste.php' => 'Kartei', 'mitglieder/auswertung.php' => 'Auswertungen'] + (auth_can('personal') ? [
                'mitglieder/anwesenheit.php' => ['Übungs-/Einsatzliste', ['mitglieder/anwesenheit.php?gruppe=jugend' => ['Jugend', [], true],
                    'mitglieder/anwesenheit.php?gruppe=aktiv' => ['Aktiver Dienst', [], true], 'mitglieder/anwesenheit.php?gruppe=gemeinsam' => ['Gemeinsam', [], true]], true],
                'mitglieder/kataloge.php' => 'Kataloge',
            ] : (auth_can('jugend') ? ['mitglieder/anwesenheit.php' => ['Übungs-/Einsatzliste Jugend', [], true]] : []));
            return (auth_can(['mitglieder', 'personal', 'jugend']) ? ['mitglieder/liste.php' => ['Mitglieder', $members]] : [])
                + (auth_can('termine') ? ['termine/index.php' => 'Termine'] : [])
                + (auth_can('stammtisch') ? ['stammtisch/index.php' => 'Stammtisch'] : [])
                + (auth_can('kasse') ? ['kasse/index.php' => ['Kasse', ['kasse/index.php' => 'Kassenbuch', 'kasse/eingereicht.php' => 'Eingereichte Rechnungen', 'kasse/beitraege.php' => 'Mitgliedsbeiträge']
                    // Werkzeuge nur mit Schreibrecht: wer nur lesen darf, sieht sie gar nicht
                    + (auth_can_write('kasse') ? ['kasse/kontoauszug.php' => 'Kontoauszug einlesen', 'kasse/regeln.php' => 'Regeln für Kontoauszüge'] : []) + ['kasse/pruefung.php' => 'Kassenprüfung']
                    + (auth_can_write('kasse') ? ['kasse/einrichtung.php' => 'Konten und Einstellungen'] : [])]] : [])
                + ($content ? [array_key_first($content) => ['Inhalte', $content]] : []);
        },
        'navAs' => ['mitglieder/person.php' => 'mitglieder/liste.php', 'mitglieder/eintrag.php' => 'mitglieder/liste.php', 'termine/termin.php' => 'termine/index.php',
            'stammtisch/termin.php' => 'stammtisch/index.php', 'stammtisch/wirt.php' => 'stammtisch/index.php', 'stammtisch/selbst.php' => 'stammtisch/index.php',
            'inhalte/seite.php' => 'inhalte/index.php', 'galerie/bild.php' => 'galerie/index.php', 'galerie/waehlen.php' => 'galerie/index.php', 'galerie/album.php' => 'galerie/index.php',
            'dokumente/bearbeiten.php' => 'dokumente/index.php', 'dokumente/kategorien.php' => 'dokumente/index.php', 'dokumente/vorlagen.php' => 'dokumente/index.php',
            'dokumente/ungueltig.php' => 'dokumente/index.php', 'dokumente/unterschreiben.php' => 'dokumente/index.php',
            'kasse/buchung.php' => 'kasse/index.php', 'kasse/abschluss.php' => 'kasse/index.php', 'kasse/export.php' => 'kasse/index.php',
            'kasse/zahlung.php' => 'kasse/beitraege.php', 'kasse/beitrag.php' => 'kasse/beitraege.php', 'kasse/lastschrift.php' => 'kasse/beitraege.php',
            'kasse/konto.php' => 'kasse/einrichtung.php', 'kasse/kategorie.php' => 'kasse/einrichtung.php', 'kasse/vorgaben.php' => 'kasse/einrichtung.php'],
    ],
    // Ordner heißt weiter geraete/: die Adressen stehen auf den gedruckten QR-Etiketten
    'geraete' => [
        'name' => 'Inventur',
        'icon' => 'package',
        'text' => 'Geräte, Prüfungen, Mängel und Inventuren',
        'href' => 'geraete/',
        'can' => 'maengel',
        'pages' => fn() => ['geraete/index.php' => 'Übersicht', 'geraete/scan.php' => 'Scannen'] + (auth_can('geraete') ? [
            'geraete/liste.php' => ['Geräte', ['geraete/liste.php' => 'Geräte und Standorte', 'geraete/maengel.php' => 'Mängel', 'geraete/ils.php' => 'ILS-Meldungen']
                + (auth_can_write('geraete') ? ['geraete/codes.php' => 'QR-Etiketten', 'geraete/etikett.php' => 'Etiketten tauschen', 'geraete/import.php' => 'Fahrzeug importieren'] : [])],
            'geraete/faellig.php' => ['Prüfungen', ['geraete/faellig.php' => 'Fällige Prüfungen'] + (auth_can_write('geraete') ? ['geraete/durchfuehren.php?neu' => 'Prüfen'] : []) + ['geraete/pruefungen.php' => 'Protokolle', 'geraete/vorlagen.php' => 'Prüfvorlagen']],
            'geraete/inventur.php' => ['Inventuren', ['geraete/inventur.php' => 'Alle Inventuren'] + (auth_can_write('geraete') ? ['geraete/inventur.php?neu' => 'Neue Inventur'] : [])],
        ] : []),
        'navAs' => ['geraete/geraet.php' => 'geraete/liste.php', 'geraete/orte.php' => 'geraete/liste.php',
'geraete/pruefung.php' => 'geraete/pruefungen.php', 'geraete/durchfuehren.php' => 'geraete/faellig.php', 'geraete/protokoll.php' => 'geraete/pruefungen.php'],
    ],
    // Benutzerverwaltung und Einstellungen. Alle Erinnerungen stellt der Admin ein; die der Inventur sieht auch der Gerätewart
    'admin' => [
        'name' => 'Admin',
        'icon' => 'settings',
        'text' => 'Benutzer, Rollen, Einstellungen und Importe',
        // Importe (Altdaten über Datei oder MCP, logic/import.php) sieht, wer das Recht für mindestens einen Bereich hat
        'can' => ['benutzer', 'geraete', 'mitglieder', 'personal', 'einsaetze', 'fahrzeuge', 'termine'],
        'pages' => fn() => (auth_can('benutzer') ? ['benutzer.php' => 'Benutzer', 'rollen.php' => 'Rollen'] : []) + (auth_can_write('benutzer') ? ['bereiche.php' => 'Bereiche', 'protokoll.php' => 'Protokoll'] : [])
            + (auth_can_write(fw_area_on('inventur') ? 'geraete' : 'benutzer') ? ['einstellungen.php' => 'Einstellungen'] : []) // Inventur aus: nur der Admin
            + (auth_can_write(['mitglieder', 'personal', 'geraete', 'einsaetze', 'fahrzeuge', 'termine']) ? ['importe/index.php' => 'Importe'] : []),
    ],
];
if (!function_exists('fw_nav_filter')) {
    function fw_nav_filter(array $pages): array {
        $out = [];
        foreach ($pages as $path => $entry) {
            if (!fw_page_on($path)) continue;
            if (is_array($entry) && $entry[1]) {
                $entry[1] = fw_nav_filter($entry[1]);
                if (!$entry[1]) continue;
            }
            $out[$path] = $entry;
        }
        return $out;
    }
}
// Beschreibung auf der Startseite ohne abgeschaltete Bereiche („Mitglieder, Termine, Kasse …“ → „Mitglieder, Termine …“)
// und ohne das, was die Rolle nicht sieht (Vorstand ohne Kasse: kein „Kasse“); bleibt nichts übrig, stehen dort die sichtbaren Unterpunkte
$offNames = array_map(fn($k) => FW_AREAS[$k][0], fw_areas_off());
$join = fn(array $parts) => count($parts) > 1 ? implode(', ', array_slice($parts, 0, -1)) . ' und ' . end($parts) : (string) ($parts[0] ?? '');
$names = function (array $pages) use (&$names): array {
    $out = [];
    foreach ($pages as $entry) $out = array_merge($out, is_array($entry) ? [$entry[0], ...$names($entry[1])] : [$entry]);
    return $out;
};
foreach ($apps as &$a) {
    $pages = $a['pages'];
    $a['pages'] = fn() => fw_nav_filter($pages());
    $visible = $names($a['pages']());
    $parts = array_filter(preg_split('/, | und /', $a['text']), fn($p) => !array_filter($offNames, fn($n) => str_starts_with($p, $n))
        && array_filter($visible, fn($n) => mb_stripos($n, strtok($p, ' ')) === 0));
    $a['text'] = $join(array_values($parts ?: $visible));
}
unset($a);
return $apps;
})();
