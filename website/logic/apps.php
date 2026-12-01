<?php
// Die Anwendungen von FIREWARE. Jede erscheint unter „Start“ und als ein Punkt in der Kopfzeile,
// wenn der Angemeldete die Berechtigung 'can' hat (Spalte roles.permissions, siehe tools/schema.sql).
// 'href' ist ihr Ordner ab pages/admin/ (fehlt er, führt „Start“ zum ersten Unterpunkt). 'can' darf eine Liste sein (eine davon reicht). 'pages' liefert ihre Unterpunkte (Pfad ab pages/admin/ => Name),
// die in der Kopfzeile als Menü aufklappen; eine Gruppe ist Pfad => [Name, [Pfad => Name]] wie in header.php,
// mit true als drittem Wert öffnet der Punkt in einem neuen Tab (auch ohne Unterpunkte: [Name, [], true]).
// 'navAs' ordnet Seiten ohne eigenen Unterpunkt einem zu.
// Eine neue Anwendung: Ordner unter pages/admin/ anlegen, hier eintragen, Seiten wie pages/admin/jugendfeuerwehr/index.php beginnen.
return [
    // Ordner heißt weiter geraete/: die Adressen stehen auf den gedruckten QR-Etiketten
    'geraete' => [
        'name' => 'Inventur',
        'text' => 'Geräte, Prüfungen, Mängel und Inventuren',
        'href' => 'geraete/',
        'can' => 'maengel',
        'pages' => fn() => ['geraete/index.php' => 'Übersicht', 'geraete/scan.php' => 'Scannen'] + (auth_can('geraete') ? [
            'geraete/liste.php' => ['Geräte', ['geraete/liste.php' => 'Geräte und Standorte', 'geraete/maengel.php' => 'Mängel',
                'geraete/codes.php' => 'QR-Etiketten', 'geraete/import.php' => 'Fahrzeug importieren']],
            'geraete/faellig.php' => ['Prüfungen', ['geraete/faellig.php' => 'Offene Prüfungen', 'geraete/pruefungen.php' => 'Prüfprotokolle', 'geraete/vorlagen.php' => 'Prüfvorlagen']],
            'geraete/inventur.php' => ['Inventuren', ['geraete/inventur.php' => 'Alle Inventuren', 'geraete/inventur.php?neu' => 'Neue Inventur']],
        ] : []),
        'navAs' => ['geraete/geraet.php' => 'geraete/liste.php', 'geraete/orte.php' => 'geraete/liste.php',
'geraete/pruefung.php' => 'geraete/pruefungen.php'],
    ],
    'jugendfeuerwehr' => [
        'name' => 'Jugendfeuerwehr',
        'text' => 'Übungen und Lernvideos, intern oder öffentlich',
        'href' => 'jugendfeuerwehr/',
        'can' => 'uebungen',
        'pages' => fn() => ['jugendfeuerwehr/index.php' => 'Übungen', 'jugendfeuerwehr/videos.php' => 'Videos'],
        'navAs' => ['jugendfeuerwehr/datei.php' => 'jugendfeuerwehr/index.php'],
    ],
    'mitglieder' => [
        'name' => 'Mitglieder',
        'text' => 'Kartei für Verein und Feuerwehrdienst, Personalakten, Jubiläen',
        'href' => 'mitglieder/',
        'can' => ['mitglieder', 'personal', 'uebungen'],
        // Die Übungs-/Einsatzliste ist ein PDF (neuer Tab): alle drei für den Dienst, der Jugendwart nur die der Jugend
        'pages' => fn() => ['mitglieder/liste.php' => 'Kartei', 'mitglieder/auswertung.php' => 'Auswertungen'] + (auth_can('personal') ? [
            'mitglieder/anwesenheit.php' => ['Übungs-/Einsatzliste', ['mitglieder/anwesenheit.php?gruppe=jugend' => ['Jugend', [], true],
                'mitglieder/anwesenheit.php?gruppe=aktiv' => ['Aktiver Dienst', [], true], 'mitglieder/anwesenheit.php?gruppe=gemeinsam' => ['Gemeinsam', [], true]], true],
            'mitglieder/kataloge.php' => 'Kataloge',
        ] : (auth_can('uebungen') ? ['mitglieder/anwesenheit.php' => ['Übungs-/Einsatzliste Jugend', [], true]] : [])),
        'navAs' => ['mitglieder/person.php' => 'mitglieder/liste.php', 'mitglieder/eintrag.php' => 'mitglieder/liste.php'],
    ],
    // Vorlagen und Archiv der unterschriebenen Dokumente. Unterschrieben wird in Akte und Inventur (ausgabe/rueckgabe/unterschreiben.php,
    // als Fenster); diese Seiten liegen im selben Ordner, prüfen ihre Rechte aber selbst und gehören im Menü zu Mitglieder bzw. Inventur.
    'dokumente' => [
        'name' => 'Dokumente',
        'text' => 'Vorlagen, offene Unterschriften, Archiv',
        'href' => 'dokumente/',
        'can' => 'dokumente',
        'pages' => fn() => ['dokumente/offen.php' => 'Offen', 'dokumente/archiv.php' => 'Archiv', 'dokumente/vorlagen.php' => 'Vorlagen'],
        'navAs' => ['dokumente/ungueltig.php' => 'dokumente/archiv.php', 'dokumente/pdf.php' => 'dokumente/archiv.php'],
    ],
    // Benutzerverwaltung und Einstellungen. Alle Erinnerungen stellt der Admin ein; die der Inventur sieht auch der Gerätewart
    'admin' => [
        'name' => 'Admin',
        'text' => 'Benutzer und Einstellungen',
        'can' => ['benutzer', 'geraete'],
        'pages' => fn() => (auth_can('benutzer') ? ['benutzer.php' => 'Benutzer'] : []) + (auth_can('geraete') ? ['geraete/einstellungen.php' => 'Einstellungen'] : []),
    ],
];
