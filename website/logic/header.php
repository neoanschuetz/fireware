<?php
// Gemeinsamer Seitenkopf. Unterseiten setzen vorher $title (optional $outline für die Umriss-Überschrift);
// die Startseite setzt nichts und baut ihren Kopf selbst. Mit $bare = true bekommt eine Seite nur den Titel und baut den Rest selbst.
// Die Kopfzeile ist überall dieselbe; eine Seite kann vorher ihren Inhalt tauschen (so macht es die Verwaltung, siehe admin.php):
// $nav (die Menüs), $brand (['href' => Pfad, 'sub' => Zusatz neben dem Namen]) und $account (angemeldeter Benutzer, rechts als Menü).
$root = __DIR__ . '/pages';
date_default_timezone_set('Europe/Berlin'); // für "heute" bei den Terminen
// Pfad der aufgerufenen Seite ab pages/, z. B. "verein/vorstand.php": das ist zugleich ihre Adresse
$rel = ltrim(str_replace('\\', '/', substr(realpath($_SERVER['SCRIPT_FILENAME']), strlen(realpath($root)))), '/');
// Alle Links sind relativ, damit die Website in jedem Ordner läuft
$base = str_repeat('../', substr_count($rel, '/'));
$section = (string) strstr($rel, '/', true);
// Die Seite ohne index.php, so wie sie im Menü steht: "verein/", "fahrzeuge/tsf-w.php"
$here = preg_replace('~index\.php$~', '', $rel);
$vehicles = require __DIR__ . '/vehicles.php';
require_once __DIR__ . '/icons.php';
$h = 'htmlspecialchars';

// Die Menüs der Kopfzeile: Name => [Pfad ab dem Ordner der Website => Name der Seite].
// Ein Menü mit nur einer Seite wird ein einfacher Link. Eine Seite mit Untermenü ist [Name, [Pfad => Name]];
// true als dritter Wert öffnet sie in einem neuen Tab.
$nav ??= [
    'Einsätze' => ['feuerwehr/einsaetze.php' => 'Einsätze'],
    'Feuerwehr' => ['feuerwehr/mannschaft.php' => 'Mannschaft', 'jugendfeuerwehr/' => ['Jugendfeuerwehr', ['jugendfeuerwehr/uebungen/' => 'Übungen', 'jugendfeuerwehr/videos/' => 'Videos']], 'feuerwehr/termine.php' => 'Übungen und Termine'],
    'Technik' => ['fahrzeuge/' => ['Fahrzeuge', array_combine(array_map(fn($id) => "fahrzeuge/$id.php", array_keys($vehicles)), array_column($vehicles, 'short'))], 'feuerwehr/geraetehaus.php' => 'Gerätehaus und Ausrüstung'],
    'Verein' => ['verein/' => 'Über uns', 'verein/vorstand.php' => 'Vorstand', 'verein/veranstaltungen.php' => 'Veranstaltungen', 'verein/geschichte.php' => 'Geschichte'],
    'Bürgerinfo' => ['feuerwehr/buergerinfo.php' => 'Bürgerinfo'],
    'Kontakt' => ['kontakt/' => 'Kontakt'],
];

// Alle Pfade eines Menüs samt Untermenüs
function paths(array $pages): array {
    $all = [];
    foreach ($pages as $path => $entry) $all = array_merge($all, [$path], is_array($entry) ? paths($entry[1]) : []);
    return $all;
}

// Der Menüeintrag, zu dem die Seite gehört: sie selbst oder der Ordner über ihr.
// Ein Eintrag "ordner/index.php" steht nur für die Seite selbst, nicht für alles im Ordner.
// Eine Seite ohne eigenen Menüpunkt kann sich einem zuordnen ($navAs).
function owner(array $paths, string $at): string {
    $current = '';
    $at = preg_replace('~index\.php$~', '', $at);
    foreach ($paths as $path) {
        if ((preg_replace('~index\.php$~', '', $path) === $at || (str_ends_with($path, '/') && str_starts_with($at, $path))) && strlen($path) > strlen($current)) $current = $path;
    }
    return $current;
}
$current = owner(paths(array_merge(...array_values($nav))), $navAs ?? $here);

