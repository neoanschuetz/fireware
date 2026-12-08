<?php
// Lage eines Einsatzes speichern (POST einsatz, lat, lng; leer = entfernen), aus der Einsatzansicht der Karte (logic/karte.js). Antwort JSON.
// Braucht Lesen „Karte“ und Schreiben „Einsätze“.
require __DIR__ . '/../../../karte.php';
auth_require('../../login.php'); // ohne Recht: auth_require verlangte bei POST Schreiben „Karte“, hier genügt Lesen
header('Content-Type: application/json; charset=utf-8');
$fail = function (int $code, string $text): never { http_response_code($code); exit(json_encode(['error' => $text])); };
if (!auth_can('karte')) $fail(403, 'Dafür fehlt das Recht „Karte“.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !auth_token_ok()) $fail(422, 'Bitte die Seite neu laden.');
if (!auth_can_write('einsaetze')) $fail(403, 'Die Lage am Einsatz speichern darf nur, wer Einsätze schreiben darf.');
$pt = ($_POST['lat'] ?? '') === '' ? [] : km_geom([km_num($_POST['lat']), km_num($_POST['lng'] ?? '')], 'point');
if ($pt === null) $fail(422, 'Ungültige Lage.');
$q = db()->prepare('UPDATE ez_incidents SET lat = ?, lng = ? WHERE id = ?');
$q->execute([$pt[0] ?? null, $pt[1] ?? null, (int) ($_POST['einsatz'] ?? 0)]);
exit(json_encode(['ok' => true]));
