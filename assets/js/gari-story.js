/* IQP Farms · "From cassava to gari", the 3D story on the homepage.
   One low-poly world (same three.js r187 bundle as Farm World, served from our own server) with a station for each stage
   of gari making. The page's slider calls go(i) and the camera glides to that station.
   Stages follow IITA's "Producing gari from cassava: an illustrated guide for smallholder cassava processors" (2012).
   Usage:  const story = await (await import('/assets/js/gari-story.js')).mount(hostElement, { reducedMotion, quality });
           story.go(3); story.setPaused(true); story.destroy();                                                         */
import * as THREE from '/world/vendor/three-r187.min.js';

export const STATIONS = ['farm', 'intake', 'wash-peel', 'grate', 'ferment', 'press', 'break', 'fry', 'sieve-pack', 'market'];

// ── colours (muted, warm, like an illustrated diorama) ───────────────────────────────
const C = {
  grass: 0x86a65b, grassDark: 0x6f9149, sand: 0xd8c39a, dirt: 0xb9915e, road: 0xc8a676, ridge: 0x9b7448,
  leaf: 0x4f8f3a, leafLight: 0x6aa84a, stem: 0x8f6a45, root: 0x7a4b2a, rootPeeled: 0xf1e6cf, peel: 0x6b4026,
  wall: 0xebe4d8, wallShade: 0xd9d0c1, roof: 0x8c979b, roofDark: 0x6f7a7e, wood: 0x9a6b43, woodDark: 0x6d4a2e,
  steel: 0xa9b1b6, steelDark: 0x6c757a, water: 0x6fb1d6, mash: 0xf4eedf, gari: 0xf0e2bd, gariYellow: 0xe9c25a,
  sack: 0xf2efe6, iqp: 0x12633a, gold: 0xe0a526, red: 0xb5432f, brick: 0xa4553a, ash: 0x55504a,
  skin: 0x6b4a32, skin2: 0x5a3c28, shirt1: 0x2f6f9f, shirt2: 0xc0563a, shirt3: 0x7a5aa0, shirt4: 0xe0a526, wrap1: 0x2a7a5a,
  trunk: 0x6b4a2e, tree: 0x3f7f35, tree2: 0x5a9a3f, tarp: 0x2f6f9f, mat: 0xc9a86a,
};

// Small seeded random so the scene looks the same for everyone.
function rng(seed) { let s = seed >>> 0; return () => ((s = (s * 1664525 + 1013904223) >>> 0) / 4294967296); }

// ── static geometry is merged into ONE mesh with vertex colours (very few draw calls) ─
class Batch {
  constructor() { this.pos = []; this.nor = []; this.col = []; }
  add(geo, color, m) {
    const g = geo.index ? geo.toNonIndexed() : geo.clone();
    g.applyMatrix4(m); g.computeVertexNormals();
    const p = g.attributes.position.array, n = g.attributes.normal.array, c = new THREE.Color(color);
    for (let i = 0; i < p.length; i += 3) { this.pos.push(p[i], p[i + 1], p[i + 2]); this.nor.push(n[i], n[i + 1], n[i + 2]); this.col.push(c.r, c.g, c.b); }
    g.dispose();
  }
  mesh(mat) {
    const g = new THREE.BufferGeometry();
    g.setAttribute('position', new THREE.Float32BufferAttribute(this.pos, 3));
    g.setAttribute('normal', new THREE.Float32BufferAttribute(this.nor, 3));
    g.setAttribute('color', new THREE.Float32BufferAttribute(this.col, 3));
    g.computeBoundingSphere();
    const m = new THREE.Mesh(g, mat); m.castShadow = true; m.receiveShadow = true; return m;
  }
}
const M4 = new THREE.Matrix4(), Q = new THREE.Quaternion(), E = new THREE.Euler(), V3 = new THREE.Vector3(), S3 = new THREE.Vector3();
function mat(x, y, z, rx = 0, ry = 0, rz = 0, sx = 1, sy = 1, sz = 1) { return M4.clone().compose(V3.set(x, y, z), Q.setFromEuler(E.set(rx, ry, rz)), S3.set(sx, sy, sz)); }
// Geometry cache: one of each shape, scaled by matrices.
const G = {
  box: new THREE.BoxGeometry(1, 1, 1),
  cyl6: new THREE.CylinderGeometry(0.5, 0.5, 1, 6), cyl10: new THREE.CylinderGeometry(0.5, 0.5, 1, 10), cyl16: new THREE.CylinderGeometry(0.5, 0.5, 1, 16),
  cone6: new THREE.ConeGeometry(0.5, 1, 6), cone8: new THREE.ConeGeometry(0.5, 1, 8),
  ico0: new THREE.IcosahedronGeometry(0.5, 0), ico1: new THREE.IcosahedronGeometry(0.5, 1),
  frustum: new THREE.CylinderGeometry(0.5, 0.32, 1, 12), dish: new THREE.CylinderGeometry(0.5, 0.42, 1, 18),
  leaf: (() => { const g = new THREE.SphereGeometry(0.5, 6, 4); g.scale(0.22, 0.05, 1); g.translate(0, 0, 0.5); return g; })(),
  root: (() => { const g = new THREE.CapsuleGeometry(0.5, 2.2, 3, 7); g.rotateZ(Math.PI / 2); return g; })(),
};

