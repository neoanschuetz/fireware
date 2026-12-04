<?php
// Eine Textseite bearbeiten: links der ganze Inhalt als Markdown, rechts die Vorschau (Knopf „Vorschau“ aktualisiert sie).
// Speichern legt den Text in ct_pages ab; „Zurück zum Standardtext“ löscht ihn dort wieder. Recht „Inhalte“.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../inhalte.php';
$user = auth_require('../../login.php', 'inhalte');
if (!auth_can_write('inhalte')) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$page = (string) ($_GET['seite'] ?? '');
if (!isset(CT_PAGES[$page])) { http_response_code(404); exit('Diese Seite gibt es nicht.'); }
[$pageName, $default, $slotHelp] = CT_PAGES[$page];
$db = db();
$error = null;
$go = function (string $flash) use (&$page) {
    $_SESSION['flash'] = $flash;
    header('Location: index.php?seite=' . urlencode($page), true, 303);
    exit;
};
$q = $db->prepare("SELECT p.body, p.updated_at, COALESCE(NULLIF(u.name, ''), u.email) AS who FROM ct_pages p LEFT JOIN users u ON u.id = p.updated_by WHERE p.page = ?");
$q->execute([$page]);
$stored = $q->fetch() ?: null;
$body = $stored['body'] ?? $default;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = trim(str_replace("\r", '', (string) ($_POST['body'] ?? '')));
    $action = $_POST['action'] ?? 'save';
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($action === 'reset') {
        $db->prepare('DELETE FROM ct_pages WHERE page = ?')->execute([$page]);
        $go("$pageName: wieder der Standardtext.");
    } elseif ($action === 'save') {
        if (strlen($body) > 200000) $error = 'Der Text ist zu lang.';
        else {
            $db->prepare('INSERT INTO ct_pages (page, body, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE body = VALUES(body), updated_by = VALUES(updated_by), updated_at = NOW()')
                ->execute([$page, $body, $user['id']]);
            $go("$pageName ist gespeichert.");
        }
    }
    if ($error) http_response_code(422);
}

$title = $pageName;
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
// Platzhalter in der Vorschau nur benennen, die echten Daten setzt die Website ein
$slots = array_map(fn($text) => fn() => '<p class="slot">' . $h("Hier stehen $text.") . '</p>', $slotHelp);
$url = preg_replace('~index\.php$~', '', $page);
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<p class="muted"><?= $stored ? 'Geändert am ' . date('d.m.Y, H:i', strtotime($stored['updated_at'])) . ($stored['who'] ? ' von ' . $h($stored['who']) : '') : 'Noch der Standardtext.' ?>
  Auf der Website: <a href="../../<?= $h($url) ?>" target="_blank">/<?= $h($url) ?></a></p>
<form method="post" class="md-editor"><?= $token ?>
  <div class="md-write">
    <textarea name="body" spellcheck="true" aria-label="Inhalt als Markdown"><?= $h($body) ?></textarea>
<?php if (auth_can('galerie')): ?>
    <details class="md-images"><summary>Bild einfügen</summary>
<?php if (auth_can_write('galerie')): ?>      <div class="md-upload"><input type="file" accept="image/jpeg,image/png,image/webp" aria-label="Bild"><input type="text" maxlength="255" placeholder="Beschreibung, z. B. Die Mannschaft vor dem Gerätehaus" aria-label="Beschreibung">
        <button type="button" class="ghost">Hochladen und einfügen</button></div>
      <p class="error" hidden></p>
<?php endif ?>
<?php $images = gl_my_images() ?>
      <ul class="md-thumbs"><?php foreach ($images as $img): ?><li><button type="button" data-name="<?= $h($img['name']) ?>" data-alt="<?= $h($img['alt']) ?>" title="<?= $h($img['alt']) ?>"><img src="../../assets/galerie/<?= $h($img['name']) ?>-klein.jpg" alt=""></button></li><?php endforeach ?></ul>
      <p class="muted">Klick auf ein Bild fügt es an der Stelle des Cursors ein. Neue Bilder kommen ins Album „Allgemein“; Alben und alle Bilder: <a href="../galerie/">Galerie</a>.</p>
    </details>
