<?php
$pageTitle = 'Absage erfolgreich!';
require_once 'config.php';

// Überprüfe ob Absage erfolgreich war
if (!isset($_SESSION['cancellation_success'])) {
    header('Location: vereinsanmeldung.php');
    exit;
}

$cancellation = $_SESSION['cancellation_success'];

// Session-Daten löschen (verhindert doppelte Anzeige bei Reload)
unset($_SESSION['cancellation_success']);

include 'includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="form-container" style="text-align: center;">
            <!-- Info Icon -->
            <div style="margin-bottom: 2rem;">
                <svg width="100" height="100" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="50" cy="50" r="45" fill="#6c757d" opacity="0.1"/>
                    <circle cx="50" cy="50" r="40" fill="none" stroke="#6c757d" stroke-width="3"/>
                    <path d="M50 30 L50 55" fill="none" stroke="#6c757d" stroke-width="5" stroke-linecap="round"/>
                    <circle cx="50" cy="68" r="3" fill="#6c757d"/>
                </svg>
            </div>

            <h1 class="section-title" style="color: #6c757d; margin-bottom: 1.5rem;">
                Ihre Absage wurde registriert
            </h1>

            <div class="alert" style="background-color: #f8f9fa; border: 1px solid #dee2e6; padding: 1.5rem; border-radius: 8px; text-align: left;">
                <p style="margin-bottom: 1rem; font-size: 1.1rem;">
                    Die Absage von <strong><?php echo htmlspecialchars($cancellation['organization_name']); ?></strong>
                    wurde erfolgreich übermittelt.
                </p>
                <p style="margin: 0; color: #6c757d;">
                    Referenz-ID: #<?php echo htmlspecialchars($cancellation['registration_id']); ?>
                </p>
            </div>

            <div style="background-color: #FFF9E6; padding: 1.5rem; border-radius: 8px; margin: 2rem 0; text-align: left; border-left: 4px solid #FFD700;">
                <p style="margin: 0;">
                    Schade, dass Sie nicht dabei sein können. Falls sich Ihre Pläne ändern sollten,
                    können Sie sich jederzeit erneut anmelden.
                </p>
            </div>

            <div style="margin-top: 3rem;">
                <a href="index.php" class="btn btn-primary">Zur Startseite</a>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
