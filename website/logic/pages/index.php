<?php require_once __DIR__ . '/../inhalte.php'; $description = ct_description('index.php') ?: null; require __DIR__ . '/../header.php'; // alles unter dem Schriftzug: Markdown aus FIREWARE › Inhalte ?>
<?php /* Startseite: das Wort FEUERWEHR als Fenster, durch das das Einsatzvideo (immer die Nachtfassung, verschwommen) läuft, darunter in derselben Breite „Mariakirchen · seit 1876“. Darunter groß der Text aus FIREWARE › Inhalte. */ ?>
<div class="home-bar"><?= $topNav ?></div>
<main class="home">
  <section class="window" id="window">
    <video poster="assets/video/poster.jpg" src="assets/video/loop.mp4" autoplay muted loop playsinline aria-hidden="true"></video>
    <div class="cover" aria-hidden="true"><div class="words"><b>Feuerwehr</b><span>Mariakirchen · seit 1876</span></div></div>
    <div class="glow" aria-hidden="true"><div class="words"><b>Feuerwehr</b><span>Mariakirchen · seit 1876</span></div></div>
  </section>
  <section class="intro">
    <h1 class="hidden">Freiwillige Feuerwehr Mariakirchen</h1>
    <?= ct_page('index.php', [
        // Platzhalter im Text der Startseite (FIREWARE › Inhalte): {termin}, {einsatz}, {mitmachen} werden zu Kacheln; wo und ob, steht im Text
        'termin' => function () use ($h) {
            require_once __DIR__ . '/../termine.php';
            $d = tm_public([])[0] ?? null;
            return $d ? '<a class="teaser" href="' . ($d['kind'] === 'verein' ? 'verein/veranstaltungen.php' : 'feuerwehr/termine.php') . '"><small>Nächster Termin</small><strong>' . $h($d['title']) . '</strong><span>'
                . day($d['date'], true) . ($d['time'] ? ', ' . substr($d['time'], 0, 5) . ' Uhr' : '') . ($d['place'] !== '' ? ', ' . $h($d['place']) : '') . '</span></a>' : '';
        },
        'einsatz' => function () use ($h) {
            require_once __DIR__ . '/../einsaetze.php';
            try { $e = ez_list(false)[0] ?? null; } catch (Throwable) { $e = null; }
            return $e ? '<a class="teaser" href="feuerwehr/einsaetze.php"><small>Letzter Einsatz</small><strong>' . $h($e['keyword']) . '</strong><span>'
                . day($e['date'], true) . ($e['place'] !== '' ? ', ' . $h($e['place']) : '') . '</span></a>' : '';
        },
        'mitmachen' => fn() => '<a class="teaser" href="verein/mitmachen.php"><small>Mitmachen</small><strong>Werden Sie Teil der Feuerwehr</strong><span>Aktiver Dienst, Jugendfeuerwehr oder Verein</span></a>',
    ]) ?>
  </section>
</main>
<script src="<?= $base ?>logic/start.js?v=<?= @filemtime(__DIR__ . '/../start.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../footer.php'; ?>
