<?php
$pageTitle = 'Fahrzeuge';
$pageDescription = 'Die Fahrzeuge der Freiwilligen Feuerwehr Mariakirchen: TSF-W MAN TGL, MTW Renault Master und unser historisches LF 8.';
include 'includes/header.php';

$aktuell = [
    ['bild' => 'tsf-w.jpg', 'name' => 'TSF-W MAN TGL', 'text' => 'Tragkraftspritzenfahrzeug mit Wassertank. Unser Löschfahrzeug für Brandbekämpfung und technische Hilfeleistung.'],
    ['bild' => 'mtw.jpg', 'name' => 'MTW Renault Master', 'text' => 'Mannschaftstransportwagen für den Transport von Einsatzkräften und Material.'],
];
$historisch = [
    ['bild' => 'lf8.jpg', 'name' => 'Mercedes-Benz 711D Ziegler LF 8', 'text' => 'Löschgruppenfahrzeug mit Vorbaupumpe. Nicht mehr bei unserer Feuerwehr im Dienst.'],
];

function fahrzeugKarten($liste) {
    foreach ($liste as $f) {
        $pfad = 'images/fahrzeuge/' . $f['bild'];
        echo '<div class="card vehicle-card">';
        echo file_exists(__DIR__ . '/' . $pfad)
            ? '<img src="' . $pfad . '" alt="' . htmlspecialchars($f['name']) . '" loading="lazy">'
            : '<div class="vehicle-placeholder">Bild folgt</div>';
        echo '<h3>' . htmlspecialchars($f['name']) . '</h3><p>' . htmlspecialchars($f['text']) . '</p></div>';
    }
}
?>

<section class="section">
    <div class="container">
        <h2 class="section-title">Unsere Fahrzeuge</h2>
        <div class="vehicle-grid"><?php fahrzeugKarten($aktuell); ?></div>

        <h2 class="section-title vehicle-history">Historisches Fahrzeug</h2>
        <div class="vehicle-grid"><?php fahrzeugKarten($historisch); ?></div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
