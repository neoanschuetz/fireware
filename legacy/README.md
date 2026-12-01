# Feuerwehr Spenden-Website

Eine moderne, responsive PHP-Website für Feuerwehr-Spenden mit Formular und Datenbankanbindung.

## Features

- ✅ Responsive Design (Mobile-First)
- ✅ Moderne Feuerwehr-Optik (Rot, Gold, Grau)
- ✅ Automatische Paket-Berechnung (S, M, L, XL)
- ✅ Flexible Spendenbetrag-Eingabe (30.05, 29,40, 25Euro, 89€)
- ✅ Clientseitige & Serverseitige Validierung
- ✅ MySQL Datenbank-Speicherung
- ✅ E-Mail-Benachrichtigung (Admin & Spender)
- ✅ CSRF-Schutz
- ✅ SQL-Injection Schutz
- ✅ XSS-Schutz

## Projekt-Struktur

```
/
├── index.php              # Landingpage
├── festformular.php       # Spendenformular
├── process_form.php       # Formularverarbeitung
├── success.php            # Bestätigungsseite
├── config.php             # Konfiguration (ANPASSEN!)
├── database.sql           # Datenbank-Schema
├── .htaccess              # Apache Konfiguration
├── css/
│   └── style.css          # Stylesheet
├── js/
│   └── validation.js      # JavaScript Validierung
├── images/                # Bilder-Ordner (leer)
└── includes/
    ├── header.php         # Header Template
    ├── footer.php         # Footer Template
    └── db.php             # Datenbankverbindung
```

## Installation auf United-Domains

### Schritt 1: Dateien hochladen

1. Verbinde dich per FTP zu deinem United-Domains Webspace
   - Host: `ftp.deine-domain.de`
   - Benutzername: (aus dem Control Panel)
   - Passwort: (aus dem Control Panel)

2. Lade alle Dateien in das Verzeichnis `/html/` oder `/public_html/` hoch
   - Achte darauf, dass die Ordnerstruktur erhalten bleibt
   - `.htaccess` muss ebenfalls hochgeladen werden (evtl. unsichtbare Dateien anzeigen)

### Schritt 2: Datenbank erstellen

1. Logge dich im **United-Domains Control Panel** ein
2. Navigiere zu **MySQL-Datenbanken**
3. Erstelle eine neue Datenbank:
   - Datenbankname: z.B. `db123456_feuerwehr`
   - Benutzername: z.B. `db123456`
   - Passwort: (notiere es!)

4. Öffne **phpMyAdmin** im Control Panel
5. Wähle deine neu erstellte Datenbank aus
6. Klicke auf **SQL**
7. Öffne die Datei `database.sql` und kopiere den Inhalt
8. Füge den SQL-Code ein und klicke auf **OK**

### Schritt 3: config.php anpassen

Öffne die Datei `config.php` und passe folgende Werte an:

```php
// Datenbank-Konfiguration
define('DB_HOST', 'localhost');           // Meist 'localhost'
define('DB_NAME', 'db123456_feuerwehr');  // Dein Datenbankname
define('DB_USER', 'db123456');             // Dein Datenbank-User
define('DB_PASS', 'dein_passwort');        // Dein Datenbank-Passwort

// E-Mail-Konfiguration
define('ADMIN_EMAIL', 'info@deine-feuerwehr.de');
define('FROM_EMAIL', 'noreply@deine-feuerwehr.de');

// Website-URL
define('BASE_URL', 'https://deine-domain.de');
```

**WICHTIG:** Die E-Mail-Adressen müssen auf deiner Domain basieren (z.B. `@deine-domain.de`), damit die Mails versendet werden können!

### Schritt 4: Fehlerberichterstattung anpassen (Produktion)

In `config.php` nach erfolgreicher Installation:

```php
// Für Live-Betrieb auf 0 setzen!
error_reporting(0);
ini_set('display_errors', 0);
```

### Schritt 5: Footer anpassen

Öffne `includes/footer.php` und passe die Kontaktdaten an:

```php
<strong>Feuerwehr Musterstadt</strong><br>
Feuerwehrstraße 1<br>
12345 Musterstadt<br>
```

### Schritt 6: Testen

