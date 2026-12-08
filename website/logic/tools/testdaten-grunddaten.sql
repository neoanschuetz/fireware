-- Beispiel-Grunddaten für lokale Testdaten (tools/testdaten.php spielt sie zuerst ein). Nicht Teil der Migrationen.

-- Rollen
INSERT IGNORE INTO roles (id, name, permissions) VALUES
    (2, 'Kommandant',             'einsaetze,termine,inhalte,uebungen,fahrzeuge,geraete,maengel,personal,dokumente,jugend,spiel,karte'),
    (3, 'Stellv. Kommandant',     'einsaetze,termine,inhalte,uebungen,fahrzeuge,geraete,maengel,personal,jugend,spiel,karte'),
    (4, 'Vorstand',               'termine,inhalte,maengel,mitglieder,dokumente'),
    (5, 'Kassier',                'kasse,maengel,mitglieder'),
    (6, 'Schriftführer',          'termine,inhalte,maengel,mitglieder'),
    (7, 'Jugendwart',             'termine,uebungen,maengel,jugend'),
    (8, 'Gerätewart',             'fahrzeuge,geraete,maengel,spiel,karte'),
    (9, 'Kamerad',                'maengel');
INSERT IGNORE INTO roles (id, name, permissions, read_permissions) VALUES (10, 'Kassenprüfer', 'maengel', 'kasse');

-- Auswahllisten der Dienstakte
INSERT IGNORE INTO mb_catalog (kind, name, short, sort) VALUES
    ('rank', 'Feuerwehranwärter', 'FA', 1), ('rank', 'Feuerwehrmann/-frau', 'FM', 2), ('rank', 'Oberfeuerwehrmann/-frau', 'OFM', 3),
    ('rank', 'Hauptfeuerwehrmann/-frau', 'HFM', 4), ('rank', 'Löschmeister/in', 'LM', 5), ('rank', 'Oberlöschmeister/in', 'OLM', 6),
    ('rank', 'Hauptlöschmeister/in', 'HLM', 7), ('rank', 'Brandmeister/in', 'BM', 8), ('rank', 'Oberbrandmeister/in', 'OBM', 9),
    ('rank', 'Hauptbrandmeister/in', 'HBM', 10),
    ('course', 'MTA Basismodul', '', 1), ('course', 'MTA Abschluss (Truppmann)', '', 2), ('course', 'Truppführer', '', 3),
    ('course', 'Sprechfunker Digitalfunk', '', 4), ('course', 'Atemschutzgeräteträger', '', 5), ('course', 'Maschinist für Löschfahrzeuge', '', 6),
    ('course', 'Technische Hilfeleistung', '', 7), ('course', 'Motorkettensäge', '', 8), ('course', 'Erste Hilfe', '', 9),
    ('course', 'Gruppenführer', '', 10), ('course', 'Zugführer', '', 11), ('course', 'Leiter einer Feuerwehr', '', 12),
    ('course', 'Atemschutzgerätewart', '', 13), ('course', 'Gerätewart', '', 14), ('course', 'Jugendwart', '', 15), ('course', 'Ausbilder MTA', '', 16),
    ('honor', 'Staatliches Feuerwehr-Ehrenzeichen 25 Jahre', '', 1), ('honor', 'Staatliches Feuerwehr-Ehrenzeichen 40 Jahre', '', 2),
    ('honor', 'Steckkreuz LFV Bayern', '', 3), ('honor', 'Ehrenkommandant', '', 4),
    ('test_level', 'Stufe 1 (Bronze)', '', 1), ('test_level', 'Stufe 2 (Silber)', '', 2), ('test_level', 'Stufe 3 (Gold)', '', 3),
    ('test_level', 'Stufe 4 (Gold-Blau)', '', 4), ('test_level', 'Stufe 5 (Gold-Grün)', '', 5), ('test_level', 'Stufe 6 (Gold-Rot)', '', 6);

