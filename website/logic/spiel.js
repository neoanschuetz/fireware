// Fahrzeugkunde: der MTW als 3D-Modell mit Beladung. Ein Gerät wird genannt und muss im Fahrzeug angeklickt werden.
// Achsen: x zeigt nach vorn, y nach oben, z zur Beifahrerseite. Alle Maße in Metern.
import * as THREE from 'three';
import {OrbitControls} from 'three/addons/controls/OrbitControls.js';
import {RoundedBoxGeometry} from 'three/addons/geometries/RoundedBoxGeometry.js';
import {RoomEnvironment} from 'three/addons/environments/RoomEnvironment.js';
import {GLTFLoader} from 'three/addons/loaders/GLTFLoader.js';
import {RGBELoader} from 'three/addons/loaders/RGBELoader.js';

const stage = document.querySelector('.game'), canvas = stage.querySelector('canvas');
const $ = sel => stage.querySelector(sel);
// Foto-Variante (foto.php): die Geräte sind Klickflächen in Originalfotos, das Modell dient nur zum Öffnen der Türen
const photos = stage.dataset.photos ? JSON.parse(stage.dataset.photos) : null;
if (location.search.includes('zeigen')) stage.classList.add('show-areas');
let renderer;
try {
  renderer = new THREE.WebGLRenderer({canvas, antialias: true, alpha: true});
} catch (e) {
  stage.querySelectorAll('.dialog').forEach(d => d.hidden = true);
  $('.nogl').hidden = false;
  throw e;
}
renderer.setPixelRatio(Math.min(devicePixelRatio, 2));
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;
renderer.localClippingEnabled = true;
// Bis alles geladen ist, lässt sich das Spiel nicht starten
const go = $('[data-start] [data-go]'), goText = go.textContent;
go.disabled = true;
go.textContent = 'Lädt …';

const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(35, 1, 0.1, 100);
const controls = new OrbitControls(camera, canvas);
controls.enableDamping = true;
controls.minDistance = 2.2;
controls.maxDistance = 24;
controls.maxPolarAngle = Math.PI / 2 - 0.02;
// Verschieben ist erlaubt, aber der Blick bleibt am Fahrzeug
controls.addEventListener('change', () => controls.target.clamp(new THREE.Vector3(-2.2, 0.8, -0.6), new THREE.Vector3(1.8, 1.8, 0.6)));

// Der Hintergrund ist die Seite selbst (Tag oder Nacht). Licht und Spiegelungen kommen von einem Umgebungsbild einer Landstraße;
// bis es geladen ist, von einem neutralen Raum. Bilder, Texturen und Modelle: Poly Haven, CC0 (siehe assets/spiel/modelle/QUELLEN.txt)
// Die Dateien liegen ab dieser Datei gesehen in ../assets/spiel/, egal von welcher Seite das Spiel geladen wird
const ASSETS = new URL('../assets/spiel/', import.meta.url).href;
const pmrem = new THREE.PMREMGenerator(renderer);
scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
scene.environmentIntensity = 0.8;
new RGBELoader().load(ASSETS + 'umgebung/landstrasse.hdr', sky => {
  sky.mapping = THREE.EquirectangularReflectionMapping;
  scene.environment = pmrem.fromEquirectangular(sky).texture;
  scene.environmentIntensity = 1.15;
  sky.dispose();
});
scene.add(new THREE.HemisphereLight(0xffffff, 0x98a0b0, 0.5));
// Die Sonne steht dort, wo sie im Umgebungsbild steht
const sun = new THREE.DirectionalLight(0xfff4e6, 2.6);
sun.position.set(-5, 8, 6);
sun.castShadow = true;
sun.shadow.mapSize.setScalar(innerWidth < 821 ? 1024 : 2048); // auf dem Handy reicht die halbe Auflösung
Object.assign(sun.shadow.camera, {left: -6, right: 6, top: 6, bottom: -6, near: 1, far: 30});
sun.shadow.bias = -0.0004;
sun.shadow.normalBias = 0.02;
scene.add(sun);

// Texturen aus assets/spiel/texturen/: Farbe, Oberflächenrelief und Rauheit, repeat-mal gekachelt
const textures = new THREE.TextureLoader();
function tex(name, repeat, color = false) {
  const t = textures.load(`${ASSETS}texturen/${name}.jpg`);
  t.wrapS = t.wrapT = THREE.RepeatWrapping;
  t.repeat.setScalar(repeat);
  t.anisotropy = 8;
  if (color) t.colorSpace = THREE.SRGBColorSpace;
  return t;
}
const surface = (name, repeat = 1) => ({map: tex(name + '-farbe', repeat, true), normalMap: tex(name + '-normal', repeat), roughnessMap: tex(name + '-rau', repeat), roughness: 1});

// Ein Stück Asphalt unter dem Fahrzeug, das zum Rand in die Seite ausläuft, darauf ein weicher Schattenfleck
{
  const spot = (inner, from, to) => {
    const c = document.createElement('canvas'), g = c.getContext('2d');
    c.width = c.height = 256;
    const fade = g.createRadialGradient(128, 128, inner, 128, 128, 128);
    fade.addColorStop(0, from);
    fade.addColorStop(1, to);
    g.fillStyle = fade;
    g.fillRect(0, 0, 256, 256);
    return new THREE.CanvasTexture(c);
  };
  const ground = new THREE.Mesh(new THREE.PlaneGeometry(22, 22).rotateX(-Math.PI / 2), new THREE.MeshStandardMaterial({...surface('asphalt', 7), alphaMap: spot(55, '#fff', '#000'), transparent: true}));
  ground.receiveShadow = true;
  ground.renderOrder = -2;
  const blot = new THREE.Mesh(new THREE.PlaneGeometry(7.4, 3.3).rotateX(-Math.PI / 2), new THREE.MeshBasicMaterial({map: spot(40, 'rgba(0,0,0,.5)', 'rgba(0,0,0,0)'), transparent: true, depthWrite: false}));
  blot.position.y = 0.004;
  blot.renderOrder = -1;
  scene.add(ground, blot);
}
// Innenbeleuchtung, sonst liegt die Beladung im Schatten des Dachs
for (const [x, power] of [[-1.9, 5], [0.1, 4], [1.2, 2.5]]) {
  const lamp = new THREE.PointLight(0xfff3df, power, 5, 2);
  lamp.position.set(x, 2.3, 0);
  scene.add(lamp);
}