export async function mount(host, opts = {}) {
  const reduced = !!opts.reducedMotion;
  const phone = Math.min(innerWidth, innerHeight) < 700;
  const quality = opts.quality || (phone ? 'medium' : 'high');
  const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false, powerPreference: 'high-performance', preserveDrawingBuffer: !!opts.stills });
  renderer.setPixelRatio(Math.min(devicePixelRatio || 1, quality === 'high' ? 2 : 1.5));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping; renderer.toneMappingExposure = 1.05;
  renderer.shadowMap.enabled = true; renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  renderer.domElement.setAttribute('aria-hidden', 'true');
  renderer.domElement.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;display:block';
  host.appendChild(renderer.domElement);

  const scene = new THREE.Scene();
  const sky = new THREE.Color(0xdfe7de); scene.background = sky; scene.fog = new THREE.Fog(sky, 70, 190);
  const camera = new THREE.PerspectiveCamera(30, 1, 0.5, 400);

  // Light: soft sky fill + one warm sun whose shadow box follows the camera's target.
  scene.add(new THREE.HemisphereLight(0xfdf6e6, 0x6b7a55, 1.25));
  const sun = new THREE.DirectionalLight(0xfff1d8, 2.4);
  sun.castShadow = true; sun.shadow.mapSize.set(quality === 'high' ? 2048 : 1024, quality === 'high' ? 2048 : 1024);
  Object.assign(sun.shadow.camera, { left: -34, right: 34, top: 34, bottom: -34, near: 1, far: 140 }); sun.shadow.bias = -0.0004; sun.shadow.normalBias = 0.03;
  scene.add(sun, sun.target);

  const solid = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.86, metalness: 0.02, flatShading: true });
  const B = new Batch();
  const anim = [];          // per-frame functions (t, dt)
  const rand = rng(20261214);
  const add = (geo, color, x, y, z, sx, sy, sz, rx = 0, ry = 0, rz = 0) => B.add(geo, color, mat(x, y, z, rx, ry, rz, sx, sy, sz));
  const box = (c, x, y, z, w, h, d, ry = 0) => add(G.box, c, x, y + h / 2, z, w, h, d, 0, ry);
  const meshOf = (geo, color, o = {}) => { const m = new THREE.Mesh(geo, new THREE.MeshStandardMaterial({ color, roughness: o.rough ?? 0.8, metalness: o.metal ?? 0.05, flatShading: true, emissive: o.emissive ?? 0x000000, emissiveIntensity: o.ei ?? 0, transparent: !!o.opacity, opacity: o.opacity ?? 1 })); m.castShadow = !o.noShadow; m.receiveShadow = true; return m; };

  // ── where the stations stand: the farm, eight machine stations inside one hall, then the market ──
  const ST = [[-130, 2], [-78, 0], [-56, 0], [-34, 0], [-12, 0], [10, 0], [32, 0], [54, 0], [76, 0], [120, 0]].map(([x, z]) => new THREE.Vector3(x, 0, z));
  const road = new THREE.CatmullRomCurve3([[-175, 11], [-130, 11], [-110, 15], [-92, 17], [0, 17.5], [90, 17], [106, 12], [120, 9], [175, 9]].map(([x, z]) => new THREE.Vector3(x, 0, z)));
  const roadSamples = road.getSpacedPoints(400);
  const distToRoad = (x, z) => { let d = 1e9; for (const p of roadSamples) { const dx = p.x - x, dz = p.z - z; const q = dx * dx + dz * dz; if (q < d) d = q; } return Math.sqrt(d); };

  // ── ground: fields at the farm end, a swept yard around the factory ─
  {
    const W = 340, D = 150, g = new THREE.PlaneGeometry(W, D, 340, 150); g.rotateX(-Math.PI / 2);
    const p = g.attributes.position, col = [], cG = new THREE.Color(C.grass), cG2 = new THREE.Color(C.grassDark), cS = new THREE.Color(C.sand), cR = new THREE.Color(C.road), cD = new THREE.Color(C.dirt), tmp = new THREE.Color();
    for (let i = 0; i < p.count; i++) {
      const x = p.getX(i), z = p.getZ(i);
      const n = Math.sin(x * 0.11) * Math.cos(z * 0.13) + Math.sin(x * 0.031 + z * 0.05) * 1.4;
      const yard = THREE.MathUtils.smoothstep(x, -104, -96) * (1 - THREE.MathUtils.smoothstep(x, 94, 102)) * (1 - THREE.MathUtils.smoothstep(Math.abs(z), 20, 26));
      const r = distToRoad(x, z), onRoad = 1 - THREE.MathUtils.smoothstep(r, 2.0, 3.0);
      tmp.copy(cG).lerp(cG2, 0.5 + n * 0.25).lerp(cS, yard * 0.92);
      if (x < -106 && x > -158 && Math.abs(z) < 20) tmp.lerp(cD, 0.55);   // farm soil
      p.setY(i, (yard > 0.5 || onRoad > 0.3) ? 0 : Math.max(0, n * 0.35 + (Math.abs(z) > 40 ? (Math.abs(z) - 40) * 0.06 : 0)));
      col.push(tmp.r, tmp.g, tmp.b);
    }
    g.setAttribute('color', new THREE.Float32BufferAttribute(col, 3)); g.computeVertexNormals();
    const ground = new THREE.Mesh(g, new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 1, flatShading: true }));
    ground.receiveShadow = true; scene.add(ground);
    // the road: a ribbon with darker edges, laid just above the ground
    const pts = road.getSpacedPoints(600), rp = [], rc = [], ri = [], cMid = new THREE.Color(C.road), cEdge = new THREE.Color(0xa88a5e);
    for (let i = 0; i < pts.length; i++) {
      const a = pts[Math.max(0, i - 1)], b = pts[Math.min(pts.length - 1, i + 1)], dx = b.x - a.x, dz = b.z - a.z, l = Math.hypot(dx, dz) || 1, nx = -dz / l, nz = dx / l;
      for (const [o, cc] of [[-2.4, cEdge], [-1.9, cMid], [1.9, cMid], [2.4, cEdge]]) { rp.push(pts[i].x + nx * o, 0.04, pts[i].z + nz * o); rc.push(cc.r, cc.g, cc.b); }
      if (i) { const q = (i - 1) * 4, w = i * 4; for (let k = 0; k < 3; k++) ri.push(q + k, w + k, q + k + 1, q + k + 1, w + k, w + k + 1); }
    }
    const rg = new THREE.BufferGeometry(); rg.setAttribute('position', new THREE.Float32BufferAttribute(rp, 3)); rg.setAttribute('color', new THREE.Float32BufferAttribute(rc, 3)); rg.setIndex(ri); rg.computeVertexNormals();
    const roadMesh = new THREE.Mesh(rg, new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 1, polygonOffset: true, polygonOffsetFactor: -2 })); roadMesh.receiveShadow = true; scene.add(roadMesh);
  }

  // ── people (static, simple and friendly) ──────────────────────────────────────────
  const person = (x, z, ry, shirt, o = {}) => {
    const s = o.s || 1, sit = !!o.sit, y0 = sit ? 0.55 : 0;
    if (sit) { box(C.wood, x, 0, z, 0.8 * s, 0.5 * s, 0.8 * s, ry); }
    if (o.wrap) add(G.cone8, o.wrap, x, y0 + 0.55 * s, z, 0.9 * s, 1.1 * s, 0.9 * s, 0, ry);
    else { add(G.box, 0x3a3f4a, x - Math.cos(ry) * 0.16 * s, y0 + 0.45 * s, z + Math.sin(ry) * 0.16 * s, 0.22 * s, 0.9 * s, 0.25 * s, 0, ry); add(G.box, 0x3a3f4a, x + Math.cos(ry) * 0.16 * s, y0 + 0.45 * s, z - Math.sin(ry) * 0.16 * s, 0.22 * s, 0.9 * s, 0.25 * s, 0, ry); }
    add(G.cyl10, shirt, x, y0 + 1.25 * s, z, 0.62 * s, 0.75 * s, 0.45 * s, 0, ry);
    add(G.ico1, o.skin || C.skin, x, y0 + 1.86 * s, z, 0.42 * s, 0.46 * s, 0.42 * s);
    if (o.tie) add(G.ico1, o.tie, x, y0 + 2.0 * s, z, 0.48 * s, 0.26 * s, 0.48 * s);
    else if (o.hat) { add(G.cyl16, o.hat, x, y0 + 2.05 * s, z, 0.9 * s, 0.05 * s, 0.9 * s); add(G.cyl10, o.hat, x, y0 + 2.15 * s, z, 0.42 * s, 0.22 * s, 0.42 * s); }
  };
  // A moving person (arms or whole body animated) as a small group.
  const mover = (x, z, ry, shirt, o = {}) => {
    const g = new THREE.Group(); g.position.set(x, 0, z); g.rotation.y = ry;
    const body = meshOf(G.cyl10, shirt); body.scale.set(0.62, 0.75, 0.45); body.position.y = 1.25;
    const head = meshOf(G.ico1, o.skin || C.skin); head.scale.set(0.42, 0.46, 0.42); head.position.y = 1.86;
    const legs = o.wrap ? meshOf(G.cone8, o.wrap) : meshOf(G.box, 0x3a3f4a);
    if (o.wrap) { legs.scale.set(0.9, 1.1, 0.9); legs.position.y = 0.55; } else { legs.scale.set(0.5, 0.9, 0.25); legs.position.y = 0.45; }
    g.add(body, head, legs);
    if (o.tie) { const t = meshOf(G.ico1, o.tie); t.scale.set(0.48, 0.26, 0.48); t.position.y = 2.0; g.add(t); }
    const arm = new THREE.Group(); arm.position.set(0, 1.5, 0.18); g.add(arm);
    const a = meshOf(G.box, o.skin || C.skin); a.scale.set(0.14, 0.14, 0.8); a.position.z = 0.38; arm.add(a);
    scene.add(g); return { g, arm };
  };

  // ── trees around the edges ────────────────────────────────────────────────────────
  const tree = (x, z, s = 1, kind = 0) => {
    add(G.cyl6, C.trunk, x, 1.4 * s, z, 0.35 * s, 2.8 * s, 0.35 * s);
    const c = kind ? C.tree2 : C.tree;
    add(G.ico0, c, x, 3.6 * s, z, 3.2 * s, 2.6 * s, 3.2 * s, 0, rand() * 3);
    add(G.ico0, kind ? C.tree : C.tree2, x + 0.9 * s, 4.4 * s, z - 0.4 * s, 2.2 * s, 1.8 * s, 2.2 * s, 0, rand() * 3);
  };
  for (let i = 0; i < 70; i++) {
    const x = -160 + rand() * 320, z = (rand() < 0.5 ? -1 : 1) * (24 + rand() * 40);
    if (distToRoad(x, z) < 6 || (x > -102 && x < 100 && Math.abs(z) < 28)) continue;
    tree(x, z, 0.8 + rand() * 0.7, rand() < 0.4 ? 1 : 0);
  }
  // Palm-ish tall trees near the farm for local character
  for (const [x, z] of [[-140, -16], [-128, 20], [-96, -22]]) { add(G.cyl6, C.trunk, x, 4, z, 0.4, 8, 0.4, 0.08, 0, 0.06); for (let k = 0; k < 7; k++) add(G.leaf, C.leaf, x + 0.3, 8, z, 6, 6, 3.2, -0.35, k * 0.9, 0); }

  // ── a shed: posts + corrugated roof, reused by several stations ───────────────────
  const shed = (x, z, w, d, h = 3.6, ry = 0) => {
    const c = Math.cos(ry), s = Math.sin(ry);
    for (const [px, pz] of [[-w / 2, -d / 2], [w / 2, -d / 2], [-w / 2, d / 2], [w / 2, d / 2]]) add(G.box, C.woodDark, x + px * c + pz * s, h / 2, z - px * s + pz * c, 0.3, h, 0.3);
    // Lean-to roof over the back half only: from the camera you see under it, as in a cut-away model.
    const rd = d * 0.55 + 0.8, rz = -d / 2 - 0.6 + rd / 2;
    for (let k = 0; k < Math.round(w / 0.8); k++) {
      const off = -w / 2 + 0.4 + k * 0.8;
      add(G.box, k % 2 ? C.roof : C.roofDark, x + off * c + rz * s, h + 0.35, z - off * s + rz * c, 0.82, 0.08, rd, 0.16, ry);
    }
    add(G.box, C.woodDark, x + rz * s * 0 , h + 0.05, z + (rz + rd / 2 - 0.2) * c, w + 0.3, 0.22, 0.22, 0, ry);   // front beam
  };
  const sack = (x, z, y = 0, ry = 0, band = C.iqp, s = 1) => { add(G.cyl10, C.sack, x, y + 0.55 * s, z, 0.9 * s, 1.1 * s, 0.7 * s, 0, ry); add(G.cyl10, band, x, y + 0.62 * s, z, 0.92 * s, 0.18 * s, 0.72 * s, 0, ry); add(G.cone8, C.sack, x, y + 1.18 * s, z, 0.35 * s, 0.3 * s, 0.3 * s, 0, ry); };
  const rootAt = (x, y, z, ry, c = C.root, s = 1, rz = 0) => add(G.root, c, x, y + 0.18 * s, z, 0.32 * s, 0.32 * s, 0.32 * s, 0, ry, rz);
  const sign = (x, z, ry = 0) => { add(G.box, C.woodDark, x, 0.8, z, 0.15, 1.6, 0.15, 0, ry); add(G.box, C.iqp, x, 1.75, z, 1.6, 0.7, 0.1, 0, ry); };

  // ═══ 0 · FARM: cassava rows ready to harvest, people lifting roots ═══════════════════
  {
    const o = ST[0];
    for (let r = 0; r < 7; r++) for (let k = 0; k < 9; k++) {
      const x = o.x - 14 + k * 3.1 + (r % 2) * 1.2, z = o.z - 10 + r * 2.7;
      if (x > o.x + 5 && z > o.z - 2) continue;           // harvested patch
      add(G.cone6, C.ridge, x, 0.25, z, 1.6, 0.5, 1.6);
      const h = 2.0 + rand() * 1.0;
      for (let st = 0; st < 3; st++) add(G.cyl6, C.stem, x + (st - 1) * 0.22, h / 2 + 0.3, z + (rand() - 0.5) * 0.2, 0.11, h, 0.11, (rand() - 0.5) * 0.25, 0, (st - 1) * 0.18);
      // three leaf clusters per plant, each a hand of 7 narrow lobes (cassava's palmate leaf)
      for (let cl = 0; cl < 3; cl++) {
        const cx = x + (cl - 1) * 0.45 + (rand() - 0.5) * 0.3, cz = z + (rand() - 0.5) * 0.6, cy = h + 0.1 + rand() * 0.5;
        const tone = [C.leaf, C.leafLight, 0x5f9a42][(cl + r + k) % 3];
        for (let lf = 0; lf < 7; lf++) { const a = lf / 7 * Math.PI * 2 + rand() * 0.4; add(G.leaf, tone, cx, cy, cz, 1.35, 1.6, 1.15, -0.28 - rand() * 0.25, a, 0); }
      }
    }
    // harvested patch: open mounds, roots on the ground, a heap and baskets
    for (let k = 0; k < 8; k++) { const x = o.x + 6 + (k % 4) * 2.3, z = o.z + (k > 3 ? 3 : 0.5); add(G.cone6, C.dirt, x, 0.18, z, 1.7, 0.36, 1.7); for (let j = 0; j < 3; j++) rootAt(x + (j - 1) * 0.4, 0.2, z + 0.6, rand() * 3, C.root, 0.9, 0.2); }
    for (let k = 0; k < 26; k++) rootAt(o.x + 15 + rand() * 2.4, 0.1 + Math.floor(k / 9) * 0.35, o.z + 5 + rand() * 2.2, rand() * 3);
    for (const bx of [o.x + 12, o.x + 13.6]) { add(G.frustum, C.wood, bx, 0.45, o.z + 7.8, 1.4, 0.9, 1.4); for (let j = 0; j < 4; j++) rootAt(bx + (rand() - 0.5) * 0.6, 0.85, o.z + 7.8 + (rand() - 0.5) * 0.5, rand() * 3, C.root, 0.8); }
    person(o.x + 9, o.z + 4.5, 2.4, C.shirt1, { hat: 0xcaa25a });
    person(o.x + 13, o.z + 2.3, -0.8, C.shirt2, { wrap: C.wrap1, tie: C.shirt4, skin: C.skin2 });
    const lifter = mover(o.x + 8, o.z + 1.2, 1.2, C.shirt4, { hat: 0xcaa25a });
    anim.push((t) => { lifter.arm.rotation.x = -0.9 + Math.sin(t * 2.2) * 0.6; });
    sign(o.x + 18, o.z + 9.5, -0.4);
  }

  // ═══ THE FACTORY (stations 1–8): one cut-away hall, machines in the order of a typical gari line ═══
  const F = { x0: -93, x1: 91, zb: -11.5, zf: 11.5, blue: 0x2f6fc2, blueDark: 0x24569a, floor: 0xc9cdd0, ss: 0xd4d9dc, ssDark: 0x9aa3a8 };
  const items = [];   // moving product on belts and through machines: { mesh (InstancedMesh), update(t) }
  // A belt conveyor from a to b (static frame merged; product moves along it as one instanced mesh).
  const belt = (a, b, w, o = {}) => {
    const d = new THREE.Vector3().subVectors(b, a), L = d.length(), pitch = Math.asin(d.y / L);
    const yawR = Math.atan2(-d.z, d.x), m = (x, y, z, sx, sy, sz) => mat(x, y, z, 0, yawR, pitch, sx, sy, sz);
    const c = a.clone().add(b).multiplyScalar(0.5);
    B.add(G.box, o.beltColor ?? 0x2d3033, m(c.x, c.y, c.z, L, 0.12, w));
    const side = new THREE.Vector3(-Math.sin(yawR), 0, -Math.cos(yawR));   // horizontal, across the belt
    for (const s of [-1, 1]) { const p = c.clone().addScaledVector(side, s * (w / 2 + 0.08)); B.add(G.box, o.frame ?? F.blue, m(p.x, p.y + 0.1, p.z, L, 0.28, 0.14)); }
    const legs = Math.max(2, Math.round(L / 3));
    for (let k = 0; k <= legs; k++) { const p = a.clone().lerp(b, k / legs); if (p.y < 0.7) continue; for (const s of [-1, 1]) { const q = p.clone().addScaledVector(side, s * (w / 2)); add(G.box, o.frame ?? F.blue, q.x, (q.y - 0.1) / 2, q.z, 0.14, q.y - 0.1, 0.14); } }
    if (!o.item) return;
    const n = o.n ?? Math.round(L * 1.4), im = new THREE.InstancedMesh(o.item.geo, new THREE.MeshStandardMaterial({ color: o.item.color, roughness: 0.8, flatShading: true }), n);
    im.castShadow = true; im.receiveShadow = true; scene.add(im);
    const r = rng(n * 31 + Math.round(a.x)), seeds = Array.from({ length: n }, () => [r(), (r() - 0.5) * w * 0.7, r() * 3]);
    const q = new THREE.Quaternion(), e = new THREE.Euler(), p = new THREE.Vector3(), s = new THREE.Vector3().setScalar(o.item.s ?? 0.28), mm = new THREE.Matrix4();
    items.push((t) => {
      for (let i = 0; i < n; i++) {
        const [u, off, spin] = seeds[i], k = (u + t * (o.speed ?? 0.12) * (6 / L)) % 1;
        p.copy(a).lerp(b, k).addScaledVector(side, off); p.y += 0.2 + (o.item.lift ?? 0);
        q.setFromEuler(e.set(0, yawR + spin, pitch)); mm.compose(p, q, s); im.setMatrixAt(i, mm);
      }
      im.instanceMatrix.needsUpdate = true;
    });
  };
  const platform = (x, z, w, d, h, c = F.blue) => {   // steel deck on legs, with a grating top
    for (const [px, pz] of [[-w / 2, -d / 2], [w / 2, -d / 2], [-w / 2, d / 2], [w / 2, d / 2]]) add(G.box, c, x + px * 0.92, h / 2, z + pz * 0.92, 0.18, h, 0.18);
    add(G.box, 0x8f989e, x, h, z, w, 0.12, d); for (const s of [-1, 1]) add(G.box, c, x, h + 0.02, z + s * d / 2, w, 0.2, 0.12);
  };
  const motor = (x, y, z, ry = 0) => { add(G.cyl10, F.blue, x, y, z, 0.8, 1.1, 0.8, 0, ry, Math.PI / 2); add(G.box, F.blueDark, x, y - 0.45, z, 1.0, 0.18, 0.7, 0, ry); };
  const worker = (x, z, ry, k = 0) => person(x, z, ry, [0x2f5f9a, 0x2f6f9f, 0x3a6d8c][k % 3], { hat: 0xf2f2f2, skin: k % 2 ? C.skin2 : C.skin });
  const spinGroup = (x, y, z, ry = 0) => { const outer = new THREE.Group(); outer.position.set(x, y, z); outer.rotation.y = ry; const inner = new THREE.Group(); outer.add(inner); scene.add(outer); return inner; };
  const ST1 = (i) => ST[i];

  // the hall: floor, a tall back wall with windows and a blue band, a low front kerb so the camera sees in
  {
    box(F.floor, (F.x0 + F.x1) / 2, 0, 0, F.x1 - F.x0, 0.22, F.zf - F.zb);
    for (let x = F.x0; x < F.x1; x += 4) {
      box(0x9fb0bb, x + 2, 0, F.zb, 4, 1.4, 0.5);                       // stone-coloured base
      box(0xeef0ee, x + 2, 1.4, F.zb, 4, 6.4, 0.5);                     // white wall
      add(G.box, F.blue, x + 2, 6.0, F.zb + 0.3, 4, 0.35, 0.1);          // blue band
      add(G.box, 0x8fb7c9, x + 2, 3.7, F.zb + 0.28, 2.6, 1.8, 0.06);     // window
      for (let k = 0; k < 4; k++) add(G.box, 0xe9ecee, x + 1.36 + k * 0.43, 3.7, F.zb + 0.32, 0.05, 1.8, 0.04);
      if (Math.abs(x + 2 + 84) > 4) box(0xb9c2c8, x + 2, 0, F.zf, 4, 0.6, 0.4);   // low front kerb; gap at the intake door
    }
    for (let z = F.zb; z < F.zf; z += 4) {
      box(0x9fb0bb, F.x0, 0, z + 2, 0.5, 1.4, 4); box(0xeef0ee, F.x0, 1.4, z + 2, 0.5, 6.4, 4); add(G.box, F.blue, F.x0 + 0.3, 6.0, z + 2, 0.1, 0.35, 4);
      box(0xb9c2c8, F.x1, 0, z + 2, 0.4, 0.6, 4);
    }
    for (let x = F.x0 + 11; x < F.x1; x += 11) add(G.box, F.blueDark, x, 3.9, F.zb + 0.5, 0.5, 7.8, 0.5);   // steel columns
    add(G.box, F.blueDark, (F.x0 + F.x1) / 2, 7.9, F.zb + 0.5, F.x1 - F.x0, 0.45, 0.6);                  // top beam
    // an IQP sign over the intake door
    add(G.box, C.iqp, -84, 2.2, F.zf + 0.3, 6, 1.1, 0.2);
  }

  // ═══ 1 · INTAKE: roots arrive, a belt lifts them into a turning drum sieve that shakes off soil ═══
  let truck;
  {
    truck = new THREE.Group();
    const body = meshOf(G.box, 0xe6e9eb); body.scale.set(5.2, 1.1, 2.3); body.position.y = 1.1; truck.add(body);
    const cab = meshOf(G.box, C.iqp); cab.scale.set(1.8, 1.4, 2.2); cab.position.set(1.7, 2.3, 0); truck.add(cab);
    const glass = meshOf(G.box, 0x9fc3d6, { metal: 0.3, rough: 0.2 }); glass.scale.set(0.1, 0.8, 1.9); glass.position.set(2.62, 2.5, 0); truck.add(glass);
    for (const [wx, wz] of [[-1.6, 1.15], [-1.6, -1.15], [1.6, 1.15], [1.6, -1.15]]) { const w = meshOf(G.cyl16, 0x2b2b2b); w.scale.set(1.0, 0.45, 1.0); w.rotation.x = Math.PI / 2; w.position.set(wx, 0.5, wz); truck.add(w); }
    const load = new THREE.Group(); load.position.set(-0.9, 1.75, 0);
    const lr = rng(7); for (let k = 0; k < 26; k++) { const r = meshOf(G.root, C.root); r.scale.setScalar(0.3); r.position.set((lr() - 0.5) * 2.8, lr() * 0.6, (lr() - 0.5) * 1.7); r.rotation.y = lr() * 3; load.add(r); }
    truck.add(load); scene.add(truck);
    const u0 = 0.2, u1 = 0.245;
    anim.push((t) => {
      const k = (Math.sin(t * 0.32) * 0.5 + 0.5), u = u0 + (u1 - u0) * k;
      const p = road.getPointAt(u), q = road.getPointAt(Math.min(1, u + 0.002));
      truck.position.set(p.x, 0, p.z); truck.rotation.y = Math.atan2(-(q.z - p.z), q.x - p.x) + (Math.cos(t * 0.32) < 0 ? Math.PI : 0);
    });
    const o = ST1(1);
    // receiving hopper with roots, then the incline belt
    box(F.ss, o.x - 9, 0, o.z + 5, 3.4, 1.4, 3); for (let k = 0; k < 22; k++) rootAt(o.x - 10.3 + rand() * 2.6, 1.2 + rand() * 0.4, o.z + 3.8 + rand() * 2.4, rand() * 3);
    belt(new THREE.Vector3(o.x - 8, 1.3, o.z + 3.4), new THREE.Vector3(o.x - 2.6, 3.8, o.z), 1.2, { item: { geo: G.root, color: C.root, s: 0.27 }, n: 12 });
    // drum sieve on a stand: a turning mesh drum, slightly tilted
    for (const lx of [-2.6, 2.6]) for (const lz of [-1, 1]) add(G.box, F.blue, o.x + lx, 1.8, o.z + lz, 0.18, 3.6, 0.18);
    const drumG = spinGroup(o.x, 3.9, o.z); drumG.parent.rotation.z = -0.06;
    const outer = new THREE.Group(); outer.rotation.z = Math.PI / 2; drumG.add(outer);
    const drum = meshOf(G.cyl16, 0xbfc7cc, { metal: 0.5, rough: 0.45 }); drum.scale.set(2.2, 6, 2.2); outer.add(drum);
    for (let k = 0; k < 5; k++) { const ring = meshOf(G.cyl16, F.ssDark, { metal: 0.6 }); ring.scale.set(2.36, 0.16, 2.36); ring.position.y = -2.6 + k * 1.3; outer.add(ring); }
    for (let k = 0; k < 6; k++) { const bar = meshOf(G.box, F.ssDark); bar.scale.set(0.08, 6, 0.08); const a = k / 6 * Math.PI * 2; bar.position.set(Math.cos(a) * 1.12, 0, Math.sin(a) * 1.12); outer.add(bar); }
    motor(o.x + 3.6, 2.4, o.z + 1.4);
    anim.push((t) => { drumG.rotation.x = t * 1.6; });
    // soil falling out under the drum
    for (let k = 0; k < 18; k++) add(G.ico0, 0x8b6a45, o.x - 1.5 + rand() * 3, 0.25, o.z + (rand() - 0.5) * 1.4, 0.35, 0.18, 0.35, rand() * 3, rand() * 3, 0);
    worker(o.x - 6, o.z + 7, 2.6, 0);
  }

  // ═══ 2 · WASH & PEEL: a paddle washer, then a peeling machine with brush rollers ═══
  {
    const o = ST1(2);
    belt(new THREE.Vector3(o.x - 18, 3.0, o.z), new THREE.Vector3(o.x - 8.5, 1.9, o.z), 1.1, { item: { geo: G.root, color: 0x8a5a36, s: 0.27 }, n: 12 });
    // paddle washer: an open steel trough with water and a turning shaft of paddles
    const wx = o.x - 5;
    box(F.ss, wx, 0.25, o.z, 6.5, 0.15, 2.2); for (const s of [-1, 1]) box(F.ss, wx, 0.25, o.z + s * 1.1, 6.5, 1.6, 0.12); for (const s of [-1, 1]) box(F.ss, wx + s * 3.25, 0.25, o.z, 0.12, 1.6, 2.2);
    for (const lx of [-2.8, 2.8]) for (const lz of [-0.9, 0.9]) add(G.box, F.blue, wx + lx, 0.15, o.z + lz, 0.2, 0.3, 0.2);
    const water = meshOf(G.box, C.water, { rough: 0.15, metal: 0.1, opacity: 0.8, noShadow: true }); water.scale.set(6.3, 0.05, 2.0); water.position.set(wx, 1.45, o.z); scene.add(water);
    const shaft = spinGroup(wx, 1.4, o.z); const ax = meshOf(G.cyl10, F.ssDark); ax.scale.set(0.2, 6.4, 0.2); ax.rotation.z = Math.PI / 2; shaft.add(ax);
    for (let k = 0; k < 10; k++) { const pd = meshOf(G.box, 0xa7b0b5); pd.scale.set(0.12, 1.4, 0.5); pd.position.set(-2.8 + k * 0.62, 0, 0); pd.rotation.x = k * 0.9; shaft.add(pd); }
    motor(wx + 4.2, 1.2, o.z);
    for (let k = 0; k < 10; k++) rootAt(wx - 2.5 + rand() * 5, 1.25, o.z + (rand() - 0.5) * 1.4, rand() * 3, 0xa06a40, 0.7);
    // peeling machine: brush rollers in a steel frame; peeled white roots leave on a belt
    const px = o.x + 3;
    platform(px, o.z, 4.4, 2.6, 1.6, F.blue);
    box(F.ss, px, 1.7, o.z - 1.2, 4.4, 1.0, 0.15); box(F.ss, px, 1.7, o.z + 1.2, 4.4, 1.0, 0.15);
    const rollers = [];
    for (let k = 0; k < 5; k++) { const rg = spinGroup(px, 2.15, o.z - 0.9 + k * 0.45); const r = meshOf(G.cyl10, k % 2 ? 0x5a5f63 : 0x7a6a50); r.scale.set(0.42, 4.2, 0.42); r.rotation.z = Math.PI / 2; rg.add(r); rollers.push(rg); }
    for (let k = 0; k < 8; k++) rootAt(px - 1.6 + rand() * 3.2, 2.35, o.z + (rand() - 0.5) * 1.6, rand() * 3, k % 3 ? C.rootPeeled : 0x9a6a44, 0.7);
    motor(px - 2.9, 2.1, o.z + 0.9);
    belt(new THREE.Vector3(px + 2.3, 1.6, o.z), new THREE.Vector3(px + 8.5, 1.0, o.z + 0.4), 1.1, { item: { geo: G.root, color: C.rootPeeled, s: 0.26 }, n: 9 });
    for (let k = 0; k < 22; k++) add(G.ico0, C.peel, px + rand() * 2.4 - 1.2, 0.3, o.z + 1.8 + rand() * 1.2, 0.5, 0.15, 0.35, rand() * 3, rand() * 3, 0);
    anim.push((t) => { shaft.rotation.x = t * 2.2; for (const [i, r] of rollers.entries()) r.rotation.x = t * (i % 2 ? -7 : 7); water.position.y = 1.45 + Math.sin(t * 3) * 0.02; });
    worker(px + 1, o.z + 2.8, Math.PI, 1); worker(wx, o.z - 2.4, 0.3, 2);
  }

  // ═══ 3 · GRATE: a belt lifts the peeled roots into the grater; the mash runs down a chute into sacks ═══
  {
    const o = ST1(3);
    belt(new THREE.Vector3(o.x - 13.5, 1.0, o.z + 0.4), new THREE.Vector3(o.x - 3.6, 3.6, o.z), 1.1, { item: { geo: G.root, color: C.rootPeeled, s: 0.26 }, n: 12 });
    platform(o.x, o.z, 4.6, 3.2, 3.0);
    box(F.ss, o.x - 0.4, 3.1, o.z, 2.6, 1.5, 1.8);                                   // grater housing
    add(G.frustum, F.ss, o.x - 1.6, 5.0, o.z, 2.0, 1.2, 1.6, Math.PI);                 // hopper
    const drumG = spinGroup(o.x - 0.4, 4.0, o.z); const dr = meshOf(G.cyl10, 0xcdd3d6, { metal: 0.6 }); dr.scale.set(1.2, 1.9, 1.2); dr.rotation.x = Math.PI / 2; drumG.add(dr);
    motor(o.x + 1.8, 3.6, o.z); add(G.box, 0x333333, o.x + 0.9, 3.9, o.z + 0.85, 1.6, 0.12, 0.12, 0, 0, 0.3);
    // chute to a stainless funnel table with a sack under it
    add(G.box, F.ss, o.x - 0.6, 2.2, o.z + 2.3, 0.8, 0.1, 2.6, 0.75, 0, 0);
    platform(o.x - 0.6, o.z + 4, 2.4, 2.0, 1.3, F.ssDark); add(G.frustum, F.ss, o.x - 0.6, 1.75, o.z + 4, 1.6, 0.8, 1.4, Math.PI);
    sack(o.x - 0.6, o.z + 4, 0, 0, 0xd9cfb6, 0.85);
    for (let k = 0; k < 6; k++) sack(o.x + 3 + (k % 3) * 1.0, o.z + 3.6 + Math.floor(k / 3) * 1.0, 0, rand(), 0xd9cfb6, 0.8);
    const mash = meshOf(G.cyl10, C.mash, { noShadow: true }); mash.scale.set(0.35, 1.0, 0.35); scene.add(mash);
    anim.push((t) => { drumG.rotation.z = t * 12; mash.position.set(o.x - 0.6, 2.35 + Math.sin(t * 9) * 0.04, o.z + 4); });
    worker(o.x + 1.4, o.z + 5.6, Math.PI, 0);
  }

  // ═══ 4 · FERMENT: sacks of mash rest on racks for 2–3 days ═══
  {
    const o = ST1(4);
    for (let r = 0; r < 3; r++) {
      const rx = o.x - 5 + r * 5;
      for (const lx of [-2, 2]) for (const lz of [-0.8, 0.8]) add(G.box, F.blue, rx + lx, 1.7, o.z - 1 + lz, 0.14, 3.4, 0.14);
      for (let tier = 0; tier < 3; tier++) {
        add(G.box, F.blueDark, rx, 0.5 + tier * 1.1, o.z - 1, 4.2, 0.1, 1.8);
        for (let k = 0; k < 4; k++) add(G.cyl10, k % 2 ? 0xe9e2cf : 0xddd3bb, rx - 1.5 + k * 1.0, 0.85 + tier * 1.1, o.z - 1, 0.8, 1.5, 0.55, Math.PI / 2, 0, 0);
      }
    }
    // a wall clock: the waiting step
    add(G.cyl16, 0xf6f6f6, o.x, 4.6, F.zb + 0.35, 1.8, 0.1, 1.8, Math.PI / 2, 0, 0); add(G.cyl16, 0x2a2a2a, o.x, 4.6, F.zb + 0.3, 1.95, 0.08, 1.95, Math.PI / 2, 0, 0);
    const hand = meshOf(G.box, 0x222222); hand.scale.set(0.08, 0.7, 0.04); scene.add(hand);
    anim.push((t) => { const a = -t * 1.2; hand.rotation.set(0, 0, a); hand.position.set(o.x + Math.sin(-a) * 0.3, 4.6 + Math.cos(a) * 0.3, F.zb + 0.42); });
    for (let k = 0; k < 4; k++) sack(o.x - 3 + k * 1.8, o.z + 3, 0, rand(), 0xddd3bb, 0.8);
    worker(o.x + 3, o.z + 3.2, 3.6, 2);
  }

  // ═══ 5 · PRESS: a hydraulic press squeezes the water out of the fermented mash ═══
  let drips;
  {
    const o = ST1(5);
    add(G.cyl16, F.ssDark, o.x, 0.3, o.z, 3.4, 0.6, 3.4);                              // drip tray
    add(G.cyl16, 0xd0d6d9, o.x, 1.6, o.z, 2.6, 2.0, 2.6);                              // press tub
    for (const [lx, lz] of [[-1.5, -1.5], [1.5, -1.5], [-1.5, 1.5], [1.5, 1.5]]) add(G.cyl10, F.ssDark, o.x + lx, 2.8, o.z + lz, 0.22, 5.6, 0.22);
    add(G.box, F.ssDark, o.x, 5.7, o.z, 3.6, 0.4, 3.6);
    const ram = meshOf(G.cyl10, 0xb9c1c6, { metal: 0.6, rough: 0.3 }); scene.add(ram);
    const plate = meshOf(G.cyl16, 0x8f989e, { metal: 0.5 }); plate.scale.set(2.3, 0.2, 2.3); scene.add(plate);
    anim.push((t) => { const y = 3.2 + (Math.sin(t * 0.8) * 0.5 + 0.5) * 1.2; plate.position.set(o.x, y, o.z); ram.position.set(o.x, (y + 5.5) / 2, o.z); ram.scale.set(0.6, 5.5 - y, 0.6); });
    box(F.blue, o.x - 4.2, 0, o.z + 1, 1.8, 1.3, 1.4); motor(o.x - 4.2, 1.65, o.z + 1);                    // hydraulic pump
    add(G.cyl6, 0x222222, o.x - 2.5, 3.5, o.z + 0.8, 0.08, 4.4, 0.08, 0, 0, 0.8);                          // hose
    add(G.cyl16, 0x9ab8c4, o.x + 2.6, 0.04, o.z + 2.4, 1.8, 0.06, 1.4);                                     // the pressed-out water
    for (let k = 0; k < 4; k++) add(G.cyl10, 0xf0ebdd, o.x + 3 + (k % 2) * 1.1, 0.45 + Math.floor(k / 2) * 0.6, o.z - 2, 1.0, 0.5, 1.0);   // pressed cakes
    const n = 36, dg = new THREE.BufferGeometry(), dp = new Float32Array(n * 3), seeds = Array.from({ length: n }, () => [rand(), rand(), rand()]);
    dg.setAttribute('position', new THREE.BufferAttribute(dp, 3));
    drips = new THREE.Points(dg, new THREE.PointsMaterial({ color: 0xd8ecf5, size: 0.14, transparent: true, opacity: 0.9 })); scene.add(drips);
    anim.push((t) => { for (let i = 0; i < n; i++) { const [a, b, c] = seeds[i]; const k = (t * 0.9 + c) % 1, ang = a * Math.PI * 2; dp[i * 3] = o.x + Math.cos(ang) * 1.3; dp[i * 3 + 1] = 0.9 - k * 0.5; dp[i * 3 + 2] = o.z + Math.sin(ang) * 1.3; } dg.attributes.position.needsUpdate = true; });
    worker(o.x + 1.5, o.z + 3.4, Math.PI, 1);
  }

  // ═══ 6 · BREAK UP: a screw conveyor lifts the cake into a breaker that crumbles it to grits ═══
  {
    const o = ST1(6);
    box(F.ss, o.x - 7, 0, o.z + 1, 2.2, 1.0, 2.2);                                                // feed box
    for (let k = 0; k < 4; k++) add(G.cyl10, 0xf0ebdd, o.x - 7.4 + (k % 2) * 0.8, 1.15, o.z + 0.6 + Math.floor(k / 2) * 0.8, 0.7, 0.35, 0.7);
    add(G.cyl10, F.ss, o.x - 3.4, 3.15, o.z + 0.5, 0.75, 8.4, 0.75, 0, 0, -1.03);                   // screw conveyor tube (inclined)
    for (const k of [0.25, 0.55]) add(G.box, F.blue, o.x - 7 + 7.2 * k, (1 + 4.3 * k) / 2, o.z + 0.5, 0.14, 1 + 4.3 * k, 0.14);
    platform(o.x + 1, o.z, 4.6, 3.2, 3.6);
    box(F.ss, o.x + 0.6, 3.7, o.z, 2.6, 1.4, 1.8); add(G.frustum, F.ss, o.x + 0.6, 5.5, o.z, 1.8, 0.9, 1.4, Math.PI);
    motor(o.x + 2.8, 4.3, o.z, 0); motor(o.x - 1.3, 3.0, o.z - 1.3);
    const rot = spinGroup(o.x + 0.6, 4.4, o.z); for (let k = 0; k < 4; k++) { const tth = meshOf(G.box, 0xa7b0b5); tth.scale.set(0.1, 1.2, 1.4); tth.rotation.x = k * Math.PI / 4; rot.add(tth); }
    add(G.box, F.ss, o.x + 0.6, 2.5, o.z + 2.0, 0.9, 0.1, 2.2, 0.9, 0, 0);                            // outlet chute
    add(G.cone8, C.mash, o.x + 0.6, 0.35, o.z + 3.4, 1.8, 0.7, 1.8);                                  // loose grits
    belt(new THREE.Vector3(o.x + 2.5, 0.9, o.z + 3.4), new THREE.Vector3(o.x + 12, 3.6, o.z + 3.6), 1.0, { item: { geo: G.ico0, color: C.mash, s: 0.3 }, n: 14 });
    anim.push((t) => { rot.rotation.z = t * 8; });
    worker(o.x - 6, o.z + 3.4, 2.4, 0);
  }

  // ═══ 7 · FRY: a row of fryers with mechanical stirrers roasts the grits until dry and crisp ═══
  let steam;
  {
    const o = ST1(7);
    add(G.cyl10, F.ss, o.x, 5.2, o.z - 2.6, 0.6, 18, 0.6, 0, 0, Math.PI / 2);                       // overhead feed screw behind the row
    for (const lx of [-8.4, 0, 8.4]) add(G.box, F.blue, o.x + lx, 2.6, o.z - 2.6, 0.2, 5.2, 0.2);
    const arms = [];
    for (let k = 0; k < 4; k++) {
      const x = o.x - 6.3 + k * 4.2, z = o.z;
      box(F.ssDark, x, 0, z, 2.6, 1.3, 2.6);                                                         // stand with burner
      add(G.box, 0x2a1d16, x, 0.55, z + 1.31, 1.2, 0.5, 0.04);
      add(G.dish, 0xc3cacd, x, 1.75, z, 3.2, 0.9, 3.2);                                               // pan
      add(G.cyl16, k === 2 ? C.gariYellow : C.gari, x, 2.12, z, 2.8, 0.05, 2.8);
      for (const s of [-1, 1]) add(G.box, F.ssDark, x + s * 1.55, 3.0, z - 0.3, 0.16, 2.6, 0.16);
      add(G.box, F.ssDark, x, 4.25, z - 0.3, 3.3, 0.22, 0.4); box(F.blue, x, 4.35, z - 0.3, 0.9, 0.8, 0.9);   // bridge + gearbox
      add(G.cyl6, F.ss, x + 0.9, 3.8, z - 1.6, 0.2, 3.44, 0.2, -0.62, 0, 0);                         // feed drop pipe
      const g = spinGroup(x, 2.3, z); const sh = meshOf(G.cyl6, F.ssDark); sh.scale.set(0.15, 2.0, 0.15); sh.position.y = 0.9; g.add(sh);
      for (let b = 0; b < 3; b++) { const bl = meshOf(G.box, 0xa7b0b5); bl.scale.set(2.4, 0.14, 0.2); bl.rotation.y = b * Math.PI / 3; g.add(bl); }
      arms.push(g);
      const glow = meshOf(G.box, 0xff7a2a, { emissive: 0xff5a10, ei: 2, noShadow: true }); glow.scale.set(1.1, 0.35, 0.05); glow.position.set(x, 0.55, z + 1.34); scene.add(glow);
    }
    belt(new THREE.Vector3(o.x - 8, 0.9, o.z + 2.4), new THREE.Vector3(o.x + 10, 0.9, o.z + 2.4), 1.0, { item: { geo: G.ico0, color: C.gari, s: 0.26 }, n: 20, beltColor: 0x3f4a42 });
    const n = 70, sg = new THREE.BufferGeometry(), sp = new Float32Array(n * 3), seeds = Array.from({ length: n }, () => [rand(), rand(), rand(), Math.floor(rand() * 4)]);
    sg.setAttribute('position', new THREE.BufferAttribute(sp, 3));
    steam = new THREE.Points(sg, new THREE.PointsMaterial({ color: 0xffffff, size: 1.1, transparent: true, opacity: 0.38, depthWrite: false, map: dotTexture(), alphaTest: 0.02 })); scene.add(steam);
    anim.push((t) => {
      for (const [i, a] of arms.entries()) a.rotation.y = t * (1.6 + i * 0.1);
      for (let i = 0; i < n; i++) { const [a, b, c, f] = seeds[i]; const k = (t * 0.25 + c) % 1; sp[i * 3] = o.x - 6.3 + f * 4.2 + (a - 0.5) * (1 + k * 2); sp[i * 3 + 1] = 2.4 + k * 4; sp[i * 3 + 2] = o.z + (b - 0.5) * (1 + k * 2); }
      sg.attributes.position.needsUpdate = true;
    });
    worker(o.x - 2, o.z + 5.4, Math.PI, 2); worker(o.x + 5, o.z + 5.2, 3.3, 0);
  }

  // ═══ 8 · SIEVE & PACK: a cyclone, a vibrating sieve that grades the gari, and a packing machine ═══
  let sieveTop;
  {
    const o = ST1(8);
    // cyclone with its duct
    add(G.cyl16, 0xd0d6d9, o.x - 8, 6.2, o.z - 3, 2.0, 2.4, 2.0); add(G.cone8, 0xd0d6d9, o.x - 8, 3.8, o.z - 3, 2.0, 2.4, 2.0, Math.PI);
    for (const [lx, lz] of [[-0.9, -0.9], [0.9, -0.9], [-0.9, 0.9], [0.9, 0.9]]) add(G.box, F.blue, o.x - 8 + lx, 2.6, o.z - 3 + lz, 0.14, 5.2, 0.14);
    add(G.cyl10, 0xd0d6d9, o.x - 12.5, 6.8, o.z - 3, 0.6, 9, 0.6, 0, 0, Math.PI / 2); add(G.cyl10, 0xd0d6d9, o.x - 8, 8.0, o.z - 3, 0.5, 1.6, 0.5);
    // vibrating sieve on a platform
    platform(o.x - 2, o.z, 3.6, 3.2, 1.8);
    sieveTop = new THREE.Group(); sieveTop.position.set(o.x - 2, 1.9, o.z); scene.add(sieveTop);
    for (let k = 0; k < 3; k++) { const d = meshOf(G.cyl16, k === 1 ? 0x9aa3a8 : 0xd5dadd, { metal: 0.5 }); d.scale.set(2.6, 0.45, 2.6); d.position.y = 0.3 + k * 0.48; sieveTop.add(d); }
    const lid = meshOf(G.cone8, 0xd5dadd); lid.scale.set(2.6, 0.5, 2.6); lid.position.y = 1.9; sieveTop.add(lid);
    add(G.cyl6, F.ss, o.x - 0.6, 1.4, o.z + 1.2, 0.3, 1.6, 0.3, 0.6, 0, 0);
    // packing machine: hopper over a bag, finished bags leave on a green belt
    const kx = o.x + 4;
    for (const [lx, lz] of [[-1, -1], [1, -1], [-1, 1], [1, 1]]) add(G.box, F.ssDark, kx + lx, 2.2, o.z + lz, 0.14, 4.4, 0.14);
    add(G.cyl16, 0xd0d6d9, kx, 4.9, o.z, 2.2, 1.2, 2.2); add(G.cone8, 0xd0d6d9, kx, 3.8, o.z, 2.2, 1.2, 2.2, Math.PI);
    add(G.box, 0x2a2a2a, kx + 1.2, 3.6, o.z + 1.2, 0.6, 0.8, 0.12);                                 // control box
    sack(kx, o.z, 0.9, 0, C.iqp, 0.9);
    belt(new THREE.Vector3(kx, 0.9, o.z), new THREE.Vector3(kx + 9, 0.9, o.z + 3.5), 1.6, { item: { geo: G.cyl10, color: C.sack, s: 0.62, lift: 0.4 }, n: 5, speed: 0.06, beltColor: 0x2e7d4f });
    for (let r = 0; r < 3; r++) for (let k = 0; k < 4 - r; k++) sack(kx + 5 + k * 1.0 + r * 0.5, o.z - 2.6, r * 1.05, 0, r % 2 ? C.gold : C.iqp);
    anim.push((t) => { sieveTop.position.x = o.x - 2 + Math.sin(t * 22) * 0.04; sieveTop.position.z = o.z + Math.cos(t * 22) * 0.04; });
    worker(kx + 1.6, o.z + 2.2, Math.PI, 1);
  }

  // ═══ 9 · MARKET: IQP stalls where buyers pick up their gari ═══
  {
    const o = ST[9];
    for (let s = 0; s < 3; s++) {
      const x = o.x - 6 + s * 6;
      for (const [px, pz] of [[-2.2, -1.5], [2.2, -1.5], [-2.2, 1.5], [2.2, 1.5]]) add(G.box, C.woodDark, x + px, 1.4, o.z + pz, 0.2, 2.8, 0.2);
      for (let k = 0; k < 6; k++) add(G.box, k % 2 ? C.iqp : (s === 1 ? C.gold : 0xf3efe4), x - 2.5 + k * 0.85 + 0.42, 3.0, o.z, 0.86, 0.12, 3.8, 0.18);
      add(G.box, C.wood, x, 0.9, o.z + 0.6, 4.2, 0.15, 1.4);
      for (let k = 0; k < 4; k++) add(G.cone8, k % 2 ? C.gari : C.gariYellow, x - 1.4 + k * 0.95, 1.2, o.z + 0.6, 0.8, 0.45, 0.8);
      for (let k = 0; k < 3; k++) sack(x - 1.2 + k * 1.2, o.z - 0.9, 0, 0, C.iqp, 0.8);
      person(x, o.z - 0.2, 0, [C.shirt2, C.shirt4, C.shirt3][s], { wrap: [C.wrap1, 0x8a3d5a, 0x2f6f9f][s], tie: [C.gold, C.iqp, C.red][s], skin: s % 2 ? C.skin2 : C.skin });
    }
    person(o.x - 3, o.z + 3.4, Math.PI, C.shirt1, {}); person(o.x + 1.5, o.z + 3.6, 2.8, C.shirt2, { wrap: C.wrap1, tie: C.shirt1 }); person(o.x + 6.5, o.z + 3.2, -2.6, C.shirt4, { hat: 0xcaa25a });
    add(G.box, C.wallShade, o.x + 11, 1.5, o.z - 1, 0.3, 3, 0.3); add(G.box, C.iqp, o.x + 11, 3.4, o.z - 1, 3.2, 1.2, 0.2);
    for (let k = 0; k < 6; k++) tree(o.x - 12 + k * 6, o.z - 12 - (k % 2) * 3, 0.9, k % 2);
  }
  anim.push(...items);


  scene.add(B.mesh(solid));

  // ── camera: glides to the chosen station; the station sits beside the text panel ──
  const camOffset = new THREE.Vector3(14.5, 12.5, 17.5);
  const target = ST[0].clone(), camPos = ST[0].clone().add(camOffset);
  let goal = 0, cur = target.clone(), curPos = camPos.clone(), size = { w: 1, h: 1 };
  const framing = () => {
    // data-frame="side": the text panel covers the left part, so aim left of the station (it appears on the right).
    // Otherwise the station sits in the middle of the picture.
    if (host.dataset.frame !== 'side') return new THREE.Vector3(0, 0, 0);
    const right = new THREE.Vector3(camOffset.z, 0, -camOffset.x).normalize();     // screen right on the ground
    return right.multiplyScalar(-4.2 * Math.min(1.6, size.w / size.h / 2));
  };
  const goalTarget = () => ST[goal].clone().add(new THREE.Vector3(0, 1.2, 0)).add(framing());
  const resize = () => {
    const r = host.getBoundingClientRect(); size = { w: Math.max(1, r.width), h: Math.max(1, r.height) };
    renderer.setSize(size.w, size.h, false); camera.aspect = size.w / size.h;
    camera.fov = camera.aspect < 0.9 ? 44 : camera.aspect < 1.4 ? 36 : 30; camera.updateProjectionMatrix();
    if (reduced || opts.stills) { cur.copy(goalTarget()); curPos.copy(cur).add(camOffset); }
  };
  resize();
  const ro = new ResizeObserver(resize); ro.observe(host);

  // ── loop: runs only while visible and not paused ──────────────────────────────────
  let raf = 0, paused = false, last = performance.now(), t = 0, visible = true, dead = false;
  const tick = (now) => {
    raf = 0; if (dead) return;
    const dt = Math.min(0.05, (now - last) / 1000); last = now;
    if (!reduced) t += dt;
    const gt = goalTarget(), k = reduced ? 1 : 1 - Math.pow(0.0025, dt);   // smooth glide (≈1.5 s)
    cur.lerp(gt, k);
    const drift = reduced ? 0 : Math.sin(t * 0.15) * 1.2;
    curPos.lerp(V3.copy(gt).add(camOffset).add(new THREE.Vector3(drift, 0, -drift)), k);
    camera.position.copy(curPos); camera.lookAt(cur);
    sun.position.copy(cur).add(new THREE.Vector3(-28, 46, 22)); sun.target.position.copy(cur); sun.target.updateMatrixWorld();
    for (const f of anim) f(t, dt);
    renderer.render(scene, camera);
    if (!paused && visible) raf = requestAnimationFrame(tick);
  };
  const kick = () => { if (!raf && !dead) { last = performance.now(); raf = requestAnimationFrame(tick); } };
  const io = new IntersectionObserver((es) => { visible = es[0].isIntersecting; if (visible) kick(); }, { threshold: 0.02 }); io.observe(host);
  const onVis = () => { if (!document.hidden) kick(); }; document.addEventListener('visibilitychange', onVis);
  kick();

  return {
    count: STATIONS.length,
    go(i) { goal = Math.max(0, Math.min(STATIONS.length - 1, i | 0)); if (reduced || opts.stills) { cur.copy(goalTarget()); curPos.copy(cur).add(camOffset); } kick(); },
    setPaused(p) { paused = !!p; if (!paused) kick(); else if (reduced) kick(); },
    /** For making still images: jump to a station, advance the animations to time `at` and draw one frame. */
    snapshot(i, at = 2) { goal = i; cur.copy(goalTarget()); curPos.copy(cur).add(camOffset); t = at; paused = true; tick(performance.now()); return renderer.domElement; },
    destroy() {
      dead = true; if (raf) cancelAnimationFrame(raf); ro.disconnect(); io.disconnect(); document.removeEventListener('visibilitychange', onVis);
      scene.traverse((o) => { if (o.geometry && !Object.values(G).includes(o.geometry)) o.geometry.dispose(); if (o.material) (Array.isArray(o.material) ? o.material : [o.material]).forEach((m) => { if (m.map) m.map.dispose(); m.dispose(); }); });
      renderer.dispose(); renderer.domElement.remove();
    },
  };
}

// A soft round dot for smoke particles.
function dotTexture() {
  const c = document.createElement('canvas'); c.width = c.height = 64; const x = c.getContext('2d');
  const g = x.createRadialGradient(32, 32, 0, 32, 32, 32); g.addColorStop(0, 'rgba(255,255,255,1)'); g.addColorStop(1, 'rgba(255,255,255,0)');
  x.fillStyle = g; x.fillRect(0, 0, 64, 64); const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; return t;
}
