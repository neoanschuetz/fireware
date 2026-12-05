<?php
// Textseiten der Website: ihr ganzer Inhalt ist ein Markdown-Text, gepflegt in FIREWARE (Anwendung Inhalte, Recht 'inhalte').
// Geändert steht er in ct_pages, sonst gilt der Standardtext unten. Die Seite selbst setzt nur $title und ruft ct_page() auf.
// Datenseiten (Fahrzeuge, Einsätze, Termine, Übungen, Videos) gehören nicht hierher, die pflegen ihre Anwendungen.
// Nur Datenbank, ohne Anmeldung: die Website bindet das ein.
//
// Markdown, wie es hier verstanden wird (alles andere bleibt Text, HTML wird nicht ausgeführt):
//   ## Überschrift   ### kleine Überschrift (die große Seitenüberschrift ist der Seitenname)
//   Leerzeile = neuer Absatz; ein Zeilenumbruch bleibt ein Zeilenumbruch (für Anschriften)
//   - Aufzählung   1. nummerierte Liste   > hervorgehobene Zeile   **fett**   *kursiv*
//   [Linktext](https://…)  [E-Mail](mailto:…)  [Seite](../verein/)   → [Weiter-Link](…) als Pfeil-Link
//   1876: Text   (Jahreszahlen untereinander wie auf „Geschichte“)
//   {termine} {bildnachweis}  (eine Zeile für sich: dort setzt die Seite Daten ein, siehe CT_PAGES)
//   ![Beschreibung](bild-…)  (eine Zeile für sich: ein Bild aus FIREWARE › Galerie; fremde Adressen gehen nicht)
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/galerie.php';