// ---------- Bausteine ----------
const std = (color, o) => new THREE.MeshStandardMaterial({color, roughness: 0.65, ...o});
const phys = (color, o) => new THREE.MeshPhysicalMaterial({color, ...o});
function mesh(parent, geo, mat, x = 0, y = 0, z = 0) {
  const m = new THREE.Mesh(geo, mat);
  m.position.set(x, y, z);
  m.castShadow = m.receiveShadow = !mat.transparent;
  parent.add(m);
  return m;
}
const box = (p, w, h, d, x, y, z, m) => mesh(p, new THREE.BoxGeometry(w, h, d), m, x, y, z);
const rbox = (p, w, h, d, x, y, z, m, r = 0.03) => mesh(p, new RoundedBoxGeometry(w, h, d, 2, r), m, x, y, z);
const cyl = (p, rt, rb, h, x, y, z, m, seg = 20) => mesh(p, new THREE.CylinderGeometry(rt, rb, h, seg), m, x, y, z);
const shape = pts => new THREE.Shape(pts.map(([x, y]) => new THREE.Vector2(x, y)));
// Liegende Walze entlang x oder z
const along = (m, axis) => { if (axis === 'x') m.rotation.z = Math.PI / 2; else m.rotation.x = Math.PI / 2; return m; };
// Flaches Rechteck mit runden Ecken
function plate(w, h, r) {
  const s = new THREE.Shape(), x = -w / 2, y = -h / 2;
  s.moveTo(x + r, y);
  s.lineTo(x + w - r, y);
  s.quadraticCurveTo(x + w, y, x + w, y + r);
  s.lineTo(x + w, y + h - r);
  s.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
  s.lineTo(x + r, y + h);
  s.quadraticCurveTo(x, y + h, x, y + h - r);
  s.lineTo(x, y + r);
  s.quadraticCurveTo(x, y, x + r, y);
  return new THREE.ShapeGeometry(s, 6);
}

// Reifenprofil als Relief: in der Mitte des Querschnitts Querrillen und zwei Längsrillen
function tread() {
  const c = document.createElement('canvas'), g = c.getContext('2d');
  c.width = 64;
  c.height = 128;
  g.fillStyle = '#999';
  g.fillRect(0, 0, 64, 128);
  g.fillStyle = '#000';
  for (let x = 0; x < 64; x += 16) g.fillRect(x, 40, 5, 48);
  for (const y of [54, 70]) g.fillRect(0, y, 64, 4);
  const t = new THREE.CanvasTexture(c);
  t.wrapS = THREE.RepeatWrapping;
  t.repeat.set(28, 1);
  return t;
}

const M = {
  paint: phys(0xb3160e, {roughness: 0.45, clearcoat: 0.8, clearcoatRoughness: 0.08, envMapIntensity: 1}),
  yellow: std(0xf2d417, {roughness: 0.45}),
  dark: std(0x17191d, {roughness: 0.8}),
  rubber: std(0x0a0b0d, {roughness: 0.9}),
  dash: std(0x24272d, {roughness: 0.9}),
  lining: std(0xa2a6ad),
  floor: std(0x8b8e94, surface('gummi', 3)),
  wood: std(0xffffff, surface('sperrholz')),
  seat: std(0x2a2e3a, {normalMap: tex('stoff-normal', 3), roughnessMap: tex('stoff-rau', 3), roughness: 1}),
  tyre: std(0x0d0d0e, {roughness: 0.9, bumpMap: tread(), bumpScale: 2, side: THREE.DoubleSide}),
  rim: std(0xaeb3ba, {roughness: 0.32, metalness: 0.85, side: THREE.DoubleSide}),
  chrome: std(0xffffff, {roughness: 0.06, metalness: 1}),
  white: std(0xe9e9e6, {roughness: 0.4}),
  glass: phys(0x101820, {roughness: 0.08, transparent: true, opacity: 0.55, side: THREE.DoubleSide, depthWrite: false, envMapIntensity: 0.25}),
  tint: phys(0x05070a, {roughness: 0.03, envMapIntensity: 1.5}),
  blue: phys(0x1b4dff, {emissive: 0x1238d8, emissiveIntensity: 0.55, roughness: 0.12, clearcoat: 1}),
  amber: phys(0xff9a1a, {emissive: 0xc86a00, emissiveIntensity: 0.45, roughness: 0.15, clearcoat: 1}),
  tail: phys(0xc8140e, {emissive: 0x7a0a06, emissiveIntensity: 0.45, roughness: 0.15, clearcoat: 1}),
  head: phys(0xffffff, {emissive: 0xfff6e0, emissiveIntensity: 0.45, roughness: 0.1, clearcoat: 1}),
};

// ---------- Fahrzeug ----------
const van = new THREE.Group();
scene.add(van);
// Mitte der Seitenwände, Achsen vorn und hinten, Radius der Radausschnitte
const SIDE = 0.98, AXLES = [2.05, -1.7], ARCH = 0.45;

// Boden und Unterboden: an den hinteren Rädern schmaler, sonst wären sie im Radausschnitt zu sehen
for (const [x0, x1, w] of [[-2.75, AXLES[1] - 0.41, 1.92], [AXLES[1] - 0.41, AXLES[1] + 0.41, 1.23], [AXLES[1] + 0.41, 1.6, 1.92]]) {
  box(van, x1 - x0, 0.1, w, (x0 + x1) / 2, 0.5, 0, M.floor);
  box(van, x1 - x0, 0.08, w + 0.04, (x0 + x1) / 2, 0.42, 0, M.dark);
}
rbox(van, 3.83, 0.1, 2.0, -0.835, 2.45, 0, M.paint, 0.045);
box(van, 3.75, 0.01, 1.9, -0.85, 2.395, 0, M.lining);
rbox(van, 0.42, 0.07, 2.0, 1.21, 2.38, 0, M.paint, 0.03).rotation.z = -0.475; // Dachkante, fällt zur Windschutzscheibe ab

// Seitenwand von x0 bis x1 mit Radausschnitt
function wall(x0, x1) {
  const s = new THREE.Shape();
  s.moveTo(x0, 0.38);
  s.lineTo(AXLES[1] - ARCH, 0.38);
  s.absarc(AXLES[1], 0.36, ARCH, Math.PI, 0, true);
  s.lineTo(x1, 0.38);
  s.lineTo(x1, 2.44);
  s.lineTo(x0, 2.44);
  return new THREE.ExtrudeGeometry(s, {depth: 0.04, bevelEnabled: false, curveSegments: 16}).translate(0, 0, -0.02);
}
// Links durchgehend, rechts nur hinten: davor sitzen Schiebetür und Beifahrertür
mesh(van, wall(-2.75, 0.75), M.paint, 0, 0, -SIDE);
mesh(van, wall(-2.75, -0.55), M.paint, 0, 0, SIDE);
// Innenverkleidung: oben durchgehend, unten beiderseits des Radausschnitts
for (const [s, x1] of [[-1, 0.72], [1, -0.57]]) {
  box(van, x1 + 2.72, 1.56, 0.01, (x1 - 2.72) / 2, 1.65, s * 0.955, M.lining);
  for (const [a, b] of [[-2.72, AXLES[1] - ARCH - 0.02], [AXLES[1] + ARCH + 0.02, x1]]) box(van, b - a, 0.3, 0.01, (a + b) / 2, 0.72, s * 0.955, M.lining);
}
box(van, 0.05, 2.06, 0.04, 0.725, 1.41, SIDE, M.paint);
box(van, 1.25, 0.12, 0.04, 0.075, 0.44, SIDE, M.dark);

