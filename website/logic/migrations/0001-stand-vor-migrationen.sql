-- Datenbank von FIREWARE (Verwaltungsbereich): GRUNDSTAND. Auf einer leeren Datenbank legt diese Datei alles an (Tabellen, Rollen,
-- Mustertexte, Kategorien, Alben, die drei Fahrzeuge mit Bildern), auf einer älteren zieht sie nach, was fehlt.
-- Mehrfach ausführbar ohne Datenverlust (IF NOT EXISTS, INSERT IGNORE). Aber: gelöschte Grunddaten (z. B. eine Rolle, Vorlage oder
-- das LF 8) kommen beim erneuten Einspielen wieder.
-- Neue Installation: leere Datenbank, phpMyAdmin → Importieren → diese Datei. Das legt auch den ersten Admin an (ganz unten).
-- Ab dem Prod-Release NICHT MEHR ÄNDERN: jede weitere Änderung an der Datenbank ist eine neue Datei 0002-… (siehe logic/migrate.php).
-- Rollen und Benutzer pflegt der Admin in FIREWARE (Admin ▸ Rollen / Benutzer); den ersten Admin: logic/tools/benutzer.php.
-- Die Rollen unten sind nur der Anfangsstand: erneutes Einspielen ändert vorhandene Rollen nicht.

