/* IQP Farms · "From cassava to gari", the 3D story on the homepage.
   One low-poly world (same three.js r187 bundle as Farm World, served from our own server) with a station for each stage
   of gari making. The page's slider calls go(i) and the camera glides to that station.
   Stages follow IITA's "Producing gari from cassava: an illustrated guide for smallholder cassava processors" (2012).
   Usage:  const story = await (await import('/assets/js/gari-story.js')).mount(hostElement, { reducedMotion, quality });
           story.go(3); story.setPaused(true); story.destroy();                                                         */
import * as THREE from '/world/vendor/three-r187.min.js';

export const STATIONS = ['farm', 'transport', 'peel', 'grate', 'press', 'sieve', 'roast', 'bag', 'market'];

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

  // ── where the stations stand: a gentle S along the road ───────────────────────────
  const ST = STATIONS.map((_, i) => new THREE.Vector3(-112 + i * 28, 0, Math.sin(i * 0.9) * 6));
  const roadPts = ST.map((p) => new THREE.Vector3(p.x, 0, p.z + 9));
  const road = new THREE.CatmullRomCurve3([new THREE.Vector3(-150, 0, roadPts[0].z), ...roadPts, new THREE.Vector3(150, 0, roadPts[8].z)]);
  const roadSamples = road.getSpacedPoints(400);
  const distToRoad = (x, z) => { let d = 1e9; for (const p of roadSamples) { const dx = p.x - x, dz = p.z - z; const q = dx * dx + dz * dz; if (q < d) d = q; } return Math.sqrt(d); };

  // ── ground: fields at the farm end, a swept sandy yard around the processing centre ─
  {
    const W = 340, D = 150, g = new THREE.PlaneGeometry(W, D, 340, 150); g.rotateX(-Math.PI / 2);
    const p = g.attributes.position, col = [], cG = new THREE.Color(C.grass), cG2 = new THREE.Color(C.grassDark), cS = new THREE.Color(C.sand), cR = new THREE.Color(C.road), cD = new THREE.Color(C.dirt), tmp = new THREE.Color();
    for (let i = 0; i < p.count; i++) {
      const x = p.getX(i), z = p.getZ(i);
      const n = Math.sin(x * 0.11) * Math.cos(z * 0.13) + Math.sin(x * 0.031 + z * 0.05) * 1.4;
      const yard = THREE.MathUtils.smoothstep(x, -78, -64) * (1 - THREE.MathUtils.smoothstep(x, 92, 108)) * (1 - THREE.MathUtils.smoothstep(Math.abs(z - 2), 18, 26));
      const r = distToRoad(x, z), onRoad = 1 - THREE.MathUtils.smoothstep(r, 2.0, 3.0);
      tmp.copy(cG).lerp(cG2, 0.5 + n * 0.25).lerp(cS, yard * 0.92);
      if (x < -84 && x > -140 && Math.abs(z) < 22) tmp.lerp(cD, 0.55);   // farm soil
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
    if (distToRoad(x, z) < 6) continue;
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

  // ═══ 1 · TRANSPORT: a pickup carries fresh roots to the processing centre ═══════════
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
    const u0 = 0.17, u1 = 0.27;   // the stretch of road between the farm and the yard gate
    anim.push((t) => {
      const k = (Math.sin(t * 0.32) * 0.5 + 0.5), u = u0 + (u1 - u0) * k;
      const p = road.getPointAt(u), q = road.getPointAt(Math.min(1, u + 0.002));
      truck.position.set(p.x, 0, p.z); truck.rotation.y = Math.atan2(-(q.z - p.z), q.x - p.x) + (Math.cos(t * 0.32) < 0 ? Math.PI : 0);
    });
    const o = ST[1];
    // the yard gate and a weighbridge sign
    for (const gz of [-3, 3]) { add(G.box, C.wallShade, o.x + 10, 1.6, o.z + 9 + gz * 2.2, 0.8, 3.2, 0.8); }
    add(G.box, C.iqp, o.x + 10, 3.5, o.z + 9, 0.6, 0.7, 14);
    for (let k = 0; k < 18; k++) rootAt(o.x - 2 + rand() * 4, 0.1 + Math.floor(k / 7) * 0.3, o.z + 1 + rand() * 3, rand() * 3);
    person(o.x - 4, o.z + 3, 0.6, C.shirt3, { tie: C.gold, wrap: 0x8a3d5a, skin: C.skin2 });
    person(o.x + 3, o.z + 0.5, -2.2, C.shirt1, {});
  }

  // ═══ 2 · PEEL & WASH: an open shed, peeled roots, three washing basins ═══════════════
  let waterMeshes = [], carried;
  {
    const o = ST[2];
    shed(o.x, o.z, 14, 8);
    box(C.wall, o.x, 0, o.z - 4.6, 14.4, 0.6, 0.5);   // low wall at the back
    for (let k = 0; k < 3; k++) {
      const x = o.x - 5 + k * 3.4;
      add(G.box, C.wood, x, 0.85, o.z - 1.2, 2.6, 0.12, 1.4); for (const lx of [-1.1, 1.1]) for (const lz of [-0.55, 0.55]) add(G.box, C.woodDark, x + lx, 0.42, o.z - 1.2 + lz, 0.12, 0.84, 0.12);
      for (let j = 0; j < 5; j++) rootAt(x - 0.8 + j * 0.4, 0.92, o.z - 1.2 + (rand() - 0.5) * 0.6, 0.2 + rand() * 0.4, j < 2 ? C.root : C.rootPeeled, 0.75);
      person(x, o.z - 2.4, 0, [C.shirt2, C.shirt3, C.shirt4][k], { wrap: [C.wrap1, 0x8a3d5a, 0x2f6f9f][k], tie: [C.gold, C.shirt1, C.red][k], sit: true, skin: k % 2 ? C.skin : C.skin2 });
    }
    // peel heap (kept apart: peels are waste, away from the clean side)
    for (let k = 0; k < 40; k++) add(G.ico0, k % 3 ? C.peel : 0x8b5a36, o.x - 9 + rand() * 2.5, 0.12 + rand() * 0.6, o.z + 2 + rand() * 2.5, 0.5, 0.18, 0.35, rand() * 3, rand() * 3, 0);
    // washing basins
    for (let k = 0; k < 3; k++) {
      const x = o.x - 2 + k * 2.6, z = o.z + 2.2;
      add(G.dish, C.steelDark, x, 0.45, z, 2.0, 0.9, 2.0);
      const w = meshOf(G.cyl16, C.water, { rough: 0.15, metal: 0.1, opacity: 0.85, noShadow: true }); w.scale.set(1.85, 0.05, 1.85); w.position.set(x, 0.86, z); scene.add(w); waterMeshes.push(w);
      for (let j = 0; j < 4; j++) rootAt(x + (rand() - 0.5) * 0.9, 0.78, z + (rand() - 0.5) * 0.9, rand() * 3, C.rootPeeled, 0.6);
    }
    person(o.x + 4.6, o.z + 3.4, -1.6, C.shirt1, { wrap: C.wrap1, tie: C.shirt2 });
    // a peeled root travelling from the table to the basin
    carried = meshOf(G.root, C.rootPeeled); carried.scale.setScalar(0.28); scene.add(carried);
    anim.push((t) => {
      const k = (t * 0.45) % 1, a = new THREE.Vector3(o.x + 1.8, 1.05, o.z - 1.2), b = new THREE.Vector3(o.x + 3.2, 0.9, o.z + 2.2);
      carried.position.lerpVectors(a, b, k); carried.position.y += Math.sin(k * Math.PI) * 1.4; carried.rotation.y = t;
      for (const [i, w] of waterMeshes.entries()) w.position.y = 0.86 + Math.sin(t * 2 + i) * 0.015;
    });
  }

  // ═══ 3 · GRATE: a motorised grater turns roots into a white mash ════════════════════
  let drum;
  {
    const o = ST[3];
    shed(o.x, o.z, 11, 8);
    box(0x9aa0a4, o.x - 5.5, 0, o.z - 4.2, 11, 0.15, 8.4);         // concrete floor
    // frame + hopper + engine
    for (const lx of [-1.2, 1.2]) for (const lz of [-0.8, 0.8]) add(G.box, C.steelDark, o.x + lx, 0.7, o.z + lz, 0.18, 1.4, 0.18);
    add(G.box, C.steel, o.x, 1.55, o.z, 2.8, 0.4, 2.0);
    add(G.frustum, C.steel, o.x, 2.55, o.z, 1.9, 1.4, 1.5);
    add(G.box, C.red, o.x + 2.6, 0.9, o.z, 1.4, 1.1, 1.0); add(G.cyl10, C.steelDark, o.x + 3.5, 1.1, o.z, 0.4, 0.6, 0.4, 0, 0, Math.PI / 2);
    add(G.box, 0x333333, o.x + 1.7, 1.45, o.z + 0.55, 1.3, 0.12, 0.12, 0, 0, 0.5);   // belt
    drum = meshOf(G.cyl10, 0xc7cdd1, { metal: 0.6, rough: 0.35 }); drum.scale.set(0.9, 1.9, 0.9); drum.rotation.x = Math.PI / 2; drum.position.set(o.x, 1.55, o.z); scene.add(drum);
    // chute and mash basin
    add(G.box, C.steel, o.x - 1.7, 1.0, o.z, 1.4, 0.1, 1.1, 0, 0, 0.45);
    add(G.dish, 0x3d6f9a, o.x - 3.1, 0.35, o.z, 2.2, 0.7, 2.2); add(G.cyl16, C.mash, o.x - 3.1, 0.66, o.z, 2.0, 0.06, 2.0);
    for (let k = 0; k < 12; k++) rootAt(o.x + (rand() - 0.5) * 1.2, 2.9 + (k > 6 ? 0.25 : 0), o.z + (rand() - 0.5) * 0.9, rand() * 3, C.rootPeeled, 0.55);
    person(o.x + 0.2, o.z + 2.2, Math.PI, C.shirt1, { hat: 0xd8d8d8 });
    person(o.x - 3.3, o.z + 2.3, 3.6, C.shirt2, { wrap: C.wrap1, tie: C.gold, skin: C.skin2 });
    anim.push((t) => { drum.rotation.y = t * 9; });
  }

  // ═══ 4 · PRESS & FERMENT: mash in sacks under a press; water drains away; racks ═══════
  let plate, drips;
  {
    const o = ST[4];
    shed(o.x, o.z, 13, 8);
    // two presses
    for (const px of [o.x - 3, o.x + 1]) {
      for (const lx of [-1, 1]) add(G.box, C.woodDark, px + lx, 1.6, o.z, 0.3, 3.2, 0.3);
      add(G.box, C.woodDark, px, 3.25, o.z, 2.6, 0.35, 0.5);
      add(G.box, C.steelDark, px, 0.2, o.z, 2.2, 0.4, 1.6);
      for (let k = 0; k < 4; k++) add(G.box, C.sack, px, 0.55 + k * 0.42, o.z, 1.7, 0.38, 1.3);
    }
    plate = meshOf(G.box, C.steel, { metal: 0.5, rough: 0.4 }); plate.scale.set(1.9, 0.16, 1.4); scene.add(plate);
    const jack = meshOf(G.cyl10, C.red); jack.scale.set(0.35, 0.8, 0.35); scene.add(jack);
    anim.push((t) => { const y = 2.42 + Math.sin(t * 0.7) * 0.08; plate.position.set(o.x - 3, y, o.z); jack.position.set(o.x - 3, (y + 3.07) / 2 + 0.05, o.z); jack.scale.y = 3.07 - y; });
    // drain channel towards a soakaway (the liquid is waste)
    add(G.box, 0x7b8a90, o.x - 1, 0.04, o.z + 1.6, 9, 0.08, 0.6); add(G.cyl16, 0x6f8f88, o.x + 5.2, 0.05, o.z + 1.6, 1.6, 0.1, 1.6);
    // fermenting racks with sacks
    for (let r = 0; r < 2; r++) { const rx = o.x + 4.2 + r * 1.9; for (const lz of [-1.5, 1.5]) add(G.box, C.woodDark, rx, 1, o.z - 2 + lz, 0.15, 2, 0.15); add(G.box, C.wood, rx, 0.8, o.z - 2, 1.4, 0.1, 3.3); add(G.box, C.wood, rx, 1.8, o.z - 2, 1.4, 0.1, 3.3); for (let k = 0; k < 3; k++) { sack(rx, o.z - 3.1 + k * 1.1, 0.85, 0, 0xd9cfb6, 0.7); sack(rx, o.z - 3.1 + k * 1.1, 1.85, 0, 0xd9cfb6, 0.7); } }
    person(o.x + 1, o.z + 2.6, Math.PI, C.shirt3, { hat: 0xd8d8d8 });
    // drips
    const n = 40, dg = new THREE.BufferGeometry(), dp = new Float32Array(n * 3), seeds = Array.from({ length: n }, () => [rand(), rand(), rand()]);
    dg.setAttribute('position', new THREE.BufferAttribute(dp, 3));
    drips = new THREE.Points(dg, new THREE.PointsMaterial({ color: 0xd8ecf5, size: 0.14, transparent: true, opacity: 0.9 })); scene.add(drips);
    anim.push((t) => { for (let i = 0; i < n; i++) { const [a, b, c] = seeds[i]; const k = (t * 0.9 + c) % 1; const px = (a < 0.5 ? o.x - 3 : o.x + 1) + (b - 0.5) * 1.7; dp[i * 3] = px; dp[i * 3 + 1] = 0.5 - k * 0.45; dp[i * 3 + 2] = o.z + 0.75 + k * 0.8; } dg.attributes.position.needsUpdate = true; });
  }

  // ═══ 5 · SIEVE: pressed cake is broken up and sieved into fine grits ════════════════
  let sieveFrame, grits;
  {
    const o = ST[5];
    shed(o.x, o.z, 11, 7);
    sieveFrame = new THREE.Group(); sieveFrame.position.set(o.x - 1, 1.6, o.z);
    const rim = meshOf(G.box, C.wood); rim.scale.set(2.4, 0.22, 1.6); sieveFrame.add(rim);
    const mesh = meshOf(G.box, 0x8a8f86); mesh.scale.set(2.2, 0.05, 1.4); mesh.position.y = -0.08; sieveFrame.add(mesh);
    const cake = meshOf(G.ico0, C.mash); cake.scale.set(1.2, 0.35, 0.8); cake.position.y = 0.15; sieveFrame.add(cake);
    scene.add(sieveFrame);
    for (const lx of [-1.1, 1.1]) for (const lz of [-0.7, 0.7]) add(G.box, C.woodDark, o.x - 1 + lx, 0.75, o.z + lz, 0.12, 1.5, 0.12);
    add(G.dish, 0x3d6f9a, o.x - 1, 0.3, o.z, 2.0, 0.6, 1.5); add(G.cyl16, C.mash, o.x - 1, 0.58, o.z, 1.8, 0.05, 1.3);
    // a second station: crumbled cake on a table waiting
    add(G.box, C.wood, o.x + 3, 0.85, o.z, 2.6, 0.12, 1.4); for (const lx of [-1.1, 1.1]) for (const lz of [-0.5, 0.5]) add(G.box, C.woodDark, o.x + 3 + lx, 0.42, o.z + lz, 0.12, 0.84, 0.12);
    for (let k = 0; k < 6; k++) add(G.ico0, C.mash, o.x + 2.2 + rand() * 1.6, 1.05, o.z + (rand() - 0.5) * 0.8, 0.6, 0.35, 0.5, rand() * 3, rand() * 3, 0);
    const siever = mover(o.x - 1, o.z + 1.5, Math.PI, C.shirt4, { wrap: 0x8a3d5a, tie: C.shirt1, skin: C.skin2 });
    person(o.x + 3, o.z + 1.4, Math.PI, C.shirt2, { hat: 0xd8d8d8 });
    const n = 60, gg = new THREE.BufferGeometry(), gp = new Float32Array(n * 3), seeds = Array.from({ length: n }, () => [rand(), rand(), rand()]);
    gg.setAttribute('position', new THREE.BufferAttribute(gp, 3));
    grits = new THREE.Points(gg, new THREE.PointsMaterial({ color: 0xf6efdc, size: 0.11 })); scene.add(grits);
    anim.push((t) => {
      sieveFrame.position.x = o.x - 1 + Math.sin(t * 7) * 0.12; siever.arm.rotation.x = -0.25 + Math.sin(t * 7) * 0.15;
      for (let i = 0; i < n; i++) { const [a, b, c] = seeds[i]; const k = (t * 1.3 + c) % 1; gp[i * 3] = o.x - 1 + (a - 0.5) * 2; gp[i * 3 + 1] = 1.45 - k * 0.85; gp[i * 3 + 2] = o.z + (b - 0.5) * 1.3; }
      gg.attributes.position.needsUpdate = true;
    });
  }

  // ═══ 6 · ROAST: grits are stirred in wide pans over a fire until dry and crisp ══════
  let smoke, fireLight;
  const stirrers = [];
  {
    const o = ST[6];
    shed(o.x, o.z, 15, 8, 4.2);
    add(G.box, C.wall, o.x + 7.2, 4.4, o.z - 3.4, 0.9, 3.2, 0.9);   // chimney
    // long brick hearth with three pans
    add(G.box, C.brick, o.x, 0.55, o.z, 12, 1.1, 2.6);
    for (let k = 0; k < 3; k++) {
      const x = o.x - 4 + k * 4;
      add(G.dish, 0x585e62, x, 1.18, o.z, 3.2, 0.24, 2.5);
      add(G.cyl16, k === 1 ? C.gariYellow : C.gari, x, 1.27, o.z, 2.8, 0.06, 2.2);
      add(G.box, 0x2a1d16, x, 0.35, o.z + 1.32, 1.4, 0.6, 0.05);   // fire mouth
      const st = mover(x, o.z + 2.3, Math.PI, [C.shirt2, C.shirt1, C.shirt3][k], { wrap: [C.wrap1, 0x8a3d5a, 0x2f6f9f][k], tie: [C.gold, C.red, C.shirt4][k], skin: k === 1 ? C.skin2 : C.skin });
      const paddle = meshOf(G.box, C.wood); paddle.scale.set(0.12, 0.12, 2.2); paddle.position.set(0, -0.1, 1.3); paddle.rotation.x = 0.5; st.arm.add(paddle);
      stirrers.push(st);
    }
    for (let k = 0; k < 9; k++) add(G.cyl6, C.woodDark, o.x - 5 + rand() * 10, 0.12, o.z + 1.9 + rand() * 0.6, 0.2, 1.6, 0.2, Math.PI / 2, rand() * 3, 0);   // firewood
    const glow = meshOf(G.box, 0xff7a2a, { emissive: 0xff5a10, ei: 2.2, noShadow: true }); glow.scale.set(11, 0.3, 0.05); glow.position.set(o.x, 0.3, o.z + 1.34); scene.add(glow);
    fireLight = new THREE.PointLight(0xff8a3a, 18, 12, 1.6); fireLight.position.set(o.x, 0.6, o.z + 2.4); scene.add(fireLight);
    // smoke
    const n = 70, sg = new THREE.BufferGeometry(), sp = new Float32Array(n * 3), seeds = Array.from({ length: n }, () => [rand(), rand(), rand()]);
    sg.setAttribute('position', new THREE.BufferAttribute(sp, 3));
    smoke = new THREE.Points(sg, new THREE.PointsMaterial({ color: 0xd9d6cf, size: 1.4, transparent: true, opacity: 0.5, depthWrite: false, map: dotTexture(), alphaTest: 0.02 })); scene.add(smoke);
    anim.push((t) => {
      for (const [i, s] of stirrers.entries()) s.arm.rotation.y = Math.sin(t * 2.4 + i) * 0.7;
      fireLight.intensity = 16 + Math.sin(t * 13) * 3 + Math.sin(t * 7.3) * 2; glow.material.emissiveIntensity = 2 + Math.sin(t * 11) * 0.4;
      for (let i = 0; i < n; i++) { const [a, b, c] = seeds[i]; const k = (t * 0.18 + c) % 1; sp[i * 3] = o.x + 7.2 + (a - 0.5) * (0.4 + k * 3) + k * 2; sp[i * 3 + 1] = 6 + k * 7; sp[i * 3 + 2] = o.z - 3.4 + (b - 0.5) * (0.4 + k * 2); }
      sg.attributes.position.needsUpdate = true;
    });
  }

  // ═══ 7 · COOL & BAG: gari is spread to cool, sieved for size, then weighed and bagged ═
  {
    const o = ST[7];
    shed(o.x + 3, o.z - 1, 8, 6);
    add(G.box, C.tarp, o.x - 3.5, 0.03, o.z + 0.5, 7, 0.06, 4.5);
    for (let k = 0; k < 4; k++) add(G.cone8, C.gari, o.x - 5.5 + k * 1.4, 0.28, o.z + 0.5 + (k % 2) * 1.2, 1.4, 0.5, 1.4);
    // stack of finished sacks in IQP green and gold
    for (let r = 0; r < 3; r++) for (let k = 0; k < 4 - r; k++) sack(o.x + 2 + k * 1.0 + r * 0.5, o.z - 2.2, r * 1.05, 0, r % 2 ? C.gold : C.iqp);
    for (let k = 0; k < 3; k++) sack(o.x + 2 + k * 1.0, o.z + 0.2, 0, 0.3, C.iqp);
    // scale
    add(G.box, C.steelDark, o.x + 6, 0.35, o.z, 1.3, 0.7, 1.3); add(G.box, C.steel, o.x + 6, 0.75, o.z, 1.5, 0.1, 1.5); add(G.box, C.steelDark, o.x + 6.6, 1.4, o.z, 0.12, 1.3, 0.12); add(G.box, 0xf3f3f3, o.x + 6.6, 2.1, o.z, 0.25, 0.5, 0.7);
    sack(o.x + 6, o.z, 0.8, 0, C.iqp);
    person(o.x - 2, o.z + 3.2, 3.1, C.shirt3, { wrap: C.wrap1, tie: C.gold });
    person(o.x + 6.2, o.z + 1.8, Math.PI, C.shirt1, { hat: 0xd8d8d8 });
  }

  // ═══ 8 · MARKET: an IQP stall where buyers pick up their gari ════════════════════════
  {
    const o = ST[8];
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
  }

  // ── the processing yard around stations 2–7 ───────────────────────────────────────
  {
    const x0 = ST[1].x + 10, x1 = ST[7].x + 12, zb = -15, zf = 18;
    for (let x = x0; x < x1; x += 4) { add(G.box, C.wall, x + 2, 0.7, zb, 4, 1.4, 0.4); if (Math.abs(x + 2 - ST[8].x) > 3) add(G.box, C.wallShade, x + 2, 0.35, zf, 4, 0.7, 0.4); }
    for (let z = zb; z < zf; z += 4) { if (Math.abs(z + 2 - (ST[1].z + 9)) > 3.5) add(G.box, C.wall, x0, 0.7, z + 2, 0.4, 1.4, 4); if (Math.abs(z + 2 - (ST[8].z + 9)) > 3.5) add(G.box, C.wall, x1, 0.7, z + 2, 0.4, 1.4, 4); }
    // store and office with solar panels
    const bx = ST[4].x - 2, bz = -11.2;
    box(C.wall, bx, 0, bz, 12, 3.4, 4.6); box(C.wallShade, bx, 3.4, bz, 12.4, 0.3, 5); 
    for (let k = 0; k < 4; k++) add(G.box, 0x23415e, bx - 4.4 + k * 2.9, 3.9, bz + 0.2, 2.6, 0.08, 3.4, -0.25, 0);
    for (let k = 0; k < 5; k++) add(G.box, 0x8fb7c9, bx - 4.6 + k * 2.3, 1.9, bz + 2.32, 1.3, 0.9, 0.06);
    add(G.box, C.iqp, bx - 5, 1.1, bz + 2.32, 1.1, 2.2, 0.08);
    // raised water tank near the washing area
    const tx = ST[2].x + 8, tz = -10;
    for (const [px, pz] of [[-1, -1], [1, -1], [-1, 1], [1, 1]]) add(G.box, C.steelDark, tx + px, 2.2, tz + pz, 0.2, 4.4, 0.2);
    add(G.cyl16, 0x2f5f8a, tx, 5.4, tz, 3, 2.2, 3); add(G.cone8, 0x2f5f8a, tx, 6.8, tz, 3.1, 0.6, 3.1);
    // firewood stack behind the roasting shed
    for (let k = 0; k < 30; k++) add(G.cyl6, k % 2 ? C.woodDark : C.wood, ST[6].x - 4 + (k % 10) * 0.9, 0.25 + Math.floor(k / 10) * 0.42, -8.5, 0.4, 2.6, 0.4, Math.PI / 2, 0, 0);
    // a motorbike by the gate, and plantain clumps along the wall for local colour
    add(G.box, 0x2b2b2b, ST[1].x + 13, 0.7, ST[1].z + 14, 1.6, 0.3, 0.3); add(G.box, C.red, ST[1].x + 13, 1.0, ST[1].z + 14, 0.9, 0.4, 0.45);
    for (const wx of [ST[1].x + 12, ST[1].x + 14]) add(G.cyl16, 0x222222, wx, 0.45, ST[1].z + 14, 0.8, 0.12, 0.8, Math.PI / 2);
    for (let k = 0; k < 10; k++) { const px = x0 + 8 + k * 17, pz = zb - 2.2; add(G.cyl6, 0x7a8a3a, px, 1.2, pz, 0.35, 2.4, 0.35); for (let l = 0; l < 6; l++) add(G.leaf, 0x5d9a3c, px, 2.4, pz, 2.4, 2, 3.6, -0.4, l, 0); }
  }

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