// Vorbau mit Motorhaube: der Seitenriss über die ganze Breite gezogen, die Kanten gerundet
const nose = new THREE.Shape();
nose.moveTo(1.6, 0.38);
nose.absarc(AXLES[0], 0.36, ARCH, Math.PI, 0, true);
nose.lineTo(2.7, 0.38);
nose.lineTo(2.75, 0.5);
nose.lineTo(2.75, 0.95);
nose.lineTo(2.71, 1.3);
nose.quadraticCurveTo(2.62, 1.47, 2.1, 1.5);
nose.lineTo(1.6, 1.5);
mesh(van, new THREE.ExtrudeGeometry(nose, {depth: 1.9, bevelThickness: 0.03, bevelSize: 0.03, bevelOffset: -0.03, bevelSegments: 4, curveSegments: 16}).translate(0, 0, -0.95), M.paint);
// Radhaus vorn als dunkler Tunnel, dazwischen der Motorraum
const tunnel = mesh(van, new THREE.CylinderGeometry(ARCH - 0.004, ARCH - 0.004, 1.9, 24, 1, true, Math.PI / 2, Math.PI), std(0x0d0e10, {roughness: 1, side: THREE.DoubleSide}), AXLES[0], 0.36, 0);
tunnel.rotation.x = Math.PI / 2;
box(van, 0.8, 0.5, 1.3, AXLES[0], 0.55, 0, M.rubber);
// Stoßfänger, Kühlergrill, Kennzeichen
rbox(van, 0.14, 0.38, 2.0, 2.73, 0.57, 0, M.dark, 0.05);
rbox(van, 0.02, 0.11, 0.5, 2.805, 0.58, 0, M.white, 0.008);
const grille = new THREE.Group();
grille.position.set(2.735, 1.1, 0);
grille.rotation.z = 0.114;
van.add(grille);
rbox(grille, 0.04, 0.3, 0.96, 0, 0, 0, M.rubber, 0.015);
for (const y of [-0.09, -0.03, 0.03, 0.09]) box(grille, 0.012, 0.012, 0.86, 0.022, y, 0, std(0x55595f, {roughness: 0.4, metalness: 0.6}));
rbox(van, 0.16, 0.2, 2.0, -2.8, 0.42, 0, M.dark, 0.04);
along(cyl(van, 0.02, 0.02, 0.12, -2.92, 0.36, 0, M.dark, 10), 'x');
mesh(van, new THREE.SphereGeometry(0.03, 12, 8), M.chrome, -2.98, 0.39, 0);

// Rad: Reifen und Felge als Drehkörper, die Außenseite zeigt nach +y
const tyreGeo = new THREE.LatheGeometry([[0.2, -0.12], [0.33, -0.12], [0.355, -0.1], [0.36, -0.06], [0.36, 0.06], [0.355, 0.1], [0.33, 0.12], [0.2, 0.12]].map(p => new THREE.Vector2(...p)), 36);
const rimGeo = new THREE.LatheGeometry([[0, 0.1], [0.05, 0.1], [0.07, 0.085], [0.09, 0.06], [0.185, 0.055], [0.2, 0.075], [0.21, 0.12]].map(p => new THREE.Vector2(...p)), 36);
const holeGeo = new THREE.CircleGeometry(0.022, 12).rotateX(-Math.PI / 2);
for (const s of [-1, 1]) for (const x of AXLES) {
  const w = new THREE.Group();
  w.position.set(x, 0.36, s * 0.86);
  w.rotation.x = s * Math.PI / 2;
  van.add(w);
  mesh(w, tyreGeo, M.tyre);
  mesh(w, rimGeo, M.rim);
  for (let i = 0; i < 8; i++) mesh(w, holeGeo, M.rubber, Math.cos(i * Math.PI / 4) * 0.14, 0.0585, Math.sin(i * Math.PI / 4) * 0.14);
  cyl(w, 0.045, 0.045, 0.02, 0, 0.105, 0, M.dark, 16);
}
for (const s of [-1, 1]) {
  box(van, 3.83, 0.03, 0.04, -0.835, 2.43, s * SIDE, M.paint);
  box(van, 0.85, 0.07, 0.04, 1.175, 0.415, s * SIDE, M.dark);
  // Radhaus hinten: außen ein dunkler Bogen, im Laderaum eine helle Wölbung
  const liner = mesh(van, new THREE.CylinderGeometry(ARCH, ARCH, 0.36, 24, 1, true, Math.PI / 2, Math.PI), std(0x0d0e10, {roughness: 1, side: THREE.DoubleSide}), AXLES[1], 0.36, s * 0.8);
  liner.rotation.x = Math.PI / 2;
  mesh(van, new THREE.CircleGeometry(ARCH, 24, 0, Math.PI), M.rubber, AXLES[1], 0.36, s * 0.625).rotation.y = s > 0 ? 0 : Math.PI;
  const hump = mesh(van, new THREE.CylinderGeometry(ARCH + 0.012, ARCH + 0.012, 0.34, 24, 1, true, Math.PI / 2, Math.PI), M.lining, AXLES[1], 0.36, s * 0.785);
  hump.rotation.x = Math.PI / 2;
  mesh(van, new THREE.CircleGeometry(ARCH + 0.012, 24, 0, Math.PI), M.lining, AXLES[1], 0.36, s * 0.615).rotation.y = s > 0 ? Math.PI : 0;
  // Scheinwerfer mit Blinker
  const lamp = new THREE.Group();
  lamp.position.set(2.7, 1.13, s * 0.74);
  lamp.rotation.z = 0.114;
  van.add(lamp);
  rbox(lamp, 0.08, 0.26, 0.38, 0, 0, 0, M.rubber, 0.03);
  rbox(lamp, 0.03, 0.2, 0.24, 0.035, 0, -s * 0.05, M.head, 0.012);
  rbox(lamp, 0.03, 0.2, 0.07, 0.035, 0, s * 0.13, M.amber, 0.012);
  // Dreiecksfenster und A-Säule
  mesh(van, new THREE.ShapeGeometry(shape([[1.6, 1.5], [2.1, 1.5], [1.6, 2.086]])), M.glass, 0, 0, s * 0.965);
  box(van, 0.07, 1.078, 0.06, 1.75, 1.91, s * 0.95, M.paint).rotation.z = 0.7066;
  // Scheibenwischer
  box(van, 0.014, 0.02, 0.62, 2.047, 1.596, s * 0.34, M.rubber).rotation.x = 0.12;
}
box(van, 0.02, 1.078, 1.86, 1.75, 1.91, 0, M.glass).rotation.z = 0.7066;

