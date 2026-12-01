-- Datenbank von FIREWARE (Verwaltungsbereich). Einspielen (als root, legt Tabellen an): mysql <datenbank> < logic/tools/schema.sql
-- Die Datei lässt sich erneut einspielen, ohne Daten zu verlieren.
-- Die Rollen sind fest vorgegeben; Benutzer werden im Verwaltungsbereich angelegt (den ersten Admin: logic/tools/benutzer.php).

CREATE TABLE IF NOT EXISTS roles (
    id          TINYINT UNSIGNED PRIMARY KEY,
    name        VARCHAR(60) NOT NULL UNIQUE,
    -- Was die Rolle im Verwaltungsbereich darf; neue Bereiche hier ergänzen, abfragen mit auth_can().
    -- geraete: Inventur vollständig (Geräte, Standorte, Prüfungen, Inventur, Einstellungen); maengel: Geräte ansehen und Mängel melden
    -- mitglieder: Kartei mit Stammdaten und Verein; personal: Kartei mit Stammdaten und Dienstakte (uebungen sieht dort nur die Jugend)
    -- dokumente: Vorlagen für Unterschriften verwalten, offene und unterschriebene Dokumente aller Personen
    permissions SET('benutzer', 'einsaetze', 'termine', 'inhalte', 'uebungen', 'fahrzeuge', 'kasse', 'geraete', 'maengel', 'mitglieder', 'personal', 'dokumente') NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO roles (id, name, permissions) VALUES
    (1, 'Admin',                  'benutzer,einsaetze,termine,inhalte,uebungen,fahrzeuge,kasse,geraete,maengel,mitglieder,personal,dokumente'),
    (2, 'Kommandant',             'einsaetze,termine,inhalte,uebungen,fahrzeuge,geraete,maengel,personal,dokumente'),
    (3, 'Stellv. Kommandant',     'einsaetze,termine,inhalte,uebungen,fahrzeuge,geraete,maengel,personal'),
    (4, 'Vorstand',               'termine,inhalte,maengel,mitglieder,dokumente'),
    (5, 'Kassier',                'kasse,maengel,mitglieder'),
    (6, 'Schriftführer',          'termine,inhalte,maengel,mitglieder'),
    (7, 'Jugendwart',             'termine,uebungen,maengel'),
    (8, 'Gerätewart',             'fahrzeuge,geraete,maengel'),
    (9, 'Kamerad',                'maengel')
ON DUPLICATE KEY UPDATE name = VALUES(name), permissions = VALUES(permissions);

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(254) NOT NULL UNIQUE,
    name          VARCHAR(120) NOT NULL DEFAULT '',
    password_hash VARCHAR(255) NOT NULL,
    -- Zweiter Faktor per Authenticator-App (TOTP, Base32); leer = Code per E-Mail. totp_last: zuletzt benutzter Zeitschritt
    totp_secret   VARCHAR(64) NULL,
    totp_last     INT UNSIGNED NOT NULL DEFAULT 0,
    role_id       TINYINT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login    DATETIME NULL,
    CONSTRAINT users_role FOREIGN KEY (role_id) REFERENCES roles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fehlversuche beim Anmelden, je Gerät (IP-Adresse nur als Hash)
CREATE TABLE IF NOT EXISTS login_attempts (
    ip_hash      CHAR(64) NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Passkeys: öffentlicher Schlüssel je Gerät des Benutzers
CREATE TABLE IF NOT EXISTS passkeys (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    credential_id VARBINARY(255) NOT NULL UNIQUE,
    public_key    TEXT NOT NULL,
    sign_count    INT UNSIGNED NOT NULL DEFAULT 0,
    label         VARCHAR(80) NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used     DATETIME NULL,
    CONSTRAINT passkeys_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Inventur (pages/admin/geraete/) ----------

-- Einstellungen als Schlüssel/Wert (siehe gw_settings() in logic/geraete.php)
CREATE TABLE IF NOT EXISTS gw_settings (
    name  VARCHAR(40) PRIMARY KEY,
    value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jeder QR-Code. target leer = auf Vorrat gedruckt und noch frei.
CREATE TABLE IF NOT EXISTS gw_codes (
    code        CHAR(8) PRIMARY KEY,
    target      ENUM('item', 'location') NULL,
    target_id   INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (target, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standorte als Baum, beliebig tief (Gerätehaus › Lager › Regal 1, TSF-W › Links › G1). description: freie Beschreibung (z. B. Fahrzeug, Regal).
-- photo: Foto des Standorts; x/y/w/h: Lage eines Standorts als Kasten auf dem Foto seines übergeordneten, in Prozent (leer = automatisch)
CREATE TABLE IF NOT EXISTS gw_locations (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id  INT UNSIGNED NULL,
    name       VARCHAR(120) NOT NULL,
    description VARCHAR(80) NOT NULL DEFAULT '',
    sort       SMALLINT NOT NULL DEFAULT 0,
    x DECIMAL(5,2) NULL, y DECIMAL(5,2) NULL, w DECIMAL(5,2) NULL, h DECIMAL(5,2) NULL,
    photo      VARCHAR(80) NULL,
    CONSTRAINT gw_locations_parent FOREIGN KEY (parent_id) REFERENCES gw_locations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gw_categories (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mitgliederkartei: jede Person einmal, mit Verein- und Dienstteil (logic/mitglieder.php). Steht vor gw_items (Träger von Geräten).
CREATE TABLE IF NOT EXISTS mb_people (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name     VARCHAR(80) NOT NULL,
    last_name      VARCHAR(80) NOT NULL,
    birth_date     DATE NULL,
    street         VARCHAR(120) NOT NULL DEFAULT '',
    zip            VARCHAR(10) NOT NULL DEFAULT '',
    city           VARCHAR(80) NOT NULL DEFAULT '',
    phone          VARCHAR(40) NOT NULL DEFAULT '',
    mobile         VARCHAR(40) NOT NULL DEFAULT '',
    email          VARCHAR(254) NOT NULL DEFAULT '',
    notes          TEXT NOT NULL,
    user_id        INT UNSIGNED NULL UNIQUE,
    -- Verein: club_kind leer = kein Vereinsmitglied
    club_kind      ENUM('', 'aktiv', 'foerdernd', 'ehren') NOT NULL DEFAULT '',
    club_since     DATE NULL,
    club_until     DATE NULL,
    -- Dienst: division leer = nie im Feuerwehrdienst
    division       ENUM('', 'kinder', 'jugend', 'aktiv', 'ehemalig') NOT NULL DEFAULT '',
    service_since  DATE NULL,
    service_until  DATE NULL,
    licence        VARCHAR(60) NOT NULL DEFAULT '',
    size_jacket    VARCHAR(10) NOT NULL DEFAULT '',
    size_trousers  VARCHAR(10) NOT NULL DEFAULT '',
    size_boots     VARCHAR(10) NOT NULL DEFAULT '',
    size_gloves    VARCHAR(10) NOT NULL DEFAULT '',
    size_helmet    VARCHAR(10) NOT NULL DEFAULT '',
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT mb_people_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auswahllisten der Dienstakte: Lehrgänge (course), Dienstgrade (rank), Ehrungen (honor), Leistungsprüfungsstufen (test_level)
CREATE TABLE IF NOT EXISTS mb_catalog (
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind  ENUM('course', 'rank', 'honor', 'test_level') NOT NULL,
    name  VARCHAR(120) NOT NULL,
    short VARCHAR(20) NOT NULL DEFAULT '',
    sort  SMALLINT NOT NULL DEFAULT 0,
    UNIQUE KEY mb_catalog_name (kind, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verlauf einer Person. Verein: club_office, club_honor. Dienst: rank, function, course, honor, test, driver,
-- Atemschutz g26, load_test, drill (date_to = gültig bis, fit = geeignet; keine Befunde). reminded: für diese Frist erinnert
CREATE TABLE IF NOT EXISTS mb_entries (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id   INT UNSIGNED NOT NULL,
    kind        ENUM('club_office', 'club_honor', 'rank', 'function', 'course', 'honor', 'test', 'driver', 'g26', 'load_test', 'drill') NOT NULL,
    catalog_id  INT UNSIGNED NULL,
    text        VARCHAR(160) NOT NULL DEFAULT '',
    date_from   DATE NULL,
    date_to     DATE NULL,
    place       VARCHAR(120) NOT NULL DEFAULT '',
    fit         TINYINT(1) NULL,
    reminded    DATE NULL,
    KEY mb_entries_person (person_id, kind),
    CONSTRAINT mb_entries_person FOREIGN KEY (person_id) REFERENCES mb_people (id) ON DELETE CASCADE,
    CONSTRAINT mb_entries_catalog FOREIGN KEY (catalog_id) REFERENCES mb_catalog (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nachweise zu Einträgen, abgelegt unter logic/data/nachweise/<disk_name> (von außen gesperrt)
CREATE TABLE IF NOT EXISTS mb_files (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entry_id    INT UNSIGNED NOT NULL,
    name        VARCHAR(200) NOT NULL,
    disk_name   CHAR(32) NOT NULL UNIQUE,
    size        INT UNSIGNED NOT NULL,
    CONSTRAINT mb_files_entry FOREIGN KEY (entry_id) REFERENCES mb_entries (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Geräte. Beim Tausch zeigt predecessor_id auf das ausgemusterte Vorgerät.
CREATE TABLE IF NOT EXISTS gw_items (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(160) NOT NULL,
    category_id    INT UNSIGNED NULL,
    location_id    INT UNSIGNED NULL,
    manufacturer   VARCHAR(120) NOT NULL DEFAULT '',
    serial         VARCHAR(120) NOT NULL DEFAULT '',
    notes          TEXT NOT NULL,
    status         ENUM('ok', 'mangel', 'defekt', 'ausgemustert') NOT NULL DEFAULT 'ok',
    predecessor_id INT UNSIGNED NULL,
    holder_id      INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    retired_at     DATETIME NULL,
    CONSTRAINT gw_items_category FOREIGN KEY (category_id) REFERENCES gw_categories (id) ON DELETE SET NULL,
    CONSTRAINT gw_items_location FOREIGN KEY (location_id) REFERENCES gw_locations (id) ON DELETE SET NULL,
    CONSTRAINT gw_items_predecessor FOREIGN KEY (predecessor_id) REFERENCES gw_items (id),
    CONSTRAINT gw_items_holder FOREIGN KEY (holder_id) REFERENCES mb_people (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prüfvorlagen. is_external: darf der Gerätewart nicht selbst prüfen, geht an external_body (z. B. Elektrofachkraft).
-- Eine Vorlage mit Kategorie gilt automatisch für jedes Gerät dieser Kategorie.
CREATE TABLE IF NOT EXISTS gw_templates (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(120) NOT NULL,
    category_id     INT UNSIGNED NULL,
    interval_months SMALLINT UNSIGNED NOT NULL,
    is_external     TINYINT(1) NOT NULL DEFAULT 0,
    external_body   VARCHAR(120) NOT NULL DEFAULT '',
    points          TEXT NOT NULL,
    CONSTRAINT gw_templates_category FOREIGN KEY (category_id) REFERENCES gw_categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Welche Prüfung für welches Gerät gilt und wann sie fällig ist (leer = noch nie geprüft)
CREATE TABLE IF NOT EXISTS gw_item_templates (
    item_id     INT UNSIGNED NOT NULL,
    template_id INT UNSIGNED NOT NULL,
    next_due    DATE NULL,
    reminded    DATE NULL,
    PRIMARY KEY (item_id, template_id),
    CONSTRAINT gw_it_item FOREIGN KEY (item_id) REFERENCES gw_items (id) ON DELETE CASCADE,
    CONSTRAINT gw_it_template FOREIGN KEY (template_id) REFERENCES gw_templates (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prüfprotokolle. Eine Korrektur ist eine neue Version mit derselben Nummer; die alte bleibt unverändert.
-- status: entwurf > geprueft (Prüfer hat bestätigt) > freigegeben (gesperrt)
CREATE TABLE IF NOT EXISTS gw_inspections (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    number                VARCHAR(20) NOT NULL,
    version               SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    item_id               INT UNSIGNED NOT NULL,
    template_id           INT UNSIGNED NULL,
    template_name         VARCHAR(120) NOT NULL,
    performed_on          DATE NOT NULL,
    performed_by          VARCHAR(160) NOT NULL DEFAULT '',
    result                ENUM('bestanden', 'mangel', 'nicht_bestanden') NOT NULL,
    points                JSON NOT NULL,
    notes                 TEXT NOT NULL,
    correction_note       TEXT NULL,
    status                ENUM('entwurf', 'geprueft', 'freigegeben') NOT NULL DEFAULT 'entwurf',
    inspector_id          INT UNSIGNED NOT NULL,
    approver_id           INT UNSIGNED NOT NULL,
    inspector_confirmed_at DATETIME NULL,
    approved_at           DATETIME NULL,
    created_by            INT UNSIGNED NOT NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (number, version),
    CONSTRAINT gw_insp_item FOREIGN KEY (item_id) REFERENCES gw_items (id),
    CONSTRAINT gw_insp_template FOREIGN KEY (template_id) REFERENCES gw_templates (id) ON DELETE SET NULL,
    CONSTRAINT gw_insp_inspector FOREIGN KEY (inspector_id) REFERENCES users (id),
    CONSTRAINT gw_insp_approver FOREIGN KEY (approver_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mängelmeldungen; photo liegt in logic/data/fotos/
CREATE TABLE IF NOT EXISTS gw_defects (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id     INT UNSIGNED NOT NULL,
    reported_by INT UNSIGNED NULL,
    text        TEXT NOT NULL,
    photo       VARCHAR(80) NULL,
    unready     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    resolved_by INT UNSIGNED NULL,
    resolution  TEXT NULL,
    CONSTRAINT gw_def_item FOREIGN KEY (item_id) REFERENCES gw_items (id),
    CONSTRAINT gw_def_reporter FOREIGN KEY (reported_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT gw_def_resolver FOREIGN KEY (resolved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inventur je Standort (location_id NULL = alle Standorte): Soll beim Start festgehalten (expected), gefunden per Scan oder Haken (found)
CREATE TABLE IF NOT EXISTS gw_inventories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location_id INT UNSIGNED NULL,
    started_by  INT UNSIGNED NULL,
    started_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    CONSTRAINT gw_inv_location FOREIGN KEY (location_id) REFERENCES gw_locations (id) ON DELETE CASCADE,
    CONSTRAINT gw_inv_user FOREIGN KEY (started_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gw_inventory_items (
    inventory_id INT UNSIGNED NOT NULL,
    item_id      INT UNSIGNED NOT NULL,
    expected     TINYINT(1) NOT NULL,
    found        TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (inventory_id, item_id),
    CONSTRAINT gw_ii_inventory FOREIGN KEY (inventory_id) REFERENCES gw_inventories (id) ON DELETE CASCADE,
    CONSTRAINT gw_ii_item FOREIGN KEY (item_id) REFERENCES gw_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jugendfeuerwehr: Übungen zum Weitergeben an andere Jugendwarte und Lernvideos (Links).
-- is_public = 1 steht auch auf der Website, sonst nur in FIREWARE. category ist eine frei getippte Rubrik.
CREATE TABLE IF NOT EXISTS jf_exercises (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(160) NOT NULL,
    category    VARCHAR(80) NOT NULL DEFAULT '',
    description TEXT NOT NULL,
    is_public   TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Die Dateien liegen unter logic/data/uebungen/<disk_name> (von außen gesperrt), name ist der Name zum Herunterladen
CREATE TABLE IF NOT EXISTS jf_files (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exercise_id INT UNSIGNED NOT NULL,
    name        VARCHAR(200) NOT NULL,
    disk_name   CHAR(32) NOT NULL UNIQUE,
    size        INT UNSIGNED NOT NULL,
    CONSTRAINT jf_file_exercise FOREIGN KEY (exercise_id) REFERENCES jf_exercises (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jf_videos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(160) NOT NULL,
    url         VARCHAR(500) NOT NULL,
    category    VARCHAR(80) NOT NULL DEFAULT '',
    description TEXT NOT NULL,
    is_public   TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dokumente mit Unterschrift auf dem Bildschirm (logic/dokumente.php). Vorlagen: Text mit Platzhaltern wie {name}, {geraet};
-- issue/return gelten für Inventur-Kategorien (keine = für alle), declaration/guardian für eine Personengruppe (target), ggf. mit Erneuerung
CREATE TABLE IF NOT EXISTS doc_templates (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind         ENUM('issue', 'return', 'declaration', 'guardian') NOT NULL,
    name         VARCHAR(120) NOT NULL UNIQUE,
    title        VARCHAR(160) NOT NULL,
    body         TEXT NOT NULL,
    target       ENUM('alle', 'aktiv', 'jugend', 'verein') NOT NULL DEFAULT 'alle',
    renew_months SMALLINT UNSIGNED NULL,
    active       TINYINT(1) NOT NULL DEFAULT 1,
    version      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS doc_template_categories (
    template_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (template_id, category_id),
    CONSTRAINT doc_tc_template FOREIGN KEY (template_id) REFERENCES doc_templates (id) ON DELETE CASCADE,
    CONSTRAINT doc_tc_category FOREIGN KEY (category_id) REFERENCES gw_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ein unterschriebenes Dokument ist unveränderlich: Text, Daten und Unterschriften (Striche als JSON, Koordinaten 0..1) so,
-- wie unterschrieben wurde. checksum = SHA-256 darüber. data ist JSON als TEXT: eine JSON-Spalte würde die Reihenfolge ändern. Für ungültig erklärt bleibt es mit Grund im Archiv.
CREATE TABLE IF NOT EXISTS documents (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    number           VARCHAR(20) NOT NULL UNIQUE,
    template_id      INT UNSIGNED NULL,
    template_version SMALLINT UNSIGNED NOT NULL,
    kind             ENUM('issue', 'return', 'declaration', 'guardian') NOT NULL,
    person_id        INT UNSIGNED NOT NULL,
    item_id          INT UNSIGNED NULL,
    title            VARCHAR(160) NOT NULL,
    body             TEXT NOT NULL,
    data             TEXT NOT NULL,
    signer_name      VARCHAR(160) NOT NULL,
    signature        MEDIUMTEXT NOT NULL,
    second_name      VARCHAR(160) NULL,
    second_signature MEDIUMTEXT NULL,
    user_id          INT UNSIGNED NULL,
    signed_at        DATETIME NOT NULL,
    checksum         CHAR(64) NOT NULL,
    voided_at        DATETIME NULL,
    void_reason      VARCHAR(255) NULL,
    KEY documents_person (person_id, template_id),
    CONSTRAINT documents_template FOREIGN KEY (template_id) REFERENCES doc_templates (id) ON DELETE SET NULL,
    CONSTRAINT documents_person FOREIGN KEY (person_id) REFERENCES mb_people (id) ON DELETE CASCADE,
    CONSTRAINT documents_item FOREIGN KEY (item_id) REFERENCES gw_items (id) ON DELETE SET NULL,
    CONSTRAINT documents_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mustertexte zum Start; vor dem ersten Einsatz prüfen und anpassen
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
