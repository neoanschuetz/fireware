<?php
// Zeigt den Stand der Migrationen (logic/migrations/) und spielt fehlende ein. Die Website tut das sonst beim nächsten Aufruf selbst.
//   php logic/tools/migrate.php
if (PHP_SAPI !== 'cli') exit;
define('FW_NO_AUTO_MIGRATE', true);
require __DIR__ . '/../db.php';
require_once __DIR__ . '/../migrate.php';
$db = db();
$applied = db_migrations_applied($db);
foreach (db_migration_files() as $name => $file) if (in_array($name, $applied, true)) echo "  erledigt  $name\n";
$done = db_migrate($db, fn($name) => print("  NEU       $name\n"));
echo $done ? count($done) . " Migration(en) eingespielt.\n" : "Datenbank ist auf dem neuesten Stand.\n";
