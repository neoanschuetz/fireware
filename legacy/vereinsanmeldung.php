<?php
$pageTitle = 'Vereinsanmeldung';
$hideNavigation = true; // Flag to hide this from navigation
include 'includes/header.php';
?>

<section class="section">
    <div class="container">
        <h1 class="section-title">Anmeldung zum Feuerwehrfest</h1>

        <div class="form-container">
            <p style="margin-bottom: 2rem; text-align: center; color: #4A4A4A;">
                Melden Sie Ihren Verein<br>zum 150-jährigen Gründungsfest der Feuerwehr Mariakirchen an!<br>
                Bitte füllen Sie das folgende Formular aus. Alle Felder sind Pflichtfelder.
            </p>

            <form id="registrationForm" action="process_vereinsanmeldung.php" method="POST" novalidate>
                <!-- CSRF Token -->
                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                <!-- reCAPTCHA Token -->
                <input type="hidden" name="recaptcha_token" id="recaptcha_token">

                <!-- Vereins-/Firmenname -->
                <div class="form-group">
                    <label for="organization_name" class="form-label">
                        Name des Vereins<span class="required">*</span>
                    </label>
                    <input
                        type="text"
                        id="organization_name"
                        name="organization_name"
                        class="form-input"
                        required
                        placeholder="Sportverein Musterstadt e.V."
                    >
                    <span class="error-message" id="error_organization_name">Bitte geben Sie einen Vereinsnamen ein</span>
                </div>

                <!-- Absage-Checkbox -->
                <div class="form-group">
                    <label class="checkbox-label" style="font-size: 1.1rem;">
                        <input
                            type="checkbox"
                            id="is_cancellation"
                            name="is_cancellation"
                            value="1"
                            style="width: auto; margin-right: 0.5rem;"
                        >
                        <span style="color: #c41e3a; font-weight: bold;">Hiermit sagen wir Ihnen ab</span>
                    </label>
                </div>

                <div id="registration_fields">
                <!-- Ansprechpartner -->
                <div class="form-group">
                    <label for="contact_person" class="form-label">
                        Ansprechpartner<span class="required">*</span>
                    </label>
                    <input
                        type="text"
                        id="contact_person"
                        name="contact_person"
                        class="form-input"
                        required
                        placeholder="Max Mustermann"
                    >
                    <span class="error-message" id="error_contact_person">Bitte geben Sie einen Ansprechpartner ein</span>
                </div>

                <!-- E-Mail -->
                <div class="form-group">
                    <label for="email" class="form-label">
                        E-Mail-Adresse<span class="required">*</span>
                    </label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-input"
                        required
                        placeholder="ansprechpartner@verein.de"
                    >
                    <span class="error-message" id="error_email">Bitte geben Sie eine gültige E-Mail-Adresse ein</span>
                </div>

                <!-- Telefonnummer -->
                <div class="form-group">
                    <label for="phone" class="form-label">
                        Telefonnummer<span class="required">*</span>
                    </label>
                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        class="form-input"
                        required
                        placeholder="0123 456789"
                    >
                    <span class="error-message" id="error_phone">Bitte geben Sie eine gültige Telefonnummer ein</span>
                </div>

                <!-- Anzahl der Besucher -->
                <div class="form-group">
                    <label for="visitor_count" class="form-label">
                        Anzahl der Besucher<span class="required">*</span>
                    </label>
                    <input
                        type="number"
                        id="visitor_count"
                        name="visitor_count"
                        class="form-input"
                        required
                        min="1"
                        placeholder="z.B. 25"
                    >
                    <span class="error-message" id="error_visitor_count">Bitte geben Sie eine gültige Besucheranzahl ein (mind. 1)</span>
                </div>

                <!-- Festmädchen Checkbox -->
                <div class="form-group">
                    <label class="checkbox-label">
                        <input
                            type="checkbox"
                            id="needs_festmaedchen"
                            name="needs_festmaedchen"
                            value="1"
                            style="width: auto; margin-right: 0.5rem;"
                        >
                        <span>Wir würden gerne ein Festmädchen gestellt bekommen</span>
                    </label>
                </div>

                <!-- Info-Box -->
                <div style="background-color: #FFF9E6; padding: 1.5rem; border-radius: 8px; margin: 2rem 0; border-left: 4px solid #FFD700;">
                    <p style="margin: 0;">
                        <strong>Hinweis:</strong><br>
                        Bitte geben Sie die ungefähre Anzahl der Personen an, die von Ihrem Verein am Fest teilnehmen werden. Dies hilft uns bei der Planung.
                    </p>
                </div>

                <!-- Bestellliste -->
                <div style="background-color: #f5f5f5; padding: 1.5rem; border-radius: 8px; margin: 2rem 0; border: 2px solid #c41e3a;">
                    <h3 style="margin: 0 0 1rem 0; color: #c41e3a;">Wir bestellen verbindlich:</h3>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="weisswurst" class="form-label">
                            Weisswurstportionen
                        </label>
                        <input
                            type="number"
                            id="weisswurst"
                            name="weisswurst"
                            class="form-input"
                            min="0"
                            value="0"
                            placeholder="0"
                        >
                    </div>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="festessen" class="form-label">
                            Festessen
                        </label>
                        <input
                            type="number"
                            id="festessen"
                            name="festessen"
                            class="form-input"
                            min="0"
                            value="0"
                            placeholder="0"
                        >
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="bierzeichen" class="form-label">
                            Bierzeichen
                        </label>
                        <input
                            type="number"
                            id="bierzeichen"
                            name="bierzeichen"
                            class="form-input"
                            min="0"
                            value="0"
                            placeholder="0"
                        >
                    </div>
                </div>
                </div><!-- Ende registration_fields -->

                <!-- Datenschutz-Einwilligung -->
                <div class="form-group">
                    <label class="checkbox-label">
                        <input
                            type="checkbox"
                            id="privacy_consent"
                            name="privacy_consent"
                            required
                            style="width: auto; margin-right: 0.5rem;"
                        >
                        <span>
                            Ich habe die <a href="datenschutz.php" target="_blank" style="color: #c41e3a; text-decoration: underline;">Datenschutzerklärung</a> gelesen und akzeptiere die Verarbeitung meiner Daten. Ich bin damit einverstanden, dass meine Angaben zur Kontaktaufnahme und für Rückfragen bis zum 31. Dezember 2026 gespeichert werden.<span class="required">*</span>
                        </span>
                    </label>
                    <span class="error-message" id="error_privacy_consent">Bitte akzeptieren Sie die Datenschutzerklärung</span>
                </div>

                <!-- Submit Button -->
                <div class="form-submit">
                    <button type="submit" id="submitBtn" class="btn btn-primary" style="padding: 1rem 3rem; font-size: 1.1rem;">
                        Rückmeldung absenden
                    </button>
                </div>
            </form>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('registrationForm');
    const cancellationCheckbox = document.getElementById('is_cancellation');
    const registrationFields = document.getElementById('registration_fields');
    const submitBtn = document.getElementById('submitBtn');

    // Validation patterns
    const validators = {
        organization_name: value => value.trim().length > 0,
        contact_person: value => value.trim().length > 0,
        email: value => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value),
        phone: value => value.trim().length >= 5,
        visitor_count: value => parseInt(value) >= 1
    };

    // Absage-Checkbox Logik
    cancellationCheckbox.addEventListener('change', function() {
        if (this.checked) {
            registrationFields.style.display = 'none';
            // Deaktiviere required-Attribute für ausgeblendete Felder
            registrationFields.querySelectorAll('[required]').forEach(el => {
                el.removeAttribute('required');
                el.dataset.wasRequired = 'true';
            });
        } else {
            registrationFields.style.display = 'block';
            // Reaktiviere required-Attribute
            registrationFields.querySelectorAll('[data-was-required]').forEach(el => {
                el.setAttribute('required', '');
                delete el.dataset.wasRequired;
            });
        }
    });

    // Add input event listeners for real-time validation
    Object.keys(validators).forEach(fieldName => {
        const input = document.getElementById(fieldName);
        if (input) {
            input.addEventListener('input', function() {
                validateField(this, validators[fieldName]);
            });
            input.addEventListener('blur', function() {
                validateField(this, validators[fieldName]);
            });
        }
    });

    // Privacy consent checkbox
    const privacyConsent = document.getElementById('privacy_consent');
    if (privacyConsent) {
        privacyConsent.addEventListener('change', function() {
            const errorSpan = document.getElementById('error_privacy_consent');
            if (this.checked) {
                errorSpan.classList.remove('show');
            } else {
                errorSpan.classList.add('show');
            }
        });
    }

    function validateField(input, validator) {
        const errorSpan = document.getElementById('error_' + input.name);
        if (!errorSpan) return true;

        const isValid = validator(input.value);

        if (isValid) {
            input.classList.remove('invalid');
            input.classList.add('valid');
            errorSpan.classList.remove('show');
        } else {
            input.classList.remove('valid');
            input.classList.add('invalid');
            errorSpan.classList.add('show');
        }

        return isValid;
    }

    // Form submission validation
    form.addEventListener('submit', function(e) {
        let isValid = true;
        const isCancellation = cancellationCheckbox.checked;

        // Validate organization name always
        const orgInput = document.getElementById('organization_name');
        if (orgInput && !validateField(orgInput, validators['organization_name'])) {
            isValid = false;
        }

        // Only validate other fields if not a cancellation
        if (!isCancellation) {
            ['contact_person', 'email', 'phone', 'visitor_count'].forEach(fieldName => {
                const input = document.getElementById(fieldName);
                if (input && !validateField(input, validators[fieldName])) {
                    isValid = false;
                }
            });
        }

        // Check privacy consent
        if (!privacyConsent.checked) {
            document.getElementById('error_privacy_consent').classList.add('visible');
            isValid = false;
        }

        if (!isValid) {
            e.preventDefault();
            // Scroll to first error
            const firstError = form.querySelector('.invalid, .error-message.show');
            if (firstError) {
                firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    });
    // reCAPTCHA v3 Integration
<?php if (!empty(RECAPTCHA_SITE_KEY)): ?>
    form.addEventListener('submit', function(e) {
        if (!document.getElementById('recaptcha_token').value) {
            e.preventDefault();
            grecaptcha.ready(function() {
                grecaptcha.execute('<?php echo RECAPTCHA_SITE_KEY; ?>', {action: 'registration_form'}).then(function(token) {
                    document.getElementById('recaptcha_token').value = token;
                    form.submit();
                });
            });
        }
    }, true);
<?php endif; ?>
});
</script>

<!-- Google reCAPTCHA v3 -->
<?php if (!empty(RECAPTCHA_SITE_KEY)): ?>
<script src="https://www.google.com/recaptcha/api.js?render=<?php echo RECAPTCHA_SITE_KEY; ?>"></script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
