<?php
// Ausfälle für die Leitstelle (ILS Passau). Deren Alarmierung plant mit einzelnen Geräten: Fällt ein alarmierungsrelevantes Gerät aus
// (gw_items.ils und Status „defekt“ = nicht einsatzbereit) oder ein Fahrzeug (außer Dienst gemeldet), muss die Feuerwehr es dort abmelden
// und danach wieder anmelden. Geräte im EUS-Portal (Rubrik „Fahrzeuge/Geräte“), Fahrzeuge per Funkstatus 6/2, über 24 Stunden zusätzlich
// telefonisch (Dienstordnung DO 02 der ILS Passau, Punkt 8). Eine Schnittstelle bietet die ILS nicht an: FIREWARE legt je Ausfall einen Fall
// an (ils_cases), schreibt den Zuständigen (Admin › Einstellungen › ILS) und hält fest, wer ab- und wieder angemeldet hat.
// Seite: pages/admin/geraete/ils.php. Wird von geraete.php eingebunden (gw_refresh_status ruft ils_sync_item).

// Mit „bei der ILS“: „Abmelden“ allein läse sich wie der Logout im Konto-Menü
const ILS_STATES = ['abmelden' => 'Bei der ILS abmelden', 'abgemeldet' => 'Bei der ILS abgemeldet', 'anmelden' => 'Wieder bei der ILS anmelden', 'erledigt' => 'Erledigt'];

function ils_state(array $c): string {
    if ($c['on_at']) return 'erledigt';
    if (!$c['back_at']) return $c['off_at'] ? 'abgemeldet' : 'abmelden';
    return $c['off_at'] ? 'anmelden' : 'erledigt';
}

// Abhaken (ab-/angemeldet) und Fahrzeuge außer Dienst melden
function ils_can_report(): bool { return auth_can_write(['geraete', 'fahrzeuge']); }

