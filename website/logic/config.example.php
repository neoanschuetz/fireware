<?php
// Vorlage: als config.php daneben speichern und ausfüllen. config.php enthält Passwörter und bleibt nur auf dem Server
// (die .htaccess sperrt sie für den Abruf von außen).
return [
    'db' => ['host' => 'localhost', 'port' => 3306, 'name' => 'ff_m', 'user' => 'ff_m', 'pass' => ''],
    // Adresse der Website ohne / am Ende: für QR-Codes, Links in E-Mails und den Cronjob (leer = aus dem Aufruf)
    'url' => 'https://www.ff-mariakirchen.de',
    // E-Mail (Anmeldecodes, Erinnerungen, Mängel). Ohne host über PHP mail(). Lokal zum Testen: ['file' => true]
    'mail' => ['host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => '', 'from' => 'verwaltung@ff-mariakirchen.de'],
];
