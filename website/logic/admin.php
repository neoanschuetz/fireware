<?php
// Seitenkopf von FIREWARE, dem Verwaltungsbereich: dieselbe Kopfzeile wie auf der Website, nur mit eigenem Inhalt.
// Die Seite hat vorher auth.php eingebunden, $user = auth_require(...) und $title gesetzt.
// FIREWARE lässt sich als App auf den Home-Bildschirm legen (manifest.php, sw.php) und startet in der Auswahl der Anwendungen.
// Kopfzeile: je Anwendung, die der Angemeldete nutzen darf, ein Menü mit ihren Unterpunkten (apps.php), Gruppen
// klappen seitlich auf; mit nur einem Unterpunkt ein einfacher Link. Der Name links führt zum Start.
function fw_prefix(array $pages): array {
    $out = [];
    foreach ($pages as $path => $entry) $out["admin/$path"] = is_array($entry) ? [$entry[0], fw_prefix($entry[1])] + $entry : $entry;
    return $out;
}
// Die Werkzeugleiste einer Seite (schwebt unten, einklappbar: logic/toolbar.js). $tools: je [Icon, Text, Ziel, neuer Tab?, als Fenster?];
// Ziele mit ?neu öffnen ohnehin als Fenster (dialog.js). Leere Liste = keine Leiste.
function fw_toolbar(array $tools): string {
    if (!$tools) return '';
    $out = '<div class="toolbar" role="toolbar" aria-label="Werkzeuge"><div class="tools">';
    foreach ($tools as $t) {
        [$icon, $label, $href] = $t;
        $out .= '<a href="' . htmlspecialchars($href) . '"' . (!empty($t[3]) ? ' target="_blank"' : '') . (!empty($t[4]) ? ' data-dialog' : '')
            . ' title="' . htmlspecialchars($label) . '">' . icon($icon) . '<span>' . htmlspecialchars($label) . '</span></a>';
    }
    return $out . '</div></div>';
}
// Das „Dateisystem“-Muster jeder Listenseite: links ein Baum (Filter/Gruppen), in der Mitte die Liste, rechts das Datenblatt des
// gewählten Eintrags, Werkzeugleiste unten (fw_toolbar). Auf dem Handy eine Spalte mit Zurück-Links. Ohne 'tree' zwei Spalten.
// $o:
//   tools   => fw_toolbar-Einträge; search => ['action' => 'seite.php', 'name' => 'q', 'value' => …, 'placeholder' => …] (optional)
//   flash   => Meldung über dem Explorer
//   tree    => ['label' => 'Filter', 'items' => [['label', 'href', 'icon', 'count' => …, 'current' => bool, 'sep' => bool, 'children' => [...]], …]]
//   list    => ['label' => 'Einsätze', 'title' => Überschrift, 'back' => href zum Baum, 'items' => [['label', 'href', 'icon' (oder 'icon' => …), 'sub' => …,
//              'meta' => rechts klein, 'dot' => 'mangel'|'defekt'|…, 'dotTitle' => …, 'selected' => bool, 'class' => …, 'html' => statt label], …], 'empty' => Text,
//              'html' => Inhalt über der Liste, z. B. eine Karte (nicht maskiert); 'empty' => '' zeigt bei leerer Liste nichts]
//   detail  => ['label' => 'Datenblatt', 'title' => …, 'back' => href zur Liste, 'html' => Inhalt] oder null; detailEmpty => Text
//   pane    => welche Spalte auf dem Handy zu sehen ist: tree|list|detail (ohne Angabe: detail, wenn gewählt, sonst list)
// Alle Texte außer 'html' werden hier maskiert.
function fw_explorer(array $o): string {
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $tree = $o['tree'] ?? null;
    $detail = $o['detail'] ?? null;
    $pane = $o['pane'] ?? ($detail ? 'detail' : 'list');
    $out = '';
    $tools = $o['tools'] ?? [];
    if ($tools || isset($o['search'])) {
        $bar = fw_toolbar($tools ?: [['back', 'Start', ($GLOBALS['app'] ?? '') . 'index.php']]); // kein javascript:-Link (CSP)
        if (isset($o['search'])) {
            $s = $o['search'];
            $find = '<form class="find" action="' . $e($s['action']) . '" role="search">' . icon('search') . '<input name="' . $e($s['name'] ?? 'q') . '" type="search" value="'
                . $e($s['value'] ?? '') . '" placeholder="' . $e($s['placeholder'] ?? 'Suchen') . '" aria-label="' . $e($s['placeholder'] ?? 'Suchen') . '">'
                . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $e($k) . '" value="' . $e($v) . '">', array_keys($s['keep'] ?? []), $s['keep'] ?? [])) . '</form>';
            $bar = $tools ? substr($bar, 0, -6) . $find . '</div>' : '<div class="toolbar" role="toolbar" aria-label="Werkzeuge">' . $find . '</div>';
        }
    }
    if (!empty($o['flash'])) $out .= '<p class="done" role="status">' . $e($o['flash']) . '</p>';
    $out .= '<div class="explorer' . ($tree ? '' : ' two') . '" data-pane="' . $e($tree ? $pane : ($pane === 'tree' ? 'list' : $pane)) . '">';
    if ($tree) {
        $items = function (array $list) use (&$items, $e) {
            $html = '';
            foreach ($list as $it) {
                $html .= '<li' . (!empty($it['sep']) ? ' class="sep"' : '') . '><a href="' . $e($it[1]) . '"' . (!empty($it['current']) ? ' aria-current="page"' : '') . '>'
                    . icon($it[2] ?? 'folder') . '<span>' . $e($it[0]) . '</span>' . (isset($it['count']) ? '<small>' . $e($it['count']) . '</small>' : '') . '</a>'
                    . (!empty($it['children']) ? '<ul>' . $items($it['children']) . '</ul>' : '') . '</li>';
            }
            return $html;
        };
        $out .= '<nav class="pane tree-pane" aria-label="' . $e($tree['label'] ?? 'Filter') . '"><ul>' . $items($tree['items']) . '</ul></nav>';
    }
    $l = $o['list'];
    $out .= '<section class="pane list-pane" aria-label="' . $e($l['label'] ?? 'Liste') . '"><header class="pane-head">'
        . ($tree ? '<a class="back" href="' . $e($l['back'] ?? '?baum') . '">' . icon('back') . '<span>' . $e($tree['label'] ?? 'Filter') . '</span></a>' : '')
        . '<h1>' . $e($l['title']) . '</h1></header>' . ($l['html'] ?? '') . '<ul class="entries">';
    foreach ($l['items'] as $it) {
        $out .= '<li class="' . trim((!empty($it['selected']) ? 'selected ' : '') . ($it['class'] ?? '')) . '"><a href="' . $e($it[1]) . '">'
            . (!empty($it['dot']) ? '<i class="dot ' . $e($it['dot']) . '" role="img" aria-label="' . $e($it['dotTitle'] ?? '') . '" title="' . $e($it['dotTitle'] ?? '') . '"></i>' : '')
            . (isset($it['icon']) ? icon($it['icon']) : (isset($it[2]) ? icon($it[2]) : '')) // Icon als 'icon' oder an dritter Stelle
            . '<span>' . ($it['html'] ?? $e($it[0])) . (isset($it['sub']) && $it['sub'] !== '' ? ' <small>' . $e($it['sub']) . '</small>' : '') . '</span>'
            . (isset($it['meta']) ? '<small>' . $e($it['meta']) . '</small>' : '') . '</a></li>';
    }
    $out .= '</ul>' . (!$l['items'] && ($l['empty'] ?? null) !== '' ? '<p class="muted empty">' . $e($l['empty'] ?? 'Hier ist noch nichts.') . '</p>' : '') . '</section>';
    $out .= '<section class="pane detail-pane" aria-label="' . $e($detail['label'] ?? 'Datenblatt') . '">';
    if ($detail) {
        $out .= '<header class="pane-head"><a class="back" href="' . $e($detail['back'] ?? '?inhalt') . '">' . icon('back') . '<span>Liste</span></a><h1>' . $e($detail['title']) . '</h1></header>'
            . '<div class="sheet">' . $detail['html'] . '</div>';
    } else {
        $out .= '<p class="muted empty">' . $e($o['detailEmpty'] ?? 'Eintrag wählen.') . '</p>';
    }
    // Werkzeugleiste im HTML hinter Baum und Liste: sie schwebt unten (style.css), also kommt sie auch beim Tabben erst danach
    return $out . '</section></div>' . ($bar ?? '');
}

