<?php
// Liefert einen Nachweis aus, wenn der Angemeldete den Teil der Akte sehen darf, zu dem er gehört
require __DIR__ . '/../../../mitglieder.php';
mb_page('../../login.php');
$q = db()->prepare('SELECT f.*, e.kind, e.person_id FROM mb_files f JOIN mb_entries e ON e.id = f.entry_id WHERE f.id = ?');
$q->execute([(int) ($_GET['id'] ?? 0)]);
$f = $q->fetch();
$person = $f ? mb_person($f['person_id']) : null;
$path = $f ? mb_dir() . '/' . basename($f['disk_name']) : '';
if (!$person || !isset(mb_tabs($person)[MB_KINDS[$f['kind']][1]]) || !is_file($path)) { http_response_code(404); exit('Diesen Nachweis gibt es nicht.'); }
header('Content-Type: ' . (MB_FILE_TYPES[strtolower(pathinfo($f['name'], PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . preg_replace('~[^A-Za-z0-9._ -]~u', '_', $f['name']) . "\"; filename*=UTF-8''" . rawurlencode($f['name']));
header('X-Content-Type-Options: nosniff');
readfile($path);
