// Regie: de taart volgt de scroll in het verhaal, landt in de taartkiezer en is daar met de vinger te draaien.
import { WebGLRenderer, Scene, PerspectiveCamera, Group, Mesh, PlaneGeometry, ShadowMaterial, DirectionalLight, PMREMGenerator, MeshBasicMaterial, Color, BufferGeometry, Vector3, Euler, Quaternion, LineDashedMaterial, LineLoop, ACESFilmicToneMapping, PCFSoftShadowMap, PCFShadowMap, DoubleSide } from 'three';
import { maakTaart, H } from './taart.mjs';

const $ = s => document.querySelector(s), klem = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x)), mix = (a, b, t) => a + (b - a) * t;
const glad = (a, b, x) => { const t = klem((x - a) / (b - a)); return t * t * (3 - 2 * t); };
const html = document.documentElement, doek = $('#doek3d'), canvas = $('#taart3d'), verhaal = $('#hero'), toneel = $('.toneel'), stil = $('.stil3d'), schaal = $('#schaal'), labels = [...document.querySelectorAll('.wijs')];
const KOP = 76, rustig = matchMedia('(prefers-reduced-motion: reduce)'), smal = matchMedia('(max-width: 900px)');
const uitval = () => { html.classList.remove('kan3d', 'is3d'); };

function verlicht(scene, r) {
  const pm = new PMREMGenerator(r), kamer = new Scene(); kamer.background = new Color('#2a1512');
  const vlak = (k, s, w, h, x, y, z) => { const m = new Mesh(new PlaneGeometry(w, h), new MeshBasicMaterial({ color: new Color(k).multiplyScalar(s), side: DoubleSide })); m.position.set(x, y, z); m.lookAt(0, 0, 0); kamer.add(m); };
  vlak('#fff0dc', 6, 6, 4, -4, 6, 3); vlak('#ffd2a8', 3, 3, 6, 7, 3, 2); vlak('#ffe6cc', 1.4, 9, 3, 0, 1, 8); vlak('#c9606a', 1.2, 8, 3, 0, 2, -9);
  scene.environment = pm.fromScene(kamer, .03).texture; scene.environmentIntensity = .8; pm.dispose();
  const zon = new DirectionalLight('#fff0de', 2.5); zon.position.set(-2.8, 4.4, 3.2); zon.castShadow = true; zon.shadow.mapSize.setScalar(smal.matches ? 768 : 2048);
  Object.assign(zon.shadow.camera, { left: -3, right: 3, top: 2.6, bottom: -3.2, near: .5, far: 14 }); zon.shadow.bias = -.0007; zon.shadow.normalBias = .014; zon.shadow.radius = 6; scene.add(zon);
  const kant = new DirectionalLight('#ffb98a', .8); kant.position.set(4, 1.6, -1.5); scene.add(kant);
}