const ILS_SELECT = 'SELECT c.*, i.name AS item, i.location_id, i.status AS item_status, v.short AS vehicle, v.kind AS vehicle_kind,
    COALESCE(NULLIF(u1.name, \'\'), u1.email) AS off_name, COALESCE(NULLIF(u2.name, \'\'), u2.email) AS on_name
    FROM ils_cases c LEFT JOIN gw_items i ON i.id = c.item_id LEFT JOIN fz_vehicles v ON v.id = c.vehicle_id
    LEFT JOIN users u1 ON u1.id = c.off_by LEFT JOIN users u2 ON u2.id = c.on_by';

function ils_cases(): array {
    return db()->query(ILS_SELECT . ' ORDER BY c.out_at DESC, c.id DESC')->fetchAll();
}

function ils_case(int $id): ?array {
    $q = db()->prepare(ILS_SELECT . ' WHERE c.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function ils_open_case(?int $item, ?int $vehicle): ?array {
    $q = db()->prepare(ILS_SELECT . ' WHERE ' . ($item ? 'c.item_id = ?' : 'c.vehicle_id = ?') . ' AND c.back_at IS NULL ORDER BY c.id DESC LIMIT 1');
    $q->execute([$item ?: $vehicle]);
    return $q->fetch() ?: null;
}

// Fahrzeuge, die gerade außer Dienst sind: vehicle_id => Fall
function ils_vehicles_out(): array {
    $out = [];
    foreach (db()->query(ILS_SELECT . ' WHERE c.vehicle_id IS NOT NULL AND c.back_at IS NULL')->fetchAll() as $c) $out[(int) $c['vehicle_id']] = $c;
    return $out;
}

// Zahl der Fälle, bei denen jemand etwas tun muss (abmelden oder wieder anmelden)
function ils_todo(): int {
    return (int) db()->query('SELECT COUNT(*) FROM ils_cases WHERE on_at IS NULL AND ((back_at IS NULL AND off_at IS NULL) OR (back_at IS NOT NULL AND off_at IS NOT NULL))')->fetchColumn();
}

function ils_label(array $c): string {
    if ($c['vehicle_id']) return 'Fahrzeug ' . $c['vehicle'];
    $where = $c['location_id'] ? gw_location_path((int) $c['location_id']) : '';
    return $c['item'] . ($where !== '' ? " ($where)" : '');
}

// Was jetzt zu tun ist, als Text (für Seite und E-Mail); $back: wieder anmelden
function ils_howto(array $c, bool $back): string {
    $s = gw_settings();
    if ($c['vehicle_id']) {
        return $back ? 'Funkstatus 2 senden (bei der Anmeldung Pflicht).'
            : 'Funkstatus 6 senden.' . ($c['long_term'] ? " Weil es länger als 24 Stunden dauert, zusätzlich die Einsatzzentrale anrufen: {$s['ils_phone']}." : '');
    }
    return 'Im EUS-Portal der ILS (' . $s['ils_portal'] . ') unter „Fahrzeuge/Geräte“ einen zeitkritischen Änderungsantrag stellen: Gerät '
        . ($back ? 'wieder anmelden.' : 'abmelden.') . ' Das dürfen nur meldeberechtigte Personen.';
}

function ils_notify(array $c, bool $back): int {
    $name = ils_label($c);
    $body = ($back ? "$name ist wieder einsatzbereit und muss bei der ILS wieder angemeldet werden."
            : "$name ist nicht einsatzbereit" . ($c['reason'] !== '' ? ": {$c['reason']}" : '.') . "\nDie ILS plant mit " . ($c['vehicle_id'] ? 'diesem Fahrzeug' : 'diesem Gerät') . ', bitte dort abmelden.')
        . "\n\n" . ils_howto($c, $back) . "\n\nDanach in FIREWARE abhaken: " . gw_url('ils.php?id=' . $c['id']);
    return gw_mail(gw_settings()['ils_roles'], ($back ? 'bei der ILS wieder anmelden: ' : 'bei der ILS abmelden: ') . $name, $body);
}

// Nach jeder Statusänderung eines Geräts (gw_refresh_status): defekt → Fall anlegen, wieder einsatzbereit oder getauscht → Fall zurück
function ils_sync_item(int $item): void {
    $q = db()->prepare('SELECT status, ils FROM gw_items WHERE id = ?');
    $q->execute([$item]);
    $i = $q->fetch();
    if (!$i) return;
    $open = ils_open_case($item, null);
    if ($i['status'] === 'defekt' && $i['ils'] && !$open) {
        $q = db()->prepare('SELECT text FROM gw_defects WHERE item_id = ? AND resolved_at IS NULL AND unready = 1 ORDER BY created_at DESC LIMIT 1');
        $q->execute([$item]);
        db()->prepare('INSERT INTO ils_cases (item_id, reason) VALUES (?, ?)')->execute([$item, mb_substr((string) $q->fetchColumn(), 0, 255)]);
        ils_notify(ils_case((int) db()->lastInsertId()), false);
    } elseif ($i['status'] !== 'defekt' && $open) {
        db()->prepare('UPDATE ils_cases SET back_at = NOW(), note = ? WHERE id = ?')->execute([$i['status'] === 'ausgemustert' ? 'Gerät ausgetauscht' : '', $open['id']]);
        if ($open['off_at']) ils_notify(ils_case((int) $open['id']), true);
    }
}

// Ausmustern ohne Ersatz: ein offener Fall ist damit erledigt; ein dauerhafter Wegfall geht über die Kreisbrandinspektion an die ILS.
// Gibt den Hinweis dazu zurück (oder null, wenn das Gerät nicht alarmierungsrelevant war).
function ils_item_retired(int $item): ?string {
    $q = db()->prepare('SELECT ils FROM gw_items WHERE id = ?');
    $q->execute([$item]);
    $relevant = (bool) $q->fetchColumn();
    db()->prepare("UPDATE ils_cases SET back_at = NOW(), on_at = NOW(), note = 'Ausgemustert' WHERE item_id = ? AND back_at IS NULL")->execute([$item]);
    return $relevant ? 'Das Gerät war für die ILS alarmierungsrelevant: Ein dauerhafter Wegfall geht über die Kreisbrandinspektion an die ILS.' : null;
}

function ils_vehicle_out(int $vehicle, string $reason, bool $longTerm, bool $sent, int $user): void {
    if (ils_open_case(null, $vehicle)) return;
    db()->prepare('INSERT INTO ils_cases (vehicle_id, reason, long_term, off_at, off_by) VALUES (?, ?, ?, ?, ?)')
        ->execute([$vehicle, mb_substr($reason, 0, 255), (int) $longTerm, $sent ? date('Y-m-d H:i:s') : null, $sent ? $user : null]);
    $c = ils_case((int) db()->lastInsertId());
    if (!$sent) ils_notify($c, false);
}

function ils_vehicle_back(int $vehicle, bool $sent, int $user): void {
    $open = ils_open_case(null, $vehicle);
    if (!$open) return;
    db()->prepare('UPDATE ils_cases SET back_at = NOW(), on_at = ?, on_by = ? WHERE id = ?')
        ->execute([$sent && $open['off_at'] ? date('Y-m-d H:i:s') : null, $sent && $open['off_at'] ? $user : null, $open['id']]);
    if (!$sent && $open['off_at']) ils_notify(ils_case((int) $open['id']), true);
}

// Abhaken: $what 'off' = bei der ILS abgemeldet, 'on' = wieder angemeldet
function ils_mark(int $id, string $what, int $user): bool {
    $c = ils_case($id);
    if (!$c) return false;
    $state = ils_state($c);
    if ($what === 'off' && in_array($state, ['abmelden'], true)) {
        db()->prepare('UPDATE ils_cases SET off_at = NOW(), off_by = ? WHERE id = ?')->execute([$user, $id]);
        return true;
    }
    if ($what === 'on' && $state === 'anmelden') {
        db()->prepare('UPDATE ils_cases SET on_at = NOW(), on_by = ? WHERE id = ?')->execute([$user, $id]);
        return true;
    }
    return false;
}
