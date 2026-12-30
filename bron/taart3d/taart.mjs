// De Taartlab-appeltaart in 3D: tien losse punten, gemodelleerd in code, met de huid uit eigen foto's.
import { BufferGeometry, Float32BufferAttribute, Group, Mesh, MeshPhysicalMaterial, MeshStandardMaterial, TextureLoader, SRGBColorSpace, RepeatWrapping, ClampToEdgeWrapping, Color } from 'three';
import STRAAL from './straal.json';
export const H = .33;
const ROT = [-91, -89.5, -91, -92, -91.5, -89, 90.5, -125.5, -128, 161], PI = Math.PI, HALF = PI / 10 - .012;
const mix = (a, b, t) => a + (b - a) * t, glad = (a, b, x) => { const t = Math.min(1, Math.max(0, (x - a) / (b - a))); return t * t * (3 - 2 * t); };
const straal = d => { d = ((d % 360) + 360) % 360; const i = Math.floor(d); return mix(STRAAL[i], STRAAL[(i + 1) % 360], d - i); };
function geo(pos, uv, idx) { const g = new BufferGeometry(); g.setAttribute('position', new Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new Float32BufferAttribute(uv, 2)); g.setIndex(idx); g.computeVertexNormals(); return g; }
const laad = (u, kleur) => new TextureLoader().loadAsync(u).then(t => { if (kleur) t.colorSpace = SRGBColorSpace; t.anisotropy = 4; return t; });
export async function maakTaart(pad, licht) {
  const [huid, relief, korst, snede] = await Promise.all([laad(pad + 'taart-huid.webp', 1), laad(pad + 'taart-relief.webp'), laad(pad + 'taart-korst.webp', 1), laad(pad + 'taart-snede.webp', 1)]);
  korst.wrapS = RepeatWrapping;
  const c = document.createElement('canvas'); c.width = c.height = 512; const x = c.getContext('2d', { willReadFrequently: true }); x.drawImage(relief.image, 0, 0, 512, 512); const px = x.getImageData(0, 0, 512, 512).data;
  const hoogte = (u, v) => px[4 * (Math.min(511, Math.max(0, Math.round((1 - v) * 511))) * 512 + Math.min(511, Math.max(0, Math.round(u * 511))))] / 255;
  const mTop = new MeshPhysicalMaterial({ map: huid, bumpMap: relief, bumpScale: 2.2, roughnessMap: relief, roughness: 1.15, specularIntensity: .55, clearcoat: .06, clearcoatRoughness: .4, envMapIntensity: .6 });
  const mKorst = new MeshStandardMaterial({ map: korst, bumpMap: korst, bumpScale: 2.6, roughness: .85, envMapIntensity: .7, vertexColors: true });
  const mSnede = new MeshPhysicalMaterial({ map: snede, bumpMap: snede, bumpScale: 2.4, roughness: .55, clearcoat: .22, clearcoatRoughness: .5 });
  // telefoon: zelfde huid, maar zonder de laklaag die de grafische chip het meeste werk geeft
  if (licht) { mTop.clearcoat = 0; mSnede.clearcoat = 0; mTop.envMapIntensity = .66; mSnede.roughness = .5; }
  const mBodem = new MeshStandardMaterial({ color: new Color('#8a5428'), roughness: .9 });
  const taart = new Group(), punten = [];
  for (let k = 0; k < 10; k++) {
    const mid = PI / 10 + k * PI / 5, rot = ROT[k] * PI / 180, N = licht ? 40 : 56, M = licht ? 16 : 22, p = new Group();
    const uvv = (a, q) => { const b = a - rot; return [.5 + .4976 * q * Math.sin(b), .5 + .4976 * q * Math.cos(b)]; };
    const rand = a => straal((a - rot) * 180 / PI) * .985;
    const top = (a, f) => { const q = f * rand(a), [u, v] = uvv(a, q * (1 - .012 * f)); const wal = glad(.7, .9, f), rond = Math.sqrt(Math.max(0, 1 - Math.pow(glad(.93, 1, f), 2.2)));
      return { x: q * Math.sin(a), z: -q * Math.cos(a), y: (H * .86 + wal * .035 + (hoogte(u, v) - .5) * .075 * (1 - .4 * wal)) * mix(.8, 1, rond), u, v }; };
    // bovenkant
    let P = [], U = [], I = [];
    const F = i => Math.pow(i / N, .92);
    for (let i = 0; i <= N; i++) for (let j = 0; j <= M; j++) { const a = mid + mix(-HALF, HALF, j / M), t = top(a, F(i)); P.push(t.x, t.y, t.z); U.push(t.u, t.v); }
    for (let i = 0; i < N; i++) for (let j = 0; j < M; j++) { const a = i * (M + 1) + j, b = a + M + 1; I.push(a, a + 1, b, b, a + 1, b + 1); }
    p.add(new Mesh(geo(P, U, I), mTop));
    // korstrand, loopt onderaan iets naar binnen
    P = []; U = []; I = []; const C = [], K = 12;
    for (let i = 0; i <= K; i++) for (let j = 0; j <= M; j++) { const a = mid + mix(-HALF, HALF, j / M), t = top(a, 1), f = i / K, q = rand(a) * (1 + .016 * Math.sin(f * PI) - .075 * f * f), b = (a - rot) / PI;
      P.push(q * Math.sin(a), t.y * (1 - f), -q * Math.cos(a)); U.push(b, 1 - f * .96); const d = mix(1, .72, f * f); C.push(d, d * mix(1, .95, f), d * mix(1, .9, f)); }
    for (let i = 0; i < K; i++) for (let j = 0; j < M; j++) { const a = i * (M + 1) + j, b = a + M + 1; I.push(a, a + 1, b, b, a + 1, b + 1); }
    const gk = geo(P, U, I); gk.setAttribute('color', new Float32BufferAttribute(C, 3)); p.add(new Mesh(gk, mKorst));
    // twee snijvlakken
    for (const kant of [-1, 1]) { P = []; U = []; I = []; const a = mid + kant * HALF, L = 10;
      for (let i = 0; i <= N; i++) { const f = F(i), t = top(a, f); for (let j = 0; j <= L; j++) { const g = j / L, q = f * rand(a) * (1 - .075 * (1 - g) * (1 - g) * f); P.push(q * Math.sin(a), t.y * g, -q * Math.cos(a)); U.push(f, g); } }
      for (let i = 0; i < N; i++) for (let j = 0; j < L; j++) { const o = i * (L + 1) + j, b = o + L + 1; kant < 0 ? I.push(o, o + 1, b, b, o + 1, b + 1) : I.push(o, b, o + 1, b, b + 1, o + 1); }
      p.add(new Mesh(geo(P, U, I), mSnede)); }
    // bodem
    P = [0, 0, 0]; U = [0, 0]; I = []; for (let j = 0; j <= M; j++) { const a = mid + mix(-HALF, HALF, j / M), q = rand(a) * .925; P.push(q * Math.sin(a), 0, -q * Math.cos(a)); U.push(0, 0); if (j) I.push(0, j, j + 1); }
    p.add(new Mesh(geo(P, U, I), mBodem));
    p.userData = { mid, k, x: k > 4 }; p.children.forEach(m => { m.castShadow = m.receiveShadow = true; });
    punten.push(p); taart.add(p);
  }
  return { taart, punten };
}
