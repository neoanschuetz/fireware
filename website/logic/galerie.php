<?php
// Galerie: jedes Bild einmal (Tabelle gl_images, Dateien in assets/galerie/), verwendet in Textseiten (Markdown ![…](name)),
// bei Fahrzeugen (fz_images) und Einsätzen (ez_images). Hochladen und Löschen mit dem Recht 'galerie' (pages/admin/galerie/).
// Jedes Bild liegt in einem Album; Alben können an Rollen gebunden sein (role_access, kind 'album'). Bilder solcher Alben liegen
// geschützt in logic/data/galerie/ und kommen nur über pages/galerie-bild.php: für wer das Album sehen darf, und für alle, sobald
// das Bild auf der Website verwendet wird (dort ist es öffentlich). Bilder freier Alben liegen direkt abrufbar in assets/galerie/.
// Nur Datenbank, ohne Anmeldung: die Website bindet das ein.
require_once __DIR__ . '/db.php';

const GL_LARGE = 1600;   // größte Breite (oder Höhe bei Hochformat wird über die Breite gerechnet)
const GL_SMALL = 800;    // kleine Fassung für Handy, Übersichten und Vorschaubilder

function gl_dir(bool $protected = false): string { return $protected ? __DIR__ . '/data/galerie' : dirname(__DIR__) . '/assets/galerie'; }

function gl_images(bool $reload = false): array {
    static $all;
    if ($reload) $all = null;
    try { return $all ??= array_column(db()->query('SELECT * FROM gl_images ORDER BY uploaded_at DESC, name')->fetchAll(), null, 'name'); }
    catch (Throwable) { return $all = []; }
}

// Alben mit Rollen-Beschränkung (ohne Anmeldung lesbar, die Website braucht das für die Adressen)
function gl_restricted_albums(bool $reload = false): array {
    static $ids;
    if ($reload) $ids = null;
    try { return $ids ??= array_map('intval', db()->query("SELECT DISTINCT target_id FROM role_access WHERE kind = 'album'")->fetchAll(PDO::FETCH_COLUMN)); }
    catch (Throwable) { return $ids = []; }
}

function gl_protected(array $img): bool { return in_array((int) $img['album_id'], gl_restricted_albums(), true); }

// Datei einer Fassung; liegt sie (noch) im anderen Ordner, gilt die
function gl_path(array $img, bool $small = false): string {
    $file = basename($img['name']) . ($small ? '-klein' : '') . '.jpg';
    $want = gl_dir(gl_protected($img)) . "/$file";
    $other = gl_dir(!gl_protected($img)) . "/$file";
    return is_file($want) || !is_file($other) ? $want : $other;
}

// Wird das Bild auf der Website gezeigt (Textseite, öffentliches Fahrzeug, öffentlicher Einsatz)? Dann darf es jeder sehen.
function gl_public_use(string $name): bool {
    $q = db()->prepare('SELECT 1 FROM fz_images f JOIN fz_vehicles v ON v.id = f.vehicle_id WHERE f.image = ? AND v.is_public = 1
        UNION SELECT 1 FROM ez_images i JOIN ez_incidents e ON e.id = i.incident_id WHERE i.image = ? AND e.is_public = 1 LIMIT 1');
    $q->execute([$name, $name]);
    if ($q->fetchColumn()) return true;
    require_once __DIR__ . '/inhalte.php';
    $saved = db()->query('SELECT page, body FROM ct_pages')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (CT_PAGES as $page => [, $default]) if (str_contains($saved[$page] ?? $default, "]($name)")) return true;
    return false;
}

// Legt die Dateien der Bilder (eines Albums) in den Ordner, der zur Beschränkung passt; nach Änderungen an Alben oder Bildern
function gl_sync(?int $album = null): void {
    gl_restricted_albums(true);
    foreach (gl_images(true) as $img) {
        if ($album !== null && (int) $img['album_id'] !== $album) continue;
        $to = gl_dir(gl_protected($img));
        if (!is_dir($to)) mkdir($to, 0775, true);
        foreach (['', '-klein'] as $v) {
            $file = basename($img['name']) . "$v.jpg";
            $from = gl_dir(!gl_protected($img)) . "/$file";
            if (is_file($from) && !is_file("$to/$file")) rename($from, "$to/$file");
        }
    }
}

function gl_image(string $name): ?array { return gl_images()[$name] ?? null; }

// ---------- Alben (nur in FIREWARE; wer welches sieht, regelt role_access mit kind 'album') ----------

function gl_albums(): array {
    static $all;
    return $all ??= array_column(db()->query('SELECT * FROM gl_albums ORDER BY sort, name')->fetchAll(), null, 'id');
}

// Die Alben, die der Angemeldete sieht (braucht auth.php)
function gl_my_albums(): array {
    return array_filter(gl_albums(), fn($a) => access_allowed('album', (int) $a['id']));
}

// Die Bilder, die der Angemeldete sieht, auf Wunsch nur eines Albums
function gl_my_images(?int $album = null): array {
    $mine = gl_my_albums();
    return array_filter(gl_images(), fn($i) => isset($mine[$i['album_id']]) && ($album === null || $i['album_id'] === $album));
}

function gl_src(array $img, string $base, bool $small = false): string {
    $file = $img['name'] . ($small ? '-klein' : '');
    return gl_protected($img) ? $base . 'galerie-bild.php?bild=' . $file : $base . "assets/galerie/$file.jpg";
}

// Adresse eines Bildes nach Name (für Seiten, die nur den Namen haben)
function gl_url(string $name, string $base, bool $small = false): string {
    $img = gl_image($name) ?? ['name' => $name, 'album_id' => 0];
    return gl_src($img, $base, $small);
}

// <img> mit beiden Fassungen; $alt null = die Beschreibung aus der Galerie, '' = Schmuckbild. Breite und Höhe stehen dabei, damit nichts springt.
function gl_img(array $img, string $base, string $sizes, ?string $alt = null, bool $lazy = true, string $class = ''): string {
    $alt = htmlspecialchars($alt ?? $img['alt'], ENT_QUOTES);
    return '<img src="' . gl_src($img, $base, true) . '" srcset="' . gl_src($img, $base, true) . ' ' . $img['small_width'] . 'w, ' . gl_src($img, $base) . ' ' . $img['width'] . 'w"'
        . ' sizes="' . $sizes . '" width="' . $img['width'] . '" height="' . $img['height'] . '" alt="' . $alt . '"'
        . ($class !== '' ? ' class="' . $class . '"' : '') . ($lazy ? ' loading="lazy"' : '') . '>';
}

// Speichert ein hochgeladenes Bild (verkleinert, als JPEG neu geschrieben: Ortsangaben fallen weg). Gibt [name, null] oder [null, Fehler].
function gl_add(array $file, string $alt, string $credit, ?int $user, int $album = 1): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, 'Bitte ein Bild auswählen.'];
    if ($file['error'] !== UPLOAD_ERR_OK) return [null, 'Das Bild ist zu groß oder kam nicht vollständig an.'];
    $img = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
    if (!$img) return [null, 'Das Bild ließ sich nicht lesen (JPEG, PNG oder WebP bitte).'];
    // Handyfotos stehen oft nur laut EXIF aufrecht
    if (function_exists('exif_read_data') && ($exif = @exif_read_data($file['tmp_name'])) && isset($exif['Orientation'])) {
        $img = match ((int) $exif['Orientation']) { 3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img };
    }
    // Durchsichtige Flächen (PNG) werden weiß statt schwarz
    $flat = imagecreatetruecolor(imagesx($img), imagesy($img));
    imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
    imagecopy($flat, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
    $album = isset(gl_albums()[$album]) ? $album : 1;
    $dir = gl_dir(in_array($album, gl_restricted_albums(), true));
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) return [null, 'Der Bilderordner ließ sich nicht anlegen.'];
    $name = 'bild-' . bin2hex(random_bytes(4));
    $large = imagesx($flat) > GL_LARGE ? imagescale($flat, GL_LARGE) : $flat;
    $small = imagesx($flat) > GL_SMALL ? imagescale($flat, GL_SMALL) : $flat;
    imagejpeg($large, "$dir/$name.jpg", 84);
    imagejpeg($small, "$dir/$name-klein.jpg", 82);
    db()->prepare('INSERT INTO gl_images (name, alt, credit, width, height, small_width, album_id, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$name, mb_substr(trim($alt), 0, 255), mb_substr(trim($credit), 0, 120), imagesx($large), imagesy($large), imagesx($small), $album, $user]);
    gl_images(true);
    return [$name, null];
}