CREATE TABLE IF NOT EXISTS roles (
    id          TINYINT UNSIGNED PRIMARY KEY,
    name        VARCHAR(60) NOT NULL UNIQUE,
    -- Was die Rolle im Verwaltungsbereich darf; neue Rechte per Migration in beiden SETs und in AUTH_RIGHTS (logic/auth.php) ergänzen,
    -- abfragen mit auth_can() (lesen) bzw. auth_can_write() (schreiben).
    -- geraete: Inventur vollständig (Geräte, Standorte, Prüfungen, Inventur, Einstellungen); maengel: Geräte ansehen und Mängel melden
    -- mitglieder: Kartei mit Stammdaten und Verein; personal: Kartei mit Stammdaten und Dienstakte (uebungen sieht dort nur die Jugend)
    -- dokumente: Vorlagen für Unterschriften verwalten, offene und unterschriebene Dokumente aller Personen
    -- galerie: Bilder hochladen und in Textseiten, Fahrzeugen und Einsätzen verwenden
    -- kasse: Kassenbuch, Mitgliedsbeiträge mit Zahlungsdaten (IBAN), SEPA-Lastschrift, Jahresabschluss
    -- mcp: Schlüssel für den MCP-Zugang (pages/mcp.php) anlegen und benutzen; nur als Schreibrecht sinnvoll
    -- permissions: darf lesen und schreiben; read_permissions: darf nur lesen (ansehen, exportieren). Ein Recht steht höchstens in einer der beiden.
    permissions      SET('benutzer', 'einsaetze', 'termine', 'inhalte', 'uebungen', 'fahrzeuge', 'kasse', 'geraete', 'maengel', 'mitglieder', 'personal', 'dokumente', 'galerie', 'mcp') NOT NULL DEFAULT '',
    read_permissions SET('benutzer', 'einsaetze', 'termine', 'inhalte', 'uebungen', 'fahrzeuge', 'kasse', 'geraete', 'maengel', 'mitglieder', 'personal', 'dokumente', 'galerie', 'mcp') NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO roles (id, name, permissions) VALUES
    (1, 'Admin',                  'benutzer,einsaetze,termine,inhalte,uebungen,fahrzeuge,kasse,geraete,maengel,mitglieder,personal,dokumente,galerie,mcp'),
    (2, 'Kommandant',             'einsaetze,termine,inhalte,uebungen,fahrzeuge,geraete,maengel,personal,dokumente'),
    (3, 'Stellv. Kommandant',     'einsaetze,termine,inhalte,uebungen,fahrzeuge,geraete,maengel,personal'),
    (4, 'Vorstand',               'termine,inhalte,maengel,mitglieder,dokumente'),
    (5, 'Kassier',                'kasse,maengel,mitglieder'),
    (6, 'Schriftführer',          'termine,inhalte,maengel,mitglieder'),
    (7, 'Jugendwart',             'termine,uebungen,maengel'),
    (8, 'Gerätewart',             'fahrzeuge,geraete,maengel'),
    (9, 'Kamerad',                'maengel');
-- Kassenprüfer: Kasse nur lesen (prüfen in kasse/pruefung.php), Mängel melden
INSERT IGNORE INTO roles (id, name, permissions, read_permissions) VALUES (10, 'Kassenprüfer', 'maengel', 'kasse');

-- Zugriff auf einzelne Dinge nach Rolle, für alle Anwendungen gleich (auth.php: access_allowed, access_roles, access_save).
-- kind sagt, was gemeint ist (z. B. 'album' = gl_albums.id). Keine Zeile = alle, die das Recht der Anwendung haben; der Admin sieht immer alles.
-- Ausnahme 'termin' (tm_dates.id): bestimmt, in wessen Kalender-Abo der Termin steht; keine Zeile = alle, auch der Admin nur mit seiner Rolle.
CREATE TABLE IF NOT EXISTS role_access (
    kind      VARCHAR(20) NOT NULL,
    target_id INT UNSIGNED NOT NULL,
    role_id   TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (kind, target_id, role_id),
    CONSTRAINT role_access_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- „30 Tage angemeldet bleiben“: je Gerät ein Schlüssel im Cookie ffm_keep (selector:validator); hier nur der Hash des validator
CREATE TABLE IF NOT EXISTS auth_remember (
    selector       CHAR(24) PRIMARY KEY,
    validator_hash CHAR(64) NOT NULL,
    user_id        INT UNSIGNED NOT NULL,
    expires_at     DATETIME NOT NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_agent     VARCHAR(160) NOT NULL DEFAULT '',
    KEY auth_remember_user (user_id),
    CONSTRAINT auth_remember_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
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

-- Etiketten, die nicht mehr lesbar sind (n.i.O.) und getauscht werden müssen; kein Eintrag = i.O.
CREATE TABLE IF NOT EXISTS gw_label_issues (
    code         CHAR(8) PRIMARY KEY,
    reported_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reported_by  INT UNSIGNED NULL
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
    -- alarmierungsrelevant: die ILS plant mit diesem Gerät, ein Ausfall muss dort gemeldet werden (logic/ils.php)
    ils            TINYINT(1) NOT NULL DEFAULT 0,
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
    item_id     INT UNSIGNED NULL,          -- leer = allgemeiner Mangel ohne Gerät
    location_id INT UNSIGNED NULL,          -- wo (Standort/Fahrzeug), vor allem bei allgemeinen Mängeln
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

-- Alben der Galerie; wer ein Album sieht, steht in role_access (kind 'album'), ohne Eintrag sehen es alle mit dem Recht Galerie
CREATE TABLE IF NOT EXISTS gl_albums (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    sort SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO gl_albums (id, name, sort) VALUES (1, 'Allgemein', 1), (2, 'Fahrzeuge', 2);

-- Galerie (Anwendung Galerie, logic/galerie.php): jedes Bild einmal, in assets/galerie/<name>.jpg (groß) und <name>-klein.jpg.
-- Verwendet in Textseiten (Markdown ![…](name)), bei Fahrzeugen (fz_images) und Einsätzen (ez_images). credit: Bildquelle.
CREATE TABLE IF NOT EXISTS gl_images (
    name        VARCHAR(60) PRIMARY KEY,
    alt         VARCHAR(255) NOT NULL DEFAULT '',
    credit      VARCHAR(120) NOT NULL DEFAULT '',
    width       SMALLINT UNSIGNED NOT NULL,
    height      SMALLINT UNSIGNED NOT NULL,
    small_width SMALLINT UNSIGNED NOT NULL,
    album_id    INT UNSIGNED NOT NULL DEFAULT 1,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    uploaded_by INT UNSIGNED NULL,
    CONSTRAINT gl_images_album FOREIGN KEY (album_id) REFERENCES gl_albums (id),
    CONSTRAINT gl_images_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fahrzeuge (Anwendung Fahrzeuge, logic/fahrzeuge.php): Mittelpunkt für Website, Inventur, Fahrtenbuch und Einsätze.
-- slug: Adresse der Website-Seite (/fahrzeuge/<slug>.php), nach dem Anlegen fest. Die Bilder kommen aus der Galerie (fz_images).
-- archived: nicht mehr im Dienst (Website: „Historisches Fahrzeug“). location_id: der Standort des Fahrzeugs in der Inventur.
-- credit: Bildquellen, mit Komma getrennt, zuerst die des ersten Bildes. hu_reminded: für diese HU-Fälligkeit schon erinnert.
CREATE TABLE IF NOT EXISTS fz_vehicles (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug        VARCHAR(40) NOT NULL UNIQUE,
    short       VARCHAR(20) NOT NULL,
    kind        VARCHAR(120) NOT NULL DEFAULT '',
    callsign    VARCHAR(80) NOT NULL DEFAULT '',
    chassis     VARCHAR(120) NOT NULL DEFAULT '',
    plate       VARCHAR(20) NOT NULL DEFAULT '',
    built       SMALLINT UNSIGNED NULL,
    hu_due      DATE NULL,
    hu_reminded DATE NULL,
    text        TEXT NOT NULL,
    credit      VARCHAR(255) NOT NULL DEFAULT '',
    is_public   TINYINT(1) NOT NULL DEFAULT 1,
    archived    TINYINT(1) NOT NULL DEFAULT 0,
    location_id INT UNSIGNED NULL UNIQUE,
    sort        SMALLINT NOT NULL DEFAULT 0,
    CONSTRAINT fz_vehicles_location FOREIGN KEY (location_id) REFERENCES gw_locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ausfälle für die Leitstelle (ILS, logic/ils.php): ein Fall je Ausfall eines alarmierungsrelevanten Geräts (wird defekt) oder Fahrzeugs
-- (außer Dienst gemeldet). out_at = nicht einsatzbereit seit, off_at = bei der ILS abgemeldet, back_at = wieder einsatzbereit,
-- on_at = bei der ILS wieder angemeldet bzw. abgeschlossen. long_term: Fahrzeug voraussichtlich länger als 24 Stunden weg (zusätzlich anrufen).
CREATE TABLE IF NOT EXISTS ils_cases (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id    INT UNSIGNED NULL,
    vehicle_id INT UNSIGNED NULL,
    reason     VARCHAR(255) NOT NULL DEFAULT '',
    long_term  TINYINT(1) NOT NULL DEFAULT 0,
    out_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    off_at     DATETIME NULL,
    off_by     INT UNSIGNED NULL,
    back_at    DATETIME NULL,
    on_at      DATETIME NULL,
    on_by      INT UNSIGNED NULL,
    note       VARCHAR(255) NOT NULL DEFAULT '',
    KEY ils_cases_open (back_at),
    CONSTRAINT ils_cases_item FOREIGN KEY (item_id) REFERENCES gw_items (id) ON DELETE CASCADE,
    CONSTRAINT ils_cases_vehicle FOREIGN KEY (vehicle_id) REFERENCES fz_vehicles (id) ON DELETE CASCADE,
    CONSTRAINT ils_cases_off_by FOREIGN KEY (off_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT ils_cases_on_by FOREIGN KEY (on_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Die Bilder eines Fahrzeugs aus der Galerie; das erste (kleinste sort) steht groß oben und in der Übersicht
CREATE TABLE IF NOT EXISTS fz_images (
    vehicle_id INT UNSIGNED NOT NULL,
    image      VARCHAR(60) NOT NULL,
    sort       SMALLINT NOT NULL DEFAULT 0,
    PRIMARY KEY (vehicle_id, image),
    CONSTRAINT fz_images_vehicle FOREIGN KEY (vehicle_id) REFERENCES fz_vehicles (id) ON DELETE CASCADE,
    CONSTRAINT fz_images_image FOREIGN KEY (image) REFERENCES gl_images (name) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einsätze (Anwendung Einsätze, logic/einsaetze.php); öffentliche stehen auf der Website unter Feuerwehr › Einsätze
CREATE TABLE IF NOT EXISTS ez_incidents (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    date       DATE NOT NULL,
    time       TIME NULL,
    keyword    VARCHAR(120) NOT NULL,
    place      VARCHAR(120) NOT NULL DEFAULT '',
    text       TEXT NOT NULL,
    is_public  TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    KEY ez_incidents_date (date),
    CONSTRAINT ez_incidents_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ez_incident_vehicles (
    incident_id INT UNSIGNED NOT NULL,
    vehicle_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (incident_id, vehicle_id),
    CONSTRAINT ez_iv_incident FOREIGN KEY (incident_id) REFERENCES ez_incidents (id) ON DELETE CASCADE,
    CONSTRAINT ez_iv_vehicle FOREIGN KEY (vehicle_id) REFERENCES fz_vehicles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bilder eines Einsatzes aus der Galerie: auf der Website (öffentliche Einsätze) und im Einsatzbericht
CREATE TABLE IF NOT EXISTS ez_images (
    incident_id INT UNSIGNED NOT NULL,
    image       VARCHAR(60) NOT NULL,
    sort        SMALLINT NOT NULL DEFAULT 0,
    PRIMARY KEY (incident_id, image),
    CONSTRAINT ez_images_incident FOREIGN KEY (incident_id) REFERENCES ez_incidents (id) ON DELETE CASCADE,
    CONSTRAINT ez_images_image FOREIGN KEY (image) REFERENCES gl_images (name) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fahrtenbuch: jede Fahrt mit Anlass und Begründung; bei einem Einsatz mit Verweis darauf. Fahrer aus der Kartei.
CREATE TABLE IF NOT EXISTS fz_trips (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id  INT UNSIGNED NOT NULL,
    date        DATE NOT NULL,
    driver_id   INT UNSIGNED NULL,
    purpose     ENUM('einsatz', 'uebung', 'werkstatt', 'sonstiges') NOT NULL,
    reason      VARCHAR(255) NOT NULL,
    km_start    INT UNSIGNED NOT NULL,
    km_end      INT UNSIGNED NOT NULL,
    incident_id INT UNSIGNED NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY fz_trips_vehicle (vehicle_id, date),
    CONSTRAINT fz_trips_vehicle FOREIGN KEY (vehicle_id) REFERENCES fz_vehicles (id) ON DELETE CASCADE,
    CONSTRAINT fz_trips_driver FOREIGN KEY (driver_id) REFERENCES mb_people (id) ON DELETE SET NULL,
    CONSTRAINT fz_trips_incident FOREIGN KEY (incident_id) REFERENCES ez_incidents (id) ON DELETE SET NULL,
    CONSTRAINT fz_trips_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anfangsstand: die Fahrzeuge, wie sie bisher auf der Website standen (ihre Bilder liegen in assets/galerie/)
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

-- Termine (Anwendung Termine, logic/termine.php): kind = wo sie auf der Website stehen (feuerwehr und jugend unter
-- Feuerwehr › Übungen und Termine, verein unter Verein › Veranstaltungen); interne nur in FIREWARE. Vergangene bleiben gespeichert.
CREATE TABLE IF NOT EXISTS tm_dates (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    date       DATE NOT NULL,
    time       TIME NULL,
    title      VARCHAR(160) NOT NULL,
    place      VARCHAR(120) NOT NULL DEFAULT '',
    note       TEXT NOT NULL,
    kind       ENUM('feuerwehr', 'jugend', 'verein') NOT NULL DEFAULT 'feuerwehr',
    is_public  TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    KEY tm_dates_date (date),
    CONSTRAINT tm_dates_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kalender-Abo (logic/termine.php, pages/kalender.php): je Konto ein geheimer Link /kalender.ics?k=<token>, in Mein Konto erneuerbar.
-- Er zeigt die Termine für alle und für die Rolle des Kontos (role_access kind 'termin').
CREATE TABLE IF NOT EXISTS tm_feeds (
    user_id    INT UNSIGNED PRIMARY KEY,
    token      CHAR(32) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used  DATETIME NULL,
    CONSTRAINT tm_feeds_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inhalte (Anwendung Inhalte, logic/inhalte.php): der ganze Markdown-Text einer Textseite der Website, wenn er geändert wurde.
-- Fehlt eine Zeile, gilt der Standardtext aus CT_PAGES.
CREATE TABLE IF NOT EXISTS ct_pages (
    page       VARCHAR(80) PRIMARY KEY,
    body       MEDIUMTEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by INT UNSIGNED NULL,
    CONSTRAINT ct_pages_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kasse (Verwaltung › Kasse, logic/kasse.php): Kassenbuch des Vereins, Mitgliedsbeiträge, SEPA-Lastschrift. Beträge in Cent
-- (Einnahme positiv, Ausgabe negativ). Konten mit Anfangsbestand ab start_date; Buchungen davor gibt es nicht.
CREATE TABLE IF NOT EXISTS ks_accounts (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(80) NOT NULL UNIQUE,
    kind          ENUM('bar', 'bank') NOT NULL DEFAULT 'bank',
    iban          VARCHAR(34) NOT NULL DEFAULT '',
    bic           VARCHAR(11) NOT NULL DEFAULT '',
    start_date    DATE NOT NULL,
    start_balance BIGINT NOT NULL DEFAULT 0,
    archived      TINYINT(1) NOT NULL DEFAULT 0,
    sort          SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kategorien mit steuerlichem Bereich (ideell, Vermögensverwaltung, Zweckbetrieb, wirtschaftlicher Geschäftsbetrieb) für den Jahresabschluss.
-- 1 = Mitgliedsbeiträge braucht die Software (Beiträge, Lastschrift); umbenennen geht, löschen nicht
CREATE TABLE IF NOT EXISTS ks_categories (
    id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name   VARCHAR(80) NOT NULL UNIQUE,
    sphere ENUM('ideell', 'vermoegen', 'zweck', 'wirtschaft') NOT NULL DEFAULT 'ideell',
    sort   SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO ks_categories (id, name, sphere, sort) VALUES
    (1, 'Mitgliedsbeiträge', 'ideell', 1), (2, 'Spenden', 'ideell', 2), (3, 'Zuschüsse', 'ideell', 3), (4, 'Kameradschaftspflege', 'ideell', 4),
    (5, 'Ehrungen und Geschenke', 'ideell', 5), (6, 'Ausrüstung', 'ideell', 6), (7, 'Versicherungen und Beiträge an Verbände', 'ideell', 7),
    (8, 'Kontoführung', 'ideell', 8), (9, 'Zinsen', 'vermoegen', 20), (10, 'Feste: Einnahmen', 'wirtschaft', 30), (11, 'Feste: Ausgaben', 'wirtschaft', 31),
    (12, 'Sonstiges', 'ideell', 99);

-- Eine Buchung. nr = Belegnummer, laufend je Jahr. Umbuchung zwischen zwei Konten: zwei Zeilen mit derselben transfer_id
-- (die id der ersten), ohne Kategorie. import_ref: Fingerabdruck einer eingelesenen Umsatzzeile (Kontoauszug), gegen doppeltes Einlesen.
-- Belege sind Dokumente (documents.booking_id).
CREATE TABLE IF NOT EXISTS ks_bookings (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    account_id   INT UNSIGNED NOT NULL,
    date         DATE NOT NULL,
    nr           SMALLINT UNSIGNED NOT NULL,
    amount       BIGINT NOT NULL,
    category_id  INT UNSIGNED NULL,
    text         VARCHAR(255) NOT NULL DEFAULT '',
    counterparty VARCHAR(160) NOT NULL DEFAULT '',
    person_id    INT UNSIGNED NULL,
    transfer_id  INT UNSIGNED NULL,
    import_ref   CHAR(40) NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ks_bookings_date (date, nr),
    UNIQUE KEY ks_bookings_import (account_id, import_ref),
    CONSTRAINT ks_bookings_account FOREIGN KEY (account_id) REFERENCES ks_accounts (id),
    CONSTRAINT ks_bookings_category FOREIGN KEY (category_id) REFERENCES ks_categories (id),
    CONSTRAINT ks_bookings_person FOREIGN KEY (person_id) REFERENCES mb_people (id) ON DELETE SET NULL,
    CONSTRAINT ks_bookings_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zahlungsdaten eines Mitglieds (nur in der Kasse sichtbar). method: lastschrift braucht IBAN und Mandat (mandate_ref, mandate_date);
-- fee: eigener Jahresbeitrag in Cent statt des Satzes der Mitgliedsart (NULL = Satz). first_used: erste Lastschrift (danach Folgelastschrift)
CREATE TABLE IF NOT EXISTS ks_members (
    person_id    INT UNSIGNED PRIMARY KEY,
    method       ENUM('lastschrift', 'ueberweisung', 'bar') NOT NULL DEFAULT 'ueberweisung',
    holder       VARCHAR(70) NOT NULL DEFAULT '',
    iban         VARCHAR(34) NOT NULL DEFAULT '',
    bic          VARCHAR(11) NOT NULL DEFAULT '',
    mandate_ref  VARCHAR(35) NOT NULL DEFAULT '',
    mandate_date DATE NULL,
    first_used   DATE NULL,
    fee          INT UNSIGNED NULL,
    note         VARCHAR(255) NOT NULL DEFAULT '',
    CONSTRAINT ks_members_person FOREIGN KEY (person_id) REFERENCES mb_people (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lastschrift-Läufe: die erzeugte SEPA-Datei (pain.008) bleibt gespeichert, damit sie sich erneut herunterladen lässt
CREATE TABLE IF NOT EXISTS ks_sepa_runs (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    msg_id       VARCHAR(35) NOT NULL UNIQUE,
    year         SMALLINT UNSIGNED NOT NULL,
    collect_date DATE NOT NULL,
    count        SMALLINT UNSIGNED NOT NULL,
    total        BIGINT NOT NULL,
    xml          MEDIUMTEXT NOT NULL,
    booking_id   INT UNSIGNED NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ks_sepa_runs_booking FOREIGN KEY (booking_id) REFERENCES ks_bookings (id) ON DELETE SET NULL,
    CONSTRAINT ks_sepa_runs_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Beitrag einer Person für ein Jahr. status: offen, bezahlt (booking_id = Zahlung; bei Lastschrift die Sammelbuchung des Laufs), erlassen
CREATE TABLE IF NOT EXISTS ks_fees (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id  INT UNSIGNED NOT NULL,
    year       SMALLINT UNSIGNED NOT NULL,
    amount     INT UNSIGNED NOT NULL,
    status     ENUM('offen', 'bezahlt', 'erlassen') NOT NULL DEFAULT 'offen',
    paid_on    DATE NULL,
    booking_id INT UNSIGNED NULL,
    run_id     INT UNSIGNED NULL,
    note       VARCHAR(255) NOT NULL DEFAULT '',
    UNIQUE KEY ks_fees_person_year (person_id, year),
    CONSTRAINT ks_fees_person FOREIGN KEY (person_id) REFERENCES mb_people (id) ON DELETE CASCADE,
    CONSTRAINT ks_fees_booking FOREIGN KEY (booking_id) REFERENCES ks_bookings (id) ON DELETE SET NULL,
    CONSTRAINT ks_fees_run FOREIGN KEY (run_id) REFERENCES ks_sepa_runs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Eingereichte Rechnungen (kasse/einreichen.php, eingereicht.php); die Datei liegt bei den Dokumenten (disk_name)
CREATE TABLE IF NOT EXISTS ks_receipts (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    date        DATE NOT NULL,
    amount      BIGINT NOT NULL,
    text        VARCHAR(255) NOT NULL DEFAULT '',
    refund      TINYINT(1) NOT NULL DEFAULT 1,
    file_name   VARCHAR(200) NOT NULL,
    disk_name   CHAR(32) NOT NULL,
    size        INT UNSIGNED NOT NULL DEFAULT 0,
    status      ENUM('eingereicht', 'gebucht', 'abgelehnt') NOT NULL DEFAULT 'eingereicht',
    booking_id  INT UNSIGNED NULL,
    note        VARCHAR(500) NOT NULL DEFAULT '',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    handled_by  INT UNSIGNED NULL,
    handled_at  DATETIME NULL,
    KEY ks_receipts_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Regeln für Kontoauszüge (kasse/regeln.php): enthält Gegenseite/Text … → Kategorie (und Mitglied)
CREATE TABLE IF NOT EXISTS ks_rules (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    field       ENUM('beides', 'gegenseite', 'text') NOT NULL DEFAULT 'beides',
    pattern     VARCHAR(120) NOT NULL,
    direction   ENUM('', 'in', 'out') NOT NULL DEFAULT '',
    category_id INT UNSIGNED NOT NULL,
    person_id   INT UNSIGNED NULL,
    sort        SMALLINT NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kassenprüfung (kasse/pruefung.php): abgehakte Stichproben und je Jahr und Prüfer Bestände (JSON), Bemerkung, Abschluss
CREATE TABLE IF NOT EXISTS ks_audit_checks (
    booking_id INT UNSIGNED PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    note       VARCHAR(255) NOT NULL DEFAULT '',
    checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ks_audits (
    year     SMALLINT UNSIGNED NOT NULL,
    user_id  INT UNSIGNED NOT NULL,
    balances TEXT NOT NULL,
    result   TEXT NOT NULL,
    done_at  DATETIME NULL,
    PRIMARY KEY (year, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dokumente (Inhalte › Dokumente, logic/dokumente.php): eine Ablage für alles, hochgeladen (source 'upload') oder am Bildschirm
-- unterschrieben ('signed'). Jedes gehört zu höchstens einem: Person (auch als Nachweis zu einem Akteneintrag), Fahrzeug, Gerät,
-- Einsatz, Buchung der Kasse (Beleg), oder zu nichts (allgemein). Kategorien regeln, wer was sieht (role_access, kind 'dokumentart').
CREATE TABLE IF NOT EXISTS dc_categories (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    sort SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- 1–4 braucht die Software (Unterschriften, Nachweise, Rest); umbenennen geht, löschen nicht
INSERT IGNORE INTO dc_categories (id, name, sort) VALUES
    (1, 'Sonstiges', 99), (2, 'Ausgabe und Rückgabe', 10), (3, 'Erklärung', 11), (4, 'Nachweis', 12),
    (5, 'Fahrzeugschein', 20), (6, 'Prüfbericht', 21), (7, 'Versicherung', 22), (8, 'Vertrag', 30), (9, 'Beleg', 40);

-- Ein unterschriebenes Dokument ist unveränderlich: Text, Daten und Unterschriften (Striche als JSON, Koordinaten 0..1) so, wie
-- unterschrieben wurde; checksum = SHA-256 darüber. data ist JSON als TEXT (eine JSON-Spalte würde die Reihenfolge ändern).
-- Hochgeladene liegen in logic/data/dokumente/<disk_name> (von außen gesperrt). valid_until: läuft ab (Erinnerung); reminded: schon erinnert.
CREATE TABLE IF NOT EXISTS documents (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    number           VARCHAR(20) NOT NULL UNIQUE,
    source           ENUM('upload', 'signed') NOT NULL,
    category_id      INT UNSIGNED NOT NULL DEFAULT 1,
    title            VARCHAR(160) NOT NULL,
    note             TEXT NULL,
    person_id        INT UNSIGNED NULL,
    entry_id         INT UNSIGNED NULL,
    vehicle_id       INT UNSIGNED NULL,
    item_id          INT UNSIGNED NULL,
    incident_id      INT UNSIGNED NULL,
    booking_id       INT UNSIGNED NULL,
    valid_until      DATE NULL,
    reminded         DATE NULL,
    file_name        VARCHAR(200) NULL,
    disk_name        CHAR(32) NULL UNIQUE,
    size             INT UNSIGNED NULL,
    template_id      INT UNSIGNED NULL,
    template_version SMALLINT UNSIGNED NULL,
    kind             ENUM('issue', 'return', 'declaration', 'guardian') NULL,
    body             TEXT NULL,
    data             TEXT NULL,
    signer_name      VARCHAR(160) NULL,
    signature        MEDIUMTEXT NULL,
    second_name      VARCHAR(160) NULL,
    second_signature MEDIUMTEXT NULL,
    signed_at        DATETIME NULL,
    checksum         CHAR(64) NULL,
    voided_at        DATETIME NULL,
    void_reason      VARCHAR(255) NULL,
    user_id          INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY documents_person (person_id, template_id),
    KEY documents_valid (valid_until),
    CONSTRAINT documents_category FOREIGN KEY (category_id) REFERENCES dc_categories (id),
    CONSTRAINT documents_template FOREIGN KEY (template_id) REFERENCES doc_templates (id) ON DELETE SET NULL,
    CONSTRAINT documents_person FOREIGN KEY (person_id) REFERENCES mb_people (id) ON DELETE CASCADE,
    CONSTRAINT documents_entry FOREIGN KEY (entry_id) REFERENCES mb_entries (id) ON DELETE CASCADE,
    CONSTRAINT documents_vehicle FOREIGN KEY (vehicle_id) REFERENCES fz_vehicles (id) ON DELETE SET NULL,
    CONSTRAINT documents_item FOREIGN KEY (item_id) REFERENCES gw_items (id) ON DELETE SET NULL,
    CONSTRAINT documents_incident FOREIGN KEY (incident_id) REFERENCES ez_incidents (id) ON DELETE SET NULL,
    CONSTRAINT documents_booking FOREIGN KEY (booking_id) REFERENCES ks_bookings (id) ON DELETE SET NULL,
    CONSTRAINT documents_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- MCP-Zugang (pages/mcp.php): Schlüssel je Benutzer, angelegt unter Konto. Gespeichert ist nur der SHA-256 des Schlüssels.
CREATE TABLE IF NOT EXISTS api_tokens (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    label      VARCHAR(80) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used  DATETIME NULL,
    CONSTRAINT api_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Import-Stapel aus Altdaten (logic/import.php): über MCP angelegt, in Admin ▸ Importe geprüft und übernommen.
-- log: was das Übernehmen angelegt/geändert hat (für Rückgängig), je Zeile in im_rows.log.
CREATE TABLE IF NOT EXISTS im_batches (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    area       VARCHAR(20) NOT NULL,
    title      VARCHAR(160) NOT NULL,
    source     VARCHAR(255) NOT NULL DEFAULT '',
    status     ENUM('offen', 'uebernommen', 'verworfen', 'rueckgaengig') NOT NULL DEFAULT 'offen',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    done_by    INT UNSIGNED NULL,
    done_at    DATETIME NULL,
    KEY im_batches_status (status, created_at),
    CONSTRAINT im_batches_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT im_batches_doer FOREIGN KEY (done_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS im_rows (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id  INT UNSIGNED NOT NULL,
    nr        INT UNSIGNED NOT NULL,
    data      JSON NOT NULL,
    state     ENUM('ok', 'warnung', 'dublette', 'fehler') NOT NULL,
    messages  JSON NOT NULL,
    match_id  INT UNSIGNED NULL,
    action    ENUM('neu', 'ergaenzen', 'ueberspringen') NOT NULL,
    log       JSON NULL,
    KEY im_rows_batch (batch_id, nr),
    CONSTRAINT im_rows_batch FOREIGN KEY (batch_id) REFERENCES im_batches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Erledigte Migrationen aus logic/migrations/ (Name ohne Endung); logic/migrate.php trägt sie ein
CREATE TABLE IF NOT EXISTS schema_migrations (
    name        VARCHAR(120) PRIMARY KEY,
    applied_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mängel ohne Gerät: item_id darf leer sein, dazu location_id (nur wenn die Spalte noch fehlt)
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gw_defects' AND COLUMN_NAME = 'location_id') = 0,
    'ALTER TABLE gw_defects MODIFY item_id INT UNSIGNED NULL, ADD COLUMN location_id INT UNSIGNED NULL AFTER item_id',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Links per E-Mail, über die ein Benutzer sein Passwort selbst setzt (logic/passwortlinks.php):
-- 'einladung' für neue Konten (noch ohne Passwort; nach Ablauf wird das Konto gelöscht), 'reset' zum Zurücksetzen.
-- Je Benutzer gilt höchstens ein Link; gespeichert ist nur der Hash des Schlüssels.
CREATE TABLE IF NOT EXISTS password_links (
    user_id     INT UNSIGNED PRIMARY KEY,
    purpose     ENUM('einladung', 'reset') NOT NULL,
    token_hash  CHAR(64) NOT NULL UNIQUE,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at  DATETIME NOT NULL,
    CONSTRAINT password_links_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Erster Admin (Owner), nur auf einer Datenbank ganz ohne Benutzer – erneutes Einspielen legt nie ein Konto mit diesem Passwort an.
-- Anmelden mit info@ff-mariakirchen.de / Fireware-Start-2026 und das Passwort SOFORT unter „Mein Konto“ ändern.
INSERT INTO users (email, name, password_hash, role_id)
SELECT 'info@ff-mariakirchen.de', 'Administrator', '$2y$12$tdRlEeVxLO87WhY4YJ8XeuRClMpFfRR3z2QKeNjFABoeVVg8iBjlq', 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users);

INSERT IGNORE INTO schema_migrations (name) VALUES ('0001-stand-vor-migrationen');
