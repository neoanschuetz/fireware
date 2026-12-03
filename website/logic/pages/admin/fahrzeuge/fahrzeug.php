<?php
// Ein Fahrzeug anlegen (?neu) oder bearbeiten (?id=…), als Fenster. Nur mit dem Recht „Fahrzeuge“.
// Die Adresse der Website-Seite (slug) entsteht beim Anlegen aus dem Kürzel und bleibt dann fest (Bilderordner, Links).
// Löschen geht nur ohne Fahrten und Einsätze; sonst archivieren.
require __DIR__ . '/../../../fahrzeuge.php';
require __DIR__ . '/../../../geraete.php';
$user = fz_page('../../login.php');
if (!fz_manage()) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
$db = db();
$vehicle = isset($_GET['id']) ? fz_vehicle((int) $_GET['id']) : null;
if (isset($_GET['id']) && !$vehicle) { http_response_code(404); exit('Dieses Fahrzeug gibt es nicht.'); }
$used = $vehicle ? (int) $db->query("SELECT (SELECT COUNT(*) FROM fz_trips WHERE vehicle_id = {$vehicle['id']}) + (SELECT COUNT(*) FROM ez_incident_vehicles WHERE vehicle_id = {$vehicle['id']})")->fetchColumn() : 0;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'delete' && $vehicle) {
        if ($used) $error = 'Dieses Fahrzeug hat Fahrten oder Einsätze und bleibt deshalb. Stattdessen archivieren.';
        else {
            $db->prepare('DELETE FROM fz_vehicles WHERE id = ?')->execute([$vehicle['id']]);
            gw_redirect('index.php', "{$vehicle['short']} ist gelöscht.");
        }
    } else {
        $t = fn(string $k, int $max) => mb_substr(trim((string) ($_POST[$k] ?? '')), 0, $max);
        $f = [
            'short' => $t('short', 20), 'kind' => $t('kind', 120), 'callsign' => $t('callsign', 80), 'chassis' => $t('chassis', 120),
            'plate' => mb_strtoupper($t('plate', 20)), 'built' => ($b = (int) ($_POST['built'] ?? 0)) >= 1900 && $b <= 2100 ? $b : null,
            'hu_due' => preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) ($_POST['hu_due'] ?? '')) ? $_POST['hu_due'] : null,
            'text' => trim((string) ($_POST['text'] ?? '')), 'credit' => $t('credit', 255),
            'is_public' => ($_POST['public'] ?? '') === '1' ? 1 : 0, 'archived' => !empty($_POST['archived']) ? 1 : 0,
            'location_id' => ($l = (int) ($_POST['location_id'] ?? 0)) && isset(gw_locations()[$l]) ? $l : null,
            'sort' => (int) ($_POST['sort'] ?? 0),
        ];
        if ($f['short'] === '') $error = 'Bitte das Kürzel eingeben (z. B. TSF-W).';
        else {
            try {
                if ($vehicle) {
                    $db->prepare('UPDATE fz_vehicles SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $vehicle['id']]);
                    gw_redirect("index.php?id={$vehicle['id']}", "{$f['short']} ist gespeichert.");
                }
                // Adresse aus dem Kürzel: „TSF-W“ → tsf-w, bei Gleichheit mit Zahl dahinter; fahrzeug und index sind vergeben
                $slug = trim(preg_replace('~[^a-z0-9]+~', '-', strtr(mb_strtolower($f['short']), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'])), '-') ?: 'fahrzeug';
                $taken = $db->query('SELECT slug FROM fz_vehicles')->fetchAll(PDO::FETCH_COLUMN);
                $stem = $slug;
                for ($n = 2; in_array($slug, $taken, true) || in_array($slug, ['fahrzeug', 'index'], true); $n++) $slug = "$stem-$n";
                $db->prepare('INSERT INTO fz_vehicles (slug, ' . implode(', ', array_keys($f)) . ') VALUES (?' . str_repeat(', ?', count($f)) . ')')->execute([$slug, ...array_values($f)]);
                gw_redirect('index.php?id=' . $db->lastInsertId(), "{$f['short']} ist angelegt.");
            } catch (PDOException $e) {
                if ($e->errorInfo[1] !== 1062) throw $e;
                $error = 'Dieser Inventur-Standort gehört schon zu einem anderen Fahrzeug.';
            }
        }
    }
    http_response_code(422);
}

$title = $vehicle ? "{$vehicle['short']} bearbeiten" : 'Neues Fahrzeug';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k) => $_POST[$k] ?? $vehicle[$k] ?? '';
$public = (int) ($_POST['public'] ?? $vehicle['is_public'] ?? 1);
$archived = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['archived']) : (bool) ($vehicle['archived'] ?? false);
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <div class="pair"><label>Kürzel<input name="short" required maxlength="20" value="<?= $h($v('short')) ?>" placeholder="z. B. TSF-W"<?= $vehicle ? '' : ' autofocus' ?>></label>
    <label>Fahrzeugart<input name="kind" maxlength="120" value="<?= $h($v('kind')) ?>" placeholder="ausgeschrieben"></label></div>
  <div class="pair"><label>Funkrufname<input name="callsign" maxlength="80" value="<?= $h($v('callsign')) ?>" placeholder="Florian Mariakirchen …"></label>
    <label>Fahrgestell<input name="chassis" maxlength="120" value="<?= $h($v('chassis')) ?>" placeholder="z. B. MAN TGL"></label></div>
  <div class="pair"><label>Kennzeichen<input name="plate" maxlength="20" value="<?= $h($v('plate')) ?>"></label>
    <label>Baujahr<input name="built" type="number" min="1900" max="2100" value="<?= $h((string) $v('built')) ?>"></label></div>
  <div class="pair"><label>HU fällig<input name="hu_due" type="date" value="<?= $h((string) $v('hu_due')) ?>"><small>Erinnerung stellt der Admin unter Einstellungen ein.</small></label>
    <label>Reihenfolge<input name="sort" type="number" value="<?= $h((string) ($v('sort') ?: 0)) ?>"><small>Kleinere Zahl steht weiter vorne.</small></label></div>
  <label>Standort in der Inventur<select name="location_id"><option value="">keiner</option><?= gw_location_options((int) $v('location_id') ?: null) ?></select>
    <small>Das Fahrzeug selbst als Standort, mit seinen Fächern darunter.</small></label>
  <label class="check"><input type="checkbox" name="archived" value="1"<?= $archived ? ' checked' : '' ?>> Archiviert – nicht mehr im Dienst</label>
  <fieldset><legend>Website</legend>
    <label class="check"><input type="radio" name="public" value="1"<?= $public ? ' checked' : '' ?>> Öffentlich – eigene Seite unter Fahrzeuge</label>
    <label class="check"><input type="radio" name="public" value="0"<?= $public ? '' : ' checked' ?>> Nicht auf der Website</label>
  </fieldset>
  <label>Text für die Website<textarea name="text" rows="3"><?= $h($v('text')) ?></textarea></label>
  <label>Bildquellen<input name="credit" maxlength="255" value="<?= $h($v('credit')) ?>" placeholder="z. B. Blaulichtbilder Niederbayern, Feuerwehr Mariakirchen"><small>Mit Komma getrennt, die des ersten Bildes zuerst.</small></label>
  <p class="actions"><button type="submit" class="cta"><?= $vehicle ? 'Speichern' : 'Anlegen' ?></button><a href="index.php<?= $vehicle ? "?id={$vehicle['id']}" : '' ?>">Abbrechen</a></p>
</form>
<?php if ($vehicle): ?>
<?php if ($used): ?><p class="muted">Löschen geht nicht, weil es Fahrten oder Einsätze hat. Zum Ausmustern „Archiviert“ ankreuzen.</p>
<?php else: ?><form class="delete" method="post" onsubmit="return confirm('<?= $h($vehicle['short']) ?> löschen? Die Bilder bleiben in der Galerie.')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Fahrzeug löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