// Die Einträge eines Menüs als Liste, Untermenüs als Liste in der Liste. Unterstrichen wird der Weg zur aktuellen Seite.
function menu(array $pages, string $base, string $here, string $current): string {
    $out = '<ul>';
    foreach ($pages as $path => $entry) {
        [$label, $sub] = is_array($entry) ? $entry : [$entry, []];
        $mark = preg_replace('~index\.php$~', '', $path) === $here ? 'page' : ($path === $current || in_array($current, paths($sub), true) ? 'true' : '');
        $out .= '<li><a href="' . $base . preg_replace('~index\.php$~', '', $path) . '"' . ($mark ? ' aria-current="' . $mark . '"' : '') . (is_array($entry) && !empty($entry[2]) ? ' target="_blank"' : '') . '>' . htmlspecialchars($label) . '</a>'
            . ($sub ? menu($sub, $base, $here, $current) : '') . '</li>';
    }
    return $out . '</ul>';
}

// Ein Datum ausgeschrieben: "2026-03-12" wird "12. März", mit $year "12. März 2026"
function day(string $date, bool $year = false): string {
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return $d . '. ' . ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][$m] . ($year ? " $y" : '');
}

// Ein Fahrzeugbild in zwei Größen; Breite und Höhe stehen im HTML, damit beim Laden nichts springt
function photo(string $base, string $id, string $slug, string $alt, string $sizes, bool $lazy = true): string {
    $path = "assets/fahrzeuge/$id/$slug";
    [$w, $h] = getimagesize(dirname(__DIR__) . "/$path.jpg");
    return '<img src="' . $base . $path . '-720.jpg" srcset="' . $base . $path . '-720.jpg 720w, ' . $base . $path . '.jpg ' . $w . 'w" sizes="' . $sizes
        . '" width="' . $w . '" height="' . $h . '" alt="' . htmlspecialchars($alt) . '"' . ($h > $w ? ' class="tall"' : '') . ($lazy ? ' loading="lazy"' : '') . '>';
}

function fleet(array $vehicles, string $base, bool $retired): void {
    echo '<ul class="fleet">';
    foreach ($vehicles as $id => $v) {
        if ($v['retired'] !== $retired) continue;
        // Das Bild ist hier Schmuck (alt leer): der Link im Titel deckt die ganze Kachel ab
        echo '<li>' . ($v['images'] ? photo($base, $id, array_key_first($v['images']), '', '(max-width:820px) 100vw, 31vw') : '')
            . '<h3><a href="' . $base . 'fahrzeuge/' . $id . '.php"><span class="lettering' . ($retired ? ' outline' : '') . '">' . htmlspecialchars($v['short']) . '</span> '
            . htmlspecialchars($v['kind']) . '</a></h3><p>' . htmlspecialchars(implode(' · ', array_filter([$v['callsign'], $v['name']]))) . '</p></li>';
    }
    echo '</ul>';
}

ob_start();
?>
<nav class="top" aria-label="Hauptmenü">
<?php $brand ??= ['href' => '', 'sub' => null] ?>
  <a class="brand" href="<?= $base . $brand['href'] ?: './' ?>"<?= $here === $brand['href'] && !isset($account) ? ' aria-current="page"' : '' ?>><span class="lettering">FF Mariakirchen</span><?= $brand['sub'] ? ' ' . $h($brand['sub']) : '' ?></a>
  <button type="button" class="burger" aria-expanded="false" aria-label="Menü"><span></span></button>
  <div class="items">
<?php foreach ($nav as $name => $pages): ?>
<?php $inside = in_array($current, paths($pages), true) ? ' aria-current="true"' : '' ?>
<?php if (count($pages) > 1): ?>
  <div class="menu">
    <button type="button" aria-expanded="false"<?= $inside ?>><?= $h($name) ?></button>
    <?= menu($pages, $base, $here, $current) ?>

  </div>
<?php else: ?>
  <a href="<?= $base . preg_replace('~index\.php$~', '', array_key_first($pages)) ?>"<?= $inside ?>><?= $h($name) ?></a>
<?php endif ?>
<?php endforeach ?>
  <button type="button" class="theme"><span class="to-day"><?= icon('sun') ?><span class="label">Tagansicht</span></span><span class="to-night"><?= icon('moon') ?><span class="label">Nachtansicht</span></span></button>
