<?php
// Übungen und Lernvideos der Jugendfeuerwehr: gepflegt in FIREWARE (pages/admin/jugendfeuerwehr/),
// die öffentlichen stehen auch auf der Website (pages/jugendfeuerwehr/uebungen/, videos/).
require_once __DIR__ . '/db.php';

const JF_VISIBILITY = [0 => 'Intern', 1 => 'Öffentlich'];
// Was sich hochladen lässt: Endung => [Medientyp, im Browser öffnen statt herunterladen]
const JF_TYPES = [
    'pdf' => ['application/pdf', true],
    'doc' => ['application/msword', false], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', false],
    'xls' => ['application/vnd.ms-excel', false], 'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', false],
    'ppt' => ['application/vnd.ms-powerpoint', false], 'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', false],
    'odt' => ['application/vnd.oasis.opendocument.text', false], 'ods' => ['application/vnd.oasis.opendocument.spreadsheet', false],
    'odp' => ['application/vnd.oasis.opendocument.presentation', false], 'txt' => ['text/plain; charset=utf-8', true],
    'jpg' => ['image/jpeg', true], 'jpeg' => ['image/jpeg', true], 'png' => ['image/png', true], 'webp' => ['image/webp', true],
    'mp4' => ['video/mp4', false], 'mov' => ['video/quicktime', false], 'm4v' => ['video/x-m4v', false], 'zip' => ['application/zip', false],
];

function jf_dir(): string { return __DIR__ . '/data/uebungen'; }

// macOS liefert Umlaute zerlegt (u + ¨), das stellt nicht jede Schrift sauber dar
function jf_nfc(string $s): string {
    return class_exists('Normalizer') ? (Normalizer::normalize($s) ?: $s) : $s;
}

function jf_size(int $bytes): string {
    $kb = $bytes / 1024;
    return $kb < 1000 ? max(1, round($kb)) . ' KB' : number_format($kb / 1024, 1, ',', '') . ' MB';
}

// Legt eine Datei zu einer Übung ab; gibt den Fehlertext zurück oder null
function jf_add_file(int $exercise, string $source, string $name, bool $uploaded = true): ?string {
    $name = trim(jf_nfc(basename(str_replace('\\', '/', $name))));
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!isset(JF_TYPES[$ext])) return "„{$name}“: Dateien dieser Art lassen sich nicht einstellen (erlaubt: " . implode(', ', array_keys(JF_TYPES)) . ').';
    if (!is_dir(jf_dir())) mkdir(jf_dir(), 0770, true);
    $stored = bin2hex(random_bytes(16));
    $target = jf_dir() . "/$stored";
    if (!($uploaded ? move_uploaded_file($source, $target) : copy($source, $target))) return "„{$name}“ ließ sich nicht speichern.";
    db()->prepare('INSERT INTO jf_files (exercise_id, name, disk_name, size) VALUES (?, ?, ?, ?)')
        ->execute([$exercise, mb_substr($name, 0, 200), $stored, filesize($target)]);
    return null;
}

// Die hochgeladenen Dateien eines <input type="file" name="…[]" multiple>; Fehlertexte für die, die nicht ankamen
function jf_add_uploads(int $exercise, array $files): array {
    $errors = [];
    foreach ((array) ($files['name'] ?? []) as $i => $name) {
        $error = $files['error'][$i];
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        if ($error !== UPLOAD_ERR_OK) { $errors[] = "„{$name}“ ist zu groß oder kam nicht vollständig an."; continue; }
        if ($e = jf_add_file($exercise, $files['tmp_name'][$i], $name)) $errors[] = $e;
    }
    return $errors;
}

function jf_delete_files(array $rows): void {
    foreach ($rows as $f) {
        db()->prepare('DELETE FROM jf_files WHERE id = ?')->execute([$f['id']]);
        @unlink(jf_dir() . '/' . basename($f['disk_name']));
    }
}

// Übungen mit ihren Dateien ($e['files']); ohne $all nur die öffentlichen
function jf_exercises(bool $all): array {
    $list = [];
    foreach (db()->query('SELECT * FROM jf_exercises' . ($all ? '' : ' WHERE is_public = 1') . " ORDER BY category = '', category, title") as $e) $list[$e['id']] = $e + ['files' => []];
    if ($list) foreach (db()->query('SELECT * FROM jf_files WHERE exercise_id IN (' . implode(',', array_keys($list)) . ') ORDER BY name') as $f) $list[$f['exercise_id']]['files'][] = $f;
    return $list;
}

// Adresse einer öffentlichen Übung für Suchmaschinen: uebungen/<id>-<titel>.php (pages/jugendfeuerwehr/uebungen/uebung.php)
function jf_slug(array $e): string {
    return $e['id'] . '-' . (trim(preg_replace('~[^a-z0-9]+~', '-', strtr(mb_strtolower($e['title']), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'])), '-') ?: 'uebung') . '.php';
}

function jf_videos(bool $all): array {
    return db()->query('SELECT * FROM jf_videos' . ($all ? '' : ' WHERE is_public = 1') . " ORDER BY category = '', category, title")->fetchAll();
}

// Nach Rubrik gruppiert, ohne Rubrik zuletzt
function jf_by_category(array $rows): array {
    $out = [];
    foreach ($rows as $r) $out[$r['category']][] = $r;
    return $out;
}

function jf_host(string $url): string {
    return preg_replace('~^www\.~', '', (string) parse_url($url, PHP_URL_HOST));
}

// Liefert eine Datei aus; ohne $all nur, wenn ihre Übung öffentlich ist
function jf_send(int $id, bool $all): never {
    $q = db()->prepare('SELECT f.* FROM jf_files f JOIN jf_exercises e ON e.id = f.exercise_id WHERE f.id = ?' . ($all ? '' : ' AND e.is_public = 1'));
    $q->execute([$id]);
    $f = $q->fetch();
    $path = $f ? jf_dir() . '/' . basename($f['disk_name']) : '';
    if (!$f || !is_file($path)) { http_response_code(404); exit('Diese Datei gibt es nicht.'); }
    [$type, $inline] = JF_TYPES[strtolower(pathinfo($f['name'], PATHINFO_EXTENSION))] ?? ['application/octet-stream', false];
    $ascii = preg_replace('~[^A-Za-z0-9._ -]~u', '_', $f['name']);
    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($f['name']));
    header('X-Content-Type-Options: nosniff');
    if (!$all) header('Cache-Control: public, max-age=3600');
    readfile($path);
    exit;
}
