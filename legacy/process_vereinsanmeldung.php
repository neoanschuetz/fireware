<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Include PHPMailer classes
require __DIR__ . '/PHPMailer/PHPMailer/src/Exception.php';
require __DIR__ . '/PHPMailer/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/PHPMailer/src/SMTP.php';

/**
 * Formularverarbeitung für Vereins-/Firmenanmeldungen
 * Validiert, speichert in Datenbank und sendet E-Mails
 */

require_once 'config.php';
require_once 'includes/db.php';

// Überprüfe ob POST-Request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: vereinsanmeldung.php');
    exit;
}

// CSRF Token validieren
if (!isset($_POST['csrf_token']) || !validateCsrfToken($_POST['csrf_token'])) {
    die('Ungültiger CSRF-Token. Bitte versuchen Sie es erneut.');
}

// reCAPTCHA v3 validieren (nur wenn konfiguriert)
if (!empty(RECAPTCHA_SECRET_KEY)) {
    $recaptcha_token = $_POST['recaptcha_token'] ?? '';
    $recaptcha_result = verifyRecaptcha($recaptcha_token, 'registration_form');

    if (!$recaptcha_result['success']) {
        error_log("reCAPTCHA failed: " . ($recaptcha_result['error'] ?? 'Unknown error') . " Score: " . ($recaptcha_result['score'] ?? 'N/A'));
        die('Sicherheitsüberprüfung fehlgeschlagen. Bitte versuchen Sie es erneut.');
    }
}

// Eingaben bereinigen und validieren
$errors = [];
$data = [];

// Prüfen ob es sich um eine Absage handelt
$is_cancellation = isset($_POST['is_cancellation']) && $_POST['is_cancellation'] === '1';

// Datenschutz-Einwilligung prüfen
if (!isset($_POST['privacy_consent']) || $_POST['privacy_consent'] !== 'on') {
    $errors[] = 'Bitte akzeptieren Sie die Datenschutzerklärung';
}

// Vereins-/Firmenname (immer erforderlich)
$data['organization_name'] = trim($_POST['organization_name'] ?? '');
if (empty($data['organization_name'])) {
    $errors[] = 'Vereins-/Firmenname ist erforderlich';
}

// Folgende Felder nur bei Anmeldung (nicht bei Absage) validieren
if (!$is_cancellation) {
    // Ansprechpartner
    $data['contact_person'] = trim($_POST['contact_person'] ?? '');
    if (empty($data['contact_person'])) {
        $errors[] = 'Ansprechpartner ist erforderlich';
    }

    // E-Mail
    $data['email'] = trim($_POST['email'] ?? '');
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Ungültige E-Mail-Adresse';
    }

    // Telefonnummer
    $data['phone'] = trim($_POST['phone'] ?? '');
    if (empty($data['phone']) || strlen($data['phone']) < 5) {
        $errors[] = 'Telefonnummer ist erforderlich';
    }

    // Anzahl der Besucher
    $data['visitor_count'] = intval($_POST['visitor_count'] ?? 0);
    if ($data['visitor_count'] < 1) {
        $errors[] = 'Besucheranzahl muss mindestens 1 sein';
    }

    // Bestellungen
    $data['weisswurst'] = intval($_POST['weisswurst'] ?? 0);
    $data['festessen'] = intval($_POST['festessen'] ?? 0);
    $data['bierzeichen'] = intval($_POST['bierzeichen'] ?? 0);

    // Festmädchen
    $data['needs_festmaedchen'] = isset($_POST['needs_festmaedchen']) && $_POST['needs_festmaedchen'] === '1' ? 1 : 0;
} else {
    // Bei Absage: leere Werte setzen
    $data['contact_person'] = '';
    $data['email'] = '';
    $data['phone'] = '';
    $data['visitor_count'] = 0;
    $data['weisswurst'] = 0;
    $data['festessen'] = 0;
    $data['bierzeichen'] = 0;
    $data['needs_festmaedchen'] = 0;
}

// Wenn Fehler vorhanden, zurück zum Formular
if (!empty($errors)) {
    $_SESSION['form_errors'] = $errors;
    $_SESSION['form_data'] = $_POST;
    header('Location: vereinsanmeldung.php');
    exit;
}

