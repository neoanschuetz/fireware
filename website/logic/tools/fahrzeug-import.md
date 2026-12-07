# Bauanleitung: Fahrzeug für die Inventur als Importdatei anlegen

Diese Anleitung ist für einen KI-Agenten (oder einen Menschen) geschrieben, der für ein neues Fahrzeug
die Grundstruktur des digitalen Zwillings baut. Ergebnis ist **eine JSON-Datei**, die der Gerätewart in der
Inventur unter *Inventur › Fahrzeug importieren* hochlädt.

## Grundbaustein

Jedes Fahrzeug ist gleich aufgebaut: **Fahrzeug › Seiten › Fächer › Geräte**.

- **Seiten**: so, wie man um das Fahrzeug herumgeht. Übliche Namen: `Links` (Fahrerseite), `Rechts` (Beifahrerseite),
  `Heck`, bei Bedarf `Dach`, `Front`, `Mannschaftsraum`. Lädt man später ein Foto der Seite hoch, lassen sich die Fächer
  als Bereiche darauf einzeichnen.
- **Fächer**: Geräteräume, Kästen, Halterungen. Namen wie am Fahrzeug beschriftet (`G1`, `G3`, `GR 2`, `Heckkasten`).
  Reihenfolge wie am Fahrzeug von vorne nach hinten (bzw. von links nach rechts beim Blick aufs Heck).
- **Geräte**: optional. Nur aufnehmen, was zuverlässig bekannt ist (Beladeliste, Normbeladung, Fotos).
  Jedes Gerät bekommt beim Import einen eigenen QR-Code; `anzahl` legt mehrere gleiche Geräte an.

## Format

```json
{
  "fahrzeug": "TSF-W",
  "seiten": [
    {
      "name": "Links",
      "faecher": [
        {
          "name": "G1",
          "geraete": [
            { "name": "B-Druckschlauch 20 m", "kategorie": "Schläuche", "anzahl": 4 },
            { "name": "Verteiler B-CBC", "kategorie": "Armaturen" }
          ]
        },
        { "name": "G3", "lage": [40, 20, 18, 55] }
      ]
    },
    { "name": "Heck", "faecher": [ { "name": "Heckraum" } ] }
  ]
}
```

Felder:

| Feld | Pflicht | Bedeutung |
|---|---|---|
| `fahrzeug` | ja | Name des Fahrzeugs, wie in der App gewünscht (darf noch nicht existieren) |
| `seiten[].name` | ja | Name der Seite |
| `faecher[].name` | ja | Name des Fachs |
| `faecher[].lage` | nein | Bereich auf dem Foto der Seite in Prozent (0–100): Rechteck `[x, y, Breite, Höhe]`, Punkt `[[x, y]]` oder Ecken `[[x, y], …]` (mindestens drei). Weglassen = noch nicht eingezeichnet. Lässt sich später im Explorer einzeichnen und anpassen. |
| `geraete[].name` | ja | Gerätename |
| `geraete[].kategorie` | nein | Gerätetyp; wird angelegt, falls neu. Prüfvorlagen für diesen Gerätetyp gelten automatisch. |
| `geraete[].hersteller`, `seriennummer`, `notizen` | nein | Texte |
| `geraete[].anzahl` | nein | so viele gleiche Geräte anlegen (Standard 1, höchstens 50) |

## Regeln für den Agenten

1. Nur gültiges JSON ausgeben, UTF-8, keine Kommentare.
2. Nichts erfinden: Unbekannte Fächer oder Geräte weglassen; lieber eine leere Seite als falsche Beladung.
3. Kategorien einheitlich benennen (Mehrzahl, deutsch): `Schläuche`, `Armaturen`, `Atemschutz`, `Leitern`,
   `Elektrische Geräte`, `Beleuchtung`, `Erste Hilfe`, `Werkzeug`, `Wasserführende Armaturen` …
4. Elektrische und druckführende Geräte bekommen einen passenden Gerätetyp (Feld `kategorie`), damit die richtigen (externen) Prüfungen greifen.
5. Am Ende kurz auflisten, was unsicher war, damit der Gerätewart es am Fahrzeug nachprüft.
