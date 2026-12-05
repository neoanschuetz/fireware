<?php
// Schnittstelle für Passkeys (logic/passkey.php), aufgerufen von logic/passkey.js: Anmelden und Einrichten
require __DIR__ . '/../passkey.php';
header('Content-Type: application/json');
$in = json_decode((string) file_get_contents('php://input'), true);
$reply = function (array $data, int $status = 200): never { http_response_code($status); exit(json_encode($data)); };
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($in) || !hash_equals(auth_token(), (string) ($in['token'] ?? ''))) {
    $reply(['error' => 'Die Seite war zu lange offen. Bitte neu laden.'], 400);
}
$user = auth_user();
switch ($in['action'] ?? '') {
    case 'login-options': $reply(passkey_get_options());
    case 'login':
        $error = passkey_login($in);
        $reply($error ? ['error' => $error] : ['next' => auth_next('admin/')], $error ? 401 : 200);
    case 'create-options':
        if (!$user) $reply(['error' => 'Bitte zuerst anmelden.'], 401);
        // Ein Passkey ist wie ein zweites Passwort: nur mit dem aktuellen Passwort; die Bestätigung gilt 5 Minuten für 'create'
        if ($error = auth_confirm($user, (string) ($in['confirm'] ?? ''))) $reply(['error' => $error], 403);
        $_SESSION['passkey_confirmed'] = time();
        $reply(passkey_create_options($user));
    case 'create':
        if (!$user) $reply(['error' => 'Bitte zuerst anmelden.'], 401);
        if (time() - ($_SESSION['passkey_confirmed'] ?? 0) > 300) $reply(['error' => 'Bitte noch einmal mit Passwort versuchen.'], 403);
        unset($_SESSION['passkey_confirmed']);
        $error = passkey_register($user, $in, trim((string) ($in['label'] ?? '')));
        $reply($error ? ['error' => $error] : ['ok' => true], $error ? 400 : 200);
}
$reply(['error' => 'Unbekannte Aktion'], 400);