// Wo ein Bild verwendet wird: ['Textseite Verein', 'Fahrzeug TSF-W', 'Einsatz 12.03.2026 Brand Scheune', …]
function gl_used(string $name): array {
    $out = [];
    if (is_file(__DIR__ . '/inhalte.php')) {
        require_once __DIR__ . '/inhalte.php';
        $saved = db()->query('SELECT page, body FROM ct_pages')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (CT_PAGES as $page => [$pageName, $default]) if (str_contains($saved[$page] ?? $default, "]($name)")) $out[] = "Textseite $pageName";
    }
    $q = db()->prepare('SELECT v.short FROM fz_images f JOIN fz_vehicles v ON v.id = f.vehicle_id WHERE f.image = ?');
    $q->execute([$name]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $s) $out[] = "Fahrzeug $s";
    $q = db()->prepare('SELECT e.date, e.keyword FROM ez_images i JOIN ez_incidents e ON e.id = i.incident_id WHERE i.image = ?');
    $q->execute([$name]);
    foreach ($q->fetchAll() as $e) $out[] = 'Einsatz ' . date('d.m.Y', strtotime($e['date'])) . ' ' . $e['keyword'];
    return $out;
}

// Löscht Bild und Dateien; Verknüpfungen bei Fahrzeugen und Einsätzen fallen mit (ON DELETE CASCADE)
function gl_delete(string $name): void {
    db()->prepare('DELETE FROM gl_images WHERE name = ?')->execute([$name]);
    foreach (["$name.jpg", "$name-klein.jpg"] as $f) foreach ([false, true] as $p) @unlink(gl_dir($p) . '/' . basename($f));
}

// Bilder eines Fahrzeugs oder Einsatzes in ihrer Reihenfolge, je mit den Galerie-Angaben
function gl_attached(string $table, string $key, int $id): array {
    $q = db()->prepare("SELECT g.*, x.sort FROM $table x JOIN gl_images g ON g.name = x.image WHERE x.$key = ? ORDER BY x.sort, g.name");
    $q->execute([$id]);
    return $q->fetchAll();
}

// Hängt Bilder an (hinten an, schon vorhandene bleiben, wo sie sind)
function gl_attach(string $table, string $key, int $id, array $names): int {
    $sort = (int) db()->query("SELECT COALESCE(MAX(sort), 0) FROM $table WHERE $key = $id")->fetchColumn();
    $q = db()->prepare("INSERT IGNORE INTO $table ($key, image, sort) VALUES (?, ?, ?)");
    $n = 0;
    foreach ($names as $name) if (gl_image($name)) { $q->execute([$id, $name, ++$sort]); $n += $q->rowCount(); }
    return $n;
}
