<?php
// Passkeys (WebAuthn): Anmelden mit Fingerabdruck, Gesicht oder Geräte-PIN statt Passwort. Zählt als zwei Faktoren
// (Besitz des Geräts + Entsperren), deshalb ist danach kein Code mehr nötig.
// Gespeichert wird nur der öffentliche Schlüssel. Den liefert der Browser beim Einrichten fertig als SPKI
// (getPublicKey()), deshalb braucht es keine CBOR-Auswertung; eine Herstellerbestätigung (Attestation) wird nicht verlangt.
// Funktioniert nur über HTTPS (oder lokal über http://localhost).
require_once __DIR__ . '/auth.php';

function passkey_b64(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function passkey_unb64(string $s): string { return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true); }

function passkey_rp_id(): string { return strtolower(preg_replace('~:\d+$~', '', $_SERVER['HTTP_HOST'] ?? 'localhost')); }

function passkey_origin(): string {
    return ((($_SERVER['HTTPS'] ?? 'off') !== 'off') ? 'https' : 'http') . '://' . strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
}

function passkey_challenge(string $purpose): string {
    $c = random_bytes(32);
    $_SESSION['passkey'] = [$purpose, passkey_b64($c), time()];
    return passkey_b64($c);
}

// Prüft clientDataJSON und authenticatorData gemeinsam; gibt authenticatorData zerlegt zurück oder null
function passkey_check(string $purpose, string $clientData, string $authData): ?array {
    [$p, $challenge, $time] = $_SESSION['passkey'] ?? [null, null, 0];
    unset($_SESSION['passkey']);
    $c = json_decode($clientData, true);
    if ($p !== $purpose || time() - $time > 300 || !is_array($c)) return null;
    if (($c['type'] ?? '') !== ($purpose === 'create' ? 'webauthn.create' : 'webauthn.get')) return null;
    if (!hash_equals($challenge, (string) ($c['challenge'] ?? '')) || ($c['origin'] ?? '') !== passkey_origin()) return null;
    if (strlen($authData) < 37 || !hash_equals(hash('sha256', passkey_rp_id(), true), substr($authData, 0, 32))) return null;
    $flags = ord($authData[32]);
    if (!($flags & 1)) return null; // Benutzer war nicht anwesend
    return ['flags' => $flags, 'count' => unpack('N', substr($authData, 33, 4))[1]];
}

function passkey_create_options(array $user): array {
    $q = db()->prepare('SELECT credential_id FROM passkeys WHERE user_id = ?');
    $q->execute([$user['id']]);
    return [
        'challenge' => passkey_challenge('create'),
        'rp' => ['id' => passkey_rp_id(), 'name' => 'Feuerwehr Mariakirchen'],
        'user' => ['id' => passkey_b64(pack('N', $user['id'])), 'name' => $user['email'], 'displayName' => $user['name'] ?: $user['email']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'authenticatorSelection' => ['residentKey' => 'required', 'userVerification' => 'required'],
        'excludeCredentials' => array_map(fn($id) => ['type' => 'public-key', 'id' => passkey_b64($id)], $q->fetchAll(PDO::FETCH_COLUMN)),
        'attestation' => 'none',
        'timeout' => 120000,
    ];
}

function passkey_register(array $user, array $in, string $label): ?string {
    $clientData = passkey_unb64((string) ($in['clientDataJSON'] ?? ''));
    $authData = passkey_unb64((string) ($in['authenticatorData'] ?? ''));
    $spki = passkey_unb64((string) ($in['publicKey'] ?? ''));
    $id = passkey_unb64((string) ($in['id'] ?? ''));
    $check = passkey_check('create', $clientData, $authData);
    if ($check === null || $id === '' || $spki === '' || !in_array($in['algorithm'] ?? 0, [-7, -257], true)) return 'Der Passkey ließ sich nicht prüfen. Bitte noch einmal versuchen.';
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    if (openssl_pkey_get_public($pem) === false) return 'Der Schlüssel dieses Geräts wird nicht unterstützt.';
    db()->prepare('INSERT INTO passkeys (user_id, credential_id, public_key, sign_count, label) VALUES (?, ?, ?, ?, ?)')
        ->execute([$user['id'], $id, $pem, $check['count'], mb_substr($label, 0, 80) ?: 'Passkey']);
    return null;
}

function passkey_get_options(): array {
    // Ohne Fingerabdruck/PIN wäre der Passkey nur ein Faktor; verlangt wird beides
    return ['challenge' => passkey_challenge('get'), 'rpId' => passkey_rp_id(), 'userVerification' => 'required', 'timeout' => 120000];
}

// Meldet bei Erfolg an und gibt null zurück, sonst den Fehlertext
function passkey_login(array $in): ?string {
    $fail = 'Anmeldung mit Passkey fehlgeschlagen.';
    $clientData = passkey_unb64((string) ($in['clientDataJSON'] ?? ''));
    $authData = passkey_unb64((string) ($in['authenticatorData'] ?? ''));
    $q = db()->prepare('SELECT id, user_id, public_key, sign_count FROM passkeys WHERE credential_id = ?');
    $q->execute([passkey_unb64((string) ($in['id'] ?? ''))]);
    $key = $q->fetch();
    $check = passkey_check('get', $clientData, $authData);
    if (!$key || $check === null) return $key ? $fail : 'Dieser Passkey ist hier nicht (mehr) eingerichtet.';
    if (!($check['flags'] & 4)) return 'Das Gerät hat Fingerabdruck, Gesicht oder PIN nicht abgefragt.';
    $ok = openssl_verify($authData . hash('sha256', $clientData, true), passkey_unb64((string) ($in['signature'] ?? '')), $key['public_key'], OPENSSL_ALGO_SHA256);
    if ($ok !== 1) return $fail;
    // Ein Zähler, der nicht weiterläuft, deutet auf einen kopierten Schlüssel (Geräte ohne Zähler melden immer 0)
    if ($check['count'] > 0 && $check['count'] <= $key['sign_count']) return $fail;
    db()->prepare('UPDATE passkeys SET sign_count = ?, last_used = NOW() WHERE id = ?')->execute([$check['count'], $key['id']]);
    $_SESSION['keep_wanted'] = !empty($in['keep']); // „angemeldet bleiben“ auf der Anmeldeseite
    auth_start($key['user_id']);
    return null;
}