-- Mustertexte
INSERT IGNORE INTO doc_templates (kind, name, title, body, target, renew_months) VALUES
    ('issue', 'Sorgfaltsvereinbarung Funkmeldeempfänger', 'Sorgfaltsvereinbarung für einen Funkmeldeempfänger',
     'Ich, {name}, erhalte am {datum} von der {feuerwehr} den Funkmeldeempfänger {geraet} (Seriennummer {seriennummer}, Code {code}).\n\nDer Melder bleibt Eigentum der Gemeinde. Ich trage ihn bei Einsatzbereitschaft bei mir, behandle ihn sorgfältig, lade ihn regelmäßig und gebe ihn nicht an andere weiter. Verlust oder Schaden melde ich sofort dem Kommandanten. Bei grober Fahrlässigkeit oder Vorsatz kann ich für den Schaden haftbar gemacht werden.\n\nBeim Ausscheiden aus dem aktiven Dienst oder auf Anforderung gebe ich den Melder unverzüglich zurück.\n\n(Mustertext – bitte prüfen)', 'alle', NULL),
    ('issue', 'Schlüsselübergabe', 'Bestätigung der Schlüsselübergabe',
     'Ich, {name}, erhalte am {datum} den Schlüssel {geraet} (Code {code}) für das Gerätehaus der {feuerwehr}.\n\nIch bewahre ihn sicher auf, fertige keine Kopien an und gebe ihn nicht weiter. Verlust melde ich sofort, da eventuell Schließzylinder getauscht werden müssen. Beim Ausscheiden oder auf Anforderung gebe ich den Schlüssel zurück.\n\n(Mustertext – bitte prüfen)', 'alle', NULL),
    ('issue', 'Ausgabe persönliche Schutzausrüstung', 'Empfangsbestätigung persönliche Schutzausrüstung',
     'Ich, {name}, erhalte am {datum} folgende persönliche Schutzausrüstung: {geraet} ({kategorie}, Seriennummer {seriennummer}).\n\nIch trage sie bei Einsätzen und Übungen bestimmungsgemäß, pflege sie nach Anweisung und melde Schäden dem Gerätewart. Die Ausrüstung bleibt Eigentum der Gemeinde und ist beim Ausscheiden zurückzugeben.\n\nAusgegeben durch: {ausgebender}\n\n(Mustertext – bitte prüfen)', 'alle', NULL),
    ('return', 'Rückgabeprotokoll', 'Rückgabeprotokoll',
     '{name} gibt am {datum} folgendes Gerät zurück: {geraet} ({kategorie}, Seriennummer {seriennummer}, Code {code}).\n\nZustand bei Rückgabe: {zustand}\n\nAngenommen durch: {ausgebender}\n\n(Mustertext – bitte prüfen)', 'alle', NULL),
    ('declaration', 'Datenschutz-Einwilligung', 'Einwilligung in die Verarbeitung personenbezogener Daten',
     'Ich, {name}, geboren am {geburtsdatum}, willige ein, dass die {feuerwehr} meine Angaben (Name, Anschrift, Kontaktdaten, Geburtsdatum, Ausbildungs- und Dienstdaten) zur Organisation des Feuerwehrdienstes und des Vereins verarbeitet. Die Daten werden nicht an Dritte weitergegeben, außer wo es gesetzlich vorgeschrieben ist (z. B. Gemeinde, Kreisbrandinspektion, Versicherung).\n\nIch kann die Einwilligung jederzeit mit Wirkung für die Zukunft widerrufen. Meine Rechte auf Auskunft, Berichtigung und Löschung bleiben unberührt.\n\n(Mustertext – bitte prüfen)', 'alle', NULL),
    ('declaration', 'Einwilligung Fotos und Veröffentlichung', 'Einwilligung zu Fotos und Veröffentlichung',
     'Ich, {name}, bin einverstanden, dass Fotos und Videos, auf denen ich bei Einsätzen, Übungen und Veranstaltungen zu sehen bin, auf der Website, in sozialen Medien und in der Presse der {feuerwehr} veröffentlicht werden. Ich kann die Einwilligung jederzeit widerrufen; bereits gedruckte Veröffentlichungen bleiben davon unberührt.\n\n(Mustertext – bitte prüfen)', 'alle', 24),
    ('declaration', 'Verschwiegenheitserklärung', 'Verpflichtung zur Verschwiegenheit',
     'Ich, {name}, verpflichte mich, über alle Angelegenheiten, die mir im Feuerwehrdienst bekannt werden – insbesondere Personen, Verletzungen, Einsatzorte und interne Vorgänge –, Verschwiegenheit zu bewahren. Das gilt auch in sozialen Medien und nach meinem Ausscheiden.\n\n(Mustertext – bitte prüfen)', 'aktiv', NULL),
    ('guardian', 'Einverständnis Erziehungsberechtigte', 'Einverständniserklärung der Erziehungsberechtigten',
     'Ich, {erziehungsberechtigter}, bin als Erziehungsberechtigte/r einverstanden, dass {name}, geboren am {geburtsdatum}, an den Übungen, Ausbildungen, Fahrten und Veranstaltungen der Jugendfeuerwehr der {feuerwehr} teilnimmt. Die Teilnahme an Einsätzen ist nicht erlaubt.\n\nGesundheitliche Besonderheiten teile ich dem Jugendwart unaufgefordert mit. Änderungen der Kontaktdaten melde ich umgehend.\n\n(Mustertext – bitte prüfen)', 'jugend', 12);

-- Album für die Fahrzeugbilder
INSERT IGNORE INTO gl_albums (id, name, sort) VALUES (2, 'Fahrzeuge', 2);

