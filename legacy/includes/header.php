<?php
require_once __DIR__ . '/../config.php';
?>
<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? $pageTitle . ' - ' : ''; ?>Feuerwehr Mariakirchen</title>

    <!-- Favicon for browsers and Google Search -->
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="icon" type="image/svg+xml" href="/images/150Jahre-Logo.svg">
    <link rel="icon" type="image/png" sizes="96x96" href="/images/favicon-96.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/images/favicon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/images/favicon-192.png">
    <link rel="manifest" href="/manifest.json">

    <link rel="stylesheet" href="css/style.css">

    <!-- SEO Meta Tags -->
    <meta name="description" content="<?php echo isset($pageDescription) ? htmlspecialchars($pageDescription) : 'Freiwillige Feuerwehr Mariakirchen - 150 Jahre Jubilaeum mit Fahnenweihe vom 5. bis 7. Juni 2026.'; ?>">
    <meta name="keywords" content="Feuerwehr Mariakirchen, Freiwillige Feuerwehr Mariakirchen, 150 jähriges Gründungsfest Mariakirchen, 150 Jahre Feuerwehr Mariakirchen, Fahnenweihe Mariakirchen 2026, Feuerwehrfest Mariakirchen, Gründungsjubiläum Feuerwehr, Arnstorf, Kollbachtal, Niederbayern, Bayern">
    <meta name="author" content="Freiwillige Feuerwehr Mariakirchen">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="https://ff-mariakirchen.de/<?php echo basename($_SERVER['PHP_SELF']); ?>">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://ff-mariakirchen.de/<?php echo basename($_SERVER['PHP_SELF']); ?>">
    <meta property="og:title" content="<?php echo isset($pageTitle) ? $pageTitle . ' - ' : ''; ?>Feuerwehr Mariakirchen">
    <meta property="og:description" content="<?php echo isset($pageDescription) ? htmlspecialchars($pageDescription) : 'Freiwillige Feuerwehr Mariakirchen - 150 Jahre Jubilaeum mit Fahnenweihe vom 5. bis 7. Juni 2026.'; ?>">
    <meta property="og:image" content="https://ff-mariakirchen.de/images/150Jahre-Logo.jpg">
    <meta property="og:locale" content="de_DE">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?php echo isset($pageTitle) ? $pageTitle . ' - ' : ''; ?>Feuerwehr Mariakirchen">
    <meta name="twitter:description" content="<?php echo isset($pageDescription) ? htmlspecialchars($pageDescription) : 'Freiwillige Feuerwehr Mariakirchen - 150 Jahre Jubilaeum.'; ?>">
    <meta name="twitter:image" content="https://ff-mariakirchen.de/images/150Jahre-Logo.jpg">

    <!-- Geographic Meta Tags -->
    <meta name="geo.region" content="DE-BY">
    <meta name="geo.placename" content="Mariakirchen">

    <!-- Structured Data (Schema.org) for Google -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "Organization",
        "name": "Freiwillige Feuerwehr Mariakirchen e.V.",
        "alternateName": "FF Mariakirchen",
        "url": "https://ff-mariakirchen.de",
        "logo": "https://ff-mariakirchen.de/images/150Jahre-Logo.jpg",
        "image": "https://ff-mariakirchen.de/images/150Jahre-Logo.jpg",
        "description": "Freiwillige Feuerwehr Mariakirchen - Seit 1876 im Dienst der Gemeinschaft. 150 Jahre Tradition und Einsatzbereitschaft.",
        "foundingDate": "1876",
        "address": {
            "@type": "PostalAddress",
            "streetAddress": "Kreuzstrasse 1",
            "addressLocality": "Mariakirchen",
            "postalCode": "94424",
            "addressRegion": "Bayern",
            "addressCountry": "DE"
        },
        "contactPoint": {
            "@type": "ContactPoint",
            "email": "info@ff-mariakirchen.de",
            "contactType": "customer service"
        },
        "sameAs": [
            "https://www.instagram.com/ff_mariakirchen/"
        ]
    }
    </script>

    <!-- Event Structured Data -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "Event",
        "name": "150-jähriges Gründungsfest der Feuerwehr Mariakirchen mit Fahnenweihe",
        "alternateName": "150 Jahre Freiwillige Feuerwehr Mariakirchen",
        "description": "Feiern Sie mit uns das 150-jährige Gründungsjubiläum mit Fahnenweihe der Freiwilligen Feuerwehr Mariakirchen. Vom 5. bis 7. Juni 2026 erwarten Sie Volksfestabend, Ehrenabend und Festsonntag mit Fahnensegnung in der Steingasse Mariakirchen.",
        "startDate": "2026-06-05T17:00:00+02:00",
        "endDate": "2026-06-07T23:00:00+02:00",
        "eventStatus": "https://schema.org/EventScheduled",
        "eventAttendanceMode": "https://schema.org/OfflineEventAttendanceMode",
        "location": {
            "@type": "Place",
            "name": "Steingasse Mariakirchen",
            "address": {
                "@type": "PostalAddress",
                "streetAddress": "Steingasse",
                "addressLocality": "Mariakirchen",
                "postalCode": "94424",
                "addressRegion": "Bayern",
                "addressCountry": "DE"
            },
            "geo": {
                "@type": "GeoCoordinates",
                "latitude": "48.5647",
                "longitude": "12.8183"
            }
        },
        "organizer": {
            "@type": "Organization",
            "name": "Freiwillige Feuerwehr Mariakirchen e.V.",
            "url": "https://ff-mariakirchen.de"
        },
        "performer": {
            "@type": "MusicGroup",
            "name": "Unterbiere"
        },
        "offers": {
            "@type": "Offer",
            "price": "0",
            "priceCurrency": "EUR",
            "availability": "https://schema.org/InStock",
            "url": "https://ff-mariakirchen.de/"
        },
        "image": "https://ff-mariakirchen.de/images/150Jahre-Logo.jpg",
        "isAccessibleForFree": true,
        "inLanguage": "de"
    }
    </script>

    <!-- FAQ Structured Data -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "FAQPage",
        "mainEntity": [
            {
                "@type": "Question",
                "name": "Wann findet das 150-jährige Gründungsfest der Feuerwehr Mariakirchen statt?",
                "acceptedAnswer": {
                    "@type": "Answer",
                    "text": "Das 150-jährige Gründungsfest der Freiwilligen Feuerwehr Mariakirchen mit Fahnenweihe findet vom 5. bis 7. Juni 2026 in der Steingasse in Mariakirchen statt."
                }
            },
            {
                "@type": "Question",
                "name": "Was ist das Programm beim Feuerwehrfest Mariakirchen?",
                "acceptedAnswer": {
                    "@type": "Answer",
                    "text": "Freitag 5. Juni: Volksfestabend mit der Musikgruppe Unterbiere. Samstag 6. Juni: Ehrenabend für verdiente Mitglieder mit Totengedenken. Sonntag 7. Juni: Festsonntag mit Fahnensegnung und Festzug."
                }
            },
            {
                "@type": "Question",
                "name": "Wo findet das 150-Jahre-Jubiläum der Feuerwehr Mariakirchen statt?",
                "acceptedAnswer": {
                    "@type": "Answer",
                    "text": "Das Fest findet in der Steingasse in Mariakirchen (94424) statt, mit bestem Blick auf den Dom des Kollbachtals."
                }
            },
            {
                "@type": "Question",
                "name": "Seit wann gibt es die Feuerwehr Mariakirchen?",
                "acceptedAnswer": {
                    "@type": "Answer",
                    "text": "Die Freiwillige Feuerwehr Mariakirchen e.V. wurde im Jahr 1876 gegründet und feiert 2026 ihr 150-jähriges Bestehen."
                }
            }
        ]
    }
    </script>

    <!-- WebSite Structured Data for Sitelinks Search -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "WebSite",
        "name": "Freiwillige Feuerwehr Mariakirchen",
        "alternateName": "FF Mariakirchen",
        "url": "https://ff-mariakirchen.de",
        "inLanguage": "de-DE"
    }
    </script>

    <!-- BreadcrumbList Structured Data -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        "itemListElement": [
            {
                "@type": "ListItem",
                "position": 1,
                "name": "Startseite",
                "item": "https://ff-mariakirchen.de/"
            }
        ]
    }
    </script>

    <!-- Language and Regional -->
    <link rel="alternate" hreflang="de" href="https://ff-mariakirchen.de/<?php echo basename($_SERVER['PHP_SELF']); ?>">
    <link rel="alternate" hreflang="x-default" href="https://ff-mariakirchen.de/<?php echo basename($_SERVER['PHP_SELF']); ?>">
