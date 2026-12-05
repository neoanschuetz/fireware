-- Neues Recht „Mitglieder: Jugend“ (jugend): in der Kartei nur Kinder und Jugend. Bisher hing das am Recht „Jugendfeuerwehr“ (uebungen),
-- das jetzt nur noch Übungen und Videos meint. Jede Rolle mit „Jugendfeuerwehr“ bekommt „Mitglieder: Jugend“ in derselben Stufe dazu
-- (Schreiben bzw. Lesen): für die Benutzer ändert sich nichts, bis der Admin die Rollen anders einstellt. 'jugend' steht am Ende des SET,
-- damit die gespeicherten Werte gleich bleiben.
SET @done := (SELECT COUNT(*) FROM schema_migrations WHERE name = '0010-recht-mitglieder-jugend');
SET @sql := IF(
    (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'permissions') NOT LIKE '%''jugend''%',
    'ALTER TABLE roles
        MODIFY permissions      SET(''benutzer'', ''einsaetze'', ''termine'', ''inhalte'', ''uebungen'', ''fahrzeuge'', ''kasse'', ''geraete'', ''maengel'', ''mitglieder'', ''personal'', ''dokumente'', ''galerie'', ''mcp'', ''jugend'') NOT NULL DEFAULT '''',
        MODIFY read_permissions SET(''benutzer'', ''einsaetze'', ''termine'', ''inhalte'', ''uebungen'', ''fahrzeuge'', ''kasse'', ''geraete'', ''maengel'', ''mitglieder'', ''personal'', ''dokumente'', ''galerie'', ''mcp'', ''jugend'') NOT NULL DEFAULT ''''',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE roles SET permissions = CONCAT(permissions, ',jugend') WHERE @done = 0 AND FIND_IN_SET('uebungen', permissions) AND NOT FIND_IN_SET('jugend', permissions);
UPDATE roles SET read_permissions = CONCAT(read_permissions, ',jugend') WHERE @done = 0 AND FIND_IN_SET('uebungen', read_permissions) AND NOT FIND_IN_SET('jugend', read_permissions);

INSERT IGNORE INTO schema_migrations (name) VALUES ('0010-recht-mitglieder-jugend');