async function start() {
  const r = new WebGLRenderer({ canvas, alpha: true, antialias: true });
  r.toneMapping = ACESFilmicToneMapping; r.toneMappingExposure = 1.08; r.shadowMap.enabled = true; r.shadowMap.type = smal.matches ? PCFShadowMap : PCFSoftShadowMap;
  const scene = new Scene(), cam = new PerspectiveCamera(26, 1, .1, 40), AF = 6.6; cam.position.set(0, 0, AF);
  verlicht(scene, r);
  const { taart, punten } = await maakTaart('assets/', smal.matches);
  const kantel = new Group(), draai = new Group(); kantel.add(draai); draai.add(taart); taart.position.y = -H / 2; scene.add(kantel);
  const grond = new Mesh(new PlaneGeometry(9, 9), new ShadowMaterial({ opacity: .4, color: '#2b0509' })); grond.rotation.x = -Math.PI / 2; grond.position.y = -H / 2 - .002; grond.receiveShadow = true; kantel.add(grond);
  // lege plekken bij een halve taart
  const lijn = new LineDashedMaterial({ color: '#A08A72', dashSize: .035, gapSize: .03, transparent: true, opacity: 0 }), plekken = new Group();
  punten.filter(p => p.userData.x).forEach(p => { const v = [new Vector3()]; for (let j = 0; j <= 14; j++) { const a = p.userData.mid + mix(-.29, .29, j / 14); v.push(new Vector3(Math.sin(a) * .93, 0, -Math.cos(a) * .93)); } const l = new LineLoop(new BufferGeometry().setFromPoints(v), lijn); l.computeLineDistances(); plekken.add(l); });
  plekken.position.y = .004; taart.add(plekken);

  const held = punten[4], hm = held.userData.mid, ZW = .6; // de punt die eruit komt draait om zijn zwaartepunt
  const huis = new Vector3(Math.sin(hm) * ZW, H / 2, -Math.cos(hm) * ZW), Q = new Quaternion(), Q2 = new Quaternion(), E = new Euler(), V = new Vector3(), W2 = new Vector3();
  let b = 0, h = 0, dpr = 0, raf = 0, vorig = 0, zicht = false, dood = false, som = 0, tel = 0, factor = 1, vorigMs = 0, klaarMeten = false, extra = 0, beeldNu = '';
  let p = null, land = 0, half = 0, kruim = [0, 0, 0, 0, 0], los = 0, vaart = 0, sleep = null, mx = 0, my = 0, tx = 0, ty = 0;

  function maat() { const nb = canvas.clientWidth, nh = canvas.clientHeight, nd = Math.min(devicePixelRatio || 1, smal.matches ? 1.6 : 1.75) * factor; if (!nb || (nb === b && nh === h && nd === dpr)) return; b = nb; h = nh; dpr = nd; beeldNu = '';
    // past de taart in de kiezer niet onder de kop? Dan laat het doek iets later los
    const sb = schaal.getBoundingClientRect(), vb = verhaal.getBoundingClientRect(); extra = Math.max(0, Math.round(sb.top - vb.bottom + sb.height * 1.05 + KOP - h)); doek.style.setProperty('--extra', extra + 'px'); r.setPixelRatio(dpr); r.setSize(b, h, false); }
  function beeld(cx, cy, rad) { cam.fov = 2 * Math.atan(h / (2 * rad * AF)) * 180 / Math.PI; cam.aspect = b / h; cam.setViewOffset(b, h, b / 2 - cx, h / 2 - cy, b, h); cam.updateProjectionMatrix(); }

  function zet(dt) {
    const kalm = rustig.matches, vb = verhaal.getBoundingClientRect(), cb = canvas.getBoundingClientRect(), sb = schaal.getBoundingClientRect();
    const S = smal.matches, L = S && b > h * 1.3 && h < 521, doelP = klem(-vb.top / Math.max(1, vb.height - h), -.2, 1.1), k = kalm ? 1 : 1 - Math.exp(-dt * (S ? 17 : 9)), kz = kalm ? 1 : 1 - Math.exp(-dt * 5);
    p = p === null ? doelP : p + (doelP - p) * k; const q = klem(p);
    // landing: naar de vaste plek waar de kiezer straks onder schuift. Is hij er, dan laat het doek los en scrollt de taart met de pagina mee, zonder tekenen
    const na = klem((h - vb.bottom) / Math.max(1, h - KOP + extra) * 1.01); land += (glad(0, 1, na) - land) * (kalm ? 1 : 1 - Math.exp(-dt * 14));
    mx += (tx - mx) * kz; my += (ty - my) * kz;
    const uit = glad(.16, .52, q) * (1 - glad(.86, 1, q));
    // de plek van de taart in de hero komt uit de opmaak: dezelfde als die van het stilstaande beeld
    const ib = stil.getBoundingClientRect(), tb = toneel.getBoundingClientRect(), r0 = ib.width / 2.7, r1 = L ? h * .37 : S ? Math.min(b * .42, h * .29) : Math.min(b * .285, h * .45);
    const cx = mix(ib.left - tb.left + ib.width / 2, L ? b * .7 : S ? b * .5 : b * .625, uit), cy = mix(ib.top - tb.top + ib.height / 2, L ? h * .47 : S ? h * .56 : h * .5, uit), rad = mix(r0, r1, uit);
    beeld(mix(cx, sb.left + sb.width / 2 - cb.left, land), mix(cy, sb.top - vb.bottom + KOP - extra + sb.height / 2, land), mix(rad, sb.width * .485, land));
    // halve of hele taart
    const wilHalf = $('#m-halve').checked && land > .4 ? 1 : 0; half += (wilHalf - half) * kz;
    if (half > .02 || wilHalf) { const rond = Math.round(los / (2 * Math.PI)) * 2 * Math.PI; if (!sleep) { vaart = 0; los += (rond - los) * kz; } }
    if (!sleep) { los += vaart * dt; vaart *= Math.exp(-dt * 2.4); if (Math.abs(vaart) < .01) vaart = 0; }
    // komt de punt eruit, dan draait de taart terug naar zijn vaste stand: de punt ligt dan altijd vooraan
    const heel = Math.round(los / (2 * Math.PI)) * 2 * Math.PI, terugdraai = uit > 0 && land < .4 && !sleep; if (terugdraai) { vaart = 0; los += (heel - los) * kz; }
    const hoek = mix(mix(S ? .74 : .46, .5, uit), 1.13, Math.max(land, glad(.9, 1, q) * .25));
    kantel.rotation.set(hoek + my * .05, 0, 0); kantel.rotation.z = -mx * .02;
    draai.rotation.y = mix(mix(1.15, .1, glad(-.12, .42, p)), 0, Math.max(land, 0)) + los + mx * .07 * (1 - half);
    // de punt schuift naar voren en laat zijn snijkant zien
    held.position.set(0, 0, 0); held.quaternion.identity(); held.scale.setScalar(1);
    if (uit > 0) { const s1 = glad(0, .55, uit), s2 = glad(.25, 1, uit), terug = heel - draai.rotation.y;
      V.set(S ? 0 : -.12, H / 2 + .34, S ? 1.42 : 1.34).applyAxisAngle(W2.set(0, 1, 0), terug); V.lerpVectors(huis, V, s2); V.x += Math.sin(hm) * .3 * s1 * (1 - s2); V.z -= Math.cos(hm) * .3 * s1 * (1 - s2);
      E.set(-.36 * s2, (hm - 1.25) * s2, 0, 'XYZ'); Q.setFromEuler(E).premultiply(Q2.setFromAxisAngle(W2.set(0, 1, 0), terug * s2)); const sch = mix(1, S ? 1.12 : 1.22, s2);
      held.quaternion.copy(Q); held.scale.setScalar(sch); held.position.copy(huis).multiplyScalar(-sch).applyQuaternion(Q).add(V); }
    punten.forEach(o => { if (!o.userData.x) return; const i = o.userData.k - 5, kt = kalm ? 1 : 1 - Math.exp(-dt * (4.2 + i * .9)); kruim[i] += (wilHalf - kruim[i]) * kt; const w = kruim[i], m = o.userData.mid; o.visible = w < .97; o.position.set(Math.sin(m) * w * .75, w * .5, -Math.cos(m) * w * .75); o.scale.setScalar(Math.max(.001, 1 - w * w)); });
    lijn.opacity = glad(.5, 1, half); plekken.visible = half > .4; grond.material.opacity = mix(.5, .27, land);
    // aanwijzers blijven aan de punt vast
    const toon = uit > .93; doek.classList.toggle('open3d', toon); doek.classList.toggle('zweeft', na > 0 && na < .88); verhaal.dataset.deel = q < .12 ? '1' : uit > .7 || q > .6 ? '2' : '0';
    if (uit > .5) { scene.updateMatrixWorld(true); let onder = 0; labels.forEach(l => { const f = +l.dataset.f, a = hm - .302, g = +l.dataset.g; V.set(Math.sin(a) * f, g, -Math.cos(a) * f); held.localToWorld(V); V.project(cam); const y = (1 - V.y) / 2 * h; l.style.transform = `translate(${((V.x + 1) / 2 * b).toFixed(1)}px,${y.toFixed(1)}px)`;
      // op een telefoon staan de bijschriften onder elkaar, met altijd een regel ertussen
      if (S) { const lang = Math.max(h * (onder ? .17 : .12), onder ? onder + (L ? 26 : 34) - y : 0); l.style.setProperty('--h', lang.toFixed(1) + 'px', 'important'); onder = y + lang; } }); }
    // niets veranderd sinds het vorige beeld? Dan ook niets tekenen
    const nieuw = [q, p, land, half, los, mx, my, uit, cx, cy, rad, sb.left, sb.width, b, h, dpr, ...kruim].map(x => x.toFixed(4)).join(); if (nieuw !== beeldNu) { beeldNu = nieuw; r.render(scene, cam); }
    return Math.abs(doelP - p) > .0004 || Math.abs(glad(0, 1, na) - land) > .0006 || Math.abs(wilHalf - half) > .002 || kruim.some(w => Math.abs(w - wilHalf) > .002) || vaart || sleep || (terugdraai && Math.abs(heel - los) > .002) || Math.abs(tx - mx) + Math.abs(ty - my) > .003 || (half > .02 && Math.abs(los - Math.round(los / 6.28319) * 6.28319) > .002);
  }
  function lus(nu) { raf = 0; if (!zicht || dood || document.hidden) return; const ms = vorig ? nu - vorig : 16; vorig = nu; maat(); const door = zet(Math.min(ms / 1000, .05));
    // haalt het toestel het niet, dan iets minder scherp. Helpt dat niet (spaarstand), dan weer terug
    if (!klaarMeten && ms < 250) { som += ms; if (++tel === 20) { const gem = som / tel; som = tel = 0; if (vorigMs && gem > vorigMs * .9) { factor = Math.min(1, factor / .78); klaarMeten = true; } else if (gem > 21 && factor > .6) { vorigMs = gem; factor *= .78; } else vorigMs = 0; } }
    if (door) raf = requestAnimationFrame(lus); else vorig = 0; }
  const wek = () => { if (!raf && !dood) raf = requestAnimationFrame(lus); };

  canvas.addEventListener('webglcontextlost', e => { e.preventDefault(); dood = true; uitval(); });
  maat(); p = -1; await r.compileAsync(scene, cam).catch(() => {}); zet(1); punten.forEach(o => { o.visible = true; }); p = null; zet(1);
  if (!rustig.matches && scrollY < 40) vaart = -.55; // één klein zetje: hij leeft
  html.classList.add('is3d');
  addEventListener('scroll', wek, { passive: true }); addEventListener('resize', wek); document.addEventListener('visibilitychange', wek); document.querySelectorAll('input[name=maat]').forEach(i => i.addEventListener('change', wek)); rustig.addEventListener('change', wek);
  if (matchMedia('(hover:hover) and (pointer:fine)').matches && !rustig.matches) doek.addEventListener('pointermove', e => { tx = e.clientX / innerWidth * 2 - 1; ty = e.clientY / innerHeight * 2 - 1; wek(); }), doek.addEventListener('pointerleave', () => { tx = ty = 0; wek(); });
  // draaien: zijwaarts slepen draait, omhoog en omlaag blijft gewoon scrollen
  [schaal, toneel].forEach(el => { el.style.touchAction = 'pan-y'; let x0 = 0, t0 = 0, weg = 0;
    el.addEventListener('pointerdown', e => { if (e.button || e.target.closest('a,label')) return; sleep = e.pointerId; x0 = e.clientX; t0 = e.timeStamp; weg = 0; vaart = 0; });
    el.addEventListener('pointermove', e => { if (sleep !== e.pointerId) return; const dx = e.clientX - x0, d = dx / Math.max(160, el.clientWidth) * (el === schaal ? 3.4 : 5) * (half > .3 ? .3 : 1); weg += Math.abs(dx); if (weg > 6 && !el.hasPointerCapture(sleep)) el.setPointerCapture(sleep); los += d; vaart = mix(vaart, d / Math.max(.008, (e.timeStamp - t0) / 1000), .35); x0 = e.clientX; t0 = e.timeStamp; if (weg > 40) schaal.classList.add('gedraaid'); wek(); });
    ['pointerup', 'pointercancel'].forEach(n => el.addEventListener(n, e => { if (sleep !== e.pointerId) return; sleep = null; vaart = e.timeStamp - t0 > 90 ? 0 : klem(vaart, -7, 7); if (rustig.matches) vaart = 0; wek(); })); });
  new IntersectionObserver(([e]) => { zicht = e.isIntersecting; if (zicht) wek(); }, { rootMargin: '150px' }).observe(doek);
  if (location.search.includes('meet3d')) window.taart3d = { r, wek, los: v => { los = v; wek(); } };
}
start().catch(e => { console.warn('3D staat uit:', e && e.message); uitval(); });
