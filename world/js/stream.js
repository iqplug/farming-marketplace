/* Farm World v4 — streaming for big OpenStreetMap tiles (up to 2 km radius). Buildings outside the near town are split
   into 200 m chunks; each chunk is drawn at one of three levels of detail depending on distance, and only the chunks
   around you exist at all (built when you come near, disposed when you leave). Near chunks also get walls you
   cannot walk or drive through. */
(() => {
'use strict';
const FW = window.FW, S = FW.S;
const CH = 200, MAX_BUILT = 90;
const ST = (FW.stream = { chunks: new Map(), group: null, stats: { total: 0, built: 0, visible: 0, lod: [0, 0, 0], buildings: 0 }, last: 0 });
const key = (cx, cz) => cx + ',' + cz;

ST.reset = () => {
  for (const c of ST.chunks.values()) dispose(c);
  ST.chunks.clear(); if (ST.group && ST.group.parent) ST.group.parent.remove(ST.group); ST.group = null;
  ST.stats = { total: 0, built: 0, visible: 0, lod: [0, 0, 0], buildings: 0 };
};

/** list: [{x0,x1,z0,z1,h,c}] footprints in world metres (outside the near town). W: the city group. */
ST.load = (W, list, radius) => {
  ST.reset(); if (!list.length) return;
  ST.group = new THREE.Group(); ST.group.userData.dynamic = true; W.add(ST.group);
  for (const b of list) { const cx = Math.floor(((b.x0 + b.x1) / 2) / CH), cz = Math.floor(((b.z0 + b.z1) / 2) / CH), k = key(cx, cz);
    let c = ST.chunks.get(k); if (!c) { c = { cx, cz, list: [], lod: -1, mesh: null, solids: [] }; ST.chunks.set(k, c); } c.list.push(b); }
  ST.stats.total = ST.chunks.size; ST.stats.buildings = list.length;
  // ground out to the edge of the tile, so the far town does not float over nothing
  const R = (radius || 2000) + 200, gm = new THREE.MeshStandardMaterial({ color: 0x8f8466, roughness: 1 });
  const ground = new THREE.Mesh(new THREE.PlaneGeometry(R * 2, R * 2), gm); ground.rotation.x = -Math.PI / 2; ground.position.y = -0.05; ground.receiveShadow = true; ST.group.add(ground);
};

const WALL = [0xd8cbb0, 0xe6dccb, 0xc9b79a, 0xbfa98a, 0xe0d2bb, 0xcbbca5], ROOF = [0x8a5a3c, 0x6f6f6f, 0x9b4d2e, 0x7c7c74];
let mat = null;
/** LOD 0: a box per building. LOD 1: one box per 25 m cell (average height). LOD 2: one low box per 50 m cell. */
function geometry(c, lod) {
  // v15.5 LOD 0: the real outline with its roof (FW.bldg), in plain colour
  if (lod === 0 && FW.bldg && c.list.some((b) => b.pts)) {
    const o = FW.bldg.buffers(false); for (const b of c.list) { if (b.pts && b.s) FW.bldg.emit(b.pts, b.s, o); }
    const pos = o.wp.concat(o.rp), col = o.wc.concat(o.rc), g = new THREE.BufferGeometry();
    g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); g.setAttribute('color', new THREE.Float32BufferAttribute(col, 3)); g.computeVertexNormals(); return g;
  }
  const cell = lod === 0 ? 0 : lod === 1 ? 25 : 50, boxes = [];
  if (!cell) for (const b of c.list) boxes.push(b);
  else { const m = new Map();
    for (const b of c.list) { const k = Math.floor(b.x0 / cell) + ',' + Math.floor(b.z0 / cell); let q = m.get(k); if (!q) { q = { x0: b.x0, x1: b.x1, z0: b.z0, z1: b.z1, h: 0, n: 0, c: b.c, s: b.s }; m.set(k, q); }
      q.x0 = Math.min(q.x0, b.x0); q.x1 = Math.max(q.x1, b.x1); q.z0 = Math.min(q.z0, b.z0); q.z1 = Math.max(q.z1, b.z1); q.h += b.h; q.n++; }
    for (const q of m.values()) { q.h = (q.h / q.n) * (lod === 2 ? 0.8 : 1); boxes.push(q); } }
  const pos = [], col = [], C = new THREE.Color();
  const quad = (a, b, cc, d, color) => { pos.push(...a, ...b, ...cc, ...a, ...cc, ...d); for (let i = 0; i < 6; i++) col.push(color.r, color.g, color.b); };
  for (const b of boxes) {
    const { x0, x1, z0, z1, h } = b; C.setHex(b.s ? b.s.wall : WALL[b.c % WALL.length]);
    quad([x0, 0, z1], [x1, 0, z1], [x1, h, z1], [x0, h, z1], C); quad([x1, 0, z0], [x0, 0, z0], [x0, h, z0], [x1, h, z0], C);
    quad([x1, 0, z1], [x1, 0, z0], [x1, h, z0], [x1, h, z1], C); quad([x0, 0, z0], [x0, 0, z1], [x0, h, z1], [x0, h, z0], C);
    C.setHex(b.s ? b.s.rcol : ROOF[b.c % ROOF.length]); quad([x0, h, z1], [x1, h, z1], [x1, h, z0], [x0, h, z0], C);
  }
  const g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); g.setAttribute('color', new THREE.Float32BufferAttribute(col, 3)); g.computeVertexNormals();
  return g;
}
function build(c, lod) {
  if (c.lod === lod) return; dispose(c);
  mat = mat || new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.9, side: THREE.DoubleSide });
  c.mesh = new THREE.Mesh(geometry(c, lod), mat); c.mesh.castShadow = lod === 0 && S.tier === 'high'; c.mesh.receiveShadow = lod === 0; c.lod = lod; ST.group.add(c.mesh);
  if (lod === 0) for (const b of c.list) { if (b.pts) continue;   // v15.5: real outlines are already solid (FW.build.bldgHit)
    const s = { x0: b.x0, x1: b.x1, z0: b.z0, z1: b.z1, stream: true }; c.solids.push(s); S.solids.push(s); }
}
function dispose(c) {
  if (c.mesh) { c.mesh.geometry.dispose(); if (c.mesh.parent) c.mesh.parent.remove(c.mesh); c.mesh = null; }
  if (c.solids.length) { S.solids = S.solids.filter((s) => !c.solids.includes(s)); c.solids = []; }
  c.lod = -1;
}

/** Twice a second: pick a level of detail for each chunk by distance; build the nearest, drop the far ones. */
ST.update = (pos, far) => {
  if (!ST.group) return; const now = performance.now(); if (now - ST.last < 500) return; ST.last = now;
  const f = far || 900, d0 = Math.max(450, f * 0.45), d1 = Math.max(d0 + 120, f * 0.75), cut = Math.max(f, d1 + 200);
  const order = [...ST.chunks.values()].map((c) => [Math.hypot((c.cx + 0.5) * CH - pos.x, (c.cz + 0.5) * CH - pos.z), c]).sort((a, b) => a[0] - b[0]);
  const lod = [0, 0, 0]; let built = 0;
  for (const [d, c] of order) {
    if (d - CH * 0.71 > cut || built >= MAX_BUILT) { dispose(c); continue; }
    const l = d < d0 ? 0 : d < d1 ? 1 : 2; build(c, l); lod[l]++; built++;
  }
  ST.stats.built = built; ST.stats.visible = built; ST.stats.lod = lod;
};
})();
