<?php
// Variante der Fahrzeugkunde mit Originalfotos: ein Klick auf eine Tür des 3D-Modells zeigt das Foto dahinter,
// die Geräte darin sind Klickflächen. Je Tür ('rear' Heck, 'side' Schiebetür, 'cab' Fahrerhaus) ein Foto:
// src ab der Adresse der Seite (/admin/spiel/), w und h in Pixeln, items mit Name, Artikel und Fläche (Eckpunkte "x,y x,y ..." in Fotopixeln).
// Flächen prüfen: die Seite mit ?zeigen aufrufen, dann sind alle Klickflächen sichtbar.
$photos = [
    'rear' => ['src' => '../../assets/galerie/mtw-heck-offen.jpg', 'w' => 1280, 'h' => 853, 'credit' => 'Blaulichtbilder Niederbayern', 'items' => [
        ['name' => 'Schaufel', 'art' => 'die', 'area' => '172,154 248,164 236,228 214,236 202,540 174,540 190,236 172,222'],
        ['name' => 'Feuerlöscher', 'art' => 'der', 'area' => '320,250 372,250 372,376 320,376'],
        ['name' => 'Stromerzeuger', 'art' => 'der', 'area' => '371,418 426,418 426,507 371,507'],
        ['name' => 'Kabeltrommel', 'art' => 'die', 'area' => '466,378 513,378 513,442 466,442'],
        ['name' => 'Gruppenführerweste', 'art' => 'die', 'area' => '896,308 974,308 974,455 896,455'],
        ['name' => 'Anhängerkupplung', 'art' => 'die', 'area' => '388,612 438,612 438,655 388,655'],
        ['name' => 'Blaulicht', 'art' => 'das', 'area' => '878,168 968,168 968,206 878,206'],
    ]],
];
require __DIR__ . '/mtw.php';
