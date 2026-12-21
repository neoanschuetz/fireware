-- Dokumente an Kartenobjekten (logic/karte.php, pages/admin/karte/objekt.php, datei.php): z. B. Feuerwehrplan oder Einsatzplan eines Betriebs als PDF
-- oder Bild. Die Datei liegt gesperrt in logic/data/karte/<disk_name>; file_name ist der Name beim Hochladen. Die Einsatzansicht lädt sie mit
-- „Für ohne Netz speichern“ ins Gerät (logic/ohnenetz.js). Wird das Objekt gelöscht, gehen die Einträge mit (die Dateien löscht objekt.php).
CREATE TABLE IF NOT EXISTS map_files (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id   INT UNSIGNED NOT NULL,
    title       VARCHAR(120) NOT NULL,
    file_name   VARCHAR(200) NOT NULL,
    disk_name   CHAR(32) NOT NULL,
    size        INT UNSIGNED NOT NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY map_files_object (object_id),
    CONSTRAINT map_files_object FOREIGN KEY (object_id) REFERENCES map_objects (id) ON DELETE CASCADE,
    CONSTRAINT map_files_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0019-karte-dateien');