// Fahrerhaus
box(van, 0.5, 0.04, 1.9, 1.85, 1.5, 0, M.dash);
box(van, 0.03, 0.6, 1.9, 1.585, 1.2, 0, M.dash);
rbox(van, 0.12, 0.14, 0.4, 1.66, 1.58, -0.5, M.dash);
along(cyl(van, 0.02, 0.02, 0.24, 1.52, 1.4, -0.5, M.dark), 'x');
const wheel = mesh(van, new THREE.TorusGeometry(0.17, 0.018, 8, 24), M.dark, 1.4, 1.43, -0.5);
wheel.rotation.order = 'ZYX';
wheel.rotation.set(0, Math.PI / 2, -0.4);
function seat(x, z, w) {
  box(van, 0.4, 0.33, w - 0.1, x, 0.72, z, M.dark);
  rbox(van, 0.5, 0.14, w, x, 0.95, z, M.seat, 0.05);
  rbox(van, 0.12, 0.62, w, x - 0.24, 1.3, z, M.seat, 0.05);
  rbox(van, 0.1, 0.2, Math.min(w, 0.3), x - 0.24, 1.74, z, M.seat, 0.04);
}
seat(1.1, -0.5, 0.5);
seat(1.1, 0.42, 0.62);
// Sitzbank im Mannschaftsraum, dahinter die Holzwand des Regals
box(van, 0.4, 0.33, 1.35, -0.45, 0.72, -0.22, M.dark);
rbox(van, 0.5, 0.14, 1.45, -0.45, 0.95, -0.22, M.seat, 0.05);
rbox(van, 0.12, 0.7, 1.45, -0.71, 1.36, -0.22, M.seat, 0.05);
box(van, 0.03, 1.25, 1.9, -0.81, 1.175, 0, M.wood);
// Regal im Heck: ein Boden auf halber Höhe, darunter eine Trennwand
box(van, 1.8, 0.03, 1.9, -1.72, 1.3, 0, M.wood);
box(van, 1.8, 0.72, 0.03, -1.72, 0.925, -0.15, M.wood);
box(van, 0.02, 0.06, 1.9, -2.61, 1.345, 0, M.wood);

// Blaulichtbalken, Heckleuchten auf dem Dach, Antenne
rbox(van, 0.34, 0.04, 1.36, 0.85, 2.515, 0, M.dark, 0.015);
rbox(van, 0.3, 0.11, 0.56, 0.85, 2.585, 0, M.white, 0.04);
for (const s of [-1, 1]) rbox(van, 0.31, 0.115, 0.4, 0.85, 2.585, s * 0.48, M.blue, 0.045);
for (const [z, m] of [[-0.6, M.blue], [0.6, M.amber]]) {
  cyl(van, 0.07, 0.075, 0.03, -2.55, 2.51, z, M.dark);
  cyl(van, 0.055, 0.065, 0.08, -2.55, 2.56, z, m);
}
cyl(van, 0.006, 0.006, 0.5, 0.4, 2.75, -0.5, M.dark, 6);

// Scheibe mit Gummirand auf einer Außenfläche; turn dreht sie zur Seite oder nach hinten
function pane(parent, w, h, x, y, z, turn = 0) {
  const g = new THREE.Group();
  g.position.set(x, y, z);
  g.rotation.y = turn;
  parent.add(g);
  mesh(g, plate(w + 0.05, h + 0.05, 0.075), M.rubber);
  mesh(g, plate(w, h, 0.055), M.tint, 0, 0, 0.002);
}
pane(van, 0.8, 0.62, -1.55, 1.9, -1.003, Math.PI);
pane(van, 1.15, 0.62, 0.05, 1.9, -1.003, Math.PI);
pane(van, 0.8, 0.62, -1.55, 1.9, 1.003);

// Beklebung und Stoßleiste auf einem Stück Seitenwand von x0 bis x1; z ist die Außenfläche, skip spart den Radausschnitt aus
function stripes(parent, x0, x1, z, skip = false) {
  for (const [y, h] of [[1.075, 0.25], [1.285, 0.05], [1.385, 0.03]]) box(parent, x1 - x0, h, 0.004, (x0 + x1) / 2, y, z, M.yellow);
  for (const [a, b] of skip ? [[x0, AXLES[1] - ARCH - 0.03], [AXLES[1] + ARCH + 0.03, x1]] : [[x0, x1]]) box(parent, b - a, 0.13, 0.016, (a + b) / 2, 0.66, z + Math.sign(z) * 0.006, M.dark);
}
stripes(van, -2.75, 0.75, -1.002, true);
stripes(van, -2.75, -0.55, 1.002, true);
for (const s of [-1, 1]) {
  for (const [x, w] of [[-2.5, 0.2], [-2.24, 0.12]]) box(van, w, 0.82, 0.004, x, 1.86, s * 1.002, M.yellow);
  box(van, 0.012, 1.97, 0.004, 0.75, 1.435, s * 1.0015, M.rubber); // Türfugen
}
for (const x of [-0.55, 0.7]) box(van, 0.012, 1.94, 0.004, x, 1.45, 1.0015, M.rubber);

