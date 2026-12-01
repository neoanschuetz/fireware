<?php
// Ein unterschriebenes Dokument als PDF, erzeugt aus den gespeicherten Daten
require __DIR__ . '/../../../dokumente.php';
auth_require('../../login.php');
$doc = doc_get((int) ($_GET['id'] ?? 0));
if (!$doc || !doc_visible($doc)) { http_response_code(404); exit('Dieses Dokument gibt es nicht.'); }
doc_pdf($doc);
