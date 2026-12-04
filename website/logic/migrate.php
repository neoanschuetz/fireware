<?php
// Migrationen: 0001 ist der Grundstand (alle Tabellen und Grunddaten); jede spätere Änderung an der Datenbank ist eine Datei in logic/migrations/,
// fortlaufend nummeriert: 0002-kurz-beschreibung.sql. Einmal hochgeladen, wird eine Migration nie mehr geändert.
//   Anweisungen, jede endet mit ; am Zeilenende; Zeilen mit -- am Anfang sind Kommentare. Bedingtes (z. B. Spalte nur anlegen,
//   wenn sie fehlt) über information_schema und PREPARE, siehe gw_defects in 0001.
//   Jede Datei lässt sich auch von Hand einspielen (phpMyAdmin): sie ist mehrfach ausführbar (IF NOT EXISTS …) und endet mit
//   INSERT IGNORE INTO schema_migrations (name) VALUES ('<Dateiname ohne .sql>');
//   .php (return function (PDO $db): void { … };) geht auch, nur nicht von Hand – darum nur, wenn SQL nicht reicht.
// Die App spielt fehlende Migrationen beim ersten Datenbankzugriff eines Aufrufs selbst ein (db() in db.php), der Reihe nach;
// erledigte stehen in schema_migrations. Von Hand / Stand ansehen: php logic/tools/migrate.php
// Dafür braucht der Datenbank-Benutzer der Website CREATE, ALTER, INDEX und REFERENCES (nicht nur SELECT/INSERT/UPDATE/DELETE).
// Beim Ausrollen (.github/workflows/deploy.yml) wird vorher die Datenbank gesichert und danach migriert (beides über pages/deploy.php).
// Zurückrollen auf eine ältere Version nimmt Migrationen NICHT zurück. Darum nur so ändern, dass die vorige Version weiterläuft:
// Spalten/Tabellen hinzufügen ja; umbenennen oder löschen erst in einer späteren Version, wenn kein Code sie mehr benutzt.

// Alle Migrationen: Name (ohne Endung) => Datei, sortiert
function db_migration_files(): array {
    $files = [];
    foreach (glob(__DIR__ . '/migrations/[0-9][0-9][0-9][0-9]-*.{sql,php}', GLOB_BRACE) ?: [] as $file) $files[pathinfo($file, PATHINFO_FILENAME)] = $file;
    ksort($files, SORT_STRING);
    return $files;
}

function db_migrations_applied(PDO $db): array {
    try {
        return $db->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e; // Tabelle fehlt: Datenbank von vor den Migrationen
        $db->exec("CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)
            ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return [];
    }
}

// Spielt fehlende Migrationen ein und gibt ihre Namen zurück. $log bekommt je Migration eine Zeile (für die Kommandozeile).
function db_migrate(PDO $db, ?callable $log = null): array {
    $files = db_migration_files();
    if (!array_diff_key($files, array_flip(db_migrations_applied($db)))) return [];
    // Nur ein Aufruf zur Zeit spielt ein; die anderen warten und sehen danach, dass alles erledigt ist
    if (!$db->query("SELECT GET_LOCK('fireware_migrate', 60)")->fetchColumn()) throw new RuntimeException('Migrationen: Sperre nicht bekommen');
    $done = [];
    try {
        foreach (array_diff_key($files, array_flip(db_migrations_applied($db))) as $name => $file) {
            try {
                if (str_ends_with($file, '.php')) (require $file)($db);
                else foreach (db_sql_statements(file_get_contents($file)) as $sql) $db->exec($sql);
            } catch (Throwable $e) {
                throw new RuntimeException("Migration $name fehlgeschlagen: " . $e->getMessage(), 0, $e);
            }
            $db->prepare('INSERT IGNORE INTO schema_migrations (name) VALUES (?)')->execute([$name]);
            $done[] = $name;
            if ($log) $log($name);
        }
    } finally {
        $db->query("SELECT RELEASE_LOCK('fireware_migrate')");
    }
    return $done;
}

// Zerlegt SQL in einzelne Anweisungen: Trenner ist ; am Zeilenende, Zeilen mit -- am Anfang fallen weg
function db_sql_statements(string $sql): array {
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)), fn($s) => $s !== ''));
}