<?php endif ?>
    <details class="syntax"><summary>Schreibweise</summary>
      <p><code>## Überschrift</code> <code>### kleine Überschrift</code> · Leerzeile = neuer Absatz, Zeilenumbruch bleibt einer ·
        <code>- Aufzählung</code> <code>1. Nummeriert</code> · <code>&gt; hervorgehoben</code> · <code>**fett**</code> <code>*kursiv*</code> ·
        <code>[Text](https://…)</code> <code>[E-Mail](mailto:…)</code> <code>[Seite](../verein/)</code> · <code>→ [Weiter](…)</code> als Pfeil-Link ·
        <code>1876: Text</code> für Jahreszahlen · <code>![Beschreibung](bild-…)</code> als eigene Zeile für ein Bild.</p>
<?php if ($slotHelp): ?>      <p>Platzhalter (eine Zeile für sich): <?= implode(' · ', array_map(fn($k, $t) => '<code>{' . $h($k) . '}</code> ' . $h($t), array_keys($slotHelp), $slotHelp)) ?>.</p>
<?php endif ?>
    </details>
    <p class="actions"><button type="submit" name="action" value="save" class="cta">Speichern</button><button type="submit" name="action" value="preview" class="ghost">Vorschau</button><a href="index.php">Abbrechen</a>
<?php if ($stored): ?>      <button type="submit" name="action" value="reset" class="ghost" formnovalidate onclick="return confirm('Die Änderungen verwerfen und wieder den Standardtext zeigen?')">Zurück zum Standardtext</button>
<?php endif ?>
    </p>
  </div>
  <div class="md-preview" aria-label="Vorschau"><h1 class="md-title"><?= $h($pageName) ?></h1><?= ct_render($body, $slots, '../../') ?></div>
</form>
<?php if (auth_can('galerie')): ?><script>
// Bild einfügen (mit Recht Galerie): hochladen (galerie/index.php, Antwort JSON) oder vorhandenes wählen; die Zeile ![Beschreibung](name) kommt an den Cursor
{
  const area = document.querySelector('.md-write textarea'), box = document.querySelector('.md-images');
  const [file, alt] = box.querySelectorAll('.md-upload input'), send = box.querySelector('.md-upload button'), err = box.querySelector('.error'); // Hochladen nur mit Schreibrecht auf die Galerie
  const insert = (name, text) => {
    const at = area.selectionStart, before = area.value.slice(0, at), after = area.value.slice(area.selectionEnd);
    const line = (before && !before.endsWith('\n\n') ? (before.endsWith('\n') ? '\n' : '\n\n') : '') + `![${text}](${name})` + (after.startsWith('\n\n') ? '' : '\n\n');
    area.value = before + line + after;
    area.focus();
    area.selectionStart = area.selectionEnd = (before + line).length;
  };
  const thumb = (name, text, src) => {
    const li = document.createElement('li'), b = Object.assign(document.createElement('button'), {type: 'button', title: text});
    b.dataset.name = name; b.dataset.alt = text;
    b.append(Object.assign(document.createElement('img'), {src, alt: ''}));
    li.append(b); box.querySelector('.md-thumbs').prepend(li);
  };
  box.querySelector('.md-thumbs').addEventListener('click', e => {
    const b = e.target.closest('button[data-name]');
    if (b) insert(b.dataset.name, b.dataset.alt);
  });
  if (send) send.addEventListener('click', async () => {
    err.hidden = true;
    if (!file.files[0] || !alt.value.trim()) { err.textContent = 'Bitte ein Bild wählen und beschreiben, was darauf zu sehen ist.'; err.hidden = false; return; }
    const data = new FormData();
    data.append('file', file.files[0]); data.append('alt', alt.value.trim()); data.append('json', '1');
    data.append('token', document.querySelector('.md-editor [name=token]').value);
    send.disabled = true; send.textContent = 'Lädt hoch …';
    try {
      const r = await fetch('../galerie/index.php', {method: 'POST', body: data});
      const j = await r.json();
      if (!r.ok) throw new Error(j.error || 'Das ging nicht.');
      insert(j.name, j.alt); thumb(j.name, j.alt, j.thumb);
      file.value = ''; alt.value = '';
    } catch (e) { err.textContent = e.message; err.hidden = false; }
    send.disabled = false; send.textContent = 'Hochladen und einfügen';
  });
}
</script><?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