// ---------- Türen ----------
// Jede Tür ist eine Gruppe; apply(t) stellt sie für t von 0 (zu) bis 1 (offen)
const doors = [];
function door(x, y, z, apply) {
  const g = new THREE.Group();
  g.position.set(x, y, z);
  van.add(g);
  const d = {g, t: 0, target: 0, apply: t => apply(g, t)};
  g.userData.door = d;
  doors.push(d);
  return d;
}
// Hecktüren, außen angeschlagen
const rear = [-1, 1].map(s => {
  const d = door(-2.75, 0, s * 0.99, (g, t) => g.rotation.y = s * 1.92 * t), c = -s * 0.4925;
  box(d.g, 0.04, 1.95, 0.975, 0.02, 1.455, c, M.paint);
  box(d.g, 0.01, 1.85, 0.9, 0.045, 1.455, c, M.lining);
  box(d.g, 0.046, 0.6, 0.66, 0.02, 1.92, c, M.tint);
  pane(d.g, 0.7, 0.64, -0.003, 1.92, c, -Math.PI / 2);
  box(d.g, 0.004, 0.25, 0.975, -0.002, 1.075, c, M.yellow);
  box(d.g, 0.016, 0.13, 0.975, -0.008, 0.66, c, M.dark);
  // Rückleuchten übereinander: Bremslicht, Blinker, Rückfahrlicht
  for (const [y, h, m] of [[1.63, 0.2, M.tail], [1.47, 0.09, M.amber], [1.37, 0.08, M.white]]) rbox(d.g, 0.03, h, 0.09, -0.004, y, -s * 0.06, m, 0.012);
  return d;
});
box(rear[0].g, 0.004, 1.95, 0.012, -0.002, 1.455, 0.979, M.rubber);
rbox(rear[0].g, 0.025, 0.04, 0.14, -0.012, 1.3, 0.88, M.dark, 0.01);
rbox(rear[1].g, 0.02, 0.11, 0.5, -0.012, 0.75, -0.5, M.white, 0.008); // Kennzeichen
// Schiebetür auf der Beifahrerseite: erst ein Stück heraus, dann nach hinten
const slide = door(0, 0, 0, (g, t) => g.position.set(-1.2 * t, 0, 0.075 * Math.min(1, t * 5)));
box(slide.g, 1.25, 1.92, 0.04, 0.075, 1.46, SIDE, M.paint);
box(slide.g, 1.2, 1.85, 0.01, 0.075, 1.46, 0.955, M.lining);
box(slide.g, 0.9, 0.56, 0.046, 0.075, 1.9, SIDE, M.tint);
pane(slide.g, 0.95, 0.62, 0.075, 1.9, 1.003);
rbox(slide.g, 0.14, 0.04, 0.025, 0.58, 1.3, 1.01, M.dark, 0.01);
stripes(slide.g, -0.55, 0.7, 1.002);
// Vordertüren, vorn angeschlagen; ihre Maße zählen ab dem Scharnier
const front = [-1, 1].map(s => {
  const d = door(1.6, 0, s * SIDE, (g, t) => g.rotation.y = s * 1.15 * t);
  const outline = shape([[-0.85, 0.45], [0, 0.45], [0, 2.086], [-0.2, 2.32], [-0.394, 2.42], [-0.85, 2.42]]);
  const opening = shape([[-0.78, 1.56], [-0.06, 1.56], [-0.06, 2.02], [-0.24, 2.25], [-0.42, 2.34], [-0.78, 2.34]]);
  outline.holes.push(opening);
  mesh(d.g, new THREE.ExtrudeGeometry(outline, {depth: 0.04, bevelEnabled: false}).translate(0, 0, -0.02), M.paint);
  mesh(d.g, new THREE.ShapeGeometry(opening), M.glass);
  box(d.g, 0.8, 0.95, 0.01, -0.43, 1.0, -s * 0.025, M.dash);
  rbox(d.g, 0.12, 0.035, 0.025, -0.72, 1.3, s * 0.03, M.dark, 0.01);
  // Außenspiegel am Arm
  box(d.g, 0.05, 0.03, 0.12, -0.05, 1.6, s * 0.08, M.dark);
  rbox(d.g, 0.09, 0.26, 0.15, -0.05, 1.7, s * 0.17, M.dark, 0.03);
  box(d.g, 0.004, 0.2, 0.11, -0.097, 1.7, s * 0.17, M.chrome);
  stripes(d.g, -0.85, 0, s * 0.022);
  return d;
});

// Beschriftung in der Schrift der Website, sobald sie geladen ist
function label(parent, text, w, h, x, y, z, turn = 0) {
  const c = document.createElement('canvas'), g = c.getContext('2d');
  c.width = 1024;
  c.height = Math.round(1024 * h / w);
  g.fillStyle = '#f2d417';
  g.font = `700 ${c.height * 0.95}px "Barlow Condensed", "Arial Narrow", sans-serif`;
  g.textAlign = 'center';
  g.textBaseline = 'middle';
  g.fillText(text, 512, c.height * 0.54, 1000);
  const map = new THREE.CanvasTexture(c);
  map.colorSpace = THREE.SRGBColorSpace;
  map.anisotropy = 8;
  const m = new THREE.Mesh(new THREE.PlaneGeometry(w, h), new THREE.MeshStandardMaterial({map, transparent: true, roughness: 0.45}));
  m.position.set(x, y, z);
  m.rotation.y = turn;
  parent.add(m);
  return m;
}
document.fonts.load('700 64px "Barlow Condensed"').catch(() => {}).then(() => {
  label(van, 'FEUERWEHR', 1.2, 0.17, -0.9, 2.335, -1.003, Math.PI);
  label(van, 'FEUERWEHR', 1.2, 0.17, -1.6, 2.335, 1.003);
  label(van, '112', 0.36, 0.2, -1.55, 1.5, -1.003, Math.PI);
  label(van, '112', 0.36, 0.2, -1.55, 1.5, 1.003);
  label(rear[0].g, 'FEUERWEHR', 0.8, 0.12, -0.004, 2.34, 0.4925, -Math.PI / 2);
  label(rear[1].g, 'MARIAKIRCHEN', 0.8, 0.1, -0.004, 2.34, -0.4925, -Math.PI / 2);
  for (const d of rear) label(d.g, '112', 0.36, 0.2, -0.004, 1.42, d === rear[0] ? 0.5 : -0.4, -Math.PI / 2);
  // Auf der gewölbten Haube, von vorn lesbar
  const hood = label(van, 'FEUERWEHR', 1.0, 0.15, 2.514, 1.441, 0);
  hood.quaternion.setFromRotationMatrix(new THREE.Matrix4().makeBasis(new THREE.Vector3(0, 0, -1), new THREE.Vector3(-0.95, 0.312, 0), new THREE.Vector3(0.312, 0.95, 0)));
});

// ---------- Beladung ----------
// zone: durch welche Tür man das Gerät erreicht. art: Artikel für "Das ist der/die/das ...".
const zones = {
  rear: {doors: rear, view: [-8.8, 2.7, 1.8], target: [-1.6, 1.3, 0]},
  side: {doors: [slide], view: [0.2, 2.5, 9.2], target: [0, 1.3, 0]},
  cab: {doors: [front[1]], view: [-0.8, 2.4, 7.4], target: [1.0, 1.4, 0]},
};
const items = [];
// Eingescannte Geräte von Poly Haven (CC0). Die Foto-Variante braucht sie nicht
const SCANS = {generator: 'portable_generator', light: 'flood_lights', toolbox: 'metal_toolbox', can: 'metal_jerrycan', hatchet: 'hatchet', extinguisher: 'korean_fire_extinguisher_01', spade: 'rusted_spade_01', crowbar: 'crowbar_01', broom: 'plastic_broom', cutters: 'bolt_cutters_01', firstaid: 'medical_box', torch: 'pastic_torch_6v', megaphone: 'Megaphone_01'};
const scans = {};
if (!photos) {
  try {
    await Promise.all(Object.entries(SCANS).map(async ([key, id]) => scans[key] = (await new GLTFLoader().loadAsync(`${ASSETS}modelle/${id}/${id}.gltf`)).scene));
  } catch (e) {
    stage.querySelectorAll('.dialog').forEach(d => d.hidden = true);
    Object.assign($('.nogl'), {hidden: false, textContent: 'Die Geräte konnten nicht geladen werden. Bitte lade die Seite neu.'});
    throw e;
  }
}
// Einen Scan in die Gruppe setzen: gedreht (erst rz, dann rx, dann ry), skaliert und mittig auf den Nullpunkt gestellt;
// ohne lift liegt seine Mitte im Nullpunkt, z. B. für Geräte an der Wand
function scan(g, key, {rx = 0, ry = 0, rz = 0, scale = 1, lift = true} = {}) {
  const m = scans[key].clone(true), pivot = new THREE.Group();
  m.rotation.set(rx, ry, rz, 'YXZ');
  m.scale.setScalar(scale);
  pivot.add(m);
  const hull = new THREE.Box3().setFromObject(pivot), mid = hull.getCenter(new THREE.Vector3());
  m.position.set(-mid.x, lift ? -hull.min.y : -mid.y, -mid.z);
  m.traverse(o => {
    if (!o.isMesh) return;
    o.castShadow = o.receiveShadow = true;
    // Eingeschaltete Lampen der Scans würden weiß ausbrennen
    if (o.material.emissiveIntensity > 1) o.material.emissiveIntensity = 0.6;
    // Echte Lichtbrechung im Glas würde einen eigenen Renderdurchgang kosten
    if (o.material.transmission) {
      o.material = o.material.clone();
      Object.assign(o.material, {transmission: 0, transparent: true, opacity: 0.4});
    }
  });
  g.add(pivot);
  return pivot;
}
function item(name, art, zone, parent, x, y, z, build, plural = false) {
  if (photos) return;
  const g = new THREE.Group(), it = {name, art, zone: zones[zone], plural, g, mats: []};
  build(g);
  // Eigene Materialien, damit ein Gerät allein aufleuchten kann
  g.traverse(o => {
    if (!o.isMesh) return;
    o.material = o.material.clone();
    o.material.userData.base = [o.material.emissive.clone(), o.material.emissiveIntensity];
    it.mats.push(o.material);
  });
  g.position.set(x, y, z);
  g.userData.item = it;
  parent.add(g);
  items.push(it);
  return it;
}

