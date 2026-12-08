-- Karte (pages/admin/karte/, logic/karte.php, logic/karte.js): interne Karte auf OpenStreetMap mit selbst definierten Ebenen, Arten und Objekten.
-- map_layers: Ebenen (Wasser, Gebäude, Gefahren …), sort = Reihenfolge; an Rollen binden über role_access (kind 'ebene').
-- map_kinds: Arten in einer Ebene. geometry = point | line | area; short + color = Marker (Punkte), color + dashed = Linie bzw. Fläche;
--   fields = Felder als Text, je Zeile „Name: Typ …“ (Text, Zahl [Einheit], Auswahl a, b, …, Datum, Ja/Nein, Verweis Art[, Art]), siehe km_fields().
-- map_objects: geom = Koordinaten als JSON: Punkt [lat, lng], Linie [[[lat, lng], …], …] (Stränge), Fläche [[[lat, lng], …], …] (Umrisse);
--   lat/lng = Bezugspunkt (Punkt selbst bzw. Mitte, NULL = noch nicht gezeichnet); vals = Feldwerte als JSON {Feldschlüssel: Wert}; photo = Name in logic/data/fotos/.
-- map_filters: gespeicherte Filter: kinds = Art-IDs (Komma), conds = Bedingungen als Text (je Zeile „Feld Vergleich Wert“, siehe km_conds()),
--   radius (m) und max_hits gelten in der Einsatzansicht ab dem Einsatzort; list_fields = Felder in der Ergebnisliste (Komma); auto = im Einsatz gleich angewandt.
-- ez_incidents.lat/lng: Lage eines Einsatzes (in der Karte gesetzt), für die Einsatzansicht.
-- Neues Recht „Karte“ (karte, am Ende des SET): Lesen = ansehen und Einsatzansicht, Schreiben = pflegen.
-- Vorbelegt: Schreiben für jede Rolle, die die Inventur schreiben darf, Lesen für „Alle Angemeldeten“ (gw_settings all_read_permissions).
SET @done := (SELECT COUNT(*) FROM schema_migrations WHERE name = '0017-karte');
SET @sql := IF(
    (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'permissions') NOT LIKE '%''karte''%',
    'ALTER TABLE roles
        MODIFY permissions      SET(''benutzer'', ''einsaetze'', ''termine'', ''inhalte'', ''uebungen'', ''fahrzeuge'', ''kasse'', ''geraete'', ''maengel'', ''mitglieder'', ''personal'', ''dokumente'', ''galerie'', ''mcp'', ''jugend'', ''stammtisch'', ''spiel'', ''karte'') NOT NULL DEFAULT '''',
        MODIFY read_permissions SET(''benutzer'', ''einsaetze'', ''termine'', ''inhalte'', ''uebungen'', ''fahrzeuge'', ''kasse'', ''geraete'', ''maengel'', ''mitglieder'', ''personal'', ''dokumente'', ''galerie'', ''mcp'', ''jugend'', ''stammtisch'', ''spiel'', ''karte'') NOT NULL DEFAULT ''''',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE roles SET permissions = CONCAT(permissions, ',karte') WHERE @done = 0 AND FIND_IN_SET('geraete', permissions) AND NOT FIND_IN_SET('karte', permissions);
INSERT INTO gw_settings (name, value) SELECT 'all_read_permissions', 'karte' FROM DUAL WHERE @done = 0
    ON DUPLICATE KEY UPDATE value = IF(FIND_IN_SET('karte', gw_settings.value), gw_settings.value, CONCAT_WS(',', NULLIF(gw_settings.value, ''), 'karte'));

CREATE TABLE IF NOT EXISTS map_layers (
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(60) NOT NULL,
    sort  SMALLINT NOT NULL DEFAULT 0,
    UNIQUE KEY map_layers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS map_kinds (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    layer_id  INT UNSIGNED NOT NULL,
    name      VARCHAR(60) NOT NULL,
    geometry  VARCHAR(5) NOT NULL DEFAULT 'point',
    short     VARCHAR(3) NOT NULL DEFAULT '',
    color     CHAR(7) NOT NULL,
    dashed    TINYINT(1) NOT NULL DEFAULT 0,
    fields    TEXT NOT NULL,
    UNIQUE KEY map_kinds_name (layer_id, name),
    CONSTRAINT map_kinds_layer FOREIGN KEY (layer_id) REFERENCES map_layers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS map_objects (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind_id     INT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL DEFAULT '',
    geom        JSON NULL,
    lat         DECIMAL(9,6) NULL,
    lng         DECIMAL(9,6) NULL,
    vals        JSON NULL,
    note        TEXT NOT NULL,
    photo       VARCHAR(40) NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT map_objects_kind FOREIGN KEY (kind_id) REFERENCES map_kinds (id),
    CONSTRAINT map_objects_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS map_filters (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name      VARCHAR(80) NOT NULL,
    kinds     VARCHAR(500) NOT NULL DEFAULT '',
    conds     TEXT NOT NULL,
    radius    INT UNSIGNED NULL,
    max_hits  SMALLINT UNSIGNED NULL,
    list_fields VARCHAR(300) NOT NULL DEFAULT '',
    auto      TINYINT(1) NOT NULL DEFAULT 0,
    sort      SMALLINT NOT NULL DEFAULT 0,
    UNIQUE KEY map_filters_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ez_incidents' AND COLUMN_NAME = 'lat') = 0,
    'ALTER TABLE ez_incidents ADD COLUMN lat DECIMAL(9,6) NULL AFTER place, ADD COLUMN lng DECIMAL(9,6) NULL AFTER lat',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0017-karte');