</head>

<body>
    <!-- Cookie-Hinweis -->
    <div id="cookieNotice" class="cookie-notice" style="display: none;">
        <div class="cookie-notice-content">
            <p>
                Diese Website verwendet ausschließlich technisch notwendige Cookies für die Sicherheit.
                Weitere Informationen finden Sie in unserer <a href="datenschutz.php" style="color: #fff; text-decoration: underline;">Datenschutzerklärung</a>.
            </p>
            <button id="acceptCookies" class="cookie-accept-btn">Verstanden</button>
        </div>
    </div>

    <style>
        .cookie-notice {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background-color: rgba(0, 0, 0, 0.9);
            color: #fff;
            padding: 1rem;
            z-index: 9999;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.3);
        }
        .cookie-notice-content {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
        }
        .cookie-notice p {
            margin: 0;
            font-size: 0.9rem;
            line-height: 1.5;
        }
        .cookie-accept-btn {
            background-color: #c41e3a;
            color: #fff;
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 4px;
            cursor: pointer;
            font-size: 1rem;
            font-weight: bold;
            white-space: nowrap;
            transition: background-color 0.3s;
        }
        .cookie-accept-btn:hover {
            background-color: #a01828;
        }
        @media (max-width: 768px) {
            .cookie-notice-content {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>

    <script>
        // Cookie-Hinweis anzeigen, wenn noch nicht akzeptiert
        document.addEventListener('DOMContentLoaded', function() {
            if (!localStorage.getItem('cookieNoticeAccepted')) {
                document.getElementById('cookieNotice').style.display = 'block';
            }

            // Bei Klick auf "Verstanden" ausblenden und merken
            document.getElementById('acceptCookies').addEventListener('click', function() {
                document.getElementById('cookieNotice').style.display = 'none';
                localStorage.setItem('cookieNoticeAccepted', 'true');
            });
        });
    </script>

    <header class="header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <img src="images/150Jahre-Logo.jpg" width="70px" height="70px" alt="Feuerwehr Mariakirchen Logo" class="logo">
                    <span class="logo-text">Feuerwehr Mariakirchen</span>
                </div>

                <!-- Hamburger Button für Mobile -->
                <button class="hamburger" id="hamburger" aria-label="Menü öffnen" aria-expanded="false">
                    <span class="hamburger-line"></span>
                    <span class="hamburger-line"></span>
                    <span class="hamburger-line"></span>
                </button>

                <!-- Overlay für Mobile Menü -->
                <div class="nav-overlay" id="navOverlay"></div>

                <nav class="nav" id="nav">
                    <a href="index.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">Startseite</a>
                    <a href="festprogramm.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'festprogramm.php' ? 'active' : ''; ?>">Festprogramm</a>
                    <a href="impressum.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'impressum.php' ? 'active' : ''; ?>">Impressum</a>
                    <a href="datenschutz.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'datenschutz.php' ? 'active' : ''; ?>">Datenschutz</a>
                </nav>
            </div>
        </div>
    </header>

    <script>
        // Mobile Menu Toggle
        document.addEventListener('DOMContentLoaded', function() {
            const hamburger = document.getElementById('hamburger');
            const nav = document.getElementById('nav');
            const overlay = document.getElementById('navOverlay');
            const body = document.body;

            function closeMenu() {
                hamburger.classList.remove('active');
                nav.classList.remove('active');
                overlay.classList.remove('active');
                body.style.overflow = '';
                hamburger.setAttribute('aria-expanded', 'false');
                hamburger.setAttribute('aria-label', 'Menü öffnen');
            }

            function openMenu() {
                hamburger.classList.add('active');
                nav.classList.add('active');
                overlay.classList.add('active');
                body.style.overflow = 'hidden';
                hamburger.setAttribute('aria-expanded', 'true');
                hamburger.setAttribute('aria-label', 'Menü schließen');
            }

            hamburger.addEventListener('click', function() {
                if (hamburger.classList.contains('active')) {
                    closeMenu();
                } else {
                    openMenu();
                }
            });

            // Menü schließen wenn auf Link geklickt wird
            nav.querySelectorAll('.nav-link').forEach(link => {
                link.addEventListener('click', closeMenu);
            });

            // Menü schließen wenn auf Overlay geklickt wird
            overlay.addEventListener('click', closeMenu);

            // Menü bei Escape-Taste schließen
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && nav.classList.contains('active')) {
                    closeMenu();
                }
            });
        });
    </script>
    <main class="main">