item('Stromerzeuger', 'der', 'rear', van, -2.34, 0.55, -0.55, g => scan(g, 'generator', {ry: -Math.PI / 2, scale: 0.9}));
item('Kabeltrommel', 'die', 'rear', van, -2.3, 0.55, 0.12, g => {
  const black = std(0x15161a, {roughness: 0.8}), grey = std(0x3b3f46, {roughness: 0.7});
  for (const x of [-0.08, 0.08]) {
    along(cyl(g, 0.2, 0.2, 0.02, x, 0.25, 0, grey, 28), 'x');
    box(g, 0.02, 0.03, 0.36, x * 1.4, 0.015, 0, black);
    box(g, 0.02, 0.3, 0.03, x * 1.4, 0.16, 0, black);
  }
  along(cyl(g, 0.15, 0.15, 0.14, 0, 0.25, 0, std(0xf07818, {roughness: 0.7}), 28), 'x');
  box(g, 0.26, 0.03, 0.03, 0, 0.49, 0, black);
  for (const x of [-0.112, 0.112]) box(g, 0.02, 0.2, 0.03, x, 0.4, 0, black);
  for (const z of [-0.07, 0, 0.07]) along(cyl(g, 0.026, 0.026, 0.02, -0.095, 0.25, z, std(0x2255c8), 12), 'x');
});
item('Arbeitsscheinwerfer', 'der', 'rear', van, -2.45, 0.55, 0.62, g => scan(g, 'light', {ry: -Math.PI / 2}));
item('Werkzeugkasten', 'der', 'rear', van, -2.42, 1.315, -0.05, g => scan(g, 'toolbox', {ry: -Math.PI / 2}));
item('Kanister', 'der', 'rear', van, -2.45, 1.315, -0.52, g => scan(g, 'can', {ry: -Math.PI / 2}));
item('Verkehrsleitkegel', 'die', 'rear', van, -2.36, 1.315, 0.6, g => {
  const orange = std(0xf2611c, {roughness: 0.6}), white = std(0xf4f4f0, {roughness: 0.5});
  for (let i = 0; i < 3; i++) {
    const y = i * 0.07;
    box(g, 0.3, 0.02, 0.3, 0, y + 0.01, 0, orange);
    cyl(g, 0.03, 0.12, 0.46, 0, y + 0.25, 0, orange, 24);
    // Zwei weiße Ringe, dem Kegel folgend
    cyl(g, 0.064, 0.082, 0.09, 0, y + 0.28, 0, white, 24);
    cyl(g, 0.094, 0.11, 0.08, 0, y + 0.11, 0, white, 24);
  }
}, true);
// Der Scan steht in einem Ständer; der verschwindet unter dem Regalboden
item('Feuerlöscher', 'der', 'rear', van, -2.52, 1.145, -0.84, g => scan(g, 'extinguisher', {ry: -Math.PI / 2}).traverse(o => {
  if (!o.isMesh) return;
  o.material = o.material.clone();
  o.material.clippingPlanes = [new THREE.Plane(new THREE.Vector3(0, 1, 0), -1.316)];
}));
item('Schaufel', 'die', 'rear', rear[0].g, 0.09, 1.45, 0.3, g => scan(g, 'spade', {ry: Math.PI / 2, rz: Math.PI, lift: false}));
item('Brechstange', 'die', 'rear', rear[0].g, 0.09, 1.3, 0.55, g => scan(g, 'crowbar', {lift: false}));
item('Axt', 'die', 'rear', rear[0].g, 0.085, 1.55, 0.8, g => scan(g, 'hatchet', {scale: 1.8, lift: false}));
item('Besen', 'der', 'rear', rear[1].g, 0.18, 0.62, -0.32, g => scan(g, 'broom', {rx: 0.416, ry: Math.PI / 2}));
item('Bolzenschneider', 'der', 'rear', rear[1].g, 0.075, 1.4, -0.74, g => scan(g, 'cutters', {ry: Math.PI / 2, lift: false}));
item('Verbandkasten', 'der', 'side', van, -0.43, 1.02, 0.2, g => scan(g, 'firstaid', {ry: Math.PI / 2}));
item('Warnweste', 'die', 'side', van, -0.2, 1.5, -0.93, g => {
  const silver = std(0xd4d7db, {metalness: 0.5, roughness: 0.35});
  rbox(g, 0.4, 0.46, 0.025, 0, 0, 0, std(0xd4ee22, {roughness: 0.8}), 0.01);
  for (const y of [-0.1, 0.02]) box(g, 0.402, 0.05, 0.028, 0, y, 0, silver);
  along(cyl(g, 0.07, 0.07, 0.03, 0, 0.22, 0, std(0x2a2e3a), 16), 'z');
  box(g, 0.05, 0.03, 0.02, 0, 0.25, -0.005, std(0x15161a));
});
item('Handlampen', 'die', 'side', van, 0.22, 1.45, -0.9, g => {
  box(g, 0.36, 0.03, 0.14, 0, -0.085, 0.04, std(0x15161a, {roughness: 0.7}));
  for (const x of [-0.09, 0.09]) scan(g, 'torch', {ry: 0.95, lift: false}).position.set(x, 0, 0.07);
}, true);
item('Faltsignal', 'das', 'side', van, 0.3, 0.55, -0.5, g => {
  // Warndreieck auf jeder der drei Seiten: rote Kante um weißes Feld
  const c = document.createElement('canvas'), d = c.getContext('2d');
  c.width = 384;
  c.height = 128;
  d.fillStyle = '#f6f6f2';
  d.fillRect(0, 0, 384, 128);
  d.strokeStyle = '#d2201a';
  d.lineWidth = 22;
  d.lineJoin = 'round';
  for (let i = 0; i < 3; i++) {
    d.beginPath();
    d.moveTo(i * 128, 0);
    d.lineTo(i * 128, 128);
    d.lineTo(i * 128 + 128, 128);
    d.closePath();
    d.stroke();
  }
  const map = new THREE.CanvasTexture(c);
  map.colorSpace = THREE.SRGBColorSpace;
  mesh(g, new THREE.ConeGeometry(0.3, 0.6, 3), std(0xffffff, {map, roughness: 0.6}), 0, 0.3, 0).rotation.y = 0.5;
});
item('Funkgerät', 'das', 'cab', van, 1.74, 1.52, 0.08, g => {
  const black = std(0x101114, {roughness: 0.6});
  rbox(g, 0.14, 0.07, 0.2, 0, 0.035, 0, black, 0.012);
  box(g, 0.006, 0.035, 0.1, -0.072, 0.04, -0.03, std(0x9fe8ff, {emissive: 0x38c8ff, emissiveIntensity: 0.8}));
  for (const z of [0.05, 0.08]) along(cyl(g, 0.01, 0.01, 0.014, -0.075, 0.04, z, std(0x5b6068), 10), 'x');
  rbox(g, 0.045, 0.05, 0.16, -0.01, 0.03, 0.18, std(0x1c1e22, {roughness: 0.7}), 0.015);
  along(cyl(g, 0.008, 0.008, 0.07, -0.01, 0.02, 0.09, black, 8), 'z');
});
item('Megafon', 'das', 'cab', van, 1.12, 1.02, 0.42, g => scan(g, 'megaphone', {ry: -Math.PI / 2}));
item('Winkerkelle', 'die', 'cab', van, 1.3, 1.0, 0.82, g => {
  const red = std(0xd0201a, {roughness: 0.5});
  cyl(g, 0.014, 0.014, 0.22, 0, 0.11, 0, std(0x15161a), 10);
  along(cyl(g, 0.095, 0.095, 0.012, 0, 0.31, 0, red, 28), 'z');
  along(cyl(g, 0.07, 0.07, 0.014, 0, 0.31, 0, std(0xf6f6f2), 28), 'z');
  along(cyl(g, 0.045, 0.045, 0.016, 0, 0.31, 0, red, 28), 'z');
});
// Geräte der Foto-Variante: statt eines Modells eine Fläche im Foto ihrer Tür
const view = {el: $('.photo'), scroll: $('.scroll'), shot: $('.shot'), img: $('.shot img'), svg: $('.shot svg'), credit: $('.photo .credit'), zone: null, timer: 0};
for (const [key, photo] of Object.entries(photos ?? {})) {
  zones[key].photo = photo;
  for (const {name, art, area, plural = false} of photo.items) {
    const it = {name, art, plural, zone: zones[key], area: document.createElementNS('http://www.w3.org/2000/svg', 'polygon')};
    it.area.setAttribute('points', area);
    items.push(it);
  }
}
// Türen auf, hinschwenken, dann das Foto einblenden
function openPhoto(zone) {
  if (view.zone === zone) return;
  view.zone = zone;
  for (const d of zone.doors) d.target = 1;
  flyTo(zone.view, zone.target);
  clearTimeout(view.timer);
  view.timer = setTimeout(() => {
    const {src, w, h, credit} = zone.photo;
    view.img.src = src;
    view.shot.style.aspectRatio = `${w} / ${h}`;
    view.svg.setAttribute('viewBox', `0 0 ${w} ${h}`);
    view.svg.replaceChildren(...items.filter(it => it.zone === zone).map(it => it.area));
    view.credit.textContent = credit ? 'Foto: ' + credit : '';
    view.el.hidden = false;
    stage.classList.add('in-photo');
    if (ui.say.textContent.startsWith('Für diese Tür')) say('');
    view.scroll.scrollLeft = (view.scroll.scrollWidth - view.scroll.clientWidth) / 2;
  }, 900);
}
function closePhoto() {
  clearTimeout(view.timer);
  view.zone = null;
  view.el.hidden = true;
  stage.classList.remove('in-photo');
}