-- Fahrzeuge mit Bildern (Bilder liegen in assets/galerie/)
INSERT IGNORE INTO fz_vehicles (id, slug, short, kind, callsign, chassis, text, credit, archived, sort) VALUES
    (1, 'tsf-w', 'TSF-W', 'Tragkraftspritzenfahrzeug mit Wasser', 'Florian Mariakirchen 46/1', 'MAN TGL', 'Unser Löschfahrzeug für Brandbekämpfung und technische Hilfeleistung.', 'Blaulichtbilder Niederbayern, Furtner & Ammer, Feuerwehr Mariakirchen', 0, 1),
    (2, 'mtw', 'MTW', 'Mannschaftstransportwagen', 'Florian Mariakirchen 14/1', 'Renault Master', 'Für den Transport von Einsatzkräften und Material.', 'Blaulichtbilder Niederbayern', 0, 2),
    (3, 'lf-8', 'LF 8', 'Löschgruppenfahrzeug', '', 'Mercedes-Benz 711D Ziegler', 'Mit Vorbaupumpe. Nicht mehr bei unserer Feuerwehr im Dienst.', 'Blaulichtbilder Niederbayern', 1, 3);
INSERT IGNORE INTO gl_images (name, alt, credit, width, height, small_width, album_id) VALUES
    ('tsf-w-front-geschlossen', 'TSF-W von vorne links mit geschlossenen Geräteräumen', '', 1440, 960, 720, 2),
    ('tsf-w-front-offen', 'TSF-W von vorne links mit geöffneten Geräteräumen und eingeschaltetem Blaulicht', '', 1440, 960, 720, 2),
    ('tsf-w-nacht', 'TSF-W nachts im Regen mit beleuchteten Geräteräumen und ausgefahrenem Lichtmast', '', 1440, 1800, 720, 2),
    ('tsf-w-heck-geschlossen', 'TSF-W von hinten rechts mit geschlossenen Geräteräumen', '', 1440, 960, 720, 2),
    ('tsf-w-heck-offen', 'TSF-W von hinten rechts mit geöffneten Geräteräumen und der Tragkraftspritze im Heck', '', 1440, 960, 720, 2),
    ('tsf-w-lichtmast', 'TSF-W von vorne rechts mit ausgefahrenem Lichtmast', '', 1440, 958, 720, 2),
    ('mtw-front', 'MTW von vorne links', 'Blaulichtbilder Niederbayern', 1280, 853, 720, 2),
    ('mtw-heck-geschlossen', 'MTW von hinten rechts', 'Blaulichtbilder Niederbayern', 1280, 853, 720, 2),
    ('mtw-heck-offen', 'MTW von hinten rechts mit geöffneten Türen und Blick auf die Beladung', 'Blaulichtbilder Niederbayern', 1280, 853, 720, 2),
    ('lf-8-front', 'LF 8 von vorne rechts mit Vorbaupumpe', 'Blaulichtbilder Niederbayern', 1066, 711, 720, 2);
INSERT IGNORE INTO fz_images (vehicle_id, image, sort) VALUES
    (1, 'tsf-w-front-geschlossen', 1),
    (1, 'tsf-w-front-offen', 2),
    (1, 'tsf-w-nacht', 3),
    (1, 'tsf-w-heck-geschlossen', 4),
    (1, 'tsf-w-heck-offen', 5),
    (1, 'tsf-w-lichtmast', 6),
    (2, 'mtw-front', 1),
    (2, 'mtw-heck-geschlossen', 2),
    (2, 'mtw-heck-offen', 3),
    (3, 'lf-8-front', 1);

-- Kassen-Kategorien
INSERT IGNORE INTO ks_categories (id, name, sphere, sort) VALUES
    (1, 'Mitgliedsbeiträge', 'ideell', 1), (2, 'Spenden', 'ideell', 2), (3, 'Zuschüsse', 'ideell', 3), (4, 'Kameradschaftspflege', 'ideell', 4),
    (5, 'Ehrungen und Geschenke', 'ideell', 5), (6, 'Ausrüstung', 'ideell', 6), (7, 'Versicherungen und Beiträge an Verbände', 'ideell', 7),
    (8, 'Kontoführung', 'ideell', 8), (9, 'Zinsen', 'vermoegen', 20), (10, 'Feste: Einnahmen', 'wirtschaft', 30), (11, 'Feste: Ausgaben', 'wirtschaft', 31),
    (12, 'Sonstiges', 'ideell', 99);

-- Weitere Dokument-Kategorien
INSERT IGNORE INTO dc_categories (id, name, sort) VALUES
    (5, 'Fahrzeugschein', 20), (6, 'Prüfbericht', 21), (7, 'Versicherung', 22), (8, 'Vertrag', 30), (9, 'Beleg', 40);
