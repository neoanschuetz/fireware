// QR-Scanner mit der Kamera: startScanner(element, beiCode) zeigt das Kamerabild in element und ruft beiCode(text)
// für jeden erkannten Code (derselbe Code frühestens nach 2,5 s wieder). Gibt eine Funktion zum Beenden zurück.
// Nimmt den eingebauten BarcodeDetector (Android/Chrome), sonst jsQR (iPhone, Firefox). Braucht HTTPS oder localhost.
async function startScanner(box, onCode, jsqrUrl) {
  const video = document.createElement('video');
  video.setAttribute('playsinline', '');
  video.muted = true;
  box.replaceChildren(video);
  const stream = await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}, width: {ideal: 1280}}, audio: false});
  video.srcObject = stream;
  await video.play();

  let detect;
  if ('BarcodeDetector' in window && (await BarcodeDetector.getSupportedFormats()).includes('qr_code')) {
    const detector = new BarcodeDetector({formats: ['qr_code']});
    detect = async () => (await detector.detect(video))[0]?.rawValue;
  } else {
    if (!window.jsQR) await new Promise((ok, fail) => { const s = document.createElement('script'); s.src = jsqrUrl; s.onload = ok; s.onerror = fail; document.head.append(s); });
    const canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', {willReadFrequently: true});
    detect = async () => {
      // Verkleinert reicht für Etiketten und spart auf dem Handy Rechenzeit
      const scale = Math.min(1, 720 / Math.max(video.videoWidth, video.videoHeight));
      canvas.width = video.videoWidth * scale;
      canvas.height = video.videoHeight * scale;
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      return jsQR(ctx.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height, {inversionAttempts: 'dontInvert'})?.data;
    };
  }

  let running = true, last = '', lastAt = 0;
  (async function loop() {
    while (running) {
      if (video.readyState >= 2) {
        const text = await detect().catch(() => null);
        if (text && (text !== last || Date.now() - lastAt > 2500)) {
          last = text;
          lastAt = Date.now();
          box.classList.remove('hit');
          void box.offsetWidth;
          box.classList.add('hit');
          if (navigator.vibrate) navigator.vibrate(60);
          onCode(text);
        }
      }
      await new Promise(r => setTimeout(r, 120));
    }
  })();
  return () => { running = false; stream.getTracks().forEach(t => t.stop()); box.replaceChildren(); };
}
