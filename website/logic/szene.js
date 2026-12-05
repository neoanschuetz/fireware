// 3D-Modell eines Standorts im Explorer (admin/geraete/liste.php, Ansicht 3D): drehen, zoomen, Markierungen der Standorte darin
// anklicken. Mit „Markierungen setzen“ (Werkzeugleiste): Standort wählen und auf das Modell tippen; Markierungen lassen sich ziehen.
// Daten kommen als JSON aus #stage-data: { src, draco, save, token, places: [{ id, name, count, href, marker, hit }] }.
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';

const stage = document.querySelector('.stage'), data = JSON.parse(document.getElementById('stage-data').textContent);
const note = stage.querySelector('.stage-note'), layer = stage.querySelector('.pins');
const panel = document.querySelector('.marker-editor'), button = document.getElementById('markers');

const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
renderer.setPixelRatio(Math.min(devicePixelRatio, 2));
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.setClearColor(0, 0);
stage.prepend(renderer.domElement);
const scene = new THREE.Scene();
scene.environment = new THREE.PMREMGenerator(renderer).fromScene(new RoomEnvironment(), 0.04).texture;
scene.add(new THREE.HemisphereLight(0xffffff, 0x444444, 0.6));
const camera = new THREE.PerspectiveCamera(45, 1, 0.01, 1000);
const controls = new OrbitControls(camera, renderer.domElement);
controls.enableDamping = true;

let model = null, size = 1, dirty = true, editing = false, sel = null, drag = null, down = null;
const places = data.places, changed = {};
const raycaster = new THREE.Raycaster();
// Nur Flächen zählen: Linien (Kanten) hätten in three.js eine Trefferbreite von einer ganzen Einheit
const firstHit = () => model && raycaster.intersectObject(model, true).find(h => h.object.isMesh && h.object.visible);

const resize = () => {
  const w = stage.clientWidth, h = stage.clientHeight;
  renderer.setSize(w, h, false);
  camera.aspect = w / h;
  camera.updateProjectionMatrix();
  dirty = true;
};
new ResizeObserver(resize).observe(stage);
resize();

// ---------- Markierungen ----------
const pin = p => {
  let el = layer.querySelector(`.pin[data-id="${p.id}"]`);
  if (!p.marker) { el?.remove(); return null; }
  if (!el) {
    el = document.createElement('a');
    el.className = 'pin' + (p.hit ? ' hit' : '');
    el.dataset.id = p.id;
    el.href = p.href;
    el.append(document.createElement('b'), document.createElement('small'));
    el.firstChild.textContent = p.name;
    el.lastChild.textContent = p.count;
    layer.append(el);
  }
  return el;
};
const v = new THREE.Vector3();
const placePins = () => {
  const w = stage.clientWidth, h = stage.clientHeight;
  for (const p of places) {
    const el = pin(p);
    if (!el) continue;
    v.fromArray(p.marker).project(camera);
    el.hidden = v.z > 1;
    el.style.transform = `translate(${(v.x + 1) / 2 * w}px, ${(1 - v.y) / 2 * h}px) translate(-50%, -100%)`;
    el.classList.toggle('selected', editing && p.id === sel);
  }
};
// Verdeckte Markierungen blass: erst prüfen, wenn die Kamera stillsteht (Strahltest gegen das ganze Modell ist teuer)
let occludeTimer = 0;
const occlude = () => {
  clearTimeout(occludeTimer);
  occludeTimer = setTimeout(() => {
    if (!model) return;
    for (const p of places) {
      const el = layer.querySelector(`.pin[data-id="${p.id}"]`);
      if (!el || !p.marker) continue;
      const target = new THREE.Vector3().fromArray(p.marker), dir = target.clone().sub(camera.position), dist = dir.length();
      raycaster.set(camera.position, dir.normalize());
      raycaster.far = dist;
      const hit = firstHit();
      el.classList.toggle('behind', !!hit && hit.distance < dist - size * 0.02);
    }
  }, 200);
};
controls.addEventListener('change', () => { dirty = true; occlude(); });

renderer.setAnimationLoop(() => {
  controls.update();
  if (!dirty) return;
  dirty = false;
  renderer.render(scene, camera);
  placePins();
});