function fw_paths(array $pages): array {
    $all = [];
    foreach ($pages as $path => $entry) $all = array_merge($all, [$path], is_array($entry) ? fw_paths($entry[1]) : []);
    return $all;
}
$inAdmin = ltrim(str_replace('\\', '/', substr(realpath($_SERVER['SCRIPT_FILENAME']), strlen(realpath(__DIR__ . '/pages/admin')))), '/');
$nav = [];
// Eine Anwendung erscheint nur, wenn ihr Recht passt und ihr mindestens ein Unterpunkt bleibt (Lese-Rollen sehen manche gar nicht)
$fwApps = array_filter(require __DIR__ . '/apps.php', fn($a) => ($a['can'] === null || auth_can($a['can'])) && $a['pages']());
foreach ($fwApps as $fwApp) $nav[$fwApp['name']] = fw_prefix($fwApp['pages']());
// Seite ohne eigenen Unterpunkt: dem zugeordneten, falls man den sehen darf, sonst dem ersten der Anwendung, in deren Ordner sie liegt
$navPaths = fw_paths(array_merge(...array_values($nav)));
if (!in_array("admin/$inAdmin", $navPaths, true)) foreach ($fwApps as $fwApp) {
    // Zur Anwendung gehört die Seite, wenn navAs sie nennt oder sie in deren Ordner liegt (eine Anwendung kann mehrere Ordner haben)
    if (!isset($fwApp['navAs'][$inAdmin]) && (!isset($fwApp['href']) || !str_starts_with($inAdmin, $fwApp['href']))) continue;
    $to = 'admin/' . ($fwApp['navAs'][$inAdmin] ?? '');
    $navAs = in_array($to, $navPaths, true) ? $to : array_key_first($nav[$fwApp['name']]);
}
$brand = ['href' => 'admin/', 'sub' => 'FIREWARE'];
$account = $user;
$app = str_repeat('../', substr_count($inAdmin, '/'));
// Gerätekonto: Manifest mit Schlüssel, damit „Zum Home-Bildschirm“ auch nach der Anmeldung eine App mit vorausgewähltem Konto ergibt
$head = '<link rel="manifest" href="' . $app . 'manifest.php' . (!empty($user['device']) && is_string($_SESSION['device_key'] ?? null) ? '?k=' . rawurlencode($_SESSION['device_key']) : '') . '"><meta name="theme-color" content="#191e28">'
    . '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">'
    . '<meta name="apple-mobile-web-app-title" content="FIREWARE"><link rel="apple-touch-icon" href="' . $app . '../assets/app/icon-180.png">'
    . implode('', array_map(fn($js) => '<script src="' . $app . "../logic/$js.js?v=" . (@filemtime(__DIR__ . "/$js.js") ?: 1) . '" defer></script>', ['dialog', 'dokumente', 'toolbar', 'pick'])) // ?v=: neue Fassung trotz Browser-Cache
    . '<meta name="fw-sw" content="' . $app . 'sw.php">' // Service Worker meldet logic/seite.js an (keine Inline-Skripte, CSP)
    // Gerätekonto: nach dem Leerlauf zurück zur PIN (logic/seite.js), solange bedient wird, hält ping.php die Sitzung wach
    . (!empty($user['device']) ? '<meta name="fw-lock" content="' . (int) ($_SESSION['idle'] ?? AUTH_DEVICE_IDLE * 60) . '" data-lock="' . $app . 'geraet.php" data-ping="' . $app . 'ping.php" data-started="' . (int) ($_SESSION['started'] ?? time()) . '"'
        . (is_string($_SESSION['pin_check'] ?? null) ? ' data-pin="' . htmlspecialchars($_SESSION['pin_check']) . '"' : '') . '>' : ''); // data-pin: PIN ohne Netz prüfen
// Läuft die Anmeldung ohne zweiten Faktor (TWO_FACTOR=aus, nur zum Testen), erinnert ein Hinweis Admins daran – nur hier, nicht öffentlich
$navExtra = auth_can_write('benutzer') && !auth_two_factor() ? '<p class="testmode" role="status">Testbetrieb: Anmeldung ohne zweiten Faktor</p>' : '';
require __DIR__ . '/header.php';
