<?php
// Sortierspiel als Explorer (fw_explorer, logic/sortierspiel.php): links Aktiv und Deaktiviert, in der Mitte die Spiele mit Code, rechts das
// gewählte mit Code, Link, QR-Code und Rangliste. Mit dem Code spielt jeder ohne Anmeldung, solange das Spiel aktiv ist.
// Recht „Sortierspiel“: Lesen = ansehen und mit eigenen Standorten spielen (spiel.php als Fenster); Schreiben = Spiele anlegen (spiel.php?neu),
// deaktivieren und wieder aktivieren, löschen, Ranglisten pflegen. ?gruppe=aktiv|aus, ?id=…
require __DIR__ . '/../../../sortierspiel.php';
$user = auth_require('../../login.php', 'spiel');
$write = auth_can_write('spiel');
$db = db();
$error = null;
$groups = ['aktiv' => ['Aktiv', 'check'], 'aus' => ['Deaktiviert', 'lock']];
$group = isset($groups[$_GET['gruppe'] ?? '']) ? $_GET['gruppe'] : 'aktiv';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $q = $db->prepare('SELECT * FROM sp_games WHERE id = ?');
    $q->execute([(int) ($_POST['id'] ?? 0)]);
    $g = $q->fetch();
    $at = fn(array $p = []) => 'index.php?' . http_build_query($p + ['gruppe' => $g['active'] ? 'aktiv' : 'aus', 'id' => $g['id']]);
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (!$g) $error = 'Dieses Spiel gibt es nicht mehr.';
    elseif ($action === 'delete') {
        $db->prepare('DELETE FROM sp_games WHERE id = ?')->execute([$g['id']]);
        gw_redirect('index.php?gruppe=' . ($g['active'] ? 'aktiv' : 'aus'), "Spiel „{$g['name']}“ gelöscht. Sein Code {$g['code']} gilt nicht mehr.");
    } elseif ($action === 'active') {
        $on = ($_POST['on'] ?? '') === '1';
        $db->prepare('UPDATE sp_games SET active = ? WHERE id = ?')->execute([(int) $on, $g['id']]);
        gw_redirect('index.php?' . http_build_query(['gruppe' => $on ? 'aktiv' : 'aus', 'id' => $g['id']]),
            $on ? "„{$g['name']}“ ist wieder aktiv, der Code {$g['code']} gilt." : "„{$g['name']}“ ist deaktiviert: der Code {$g['code']} gilt nicht mehr, bis es wieder aktiv ist. Die Rangliste bleibt.");
    } elseif ($action === 'scores_clear') {
        $db->prepare('DELETE FROM sp_scores WHERE game_id = ?')->execute([$g['id']]);
        gw_redirect($at() . '#rangliste', 'Rangliste geleert.');
    } elseif ($action === 'score_delete') {
        $db->prepare('DELETE FROM sp_scores WHERE id = ? AND game_id = ?')->execute([(int) ($_POST['score'] ?? 0), $g['id']]);
        gw_redirect($at() . '#rangliste', 'Eintrag entfernt.');
    } else $error = 'Unbekannte Aktion.';
    http_response_code(422);
}