// ---------- Laden ----------
const draco = new DRACOLoader().setDecoderPath(data.draco);
new GLTFLoader().setDRACOLoader(draco).load(data.src, gltf => {
  model = gltf.scene;
  scene.add(model);
  const box = new THREE.Box3().setFromObject(model), center = box.getCenter(new THREE.Vector3());
  size = box.getSize(new THREE.Vector3()).length() || 1;
  // Blick schräg von vorne oben; mit gewähltem Gerät von der Seite, auf der seine Markierung liegt
  const hit = places.find(p => p.hit && p.marker);
  const dir = hit ? new THREE.Vector3().fromArray(hit.marker).sub(center).setY(0) : new THREE.Vector3(1, 0, 1);
  if (dir.lengthSq() < 1e-6) dir.set(1, 0, 1);
  dir.normalize().setY(0.45).normalize();
  const dist = size * 0.95 / Math.min(1, camera.aspect / 1.2);
  camera.position.copy(center).addScaledVector(dir, dist);
  camera.near = size / 500; camera.far = size * 50;
  camera.updateProjectionMatrix();
  controls.target.copy(center);
  controls.maxDistance = size * 5;
  controls.update();
  note.remove();
  dirty = true;
  occlude();
}, e => {
  if (e.total) note.textContent = `3D-Modell wird geladen … ${Math.round(e.loaded / e.total * 100)} %`;
}, () => {
  note.textContent = 'Das 3D-Modell ließ sich nicht laden.';
});

// ---------- Markierungen setzen ----------
const place = () => places.find(p => p.id === sel);
const pickAt = e => {
  const r = renderer.domElement.getBoundingClientRect();
  raycaster.set(camera.position, new THREE.Vector3(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1, 0.5).unproject(camera).sub(camera.position).normalize());
  raycaster.far = Infinity;
  const hit = firstHit();
  if (!hit) return null;
  // knapp vor der Oberfläche, damit die Markierung nicht als verdeckt gilt
  const n = hit.face ? hit.face.normal.clone().transformDirection(hit.object.matrixWorld) : raycaster.ray.direction.clone().negate();
  return hit.point.addScaledVector(n, size * 0.004).toArray().map(x => Math.round(x * 1e4) / 1e4);
};
const refresh = () => {
  if (!panel) return;
  panel.querySelectorAll('.area-places button').forEach(b => {
    const p = places.find(p => p.id === +b.dataset.id);
    b.setAttribute('aria-pressed', String(p.id === sel));
    b.classList.toggle('set', !!p.marker);
  });
  const p = place();
  panel.querySelector('.hint').textContent = !p ? 'Standort wählen, dann auf die Stelle im Modell tippen. Drehen und Zoomen geht weiter wie gewohnt.'
    : p.marker ? `„${p.name}“: auf eine andere Stelle tippen oder die Markierung ziehen, um sie zu versetzen.`
    : `Auf die Stelle im Modell tippen, an der „${p.name}“ liegt.`;
  panel.querySelector('[data-do="remove"]').hidden = !p?.marker;
  dirty = true;
};
const set = (p, marker) => { p.marker = marker; changed[p.id] = marker; refresh(); occlude(); };

button?.addEventListener('click', async e => {
  e.preventDefault();
  if (!editing) {
    editing = true;
    stage.classList.add('editing');
    panel.hidden = false;
    button.querySelector('span').textContent = 'Markierungen speichern';
    return refresh();
  }
  if (!Object.keys(changed).length) return location.reload();
  const fd = new FormData();
  fd.append('token', data.token);
  fd.append('action', 'markers');
  fd.append('markers', JSON.stringify(changed));
  const r = await fetch(data.save, { method: 'POST', body: fd }).catch(() => null);
  if (r?.ok) { for (const k in changed) delete changed[k]; location.reload(); }
  else panel.querySelector('.hint').textContent = 'Speichern hat nicht geklappt. Bitte noch einmal versuchen.';
});
panel?.addEventListener('click', e => {
  const b = e.target.closest('button');
  if (!b) return;
  if (b.dataset.id) { sel = +b.dataset.id; return refresh(); }
  if (b.dataset.do === 'remove' && place()) set(place(), null);
  if (b.dataset.do === 'cancel') { for (const k in changed) delete changed[k]; location.reload(); }
});
layer.addEventListener('click', e => { if (editing) e.preventDefault(); });
layer.addEventListener('pointerdown', e => {
  const el = e.target.closest('.pin');
  if (!editing || !el) return;
  e.preventDefault();
  sel = +el.dataset.id;
  drag = e.pointerId;
  controls.enabled = false;
  layer.setPointerCapture(e.pointerId);
  refresh();
});
layer.addEventListener('pointermove', e => {
  if (drag !== e.pointerId) return;
  const at = pickAt(e);
  if (at) set(place(), at);
});
layer.addEventListener('pointerup', () => { drag = null; controls.enabled = true; });
// Ein Tipp (ohne Drehen) auf das Modell setzt die Markierung des gewählten Standorts
renderer.domElement.addEventListener('pointerdown', e => { down = { x: e.clientX, y: e.clientY, t: e.timeStamp }; });
renderer.domElement.addEventListener('pointerup', e => {
  if (!editing || !sel || !down || Math.hypot(e.clientX - down.x, e.clientY - down.y) > 6 || e.timeStamp - down.t > 500) return;
  const at = pickAt(e);
  if (at) set(place(), at);
});
addEventListener('beforeunload', e => { if (Object.keys(changed).length) e.preventDefault(); });