1. Rufe deine Website auf: `https://deine-domain.de`
2. Navigiere zum Formular: `https://deine-domain.de/festformular.php`
3. Fülle das Formular mit Testdaten aus
4. Überprüfe:
   - ✅ Erfolgsseite wird angezeigt
   - ✅ E-Mail kam an (prüfe auch Spam-Ordner)
   - ✅ Daten sind in phpMyAdmin sichtbar

## Spendenpakete

Die Website berechnet automatisch das passende Paket basierend auf dem Spendenbetrag:

- **Paket S**: bis 75€
- **Paket M**: 75€ - 150€
- **Paket L**: 150€ - 300€
- **Paket XL**: ab 300€

## Akzeptierte Betrags-Formate

Das Formular akzeptiert flexible Eingaben:

- `100` - Ganzzahl
- `100.50` - Dezimal mit Punkt
- `100,50` - Dezimal mit Komma
- `100Euro` - Mit Textzusatz
- `100€` - Mit Euro-Zeichen

## E-Mail-Versand

Die Website sendet automatisch zwei E-Mails:

1. **Admin-Benachrichtigung** an `ADMIN_EMAIL` mit allen Spendendaten
2. **Bestätigung** an den Spender mit Dankesnachricht

**Hinweis:** Bei manchen Hostern kann es zu Verzögerungen kommen oder E-Mails landen im Spam. Prüfe die Absender-Adresse (`FROM_EMAIL`) - sie muss auf deiner Domain basieren!

## Datenbank-Zugriff

Spenden können über phpMyAdmin eingesehen werden:

1. Logge dich im United-Domains Control Panel ein
2. Öffne phpMyAdmin
3. Wähle deine Datenbank
4. Klicke auf die Tabelle `donations`

### Beispiel-SQL-Abfragen

Alle Spenden anzeigen:
```sql
SELECT * FROM donations ORDER BY created_at DESC;
```

Summe aller Spenden:
```sql
SELECT SUM(donation_amount) as total FROM donations;
```

Spenden nach Paket gruppieren:
```sql
SELECT donation_package, COUNT(*) as count, SUM(donation_amount) as total
FROM donations
GROUP BY donation_package;
```

## Anpassungen

### Logo ändern

Das Logo ist aktuell ein SVG-Platzhalter in `includes/header.php`.

Um ein echtes Logo zu verwenden:

1. Lade dein Logo (z.B. `logo.png`, 1:1 Format empfohlen) in den Ordner `images/` hoch
2. Öffne `includes/header.php`
3. Ersetze den SVG-Code durch:

```html
<img src="images/logo.png" alt="Feuerwehr Logo" width="60" height="60">
```

### Farben anpassen

Öffne `css/style.css` und passe die CSS-Variablen an:

```css
:root {
    --fire-red: #DC143C;        /* Hauptfarbe Rot */
    --fire-red-dark: #B01030;   /* Dunkleres Rot */
    --gold: #FFD700;            /* Akzentfarbe Gold */
    --dark-gray: #2C2C2C;       /* Dunkelgrau */
}
```

### Fest-Details ändern

Öffne `index.php` und passe folgende Inhalte an:

- Fest-Datum und Uhrzeit
- Programm-Details
- Über die Feuerwehr Text

## Sicherheit

Die Website enthält mehrere Sicherheitsmaßnahmen:

- ✅ CSRF-Token bei Formular-Übermittlung
- ✅ Prepared Statements (SQL-Injection Schutz)
- ✅ Input-Sanitization (XSS-Schutz)
- ✅ `.htaccess` Schutz für sensible Dateien
- ✅ Session-basierte Formular-Handhabung

**Empfehlung:**
- Halte PHP auf dem neuesten Stand
- Erstelle regelmäßig Datenbank-Backups
- Prüfe regelmäßig die Logs

## Support

Bei Fragen oder Problemen:

1. Überprüfe die PHP-Fehlerlog-Datei auf dem Server
2. Teste die Datenbank-Verbindung in phpMyAdmin
3. Prüfe ob alle Dateien korrekt hochgeladen wurden
4. Stelle sicher, dass `.htaccess` aktiv ist

## Systemanforderungen

- PHP 7.4 oder höher (United-Domains bietet dies)
- MySQL 5.7 oder höher / MariaDB
- Apache mit mod_rewrite
- PHP-Extensions: PDO, PDO_MySQL, mbstring

---

**Viel Erfolg mit deiner Feuerwehr-Website!** 🚒