// In Datenbank speichern
try {
    $stmt = $pdo->prepare("
        INSERT INTO event_registrations (
            organization_name,
            contact_person,
            email,
            phone,
            visitor_count,
            weisswurst,
            festessen,
            bierzeichen,
            needs_festmaedchen,
            is_cancellation
        ) VALUES (
            :organization_name,
            :contact_person,
            :email,
            :phone,
            :visitor_count,
            :weisswurst,
            :festessen,
            :bierzeichen,
            :needs_festmaedchen,
            :is_cancellation
        )
    ");

    $stmt->execute([
        ':organization_name' => htmlspecialchars($data['organization_name']),
        ':contact_person' => htmlspecialchars($data['contact_person']),
        ':email' => $data['email'],
        ':phone' => htmlspecialchars($data['phone']),
        ':visitor_count' => $data['visitor_count'],
        ':weisswurst' => $data['weisswurst'],
        ':festessen' => $data['festessen'],
        ':bierzeichen' => $data['bierzeichen'],
        ':needs_festmaedchen' => $data['needs_festmaedchen'],
        ':is_cancellation' => $is_cancellation ? 1 : 0
    ]);

    $registration_id = $pdo->lastInsertId();

} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    die('Es ist ein Fehler beim Speichern aufgetreten. Bitte versuchen Sie es später erneut.');
}

// E-Mail an Admin senden
if ($is_cancellation) {
    $email_subject_admin = 'ABSAGE - ' . $data['organization_name'];
    $email_body_admin = "
ABSAGE zum Feuerwehrfest eingegangen!

Verein/Firma: {$data['organization_name']}

Der Verein hat über das Online-Formular abgesagt.

Datum: " . date('d.m.Y H:i:s') . "
Referenz-ID: {$registration_id}

---
Diese E-Mail wurde automatisch vom Feuerwehr-Anmeldeformular generiert.
";
} else {
    $festmaedchen_text = $data['needs_festmaedchen'] ? 'JA' : 'Nein';
    $email_subject_admin = 'Neue Vereins-/Firmenanmeldung - ' . $data['organization_name'];
    $email_body_admin = "
Neue Anmeldung zum Feuerwehrfest eingegangen!

Verein/Firma: {$data['organization_name']}
Ansprechpartner: {$data['contact_person']}
E-Mail: {$data['email']}
Telefon: {$data['phone']}

Anzahl der Besucher: {$data['visitor_count']}
Festmädchen gewünscht: {$festmaedchen_text}

VERBINDLICHE BESTELLUNG:
- Weisswurstportionen: {$data['weisswurst']}
- Festessen: {$data['festessen']}
- Bierzeichen: {$data['bierzeichen']}

Datum: " . date('d.m.Y H:i:s') . "
Referenz-ID: {$registration_id}

---
Diese E-Mail wurde automatisch vom Feuerwehr-Anmeldeformular generiert.
";
}