<?php if (isset($account)): ?>
  <div class="menu account">
    <button type="button" aria-expanded="false"><span class="avatar" aria-hidden="true"><?= $h(mb_strtoupper(mb_substr($account['email'], 0, 1))) ?></span><?= $h($account['email']) ?></button>
    <ul>
      <li class="who"><?= $h($account['name'] ?: $account['email']) ?><small><?= $h($account['role']) ?></small></li>
      <li><a href="<?= $base ?>admin/konto.php"><?= icon('account') ?>Mein Konto</a></li>
      <li><a href="<?= $base ?: './' ?>"><?= icon('website') ?>Zur Website</a></li>
      <li><form method="post" action="<?= $base ?>admin/abmelden.php"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>"><button type="submit"><?= icon('logout') ?>Abmelden</button></form></li>
    </ul>
  </div>
<?php endif ?>
  </div>
</nav>
<?php
$topNav = ob_get_clean();
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= isset($title) ? $h($title) . ' – ' : '' ?>Feuerwehr Mariakirchen</title>
<meta name="description" content="Freiwillige Feuerwehr Mariakirchen e.V. - seit 1876 im Dienst der Gemeinschaft.">
<link rel="stylesheet" href="<?= $base ?>design/style.css">
<?= $head ?? '' ?>
<script>
// Tag oder Nacht: die eigene Wahl aus dem Umschalter gilt, sonst die Hell/Dunkel-Einstellung des Geräts
const light = matchMedia('(prefers-color-scheme: light)');
let choice;
try { choice = localStorage.theme; } catch {} // Speicher kann im Browser gesperrt sein
function applyTheme() {
  const day = (choice || (light.matches ? 'day' : 'night')) === 'day', video = document.querySelector('video');
  document.documentElement.classList.toggle('day', day);
  if (!video) return; // nur die Startseite hat das Einsatzvideo
  const src = '<?= $base ?>assets/video/' + (day ? 'loop-day.mp4' : 'loop.mp4');
  // Wer im System "Bewegung reduzieren" gesetzt hat, bekommt nur das Standbild
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) video.autoplay = false;
  if (!video.src.endsWith(src)) { video.poster = '<?= $base ?>assets/video/' + (day ? 'poster-day.jpg' : 'poster.jpg'); video.src = src; }
}
applyTheme(); // sofort, damit die Seite nicht erst dunkel aufblitzt
light.addEventListener('change', applyTheme);
addEventListener('click', e => {
  if (!e.target.closest('.theme')) return;
  choice = document.documentElement.classList.contains('day') ? 'night' : 'day';
  try { localStorage.theme = choice; } catch {}
  applyTheme();
});
// Menüs der Kopfzeile: Klick öffnet und schließt, es ist immer nur eines offen.
// Klick daneben, Escape oder Weitertabben schließt; mit der Maus öffnen sie sich schon beim Überfahren (style.css)
const closeMenus = except => document.querySelectorAll('.menu>[aria-expanded=true]').forEach(b => b === except || b.setAttribute('aria-expanded', 'false'));
addEventListener('click', e => {
  const button = e.target.closest('.menu>button');
  closeMenus(button);
  if (button) button.setAttribute('aria-expanded', button.getAttribute('aria-expanded') !== 'true');
});
addEventListener('mouseover', e => { const menu = e.target.closest('.menu'); if (menu) closeMenus(menu.firstElementChild); });
addEventListener('focusout', e => { const menu = e.target.closest('.menu'); if (menu && e.relatedTarget && !menu.contains(e.relatedTarget)) closeMenus(); });
// Auf dem Handy klappt der Burger-Knopf das ganze Menü auf; ein Tipp daneben schließt es
addEventListener('click', e => {
  const burger = document.querySelector('.burger');
  if (e.target.closest('.burger')) burger.setAttribute('aria-expanded', burger.getAttribute('aria-expanded') !== 'true');
  else if (!e.target.closest('.items')) burger.setAttribute('aria-expanded', 'false');
});
addEventListener('keydown', e => {
  const open = e.key === 'Escape' && document.querySelector('.top [aria-expanded=true]');
  if (open) { closeMenus(); open.setAttribute('aria-expanded', 'false'); open.focus(); }
});
</script>
</head>
<body>
<?php if (isset($title) && empty($bare)): ?>
<main class="page<?= $section === 'fahrzeuge' ? ' red' : '' ?>">
  <?= $topNav ?>
  <h1 class="lettering<?= empty($outline) ? '' : ' outline' ?>"><?= $h($title) ?></h1>
  <div class="content">
<?php endif ?>
