<?php
// Hält die Sitzung eines Gerätekontos wach, solange am Gerät bedient wird (logic/seite.js, auch ohne Seitenwechsel, z. B. in der Karte).
// auth.php vermerkt den Aufruf; ist die Sitzung schon abgelaufen, antwortet es 401.
require __DIR__ . '/../../auth.php';
http_response_code(auth_user() ? 204 : 401);
