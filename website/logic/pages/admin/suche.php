<?php
// Suche über alle Bereiche von FIREWARE (Feld in der Kopfzeile, logic/header.php): ?q=… findet Geräte, Standorte, Personen,
// Fahrzeuge, Einsätze, Termine und Buchungen – jeweils nur, wenn der Angemeldete den Bereich sehen darf und er eingeschaltet ist.
require_once __DIR__ . '/../../geraete.php';
require_once __DIR__ . '/../../mitglieder.php';
require_once __DIR__ . '/../../fahrzeuge.php';
$user = auth_require('../login.php');
$db = db();
$q = trim((string) ($_GET['q'] ?? ''));
$like = '%' . addcslashes($q, '%_\\') . '%';
$find = function (string $sql) use ($db, $like): array {
    $st = $db->prepare($sql);
    $st->execute(array_fill(0, substr_count($sql, '?'), $like));
    return $st->fetchAll();
};

// Gruppen: Überschrift => [[Text, Zusatz, Link], …]
$groups = [];
if (mb_strlen($q) >= 2) {
    if (fw_area_on('inventur') && auth_can(['geraete', 'maengel'])) {
        $groups['Geräte'] = array_map(fn($r) => [$r['name'], trim(($r['code'] ?? '') . ' · ' . gw_location_path($r['location_id']), ' ·'), 'geraete/' . gw_explore($r['location_id'], (int) $r['id'])],
            $find("SELECT i.id, i.name, i.location_id, k.code FROM gw_items i LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id
                WHERE i.status <> 'ausgemustert' AND CONCAT_WS(' ', i.name, i.manufacturer, i.serial, k.code) LIKE ? ORDER BY i.name LIMIT 30"));
        $groups['Standorte'] = array_map(fn($r) => [$r['name'], gw_location_path($r['parent_id']), 'geraete/' . gw_explore((int) $r['id'])],
            $find('SELECT id, name, parent_id FROM gw_locations WHERE name LIKE ? ORDER BY name LIMIT 15'));
    }
    if (fw_area_on('mitglieder') && auth_can(MB_ANY)) {
        $groups['Personen'] = array_map(fn($r) => [mb_name($r, true), MB_DIVISIONS[$r['division']] ?? '', 'mitglieder/liste.php?id=' . $r['id']],
            $find('SELECT p.* FROM mb_people p WHERE ' . mb_scope() . " AND CONCAT_WS(' ', p.first_name, p.last_name, p.city, p.street, p.email, p.phone, p.mobile) LIKE ? ORDER BY p.last_name, p.first_name LIMIT 30"));
    }
    if (fw_area_on('fahrzeuge') && auth_can(FZ_ANY)) {
        $groups['Fahrzeuge'] = array_map(fn($r) => [$r['short'] . ($r['kind'] !== '' ? ' – ' . $r['kind'] : ''), trim($r['callsign'] . ' · ' . $r['plate'], ' ·'), 'fahrzeuge/index.php?id=' . $r['id']],
            $find("SELECT id, short, kind, callsign, plate FROM fz_vehicles WHERE CONCAT_WS(' ', short, kind, callsign, plate, chassis) LIKE ? ORDER BY archived, short LIMIT 15"));
    }
    if (fw_area_on('einsaetze') && auth_can('einsaetze')) {
        $groups['Einsätze'] = array_map(fn($r) => [$r['keyword'], date('d.m.Y', strtotime($r['date'])) . ($r['place'] !== '' ? ' · ' . $r['place'] : ''), 'einsaetze/index.php?id=' . $r['id']],
            $find("SELECT id, date, keyword, place FROM ez_incidents WHERE CONCAT_WS(' ', keyword, place, text) LIKE ? ORDER BY date DESC LIMIT 20"));
    }
    if (fw_area_on('termine') && auth_can('termine')) {
        $groups['Termine'] = array_map(fn($r) => [$r['title'], date('d.m.Y', strtotime($r['date'])) . ($r['place'] !== '' ? ' · ' . $r['place'] : ''),
            'termine/index.php?' . ($r['date'] < date('Y-m-d') ? 'vergangen&' : '') . 'id=' . $r['id']],
            $find("SELECT id, date, title, place FROM tm_dates WHERE CONCAT_WS(' ', title, place, note) LIKE ? ORDER BY date DESC LIMIT 20"));
    }
    if (fw_area_on('kasse') && auth_can('kasse')) {
        $groups['Buchungen'] = array_map(fn($r) => [$r['text'] !== '' ? $r['text'] : $r['counterparty'], date('d.m.Y', strtotime($r['date'])) . ' · ' . number_format($r['amount'] / 100, 2, ',', '.') . ' €'
            . ($r['counterparty'] !== '' && $r['text'] !== '' ? ' · ' . $r['counterparty'] : ''), 'kasse/index.php?jahr=' . substr($r['date'], 0, 4) . '&id=' . $r['id']],
            $find("SELECT id, date, amount, text, counterparty FROM ks_bookings WHERE CONCAT_WS(' ', text, counterparty) LIKE ? ORDER BY date DESC LIMIT 20"));
    }
    $groups = array_filter($groups);
}
$total = array_sum(array_map('count', $groups));
$title = $q !== '' ? "Suche „{$q}“" : 'Suche';
require __DIR__ . '/../../admin.php';
?>
<form class="search-page" action="suche.php" role="search"><input name="q" type="search" value="<?= $h($q) ?>" placeholder="Gerät, Person, Fahrzeug, Termin …" aria-label="Suchen"<?= $q === '' ? ' autofocus' : '' ?>><button type="submit" class="cta"><?= icon('search') ?>Suchen</button></form>
<?php if ($q !== '' && mb_strlen($q) < 2): ?><p class="muted">Bitte mindestens zwei Zeichen eingeben.</p>
<?php elseif ($q !== '' && !$total): ?><p class="muted">Nichts gefunden.</p>
<?php elseif ($total): ?><p class="muted"><?= $total ?> Treffer</p>
<?php endif ?>
<?php foreach ($groups as $label => $rows): ?>
<h2><?= $h($label) ?> <small class="muted"><?= count($rows) ?></small></h2>
<ul class="rows">
<?php foreach ($rows as [$text, $sub, $href]): ?>  <li><a href="<?= $h($href) ?>"><strong><?= $h($text) ?></strong></a><span class="muted"><?= $h($sub) ?></span></li>
<?php endforeach ?>
</ul>
<?php endforeach ?>
<?php require __DIR__ . '/../../footer.php'; ?>