$mailAdmin = new PHPMailer(true);
try {
    // Server settings
    $mailAdmin->isSMTP();
    $mailAdmin->Host       = SMTP_HOST;
    $mailAdmin->SMTPAuth   = true;
    $mailAdmin->Username   = SMTP_USERNAME;
    $mailAdmin->Password   = SMTP_PASSWORD;
    $mailAdmin->SMTPSecure = (SMTP_ENCRYPTION === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mailAdmin->Port       = SMTP_PORT;

    // Recipients
    $mailAdmin->setFrom('anmeldungen@ff-mariakirchen.de', 'Vereinsanmeldungen Feuerwehr Mariakirchen');
    $mailAdmin->addAddress('anmeldungen@ff-mariakirchen.de', 'Vereinsanmeldungen Admin');
    $mailAdmin->addCC('festschriftfuehrer@ff-mariakirchen.de', 'Festschriftführer');

    // Content
    $mailAdmin->isHTML(false);
    $mailAdmin->Subject = $email_subject_admin;
    $mailAdmin->Body    = $email_body_admin;
    $mailAdmin->CharSet = 'UTF-8';

    $mailAdmin->send();
} catch (Exception $e) {
    error_log("Admin mail error: " . $mailAdmin->ErrorInfo);
}

// Bei Absage: nur zur Absage-Success-Seite weiterleiten (keine E-Mail an Verein)
if ($is_cancellation) {
    $_SESSION['cancellation_success'] = [
        'organization_name' => $data['organization_name'],
        'registration_id' => $registration_id
    ];
    header('Location: vereinsanmeldung_absage_success.php');
    exit;
}

// Bestätigungs-E-Mail an Ansprechpartner (nur bei Anmeldung)
$confirmation_subject = 'Anmeldebestätigung - Feuerwehr Mariakirchen';
$confirmation_body = "
    <html>
    <head>
      <meta charset='UTF-8'>
      <style>
        body {
          font-family: Arial, sans-serif;
          color: #333;
          line-height: 1.6;
          background-color: #f9f9f9;
          padding: 20px;
        }
        .container {
          background-color: #fff;
          padding: 20px;
          border-radius: 8px;
          max-width: 600px;
          margin: auto;
          box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        h2 {
          color: #a30000;
        }
        .logo {
          text-align: center;
          margin-bottom: 20px;
        }
        .details {
          background-color: #f1f1f1;
          padding: 15px;
          border-radius: 5px;
        }
        .footer {
          margin-top: 30px;
          font-size: 0.9em;
          color: #666;
          text-align: center;
        }
      </style>
    </head>
    <body>
      <div class='container'>
        <div class='logo'>
          <img src='cid:logoimg' alt='Feuerwehr Mariakirchen' width='150'>
        </div>
        <h2>Vielen Dank für Ihre Anmeldung!</h2>
        <p>Sehr geehrte(r) <strong>{$data['contact_person']}</strong>,</p>
        <p>Vielen Dank für die Anmeldung von <strong>{$data['organization_name']}</strong> zum 150-jährigen Gründungsfest der Feuerwehr Mariakirchen!</p>
        <div class='details'>
          <p><strong>Ihre Anmeldedaten:</strong></p>
          <p>
            Verein/Firma: {$data['organization_name']}<br>
            Ansprechpartner: {$data['contact_person']}<br>
            E-Mail: {$data['email']}<br>
            Telefon: {$data['phone']}<br>
            Anzahl Besucher: {$data['visitor_count']}<br>
            Festmädchen gewünscht: {$festmaedchen_text}<br>
            Referenz-ID: {$registration_id}
          </p>
          <p><strong>Ihre verbindliche Bestellung:</strong></p>
          <p>
            Weisswurstportionen: {$data['weisswurst']}<br>
            Festessen: {$data['festessen']}<br>
            Bierzeichen: {$data['bierzeichen']}
          </p>
        </div>
        <p>Wir freuen uns auf Ihren Besuch!</p>
        <p>Mit freundlichen Grüßen,<br>
        Feuerwehr Mariakirchen</p>
      </div>
      <div class='footer'>
        &copy; " . date('Y') . " Feuerwehr Mariakirchen
      </div>
    </body>
    </html>
    ";

$mailConfirmation = new PHPMailer(true);

try {
    // Server settings
    $mailConfirmation->isSMTP();
    $mailConfirmation->Host       = SMTP_HOST;
    $mailConfirmation->SMTPAuth   = true;
    $mailConfirmation->Username   = SMTP_USERNAME;
    $mailConfirmation->Password   = SMTP_PASSWORD;
    $mailConfirmation->SMTPSecure = (SMTP_ENCRYPTION === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mailConfirmation->Port       = SMTP_PORT;

    // Recipients - nur Ansprechpartner
    $mailConfirmation->setFrom('anmeldungen@ff-mariakirchen.de', 'Vereinsanmeldungen Feuerwehr Mariakirchen');
    $mailConfirmation->addAddress($data['email'], $data['contact_person']);

    // Content
    $mailConfirmation->isHTML(true);
    $mailConfirmation->Subject = $confirmation_subject;
    $mailConfirmation->AddEmbeddedImage('./images/150Jahre-Logo.jpg', 'logoimg');
    $mailConfirmation->Body    = $confirmation_body;
    $mailConfirmation->CharSet = 'UTF-8';

    $mailConfirmation->send();

    // Session-Daten für Success-Seite speichern
    $_SESSION['registration_success'] = [
        'organization_name' => $data['organization_name'],
        'contact_person' => $data['contact_person'],
        'visitor_count' => $data['visitor_count'],
        'registration_id' => $registration_id
    ];

    // Weiterleitung zur Success-Seite
    header('Location: vereinsanmeldung_success.php');
    exit;
} catch (Exception $e) {
    error_log("Confirmation mail error: " . $mailConfirmation->ErrorInfo);

    // Still save to session and redirect even if email fails
    $_SESSION['registration_success'] = [
        'organization_name' => $data['organization_name'],
        'contact_person' => $data['contact_person'],
        'visitor_count' => $data['visitor_count'],
        'registration_id' => $registration_id
    ];

    header('Location: vereinsanmeldung_success.php');
    exit;
}
