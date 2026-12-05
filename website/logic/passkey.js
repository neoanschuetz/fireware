// Passkeys im Browser: passkeyLogin(adresse, token, {keep}) meldet an, passkeyCreate(adresse, token, name, {confirm: passwort}) richtet einen ein.
// Die Gegenseite ist pages/passkey.php; beide werfen einen Error mit lesbarem Text, wenn etwas nicht klappt.
const pkB64 = buf => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const pkBin = s => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));

async function pkPost(url, body) {
  const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});
  const data = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(data.error || 'Der Server hat nicht geantwortet.');
  return data;
}

async function passkeyLogin(url, token, extra = {}) {
  const o = await pkPost(url, {action: 'login-options', token});
  const cred = await navigator.credentials.get({publicKey: {...o, challenge: pkBin(o.challenge)}});
  const r = cred.response;
  return pkPost(url, {...extra, action: 'login', token, id: pkB64(cred.rawId), clientDataJSON: pkB64(r.clientDataJSON), authenticatorData: pkB64(r.authenticatorData), signature: pkB64(r.signature)});
}

async function passkeyCreate(url, token, label, extra = {}) {
  const o = await pkPost(url, {...extra, action: 'create-options', token});
  o.challenge = pkBin(o.challenge);
  o.user.id = pkBin(o.user.id);
  o.excludeCredentials = o.excludeCredentials.map(c => ({...c, id: pkBin(c.id)}));
  const cred = await navigator.credentials.create({publicKey: o});
  const r = cred.response;
  if (!r.getPublicKey || !r.getPublicKey()) throw new Error('Dieser Browser ist zu alt für Passkeys.');
  await pkPost(url, {action: 'create', token, label, id: pkB64(cred.rawId), clientDataJSON: pkB64(r.clientDataJSON),
    authenticatorData: pkB64(r.getAuthenticatorData()), publicKey: pkB64(r.getPublicKey()), algorithm: r.getPublicKeyAlgorithm()});
}

// Abbruch durch den Benutzer ist kein Fehler, den man anzeigen muss
const passkeyCancelled = e => e && (e.name === 'NotAllowedError' || e.name === 'AbortError');