// Seite (Pfad ab pages/) => [Name in FIREWARE, Standardtext, [Platzhalter => Erklärung]]
const CT_PAGES = [
    'index.php' => ['Startseite (unter dem Schriftzug)', 'Wir sind die Freiwillige Feuerwehr von Mariakirchen im niederbayerischen Kollbachtal. Bei uns rücken Ehrenamtliche aus, wenn es brennt oder jemand technische Hilfe braucht. Als Verein sind wir fest im Dorfleben verankert.

{termin}
{einsatz}
{mitmachen}', ['termin' => 'der nächste öffentliche Termin als Kachel', 'einsatz' => 'der letzte öffentliche Einsatz als Kachel', 'mitmachen' => 'eine Kachel „Mitmachen“ (zur Seite Verein › Mitmachen)']],
    'feuerwehr/mannschaft.php' => ['Mannschaft', "## Kommandanten
Die Vorstellung der Kommandanten folgt.

## Aktive Mannschaft
Die Vorstellung der Mannschaft folgt.

Den Vorstand des Vereins finden Sie unter [Vorstand](../verein/vorstand.php).", []],
    'feuerwehr/geraetehaus.php' => ['Gerätehaus und Ausrüstung', "## Gerätehaus
Die Vorstellung des Gerätehauses folgt.

## Ausrüstung
Die Vorstellung der Ausrüstung folgt.

→ [Zu den Fahrzeugen](../fahrzeuge/)", []],
    'feuerwehr/buergerinfo.php' => ['Bürgerinfo', "> Im Notfall: Notruf 112

## Notruf richtig absetzen
Die 112 erreicht Feuerwehr und Rettungsdienst, europaweit und kostenlos. Die Leitstelle fragt alles Wichtige ab:
- Wo ist es passiert?
- Was ist passiert?
- Wie viele Menschen sind verletzt oder in Gefahr?
- Welche Verletzungen oder Gefahren gibt es?
- Warten auf Rückfragen: erst auflegen, wenn die Leitstelle das Gespräch beendet.

## Wenn es brennt
- Ruhe bewahren und den Notruf 112 wählen.
- Andere im Haus warnen und das Gebäude verlassen.
- Türen hinter sich schließen, aber nicht absperren. So breiten sich Feuer und Rauch langsamer aus.
- Keinen Aufzug benutzen.
- Ist der Fluchtweg verraucht: im Zimmer bleiben, Tür schließen und abdichten, sich am Fenster bemerkbar machen.
- Auf die Feuerwehr warten und sie einweisen.

## Rauchmelder
Wer schläft, riecht keinen Rauch, und schon wenige Atemzüge Brandrauch können tödlich sein. Rauchmelder wecken rechtzeitig. In Bayern sind sie in Schlafräumen, Kinderzimmern und in Fluren, die zu Aufenthaltsräumen führen, vorgeschrieben. Einmal im Jahr mit der Prüftaste testen.

## Rettungsgasse
Sobald der Verkehr auf der Autobahn oder auf einer Straße mit mehreren Fahrstreifen je Richtung stockt: Wer ganz links fährt, weicht nach links aus, alle anderen nach rechts. Die Gasse bleibt offen, bis der Verkehr wieder rollt.

## Im Dorf
Bitte halten Sie Hydranten, Zufahrten und die Ausfahrt am Gerätehaus frei. Im Einsatz zählt jede Minute.", []],
    'jugendfeuerwehr/index.php' => ['Jugendfeuerwehr', "Die Vorstellung der Jugendfeuerwehr folgt.

## Für Jugendwarte
Übungen zum Selbermachen und Lernvideos für die Ausbildung.

→ [Zu den Übungen](uebungen/)

→ [Zu den Videos](videos/)", []],
    'verein/index.php' => ['Verein', "Seit 1876 steht die Freiwillige Feuerwehr Mariakirchen e.V. fest im Vereinsleben der Dorfgemeinschaft Mariakirchens. Im Jahre 1876 gründete sich der Verein, um die Belange des Brandschutzes zu vertreten. Durch technische Neuerungen und durch das Engagement vieler Mitglieder wurde die Einsatzfähigkeit und die Schutzqualität über die Jahrzehnte immer wieder verbessert. Aus diesem Zusammenwirken im Feuerwehrwesen bildete sich zusätzlich eine starke Gemeinschaft im Sinne eines Vereins heraus, welcher das dörfliche Leben ungemein bereichert.

Im Juni 2026 haben wir unser 150-jähriges Gründungsfest mit der Weihe unserer restaurierten Fahne aus dem Jahre 1925 gefeiert. Herzlichen Dank an alle Gäste, Vereine und Helfer!", []],
    'verein/vorstand.php' => ['Vorstand', "> Stephan Eicher
Vorsitzender des Vorstands

Die weiteren Mitglieder der Vorstandschaft folgen.", []],
    'verein/geschichte.php' => ['Geschichte', "1876: Der Verein gründet sich, um die Belange des Brandschutzes zu vertreten.
1925: Aus diesem Jahr stammt die Vereinsfahne.
2026: 150-jähriges Gründungsfest vom 5. bis 7. Juni mit der Weihe der restaurierten Fahne.

Weitere Stationen der Vereinsgeschichte folgen.", []],
    'verein/veranstaltungen.php' => ['Veranstaltungen', "## Kommende Termine
{termine}

## Rückblick
### 5. bis 7. Juni 2026
150-jähriges Gründungsfest mit der Weihe unserer restaurierten Fahne aus dem Jahre 1925. Herzlichen Dank an alle Gäste, Vereine und Helfer!", ['termine' => 'die kommenden öffentlichen Vereinstermine aus FIREWARE › Termine']],
    'kontakt/index.php' => ['Kontakt', "> Im Notfall: Notruf 112

Feuerwehr Mariakirchen
Kreuzstraße 1
94424 Mariakirchen

[info@ff-mariakirchen.de](mailto:info@ff-mariakirchen.de)
[Instagram](https://www.instagram.com/feuerwehr.mariakirchen)

## Mitmachen
Wir freuen uns über neue Mitglieder.

Schreiben Sie uns: [info@ff-mariakirchen.de](mailto:info@ff-mariakirchen.de)

Hier folgt, wie man aktiv mitmachen kann: Voraussetzungen, Übungstermine, Ansprechpartner.

## Unterstützen und Spenden
Hier folgt, wie man den Verein als förderndes Mitglied oder mit einer Spende unterstützen kann.", []],
    'impressum.php' => ['Impressum', "## Angaben gemäß § 5 DDG
**Freiwillige Feuerwehr Mariakirchen**
Kreuzstraße 1
94424 Mariakirchen

### Vertreten durch:
Vorstandschaft der Freiwilligen Feuerwehr Mariakirchen
Vorsitzender des Vorstands: Stephan Eicher

### Kontakt:
E-Mail: [info@ff-mariakirchen.de](mailto:info@ff-mariakirchen.de)
Website: [https://ff-mariakirchen.de](https://ff-mariakirchen.de)

### Hosting:
Diese Website wird gehostet bei:
United-Domains AG
Gautinger Str. 10
82319 Starnberg
Deutschland

### Verantwortlich für den Inhalt nach § 18 Abs. 2 MStV:
Vorstandschaft der Freiwilligen Feuerwehr Mariakirchen
Kreuzstraße 1
94424 Mariakirchen

## Haftungsausschluss
### Haftung für Inhalte
Als Diensteanbieter sind wir gemäß § 7 Abs. 1 DDG für eigene Inhalte auf diesen Seiten nach den allgemeinen Gesetzen verantwortlich. Nach §§ 8 bis 10 DDG sind wir als Diensteanbieter jedoch nicht verpflichtet, übermittelte oder gespeicherte fremde Informationen zu überwachen oder nach Umständen zu forschen, die auf eine rechtswidrige Tätigkeit hinweisen.

Verpflichtungen zur Entfernung oder Sperrung der Nutzung von Informationen nach den allgemeinen Gesetzen bleiben hiervon unberührt. Eine diesbezügliche Haftung ist jedoch erst ab dem Zeitpunkt der Kenntnis einer konkreten Rechtsverletzung möglich. Bei Bekanntwerden von entsprechenden Rechtsverletzungen werden wir diese Inhalte umgehend entfernen.

### Haftung für Links
Unser Angebot enthält Links zu externen Websites Dritter, auf deren Inhalte wir keinen Einfluss haben. Deshalb können wir für diese fremden Inhalte auch keine Gewähr übernehmen. Für die Inhalte der verlinkten Seiten ist stets der jeweilige Anbieter oder Betreiber der Seiten verantwortlich. Die verlinkten Seiten wurden zum Zeitpunkt der Verlinkung auf mögliche Rechtsverstöße überprüft. Rechtswidrige Inhalte waren zum Zeitpunkt der Verlinkung nicht erkennbar.

Eine permanente inhaltliche Kontrolle der verlinkten Seiten ist jedoch ohne konkrete Anhaltspunkte einer Rechtsverletzung nicht zumutbar. Bei Bekanntwerden von Rechtsverletzungen werden wir derartige Links umgehend entfernen.

### Urheberrecht
Die durch die Seitenbetreiber erstellten Inhalte und Werke auf diesen Seiten unterliegen dem deutschen Urheberrecht. Die Vervielfältigung, Bearbeitung, Verbreitung und jede Art der Verwertung außerhalb der Grenzen des Urheberrechtes bedürfen der schriftlichen Zustimmung des jeweiligen Autors bzw. Erstellers. Downloads und Kopien dieser Seite sind nur für den privaten, nicht kommerziellen Gebrauch gestattet.

Soweit die Inhalte auf dieser Seite nicht vom Betreiber erstellt wurden, werden die Urheberrechte Dritter beachtet. Insbesondere werden Inhalte Dritter als solche gekennzeichnet. Sollten Sie trotzdem auf eine Urheberrechtsverletzung aufmerksam werden, bitten wir um einen entsprechenden Hinweis. Bei Bekanntwerden von Rechtsverletzungen werden wir derartige Inhalte umgehend entfernen.

### Bildnachweis
{bildnachweis}

## EU-Streitschlichtung
Die Europäische Kommission stellt eine Plattform zur Online-Streitbeilegung (OS) bereit: [https://ec.europa.eu/consumers/odr](https://ec.europa.eu/consumers/odr).
Unsere E-Mail-Adresse finden Sie oben im Impressum.

### Verbraucherstreitbeilegung / Universalschlichtungsstelle
Wir sind nicht bereit oder verpflichtet, an Streitbeilegungsverfahren vor einer Verbraucherschlichtungsstelle teilzunehmen.", ['bildnachweis' => 'die Bildquellen der Fahrzeugfotos und der Bilder aus FIREWARE › Galerie']],
    'datenschutz.php' => ['Datenschutz', "## 1. Verantwortlicher
Feuerwehr Mariakirchen
Kreuzstraße 1
94424 Mariakirchen
E-Mail: [info@ff-mariakirchen.de](mailto:info@ff-mariakirchen.de)
Website: [www.ff-mariakirchen.de](https://www.ff-mariakirchen.de)

## 2. Allgemeines
Diese Erklärung beschreibt, welche personenbezogenen Daten wir auf dieser Website und im internen Verwaltungsbereich für Mitglieder (FIREWARE) verarbeiten, wozu, auf welcher Rechtsgrundlage und wie lange.

Sie sind nicht verpflichtet, uns Daten bereitzustellen. Ohne Zugangsdaten lässt sich der interne Bereich aber nicht nutzen, und ohne die Angaben für die Mitgliedschaft können wir diese nicht verwalten. Eine automatisierte Entscheidungsfindung einschließlich Profiling findet nicht statt. Außer im Fall von Abschnitt 11 übermitteln wir keine Daten in Länder außerhalb der EU.

## 3. Hosting durch United-Domains AG
Unsere Website und der interne Bereich werden bei der **united-domains AG**, Gautinger Straße 10, 82319 Starnberg, Deutschland, betrieben.
Beim Aufruf unserer Website speichern die Server von United-Domains automatisch sogenannte Server-Logfiles. Diese enthalten:
- IP-Adresse des Besuchers
- Datum und Uhrzeit des Zugriffs
- Browsertyp und -version
- verwendetes Betriebssystem
- Referrer-URL (zuvor besuchte Seite)

Diese Daten sind für Betrieb, Stabilität und Sicherheit der Website erforderlich (Art. 6 Abs. 1 lit. f DSGVO). Wir werten sie nicht aus und führen sie nicht mit anderen Daten zusammen. Wie lange United-Domains sie speichert, steht in deren Datenschutzerklärung: [https://www.united-domains.de/datenschutz/](https://www.united-domains.de/datenschutz/)

## 4. Instagram
Auf unserer Website befinden sich Links zu unserem Instagram-Profil. Beim Klicken auf diese Links werden Sie auf die Seiten von Instagram weitergeleitet. Betreiber ist die **Meta Platforms Ireland Ltd.**, 4 Grand Canal Square, Dublin 2, Irland.

Beim Besuch der Instagram-Seite können personenbezogene Daten an Meta übermittelt und dort verarbeitet werden. Informationen zum Datenschutz bei Instagram finden Sie unter: [https://privacycenter.instagram.com/policy/](https://privacycenter.instagram.com/policy/)

## 5. Einbindung externer Inhalte
Unsere Website bindet keine Inhalte externer Anbieter ein; auch die Schriftarten liegen auf unserem eigenen Server. Links zu anderen Websites (z. B. Lernvideos, Instagram) öffnen erst, wenn Sie sie anklicken. Dann gelten die Datenschutzbestimmungen des jeweiligen Anbieters.

## 6. Cookies und lokale Speicherung
Die öffentlichen Seiten dieser Website setzen keine Cookies und verwenden keine Analyse-, Tracking- oder Marketingdienste.

**Helle oder dunkle Darstellung:**
Wenn Sie über den Knopf oben zwischen heller und dunkler Darstellung wechseln, merkt sich Ihr Browser diese Wahl im lokalen Speicher (LocalStorage). Dabei werden keine personenbezogenen Daten gespeichert und nichts an uns übertragen. Sie können die Einstellung jederzeit in Ihrem Browser löschen.

**Interner Bereich für Mitglieder:**
Für die Anmeldung setzen wir ein technisch notwendiges Sitzungs-Cookie. Es wird beim Abmelden bzw. nach längerer Inaktivität ungültig. Wer bei der Anmeldung „30 Tage angemeldet bleiben“ wählt, erhält zusätzlich ein Cookie mit einem zufälligen Schlüssel, das nach 30 Tagen oder beim Abmelden verfällt.

**Rechtsgrundlage:**
Das Speichern und Auslesen dieser Informationen auf Ihrem Gerät ist unbedingt erforderlich, damit die von Ihnen gewünschte Funktion bereitsteht (§ 25 Abs. 2 Nr. 2 TDDDG). Die weitere Verarbeitung erfolgt auf Grundlage von Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse an einer sicheren und benutzerfreundlichen Website).

## 7. Interner Bereich (FIREWARE)
Mitglieder mit Zugang melden sich mit E-Mail-Adresse und Passwort oder Passkey an, dazu mit einem zweiten Faktor (Code per E-Mail oder Authenticator-App). Dafür speichern wir:
- Name, E-Mail-Adresse, Rolle und den Zeitpunkt der letzten Anmeldung
- bei Passkeys nur den öffentlichen Schlüssel des Geräts, beim Authenticator den Schlüssel der App (verschlüsselt)
- bei „30 Tage angemeldet bleiben“ den Browsertyp des Geräts (zur Anzeige unter „Mein Konto“)
- Fehlversuche bei der Anmeldung als verschlüsselte Prüfsumme der IP-Adresse; sie werden nach 15 Minuten gelöscht (Schutz vor Passwort-Raten)
- ein Zugriffsprotokoll ohne Inhalte (wer sich wann angemeldet, etwas exportiert oder geändert hat), 12 Monate lang
- ein Fehlerprotokoll bei technischen Fehlern (aufgerufene Adresse ohne eingegebene Werte, Benutzernummer, Zeitpunkt), höchstens 30 Tage lang

Sicherungen der Datenbank bewahren wir höchstens 30 Tage auf. Rechtsgrundlage ist das Nutzungsverhältnis bzw. die Mitgliedschaft (Art. 6 Abs. 1 lit. b DSGVO) und unser berechtigtes Interesse an einem sicheren Betrieb (Art. 6 Abs. 1 lit. f DSGVO). Das Konto wird gelöscht, wenn der Zugang nicht mehr benötigt wird.

## 8. Mitgliederverwaltung
Im internen Bereich verwalten wir die Daten unserer Mitglieder: Stammdaten und Kontaktdaten, Mitgliedschaft im Verein, Feuerwehrdienst (Abteilung, Ausbildung, Dienstgrade, Ehrungen, ausgegebene Ausrüstung), bei Atemschutzgeräteträgern nur das Ergebnis der Eignungsuntersuchung (geeignet/nicht geeignet) mit Datum, unterschriebene Erklärungen sowie Beiträge und Bankverbindung für den Lastschrifteinzug.

Zweck ist die Verwaltung der Mitgliedschaft und die Organisation des Feuerwehrdienstes (Art. 6 Abs. 1 lit. b DSGVO); Angaben zur Eignung verarbeiten wir nur, soweit sie für den sicheren Einsatz erforderlich sind (Art. 9 Abs. 2 DSGVO). Bei Kindern und Jugendlichen unterschreiben die Erziehungsberechtigten. Empfänger sind nur die zuständigen Funktionsträger im Verein und für den Beitragseinzug unsere Bank. Nach dem Austritt löschen wir die Daten; Beiträge und Buchungen bewahren wir wegen gesetzlicher Aufbewahrungspflichten bis zu 10 Jahre auf (Art. 6 Abs. 1 lit. c DSGVO), ohne Namen und Anschrift.

## 9. Kalender-Abo
Mitglieder können die Termine über einen persönlichen Link in ihrem Kalender abonnieren. Den Link speichern wir nur als Prüfsumme, dazu den Zeitpunkt des letzten Abrufs. Ein neuer Link macht den alten ungültig. Die öffentlichen Termine lassen sich ohne persönlichen Link abonnieren.

## 10. E-Mail
Wenn Sie uns per E-Mail schreiben, verarbeiten wir Ihre Angaben, um Ihr Anliegen zu bearbeiten (Art. 6 Abs. 1 lit. b bzw. f DSGVO), und löschen sie, wenn es erledigt ist und keine Aufbewahrungspflicht besteht.

Der interne Bereich verschickt E-Mails an Mitglieder mit Zugang: Anmeldecodes, Links zum Setzen des Passworts und Erinnerungen an Fristen. Erinnerungen nennen nur die Anzahl, keine Namen; die Einzelheiten stehen im internen Bereich.

## 11. Übernahme alter Listen mit KI-Unterstützung
Zum Übernehmen alter Listen (z. B. aus Excel) können Berechtigte einen KI-Assistenten (Claude der Anthropic PBC, USA) nutzen. Die Listen werden dabei möglichst auf dem eigenen Rechner umgewandelt, ohne dass ihre Inhalte an den Anbieter gehen; Daten von Kindern und Jugendlichen sowie Angaben zur Eignung sind von diesem Weg ausgeschlossen. Soweit dennoch Namen an den Anbieter übermittelt werden, geschieht das auf Grundlage geeigneter Garantien nach Art. 46 DSGVO (Standardvertragsklauseln). Übernommen wird erst nach Prüfung durch einen Menschen im internen Bereich; die Rohdaten löschen wir nach 30 Tagen.

## 12. Fotos
Auf der Website zeigen wir Bilder von Einsätzen, Übungen, Fahrzeugen und Veranstaltungen. Erkennbare Personen veröffentlichen wir nur mit ihrer Einwilligung (bei Kindern und Jugendlichen der Erziehungsberechtigten) bzw. bei öffentlichen Veranstaltungen im Rahmen von § 23 KUG. Eine Einwilligung können Sie jederzeit widerrufen; wir entfernen das Bild dann von der Website. Bilder interner Alben sehen nur angemeldete Mitglieder mit Berechtigung.

## 13. Ihre Rechte
Sie haben das Recht auf:
- **Auskunft** über Ihre gespeicherten personenbezogenen Daten (Art. 15 DSGVO)
- **Berichtigung** unrichtiger Daten (Art. 16 DSGVO)
- **Löschung** Ihrer Daten (Art. 17 DSGVO)
- **Einschränkung der Verarbeitung** (Art. 18 DSGVO)
- **Widerspruch gegen die Verarbeitung** (Art. 21 DSGVO)
- **Datenübertragbarkeit** (Art. 20 DSGVO)
- **Widerruf** einer Einwilligung mit Wirkung für die Zukunft (Art. 7 Abs. 3 DSGVO)
- **Beschwerde bei einer Aufsichtsbehörde** (Art. 77 DSGVO)

**So können Sie Ihre Rechte ausüben:**
Zur Ausübung Ihrer Rechte sowie für weitere Fragen zum Datenschutz wenden Sie sich bitte per E-Mail an:
[info@ff-mariakirchen.de](mailto:info@ff-mariakirchen.de)

Wir beantworten Ihr Anliegen unverzüglich, spätestens innerhalb eines Monats.

**Zuständige Aufsichtsbehörde:**
Bayerisches Landesamt für Datenschutzaufsicht (BayLDA)
Promenade 18
91522 Ansbach
Website: [www.lda.bayern.de](https://www.lda.bayern.de)

## 14. Änderungen dieser Datenschutzerklärung
Wir passen diese Datenschutzerklärung an, wenn sich unsere Verarbeitung oder die Rechtslage ändert. Gültig ist immer die auf dieser Website veröffentlichte Version.", []],
];

// Der Markdown-Text einer Seite: geändert aus ct_pages, sonst der Standardtext. Ohne Datenbank der Standardtext.
function ct_text(string $page): string {
    try {
        $q = db()->prepare('SELECT body FROM ct_pages WHERE page = ?');
        $q->execute([$page]);
        $body = $q->fetchColumn();
    } catch (Throwable) {
        $body = false;
    }
    return $body !== false ? $body : (CT_PAGES[$page][1] ?? '');
}

// Für Suchmaschinen: der erste richtige Absatz als Klartext, höchstens 155 Zeichen
function ct_description(string $page): string {
    foreach (preg_split('~\n\s*\n~', ct_text($page)) as $block) {
        $block = preg_replace('~^#{1,3} .*$~m', '', $block); // Überschriften gehören nicht in die Beschreibung
        $t = trim(preg_replace(['~^(#+|>|-|\d+\.)\s*~m', '~\*\*?|\{[a-z]+\}|!\[[^\]]*\]\([^)]*\)~', '~\[([^\]]+)\]\([^)]+\)~', '~^→\s*~m', '~\s+~'], ['', '', '$1', '', ' '], $block));
        if (mb_strlen($t) >= 40) return mb_strimwidth($t, 0, 155, '…');
    }
    return '';
}

// Für die Seite: der ganze Inhalt als HTML. $slots: Platzhalter => Funktion, die das HTML dafür liefert ({termine} …)
function ct_page(string $page, array $slots = []): string {
    return ct_render(ct_text($page), $slots, str_repeat('../', substr_count($page, '/')));
}

// Markdown in HTML ($base: Weg von der Seite zum Stamm der Website, für Bilder). Erst wird jede Zeile maskiert, dann werden nur die erlaubten Auszeichnungen eingesetzt: so kommt kein HTML durch.
function ct_render(string $text, array $slots = [], string $base = ''): string {
    $out = '';
    $para = $list = $dates = [];
    $listTag = 'ul';
    $flush = function () use (&$out, &$para, &$list, &$dates, &$listTag) {
        if ($para) $out .= '<p>' . implode('<br>', $para) . '</p>';
        if ($list) $out .= "<$listTag>" . implode('', array_map(fn($l) => "<li>$l</li>", $list)) . "</$listTag>";
        if ($dates) $out .= '<dl class="dates">' . implode('', array_map(fn($d) => '<dt class="lettering">' . $d[0] . '</dt><dd>' . $d[1] . '</dd>', $dates)) . '</dl>';
        $para = $list = $dates = [];
    };
    $ids = [];
    foreach (explode("\n", str_replace("\r", '', trim($text))) as $line) {
        $line = rtrim($line);
        $t = ltrim($line);
        if ($t === '') { $flush(); continue; }
        if (preg_match('~^\{([a-z]+)\}$~', $t, $m) && isset($slots[$m[1]])) { $flush(); $out .= ($slots[$m[1]])(); continue; }
        if (preg_match('~^!\[([^\]]*)\]\(([a-z0-9-]+)\)$~', $t, $m) && ($img = gl_image($m[2]))) { $flush(); $out .= '<figure class="md-img">' . gl_img($img, $base, '(max-width:820px) 100vw, 46rem', $m[1] !== '' ? $m[1] : null) . '</figure>'; continue; }
        if (preg_match('~^(#{1,3}) +(.+?) *#*$~', $t, $m)) {
            $flush();
            $tag = strlen($m[1]) === 3 ? 'h3' : 'h2';
            // Sprungmarke aus der Überschrift, z. B. „Mitmachen“ → #mitmachen
            $id = trim(preg_replace('~[^a-z0-9]+~', '-', strtr(mb_strtolower($m[2]), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'])), '-');
            $id = $id !== '' && !isset($ids[$id]) ? $id : $id . '-' . count($ids);
            $ids[$id] = true;
            $out .= "<$tag id=\"$id\">" . ct_inline($m[2]) . "</$tag>";
        }
        elseif (str_starts_with($t, '> ')) { $flush(); $out .= '<p class="lead">' . ct_inline(substr($t, 2)) . '</p>'; }
        elseif (preg_match('~^→ *(\[[^\]]+\]\([^)\s]+\))$~u', $t, $m)) { $flush(); $out .= '<p>' . str_replace('<a ', '<a class="more" ', ct_inline($m[1])) . '</p>'; }
        elseif (preg_match('~^([-*]|\d+\.) +(.+)$~', $t, $m)) {
            $tag = ctype_digit($m[1][0]) ? 'ol' : 'ul';
            if ($para || $dates || ($list && $tag !== $listTag)) $flush();
            $listTag = $tag;
            $list[] = ct_inline($m[2]);
        }
        elseif (preg_match('~^(\d{3,4}): +(.+)$~', $t, $m)) { if ($para || $list) $flush(); $dates[] = [$m[1], ct_inline($m[2])]; }
        else { if ($list || $dates) $flush(); $para[] = ct_inline($t); }
    }
    $flush();
    return $out;
}

// Eine Zeile: maskieren, dann **fett**, *kursiv* und [Text](Adresse). Adressen nur http(s), mailto, tel oder relativ (keine javascript:-Links).
function ct_inline(string $raw): string {
    $s = htmlspecialchars($raw, ENT_QUOTES);
    $s = preg_replace('~\*\*(.+?)\*\*~', '<strong>$1</strong>', $s);
    $s = preg_replace('~(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])~', '<em>$1</em>', $s);
    return preg_replace_callback('~\[([^\]]+)\]\(([^)\s]+)\)~', function ($m) {
        $url = html_entity_decode($m[2], ENT_QUOTES);
        if (!preg_match('~^(https?://|mailto:|tel:|\.\./|\./|#|[a-z0-9-]+(/|\.php|$))~i', $url)) return $m[0];
        $external = preg_match('~^https?://~i', $url) ? ' target="_blank" rel="noopener noreferrer"' : '';
        return '<a href="' . htmlspecialchars($url, ENT_QUOTES) . '"' . $external . '>' . $m[1] . '</a>';
    }, $s);
}
