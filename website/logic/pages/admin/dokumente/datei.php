<?php
// Liefert die Datei eines hochgeladenen Dokuments aus (PDF und Bilder im Browser, der Rest als Download), wenn der Angemeldete
// es sehen darf; ein unterschriebenes geht als PDF (pdf.php). Die Dateien liegen gesperrt in logic/data/dokumente/.
require __DIR__ . '/../../../dokumente.php';
auth_require('../../login.php');
$d = doc_get((int) ($_GET['id'] ?? 0));
if ($d && $d['source'] === 'signed' && doc_visible($d)) doc_pdf($d);
$path = $d && $d['disk_name'] ? dc_dir() . '/' . basename($d['disk_name']) : '';
if (!$d || !doc_visible($d) || !is_file($path)) { http_response_code(404); exit('Dieses Dokument gibt es nicht.'); }
fw_audit('dokument-abruf', 'dokument', (int) $d['id']);
$ext = strtolower(pathinfo($d['file_name'], PATHINFO_EXTENSION));
$inline = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'txt'], true);
header('Content-Type: ' . (DC_TYPES[$ext] ?? 'application/octet-stream') . ($ext === 'txt' ? '; charset=utf-8' : ''));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('~[^A-Za-z0-9._ -]~u', '_', $d['file_name']) . "\"; filename*=UTF-8''" . rawurlencode($d['file_name']));
header('X-Content-Type-Options: nosniff');
readfile($path);