$games = $db->query('SELECT g.*, u.name AS creator, u.email AS creator_email, (SELECT COUNT(*) FROM sp_scores s WHERE s.game_id = g.id) AS players
    FROM sp_games g LEFT JOIN users u ON u.id = g.created_by ORDER BY g.created_at DESC, g.id DESC')->fetchAll();
$byGroup = ['aktiv' => array_values(array_filter($games, fn($g) => $g['active'])), 'aus' => array_values(array_filter($games, fn($g) => !$g['active']))];
$sel = null;
foreach ($games as $g) if ((int) $g['id'] === (int) ($_GET['id'] ?? 0)) $sel = $g;
if ($sel && !isset($groups[$_GET['gruppe'] ?? ''])) $group = $sel['active'] ? 'aktiv' : 'aus';
$placeNames = fn(string $list) => implode(', ', array_map('gw_location_path', sp_places($list)));
$flash = gw_flash();
$title = $sel ? $sel['name'] : 'Sortierspiel';
$bare = true;
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$url = fn(array $p = []) => 'index.php?' . http_build_query($p + ['gruppe' => $group]);
$players = fn(int $n) => $n ? "$n Spieler" : '';

$tools = [$write ? ['plus', 'Neues Spiel', 'spiel.php?neu'] : ['check', 'Selbst spielen', 'spiel.php?neu']];
$detail = null;
if ($sel) {
    $id = (int) $sel['id'];
    $hidden = $token . '<input type="hidden" name="id" value="' . $id . '">';
    if ($sel['active']) $tools[] = ['check', 'Spielen', '../../spiel/?code=' . $sel['code'], true];
    $link = sp_url($sel['code']);
    $rank = sp_ranking($id, 100);
    $html = (!$sel['active'] ? '<p class="hint">Deaktiviert: der Code gilt zurzeit nicht. Die Rangliste bleibt erhalten.</p>' : '')
        . '<div class="sp-share"><div><p class="sp-code" aria-label="Spielcode">' . $h($sel['code']) . '</p><p><a href="' . $h($link) . '" target="_blank">' . $h($link) . '</a></p></div>'
        . '<div class="qrbox">' . qr_svg($link, 'QR-Code zum Spiel ' . $sel['name']) . '</div></div>'
        . '<dl><dt>Standorte</dt><dd>' . $h($placeNames($sel['places'])) . '</dd>'
        . '<dt>Geräte</dt><dd>' . count(sp_content(sp_places($sel['places']))['items']) . '</dd>'
        . '<dt>Angelegt</dt><dd>' . date('d.m.Y', strtotime($sel['created_at'])) . ' von ' . $h($sel['creator'] ?: $sel['creator_email'] ?: 'gelöschtem Benutzer') . '</dd></dl>'
        . ($write ? '<form method="post"><p class="actions sp-actions">' . $hidden
            . ($sel['active'] ? '<input type="hidden" name="on" value="0"><button type="submit" name="action" value="active" class="cta">' . icon('lock') . 'Deaktivieren</button>'
                : '<input type="hidden" name="on" value="1"><button type="submit" name="action" value="active" class="cta">' . icon('check') . 'Wieder aktivieren</button>')
            . '<button type="submit" name="action" value="delete" class="ghost" data-confirm="Spiel „' . $h($sel['name']) . '“ löschen? Der Code ' . $h($sel['code']) . ' gilt dann nicht mehr, die Rangliste ist weg.">'
            . icon('trash') . 'Löschen</button></p></form>' : '')
        . '<div class="sp-rank" id="rangliste"><h2>Rangliste</h2>'
        . ($rank ? '<ol>' . implode('', array_map(fn($r) => '<li><b>' . $h($r['name']) . '</b><span>' . $r['points'] . ' Punkte · ' . sp_duration($r['seconds']) . ($r['plays'] > 1 ? " · {$r['plays']} Spiele" : '') . '</span>'
                . ($write ? '<form method="post" class="inline" data-confirm="„' . $h($r['name']) . '“ aus der Rangliste entfernen?">' . $hidden . '<input type="hidden" name="score" value="' . $r['id'] . '">'
                    . '<button type="submit" name="action" value="score_delete" class="link">entfernen</button></form>' : '') . '</li>', $rank)) . '</ol>'
            . ($write ? '<form method="post" data-confirm="Die ganze Rangliste von „' . $h($sel['name']) . '“ leeren?">' . $hidden . '<p><button type="submit" name="action" value="scores_clear" class="link">Rangliste leeren</button></p></form>' : '')
            : '<p class="muted">Noch niemand eingetragen.</p>')
        . '</div>';
    $detail = ['title' => $sel['name'], 'back' => $url(), 'html' => $html];
}
$tools[] = ['truck', 'MTW in 3D', 'mtw.php'];
$tools[] = ['image', 'MTW mit Foto', 'mtw-foto.php'];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Spiele', 'items' => array_map(fn($k) => [$groups[$k][0], "index.php?gruppe=$k", $groups[$k][1], 'count' => count($byGroup[$k]), 'current' => $k === $group], array_keys($groups))],
    'list' => ['label' => 'Spiele mit Code', 'title' => $group === 'aktiv' ? 'Aktive Spiele' : 'Deaktivierte Spiele',
        'items' => array_map(fn($g) => [$g['name'], $url(['id' => $g['id']]), 'inventory', 'sub' => $g['code'] . ' · ' . $placeNames($g['places']),
            'meta' => $players((int) $g['players']), 'class' => $g['active'] ? '' : 'past', 'selected' => $sel && (int) $sel['id'] === (int) $g['id']], $byGroup[$group]),
        'empty' => $group === 'aktiv' ? 'Kein aktives Spiel.' . ($write ? ' Mit „Neues Spiel“ eins anlegen.' : '') : 'Kein Spiel deaktiviert.'],
    'detail' => $detail,
    'detailEmpty' => 'Spiel wählen. Im Spiel wird ein Gerät genannt, man tippt sich vom Fahrzeug bis zu seinem Fach. Mit dem Spielcode spielt jeder mit, auch ohne Anmeldung.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