// ---------- Kamera ----------
const portrait = () => stage.clientWidth < stage.clientHeight;
let fly = null;
// Sanft zu einem Blickpunkt schwenken, um das Fahrzeug herum statt hindurch
function flyTo(view, target, ms = 900) {
  const to = new THREE.Vector3(...target), off = new THREE.Vector3(...view).sub(to).multiplyScalar(portrait() ? 1.5 : 1);
  const a = new THREE.Spherical().setFromVector3(camera.position.clone().sub(controls.target)), b = new THREE.Spherical().setFromVector3(off);
  let turn = b.theta - a.theta;
  turn -= Math.round(turn / (Math.PI * 2)) * Math.PI * 2;
  fly = {a, b, turn, from: controls.target.clone(), to, t0: performance.now(), ms};
}
function resize() {
  const w = stage.clientWidth, h = stage.clientHeight;
  renderer.setSize(w, h, false);
  camera.aspect = w / h;
  camera.fov = portrait() ? 50 : 35;
  camera.updateProjectionMatrix();
}
new ResizeObserver(resize).observe(stage);
resize();
controls.target.set(0, 1.25, 0);
camera.position.set(...(portrait() ? [-11, 4.2, 5] : [-6.6, 3.4, 7.2]));

// ---------- Spiel ----------
const ui = {hud: $('.hud'), name: $('.task strong'), say: $('.say'), stats: $('.stats'), start: $('[data-start]'), end: $('[data-end]'), result: $('[data-result]')};
const ease = t => t * t * (3 - 2 * t), clock = t => `${Math.floor(t / 60)}:${String(Math.floor(t % 60)).padStart(2, '0')}`;
let order = [], current = null, tries = 0, hinted = false, locked = false, score, t0 = 0, ticker;

function say(text, mood = '') {
  ui.say.textContent = text;
  ui.say.className = 'say ' + mood;
}
const glow = (it, color, ms, pulse = false) => it.glow = {color: new THREE.Color(color), until: performance.now() + ms, pulse};
// Rückmeldung am Gerät: im Modell leuchtet es auf, im Foto seine Fläche
const COLORS = {good: 0x2fd35a, bad: 0xff3020, hint: 0xffd21c};
function mark(it, kind, ms) {
  if (!it.area) return glow(it, COLORS[kind], ms, kind === 'hint');
  it.area.setAttribute('class', kind);
  clearTimeout(it.off);
  it.off = setTimeout(() => it.area.removeAttribute('class'), ms);
}
const seconds = () => (performance.now() - t0) / 1000;
const stats = () => ui.stats.textContent = `${items.length - order.length - (current ? 1 : 0)} von ${items.length} · ${clock(seconds())}`;

