<?php
$pageTitle = 'Anmeldung erfolgreich!';
require_once 'config.php';

// Überprüfe ob Anmeldung erfolgreich war
if (!isset($_SESSION['registration_success'])) {
    header('Location: vereinsanmeldung.php');
    exit;
}

$registration = $_SESSION['registration_success'];

// Session-Daten löschen (verhindert doppelte Anzeige bei Reload)
unset($_SESSION['registration_success']);

include 'includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="form-container" style="text-align: center;">
            <!-- Success Icon -->
            <div style="margin-bottom: 2rem;">
                <svg width="100" height="100" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="50" cy="50" r="45" fill="#28a745" opacity="0.1"/>
                    <circle cx="50" cy="50" r="40" fill="none" stroke="#28a745" stroke-width="3"/>
                    <path d="M30 50 L45 65 L70 35" fill="none" stroke="#28a745" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>

            <h1 class="section-title" style="color: #28a745; margin-bottom: 1.5rem;">
                Vielen Dank für Ihre Anmeldung!
            </h1>

            <div class="alert alert-success" style="text-align: left;">
                <p style="margin-bottom: 1rem; font-size: 1.1rem;">
                    <strong>Sehr geehrte(r) <?php echo htmlspecialchars($registration['contact_person']); ?>,</strong>
                </p>
                <p style="margin-bottom: 1rem;">
                    die Anmeldung von <strong><?php echo htmlspecialchars($registration['organization_name']); ?></strong>
                    für unser Feuerwehrfest wurde erfolgreich registriert.
                </p>
            </div>

            <!-- Anmeldungsdetails -->
            <div style="background-color: #F5F5F5; padding: 2rem; border-radius: 8px; margin: 2rem 0; text-align: left;">
                <h3 style="margin-bottom: 1rem; color: #DC143C;">Ihre Anmeldedaten:</h3>
                <div style="display: grid; gap: 0.5rem;">
                    <p><strong>Verein/Firma:</strong> <?php echo htmlspecialchars($registration['organization_name']); ?></p>
                    <p><strong>Anzahl Besucher:</strong> <?php echo htmlspecialchars($registration['visitor_count']); ?> Personen</p>
                    <p><strong>Referenz-ID:</strong> #<?php echo htmlspecialchars($registration['registration_id']); ?></p>
                </div>
            </div>

            <!-- Nächste Schritte -->
            <div style="background-color: #FFF9E6; padding: 1.5rem; border-radius: 8px; margin: 2rem 0; text-align: left; border-left: 4px solid #FFD700;">
                <h3 style="margin-bottom: 1rem; color: #DC143C;">Wie geht es weiter?</h3>
                <ul style="list-style: none; padding-left: 0; line-height: 2;">
                    <li>&#10003; Sie erhalten in Kürze eine Bestätigungs-E-Mail</li>
                    <li>&#10003; Wir freuen uns auf Ihren Besuch zum Fest</li>
                    <li>&#10003; Bei Fragen können Sie sich jederzeit an uns wenden</li>
                </ul>
            </div>

            <div style="margin-top: 3rem;">
                <p style="margin-bottom: 1.5rem; font-size: 1.1rem; color: #4A4A4A;">
                    Wir freuen uns auf Sie und Ihre Begleitung!
                </p>
                <a href="index.php" class="btn btn-primary">Zur Startseite</a>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
