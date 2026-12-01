<?php
// Die Fahrzeuge an einer Stelle: daraus entstehen die Übersicht, die Fahrzeugseiten und das Untermenü.
// Neues Fahrzeug: hier eintragen und pages/fahrzeuge/<schlüssel>.php anlegen (z. B. tsf-w.php kopieren, $id anpassen).
// short: Kürzel, kind: Fahrzeugart ausgeschrieben, callsign: Kennung im Funk (null = keine), name: Fahrgestell.
// Bilder: Dateiname ohne Endung => Bildbeschreibung. Sie liegen in assets/fahrzeuge/<schlüssel>/ als <name>.jpg
// (bis 1440 px breit) und <name>-720.jpg (720 px breit). Das erste Bild steht groß oben und in der Übersicht.
// credit: von wem die Bilder stammen, zuerst die Quelle des ersten Bildes (sie steht auch unter der Übersicht).
return [
    'tsf-w' => ['short' => 'TSF-W', 'kind' => 'Tragkraftspritzenfahrzeug mit Wasser', 'callsign' => 'Florian Mariakirchen 46/1', 'name' => 'MAN TGL', 'text' => 'Unser Löschfahrzeug für Brandbekämpfung und technische Hilfeleistung.', 'retired' => false, 'images' => [
        'front-geschlossen' => 'TSF-W von vorne links mit geschlossenen Geräteräumen',
        'front-offen' => 'TSF-W von vorne links mit geöffneten Geräteräumen und eingeschaltetem Blaulicht',
        'nacht' => 'TSF-W nachts im Regen mit beleuchteten Geräteräumen und ausgefahrenem Lichtmast',
        'heck-geschlossen' => 'TSF-W von hinten rechts mit geschlossenen Geräteräumen',
        'heck-offen' => 'TSF-W von hinten rechts mit geöffneten Geräteräumen und der Tragkraftspritze im Heck',
        'lichtmast' => 'TSF-W von vorne rechts mit ausgefahrenem Lichtmast',
    ], 'credit' => ['Blaulichtbilder Niederbayern', 'Furtner & Ammer', 'Feuerwehr Mariakirchen']],
    'mtw' => ['short' => 'MTW', 'kind' => 'Mannschaftstransportwagen', 'callsign' => 'Florian Mariakirchen 14/1', 'name' => 'Renault Master', 'text' => 'Für den Transport von Einsatzkräften und Material.', 'retired' => false, 'images' => [
        'front' => 'MTW von vorne links',
        'heck-geschlossen' => 'MTW von hinten rechts',
        'heck-offen' => 'MTW von hinten rechts mit geöffneten Türen und Blick auf die Beladung',
    ], 'credit' => ['Blaulichtbilder Niederbayern']],
    'lf-8' => ['short' => 'LF 8', 'kind' => 'Löschgruppenfahrzeug', 'callsign' => null, 'name' => 'Mercedes-Benz 711D Ziegler', 'text' => 'Mit Vorbaupumpe. Nicht mehr bei unserer Feuerwehr im Dienst.', 'retired' => true, 'images' => [
        'front' => 'LF 8 von vorne rechts mit Vorbaupumpe',
    ], 'credit' => ['Blaulichtbilder Niederbayern']],
];