function start() {
  order = items.slice();
  for (let i = order.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [order[i], order[j]] = [order[j], order[i]];
  }
  score = {first: 0, wrong: 0, hints: 0};
  for (const d of doors) d.target = 0;
  closePhoto();
  ui.start.hidden = ui.end.hidden = true;
  ui.hud.hidden = false;
  t0 = performance.now();
  clearInterval(ticker);
  ticker = setInterval(stats, 1000);
  next();
}
function next() {
  current = order.pop() ?? null;
  tries = 0;
  hinted = locked = false;
  if (!current) return finish();
  ui.name.textContent = current.name;
  say('');
  stats();
}
function finish() {
  clearInterval(ticker);
  closePhoto();
  ui.hud.hidden = true;
  ui.result.textContent = `${score.first} von ${items.length} auf Anhieb gefunden, ${score.wrong} ${score.wrong === 1 ? 'Fehlversuch' : 'Fehlversuche'}, ${score.hints} Mal zeigen lassen. Zeit: ${clock(seconds())}.`;
  ui.end.hidden = false;
}
function guess(it) {
  if (locked || !current) return;
  if (it === current) {
    if (!tries && !hinted) score.first++;
    mark(it, 'good', 1100);
    say('Richtig!', 'good');
    locked = true;
    setTimeout(next, 1100);
  } else {
    tries++;
    score.wrong++;
    mark(it, 'bad', 900);
    say(`Das ${it.plural ? 'sind' : 'ist'} ${it.art} ${it.name}.`, 'bad');
  }
}
function hint() {
  if (locked || !current) return;
  if (!hinted) score.hints++;
  hinted = true;
  const wait = current.area && view.zone !== current.zone ? 1000 : 0;
  if (current.area) openPhoto(current.zone);
  else {
    for (const d of current.zone.doors) d.target = 1;
    flyTo(current.zone.view, current.zone.target);
  }
  mark(current, 'hint', 3500 + wait);
  // Auf dem Handy ist das Foto breiter als der Bildschirm: zur Fläche schieben
  const it = current;
  if (it.area) setTimeout(() => it.area.scrollIntoView({inline: 'center', block: 'nearest', behavior: 'smooth'}), wait + 50);
  say('Hier ist es. Klick es an.');
}
stage.addEventListener('click', e => {
  if (e.target.closest('[data-go]')) start();
  if (e.target.closest('[data-hint]')) hint();
  if (e.target.closest('[data-back]')) closePhoto();
});

// Klick oder Tipp aufs Fahrzeug: das vorderste Teil zählt, also kein Griff durch Blech und getönte Scheiben
const ray = new THREE.Raycaster(), point = new THREE.Vector2();
function hitAt(x, y) {
  const r = canvas.getBoundingClientRect();
  point.set((x - r.left) / r.width * 2 - 1, 1 - (y - r.top) / r.height * 2);
  ray.setFromCamera(point, camera);
  // Klare Scheiben lassen den Klick durch: was man sieht, kann man auch anklicken
  const hit = ray.intersectObject(van, true).find(h => h.object.material !== M.glass);
  for (let o = hit?.object; o; o = o.parent) {
    if (o.userData.item) return {item: o.userData.item, far: hit.distance};
    if (o.userData.door) return {door: o.userData.door, far: hit.distance};
  }
  return {};
}
// Dünne Geräte wie ein Stiel sind schwer zu treffen: knapp daneben zählt auch, mit dem Finger großzügiger als mit der Maus
function pick(e, slack = e.pointerType === 'mouse' ? 7 : 16) {
  let best = hitAt(e.clientX, e.clientY);
  if (best.item || !slack) return best;
  for (let i = 0; i < 8; i++) {
    const near = hitAt(e.clientX + Math.cos(i * Math.PI / 4) * slack, e.clientY + Math.sin(i * Math.PI / 4) * slack);
    if (near.item && (!best.item || near.far < best.far)) best = near;
  }
  return best;
}
let down = null;
canvas.addEventListener('pointerdown', e => down = {x: e.clientX, y: e.clientY, t: performance.now()});
canvas.addEventListener('pointerup', e => {
  // Ziehen dreht das Fahrzeug und ist kein Klick
  if (!down || Math.hypot(e.clientX - down.x, e.clientY - down.y) > 8 || performance.now() - down.t > 600) return;
  const hit = pick(e);
  if (hit.item) guess(hit.item);
  else if (hit.door) {
    const zone = Object.values(zones).find(z => z.doors.includes(hit.door));
    if (zone?.photo) return openPhoto(zone);
    hit.door.target = hit.door.target ? 0 : 1;
    if (photos) say('Für diese Tür gibt es noch kein Foto.');
  }
});
view.svg.addEventListener('click', e => {
  const it = items.find(i => i.area === e.target);
  if (it) guess(it);
  else if (current && !locked) say('Da ist kein Gerät. Such weiter.');
});
canvas.addEventListener('pointermove', e => {
  if (e.pointerType !== 'mouse' || e.buttons) return;
  const hit = pick(e, 0);
  canvas.style.cursor = hit.item || hit.door ? 'pointer' : 'grab';
});

const timer = new THREE.Clock();
function frame() {
  const dt = Math.min(timer.getDelta(), 0.05), now = performance.now();
  for (const d of doors) if (d.t !== d.target) {
    d.t += Math.sign(d.target - d.t) * Math.min(Math.abs(d.target - d.t), dt * 2.2);
    d.apply(ease(d.t));
  }
  for (const it of items) if (it.glow) {
    const done = now > it.glow.until, k = it.glow.pulse ? 0.45 + 0.35 * Math.sin(now / 110) : 0.6;
    for (const m of it.mats) {
      m.emissive.copy(done ? m.userData.base[0] : it.glow.color);
      m.emissiveIntensity = done ? m.userData.base[1] : k;
    }
    if (done) it.glow = null;
  }
  if (fly) {
    const k = ease(Math.min(1, (now - fly.t0) / fly.ms)), s = new THREE.Spherical(fly.a.radius + (fly.b.radius - fly.a.radius) * k, fly.a.phi + (fly.b.phi - fly.a.phi) * k, fly.a.theta + fly.turn * k);
    controls.target.lerpVectors(fly.from, fly.to, k);
    camera.position.setFromSpherical(s).add(controls.target);
    if (k === 1) fly = null;
  }
  controls.update();
  renderer.render(scene, camera);
  requestAnimationFrame(frame);
}
frame();
go.disabled = false;
go.textContent = goText;

// Für die Sichtprüfung und zum Ausprobieren in der Konsole
window.spiel = {scene, items, doors, zones, pickAt: hitAt, flyTo, openPhoto, closePhoto, start, guess, hint, camera, controls};
