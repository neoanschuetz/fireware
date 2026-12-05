<?php
// Kassenprüfung je Jahr (?jahr=…): Bestände feststellen (Bank: Stand laut Kontoauszug; Barkasse: Kassensturz mit Zählprotokoll),
// Buchungen ohne Beleg, Stichproben abhaken (alle ab 250 € und zehn zufällige, je Jahr immer dieselben), Bemerkung, Abschluss je Prüfer.
// Die zehn zufälligen hängen an einem Zufallswert, den das erste Öffnen durch einen Prüfer erzeugt; der Kassier sieht sie erst nach einem Abschluss.
// ?pdf = Prüfbericht zum Unterschreiben. Prüfen darf, wer die Kasse nur lesen darf (Rolle „Kassenprüfer“), oder der Admin – nie der Kassier;
// der Kassier sieht den Stand. Fehlt die Rolle „Kassenprüfer“, legt der Admin sie hier mit einem Klick an.
require __DIR__ . '/../../../kasse.php';
require __DIR__ . '/../../../pdf.php';
// Nicht über ks_page(): die fordert für jeden POST Schreibrecht auf die Kasse, der Prüfer darf sie aber nur lesen (Schranke: ks_auditor() unten)
$user = auth_require('../../login.php', null);
if (!auth_can('kasse')) auth_deny();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte zurückgehen, neu laden und noch einmal versuchen.'); }
$db = db();
$auditor = ks_auditor();
$years = ks_years();
$year = in_array((int) ($_GET['jahr'] ?? 0), $years, true) ? (int) $_GET['jahr'] : (in_array((int) date('Y') - 1, $years, true) ? (int) date('Y') - 1 : (int) date('Y'));
const KS_DENOMS = [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50, 20, 10, 5, 2, 1]; // Scheine und Münzen in Cent
$sum = ks_summary($year);
$accounts = array_values(array_filter(ks_accounts(true), fn($a) => $a['start_date'] <= "$year-12-31"));
$soll = [];
foreach ($accounts as $a) $soll[$a['id']] = ks_balance($a, "$year-12-31");
$roleMissing = !$db->query("SELECT 1 FROM roles WHERE name = 'Kassenprüfer'")->fetchColumn();

// Gespeicherte Prüfung je Prüfer: balances = {Konto-id: {ist: Cent|null, count: {Stückelung: Anzahl}}}
$loadAudits = function () use ($db, $year): array {
    $q = $db->prepare('SELECT a.*, u.name, u.email FROM ks_audits a LEFT JOIN users u ON u.id = a.user_id WHERE a.year = ? ORDER BY a.done_at IS NULL, a.done_at');
    $q->execute([$year]);
    return array_map(fn($r) => ['balances' => json_decode($r['balances'], true) ?: []] + $r, $q->fetchAll());
};
$audits = $loadAudits();
$mine = array_values(array_filter($audits, fn($a) => (int) $a['user_id'] === (int) $user['id']))[0] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'role' && auth_can_write('benutzer') && $roleMissing) {
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM roles WHERE id < 250')->fetchColumn();
        $db->prepare("INSERT INTO roles (id, name, permissions, read_permissions) VALUES (?, 'Kassenprüfer', 'maengel', 'kasse')")->execute([$id]);
        ks_redirect("pruefung.php?jahr=$year", 'Rolle „Kassenprüfer“ angelegt (Kasse lesen, Mängel melden). Unter Admin › Benutzer den Prüfern zuweisen.');
    }
    if (!$auditor) { http_response_code(403); exit('Prüfen darf, wer die Kasse nur lesen darf (Kassenprüfer), oder der Admin.'); }
    if ($action === 'check') {
        $db->prepare('REPLACE INTO ks_audit_checks (booking_id, user_id, note) VALUES (?, ?, ?)')->execute([(int) $_POST['booking'], $user['id'], mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255)]);
        ks_redirect("pruefung.php?jahr=$year#stichproben");
    }
    if ($action === 'uncheck') {
        $db->prepare('DELETE FROM ks_audit_checks WHERE booking_id = ?')->execute([(int) $_POST['booking']]);
        ks_redirect("pruefung.php?jahr=$year#stichproben");
    }
    if (in_array($action, ['save', 'finish', 'reopen'], true)) {
        $balances = [];
        foreach ($accounts as $a) {
            if ($a['kind'] === 'bar') {
                $count = [];
                foreach (KS_DENOMS as $d) if (($n = max(0, (int) ($_POST['count'][$a['id']][$d] ?? 0))) > 0) $count[$d] = $n;
                $balances[$a['id']] = ['ist' => $count ? array_sum(array_map(fn($d, $n) => $d * $n, array_keys($count), $count)) : null, 'count' => $count];
            } else {
                $raw = trim((string) ($_POST['ist'][$a['id']] ?? ''));
                $balances[$a['id']] = ['ist' => $raw === '' ? null : ks_parse_amount(str_starts_with($raw, '-') ? substr($raw, 1) : $raw) * (str_starts_with($raw, '-') ? -1 : 1)];
            }
        }
        $result = mb_substr(trim((string) ($_POST['result'] ?? '')), 0, 4000);
        $done = $action === 'finish' ? date('Y-m-d H:i:s') : ($action === 'reopen' ? null : ($mine['done_at'] ?? null));
        $db->prepare('REPLACE INTO ks_audits (year, user_id, balances, result, done_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$year, $user['id'], json_encode($balances), $result, $done]);
        ks_redirect("pruefung.php?jahr=$year", $action === 'finish' ? 'Deine Prüfung ist abgeschlossen. Den Prüfbericht (PDF) ausdrucken und unterschreiben.' : ($action === 'reopen' ? 'Wieder offen.' : 'Gespeichert.'));
    }
    http_response_code(422);
}

