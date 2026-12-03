<?php
// Seite nicht gefunden: Apache zeigt sie über ErrorDocument (.htaccess), lokal router.php
http_response_code(404);
$errorPage = true;
$title = 'Seite nicht gefunden';
require __DIR__ . '/../header.php';
?>
<p class="lead">Diese Seite gibt es hier nicht (mehr).</p>
<p>Vielleicht hilft der Weg über das Menü oben weiter, oder zurück zur <a href="/">Startseite</a>.</p>
<p>Im Notfall: <strong>Notruf 112</strong></p>
<?php require __DIR__ . '/../footer.php'; ?>
