<?php
// Bereiche an- und abschalten (aus auth.php ausgelagert, damit auch pages/mcp.php sie ohne Sitzung kennt)
require_once __DIR__ . '/db.php';

// ---------- Bereiche an- und abschalten (Admin › Bereiche, pages/admin/bereiche.php) ----------
// Ein abgeschalteter Bereich fehlt in Menü und Start, seine Seiten (Pfade ab pages/admin/, Ordner mit /) antworten
// „abgeschaltet“, und seine eigenen Rechte gelten für niemanden – damit verschwinden auch Knöpfe und Verweise anderswo,
// die diese Rechte prüfen. Rechte, die sich Bereiche teilen (maengel), bleiben. Die öffentliche Website bleibt, wie sie ist.
// Name, Erklärung, Seiten, eigene Rechte
const FW_AREAS = [
    'einsaetze'       => ['Einsätze', 'Einsätze erfassen, Einsatzberichte', ['einsaetze/'], ['einsaetze']],
    'fahrzeuge'       => ['Fahrzeuge', 'Fahrzeuge mit Fahrtenbuch, Außer-Dienst-Meldung und Website-Seite', ['fahrzeuge/'], ['fahrzeuge']],
    'jugendfeuerwehr' => ['Jugendfeuerwehr', 'Übungen und Videos der Jugend (die Kartei der Jugend bleibt bei „Mitglieder“)', ['jugendfeuerwehr/'], ['uebungen']],
    'mitglieder'      => ['Mitglieder', 'Kartei, Auswertungen, Übungs-/Einsatzliste, Kataloge', ['mitglieder/'], ['mitglieder', 'personal', 'jugend']],
    'termine'         => ['Termine', 'Übungen, Termine und Veranstaltungen', ['termine/'], ['termine']],
    'kasse'           => ['Kasse', 'Kassenbuch, Mitgliedsbeiträge, Kontoauszug, Jahresabschluss', ['kasse/'], ['kasse']],
    'inhalte'         => ['Textseiten', 'Texte der Website bearbeiten', ['inhalte/'], ['inhalte']],
    'galerie'         => ['Galerie', 'Bilder hochladen und verwalten', ['galerie/'], ['galerie']],
    'dokumente'       => ['Dokumente', 'Zentrale Ablage mit Vorlagen und Kategorien (Dokumente an Personen, Fahrzeugen, Geräten und Belege bleiben)',
        ['dokumente/index.php', 'dokumente/vorlagen.php', 'dokumente/kategorien.php', 'dokumente/ungueltig.php'], ['dokumente']],
    'inventur'        => ['Inventur', 'Geräte, Standorte, Prüfungen, Mängel, Inventuren, QR-Etiketten, 3D-Modell, Sortierspiel', ['geraete/', 'spiel/index.php'], ['geraete']],
    'stammtisch'      => ['Stammtisch', 'Stammtisch-Termine mit Wirten und Erinnerung, wenn ein Wirt fehlt', ['stammtisch/'], ['stammtisch']],
];
// Seiten, die in einem Bereichsordner liegen, aber auch anderswo gebraucht werden: bleiben immer erreichbar
const FW_AREAS_KEEP = ['geraete/ils.php']; // ILS-Meldung, auch für Fahrzeuge außer Dienst

// Die abgeschalteten Bereiche (gespeichert in gw_settings unter 'areas_off')
function fw_areas_off(): array {
    static $off = null;
    if ($off !== null) return $off;
    try {
        $v = db()->query("SELECT value FROM gw_settings WHERE name = 'areas_off'")->fetchColumn();
    } catch (PDOException) { $v = false; } // Tabelle fehlt noch (frische Installation): alles an
    return $off = array_values(array_intersect(array_filter(explode(',', (string) $v), 'strlen'), array_keys(FW_AREAS)));
}

function fw_areas_save(array $off): void {
    db()->prepare("REPLACE INTO gw_settings (name, value) VALUES ('areas_off', ?)")->execute([implode(',', array_intersect($off, array_keys(FW_AREAS)))]);
}

function fw_area_on(string $area): bool { return !in_array($area, fw_areas_off(), true); }

// Gehört die Seite (Pfad ab pages/admin/, z. B. kasse/index.php) zu einem abgeschalteten Bereich?
function fw_page_on(string $path): bool {
    $path = strtok($path, '?');
    if (in_array($path, FW_AREAS_KEEP, true)) return true;
    foreach (fw_areas_off() as $a) foreach (FW_AREAS[$a][2] as $p) if ($path === $p || (str_ends_with($p, '/') && str_starts_with($path, $p))) return false;
    return true;
}

// Rechte abgeschalteter Bereiche
function fw_rights_off(): array {
    return array_merge([], ...array_map(fn($a) => FW_AREAS[$a][3], fw_areas_off()));
}