// Buchungen des Jahres, Belege, Stichproben (ab 250 € alle, dazu zehn zufällige – gespeicherter Zufallswert je Jahr)
$q = $db->prepare('SELECT b.*, c.name AS category, (SELECT COUNT(*) FROM documents d WHERE d.booking_id = b.id) AS receipts, k.note AS check_note, k.checked_at, u.name AS checker
    FROM ks_bookings b LEFT JOIN ks_categories c ON c.id = b.category_id LEFT JOIN ks_audit_checks k ON k.booking_id = b.id LEFT JOIN users u ON u.id = k.user_id
    WHERE YEAR(b.date) = ? AND b.transfer_id IS NULL ORDER BY b.date, b.nr');
$q->execute([$year]);
$bookings = $q->fetchAll();
$noReceipt = count(array_filter($bookings, fn($b) => !$b['receipts']));
$big = array_filter($bookings, fn($b) => abs((int) $b['amount']) >= 25000);
$rest = array_values(array_filter($bookings, fn($b) => abs((int) $b['amount']) < 25000));
if ($auditor) $db->prepare('INSERT IGNORE INTO gw_settings (name, value) VALUES (?, ?)')->execute(["ks_sample_$year", bin2hex(random_bytes(16))]);
$q = $db->prepare('SELECT value FROM gw_settings WHERE name = ?');
$q->execute(["ks_sample_$year"]);
$seed = (string) $q->fetchColumn();
// Je Buchung ein Rang aus Zufallswert und Nummer: neue Kleinbuchungen würfeln die Auswahl nicht neu
usort($rest, fn($a, $b) => hash_hmac('sha256', (string) $a['id'], $seed) <=> hash_hmac('sha256', (string) $b['id'], $seed));
$randomShown = $seed !== '' && ($auditor || array_filter($audits, fn($a) => $a['done_at']));
$samples = array_merge($big, $randomShown ? array_slice($rest, 0, 10) : []);
usort($samples, fn($a, $b) => [$a['date'], $a['nr']] <=> [$b['date'], $b['nr']]);
$checked = count(array_filter($samples, fn($b) => $b['checked_at']));
$latest = $audits ? end($audits) : null; // für den Bericht: die zuletzt abgeschlossene bzw. gespeicherte Feststellung
foreach ($audits as $a) if ($a['done_at']) $latest = $a;
$eur = fn(int $c, bool $sign = false) => str_replace("\u{2212}", '-', ks_eur($c, $sign));
$auditorName = fn(?array $a) => $a ? ($a['name'] ?: $a['email']) : '';

// ---------- Prüfbericht als PDF ----------
if (isset($_GET['pdf'])) {
    $pdf = new Pdf();
    $pdf->addPage();
    $l = 20; $w = 170; $y = 44; $page = 1;
    $foot = function () use ($pdf, $l, $w, $year, &$page) {
        $pdf->line($l, 280, $l + $w, 280, .2, .7);
        $pdf->text($l, 284, "Freiwillige Feuerwehr Mariakirchen · Bericht der Kassenprüfung $year · erstellt am " . date('d.m.Y, H:i') . ' Uhr', 7, false, 'l', .4);
        $pdf->text($l + $w, 284, "Seite $page", 7, false, 'r', .4);
    };
    $room = function (float $y, float $need) use ($pdf, $foot, &$page): float {
        if ($y + $need <= 268) return $y;
        $foot(); $pdf->addPage(); $page++;
        return 22;
    };
    $pdf->logo($l, 14, 50);
    $pdf->text($l + $w, 20.5, "Kassenprüfung $year", 11, true, 'r');
    $pdf->text($l + $w, 25.6, '1. Januar bis 31. Dezember ' . $year, 9, false, 'r', .35);
    $pdf->text($l, $y, 'Geprüft von: ' . ($audits ? implode(', ', array_map(fn($a) => $auditorName($a) . ($a['done_at'] ? ' (abgeschlossen ' . date('d.m.Y', strtotime($a['done_at'])) . ')' : ' (offen)'), $audits)) : 'noch niemand'), 9.5);
    $y += 10;
    $pdf->text($l, $y, 'Bestände zum 31. Dezember', 12, true);
    $y += 6.5;
    foreach ([[$l, 'Konto', 'l'], [$l + 110, 'Soll (Kassenbuch)', 'r'], [$l + 140, 'Ist (festgestellt)', 'r'], [$l + $w, 'Differenz', 'r']] as [$x, $lab, $al]) $pdf->text($x, $y, $lab, 8, false, $al, .45);
    $pdf->line($l, $y + 1.5, $l + $w, $y + 1.5, .2, .6);
    $y += 6;
    foreach ($accounts as $a) {
        $ist = $latest['balances'][$a['id']]['ist'] ?? null;
        $pdf->text($l, $y, $a['name'] . ($a['kind'] === 'bar' ? ' (Kassensturz)' : ' (Kontoauszug)'), 10);
        $pdf->text($l + 110, $y, $eur($soll[$a['id']]), 10, false, 'r');
        $pdf->text($l + 140, $y, $ist === null ? '–' : $eur((int) $ist), 10, false, 'r');
        $pdf->text($l + $w, $y, $ist === null ? '' : ((int) $ist === $soll[$a['id']] ? 'stimmt' : $eur((int) $ist - $soll[$a['id']], true)), 10, (int) $ist !== $soll[$a['id']] && $ist !== null, 'r');
        $y += 5.6;
        // Zählprotokoll der Barkasse
        $count = $latest['balances'][$a['id']]['count'] ?? [];
        if ($a['kind'] === 'bar' && $count) {
            $parts = array_map(fn($d, $n) => "$n × " . ($d >= 100 ? ($d / 100) . ' €' : $d . ' ct'), array_keys($count), $count);
            $y = $pdf->paragraph($l + 4, $y, $w - 4, 'Zählprotokoll: ' . implode(', ', $parts), 8);
            $y += 1;
        }
    }
    $y += 6;
    $y = $room($y, 20);
    $pdf->text($l, $y, 'Belege und Stichproben', 12, true);
    $y += 6.5;
    $pdf->text($l, $y, count($bookings) . ' Buchungen (ohne Umbuchungen), davon ' . $noReceipt . ' ohne abgelegten Beleg. Stichproben: ' . count($samples) . ', davon ' . $checked . ' geprüft.', 9.5);
    $y += 6;
    foreach ($samples as $b) {
        $y = $room($y, 6);
        $pdf->text($l, $y, ks_nr($b) . '  ' . date('d.m.Y', strtotime($b['date'])), 8.5);
        $line = implode(' · ', array_filter([$b['category'], $b['counterparty'], $b['text']]));
        while ($line !== '' && $pdf->width($line, 8.5) > 82) $line = rtrim(mb_substr($line, 0, -2)) . '…';
        $pdf->text($l + 34, $y, $line, 8.5);
        $pdf->text($l + 140, $y, $eur((int) $b['amount'], true), 8.5, false, 'r');
        $pdf->text($l + 144, $y, $b['checked_at'] ? 'geprüft' . ($b['receipts'] ? '' : ', ohne Beleg') : 'offen', 8.5, !$b['checked_at'], 'l', $b['checked_at'] ? 0 : .3);
        $y += 4.6;
        if ($b['check_note']) { $y = $pdf->paragraph($l + 34, $y - .6, 120, 'Vermerk: ' . $b['check_note'], 7.5); $y += .6; }
    }
    $y += 6;
    foreach ($audits as $a) {
        if ($a['result'] === '') continue;
        $y = $room($y, 18);
        $pdf->text($l, $y, 'Bemerkungen von ' . $auditorName($a), 10.5, true);
        $y = $pdf->paragraph($l, $y + 5.5, $w, $a['result'], 9.5) + 4;
    }
    $y = $room(max($y + 8, 236), 32);
    $pdf->paragraph($l, $y, $w, 'Die Kassenprüfer haben die Kasse geprüft. Ergebnis und Empfehlung an die Versammlung siehe Bemerkungen.', 9);
    $y += 18;
    foreach ([[$l, 'Ort, Datum, Kassenprüfer/in'], [$l + 92, 'Ort, Datum, Kassenprüfer/in']] as [$x, $lab]) { $pdf->line($x, $y, $x + 78, $y, .3); $pdf->text($x, $y + 4.5, $lab, 8, false, 'l', .45); }
    $foot();
    $pdf->output("Kassenpruefung-$year.pdf");
    exit;
}

$flash = ks_flash();
$title = "Kassenprüfung $year";
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$my = $mine['balances'] ?? [];
$locked = $mine && $mine['done_at'];
$dis = !$auditor || $locked ? ' disabled' : '';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<nav class="years"><?php foreach (array_reverse($years) as $yy): ?><a href="?jahr=<?= $yy ?>"<?= $yy === $year ? ' aria-current="page"' : '' ?>><?= $yy ?></a><?php endforeach ?></nav>
<?php if ($roleMissing && auth_can_write('benutzer')): ?>
<form method="post" class="hint"><?= $token ?>Es gibt noch keine Rolle „Kassenprüfer“ (Kasse nur lesen). <button type="submit" name="action" value="role" class="link">Jetzt anlegen</button></form>
<?php endif ?>
<?php if (!$auditor): ?><p class="hint">Prüfen dürfen die Kassenprüfer (Kasse nur lesen) und der Admin. Du siehst hier den Stand der Prüfung.</p><?php endif ?>
<p><?= $audits ? 'Prüfer: ' . implode(', ', array_map(fn($a) => $h($auditorName($a)) . ($a['done_at'] ? ' <span class="pill ok">abgeschlossen</span>' : ' <span class="pill">offen</span>'), $audits)) : 'Noch hat niemand mit der Prüfung begonnen.' ?>
  · <a href="?jahr=<?= $year ?>&amp;pdf" target="_blank">Prüfbericht (PDF)</a> · <a href="abschluss.php?jahr=<?= $year ?>&amp;pdf" target="_blank">Kassenbericht (PDF)</a></p>

<form method="post" class="audit"><?= $token ?>
<h2>Bestände zum 31.12.<?= $year ?></h2>
<ul class="rows">
<?php foreach ($accounts as $a): $ist = $my[$a['id']]['ist'] ?? null; $diff = $ist === null ? null : (int) $ist - $soll[$a['id']] ?>
  <li class="audit-acc"><span><strong><?= $h($a['name']) ?></strong><br><small>Soll laut Kassenbuch: <?= ks_eur($soll[$a['id']]) ?></small>
<?php if ($ist !== null): ?><br><small class="<?= $diff ? 'ks-warn' : '' ?>">Festgestellt: <?= ks_eur((int) $ist) ?> · <?= $diff ? 'Differenz ' . ks_eur($diff, true) : 'stimmt' ?></small><?php endif ?></span>
<?php if ($a['kind'] === 'bar'): ?>
    <details class="count"<?= $ist === null && $auditor ? ' open' : '' ?>><summary>Kassensturz: Zählprotokoll</summary>
      <div class="denoms" data-soll="<?= $soll[$a['id']] ?>">
<?php foreach (KS_DENOMS as $d): ?>        <label><span><?= $d >= 100 ? ($d / 100) . ' €' : $d . ' ct' ?></span><input type="number" min="0" step="1" inputmode="numeric" name="count[<?= $a['id'] ?>][<?= $d ?>]" data-d="<?= $d ?>" value="<?= (int) ($my[$a['id']]['count'][$d] ?? 0) ?: '' ?>" placeholder="0"<?= $dis ?>></label>
<?php endforeach ?>
        <p class="sum">Gezählt: <strong>–</strong></p>
      </div></details>
<?php else: ?>
    <label class="ist">Stand laut Kontoauszug<input name="ist[<?= $a['id'] ?>]" inputmode="decimal" placeholder="0,00" value="<?= $ist === null ? '' : $h(number_format((int) $ist / 100, 2, ',', '')) ?>"<?= $dis ?>></label>
<?php endif ?>
  </li>
<?php endforeach ?>
</ul>

<h2>Belege</h2>
<p><?= count($bookings) ?> Buchungen, <?= $noReceipt ? '<a href="index.php?jahr=' . $year . '&amp;beleg=ohne">' . $noReceipt . ' ohne abgelegten Beleg</a>' : 'alle mit Beleg' ?>. Einnahmen <?= ks_eur($sum['in']) ?>, Ausgaben <?= ks_eur($sum['out']) ?>.</p>

<h2>Bemerkungen</h2>
<label class="result">Ergebnis der Prüfung, Empfehlung an die Versammlung<textarea name="result" rows="4" placeholder="z. B. Kasse ordentlich geführt, Belege vollständig. Wir empfehlen die Entlastung des Kassiers."<?= $dis ?>><?= $h($mine['result'] ?? '') ?></textarea></label>
<?php if ($auditor): ?>
<p class="actions"><?php if (!$locked): ?><button type="submit" name="action" value="save" class="ghost">Speichern</button>
  <button type="submit" name="action" value="finish" class="cta" data-confirm="Deine Prüfung für <?= $year ?> abschließen?"><?= icon('check') ?>Prüfung abschließen</button>
<?php else: ?><button type="submit" name="action" value="reopen" class="ghost">Wieder öffnen</button><?php endif ?></p>
<?php endif ?>
</form>

<h2 id="stichproben">Stichproben (<?= $checked ?> von <?= count($samples) ?> geprüft)</h2>
<p class="muted">Alle Buchungen ab 250 € und zehn zufällig gewählte. Beleg ansehen, mit Kontoauszug vergleichen, abhaken.<?= $randomShown ? '' : ' Die zufällig gewählten erscheinen hier erst, wenn ein Prüfer abgeschlossen hat.' ?></p>
<ul class="rows samples">
<?php foreach ($samples as $b): ?>
  <li<?= $b['checked_at'] ? ' class="done"' : '' ?>><span><a href="index.php?jahr=<?= $year ?>&amp;id=<?= $b['id'] ?>"><strong><?= ks_nr($b) ?></strong></a> · <?= date('d.m.Y', strtotime($b['date'])) ?> · <?= $h(implode(' · ', array_filter([$b['category'], $b['counterparty'], $b['text']]))) ?><br>
    <small><?= $b['receipts'] ? $b['receipts'] . ' Beleg(e)' : '<span class="ks-warn">ohne Beleg</span>' ?><?= $b['checked_at'] ? ' · geprüft von ' . $h($b['checker'] ?? '') . ($b['check_note'] ? ': ' . $h($b['check_note']) : '') : '' ?></small></span>
    <span class="num <?= $b['amount'] < 0 ? 'ks-out' : 'ks-in' ?>"><?= ks_eur((int) $b['amount'], true) ?>
<?php if ($auditor): ?>
      <form method="post" class="inline"><?= $token ?><input type="hidden" name="booking" value="<?= $b['id'] ?>">
<?php if ($b['checked_at']): ?>        <button type="submit" name="action" value="uncheck" class="link">zurücknehmen</button>
<?php else: ?>        <input name="note" maxlength="255" placeholder="Vermerk (freiwillig)" aria-label="Vermerk"><button type="submit" name="action" value="check" class="ghost">geprüft</button>
<?php endif ?>      </form>
<?php endif ?>
    </span></li>
<?php endforeach ?>
</ul>
<?php if (!$samples): ?><p class="muted">Keine Buchungen in <?= $year ?>.</p><?php endif ?>
<script src="<?= $base ?>logic/kassenpruefung.js?v=<?= @filemtime(__DIR__ . '/../../../kassenpruefung.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../../footer.php'; ?>
