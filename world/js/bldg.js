/* Farm World v15.5 — real buildings. Every building is drawn on its real OpenStreetMap outline. Height and roof come
   from what mappers recorded (building:levels, height, roof:shape, colours) and, where nothing is recorded (most
   buildings in Nigeria), from the building's type and size: houses get hipped zinc roofs, flats and offices flat
   roofs with a parapet, churches a steep gable, mosques a dome, warehouses a low metal gable. Estimated heights are
   marked est:true so the page can say which are measured. */
(() => {
'use strict';
const FW = window.FW;
const Bd = (FW.bldg = {});

const LOW = new Set(['garage', 'garages', 'shed', 'hut', 'kiosk', 'roof', 'carport', 'cabin', 'toilets', 'container', 'ruins', 'stable', 'sty', 'bunker']);
const APT = new Set(['apartments', 'dormitory', 'hotel', 'flats']);
const COMM = new Set(['commercial', 'retail', 'office', 'supermarket', 'mall', 'store', 'shop', 'bank']);
const CIVIC = new Set(['school', 'university', 'college', 'hospital', 'public', 'government', 'civic', 'kindergarten', 'clinic', 'train_station', 'transportation', 'stadium']);
const IND = new Set(['industrial', 'warehouse', 'factory', 'manufacture', 'hangar', 'service', 'storage_tank', 'barn', 'farm_auxiliary']);
const CHURCH = new Set(['church', 'cathedral', 'chapel']);
const MOSQUE = new Set(['mosque']);
// paint seen on Ibadan, Lagos and Abuja streets: cream, buttercup, peach, sky blue, mint, white, terracotta
const PAINT = [0xf1e6cc, 0xf3dfa2, 0xf2cfa8, 0xcfe0ee, 0xd6ead2, 0xf7f4ee, 0xe9c6b6, 0xe5d6b8, 0xc9d8cf, 0xf0d8b0, 0xdcc4a4];
const ZINC = [0x7b4a33, 0x83533a, 0x6e4330, 0x8f5d40, 0x7b4a33, 0x5c3a2c, 0x7d5037, 0x77797a, 0x8a8c8d, 0x6d6f70, 0x7b4a33, 0x83533a, 0x4a6680, 0x7c3a30];   // Ibadan's brown roofs: rusted corrugated iron, some grey zinc, a few painted
const NAMED = { white: 0xf5f5f2, grey: 0x9a9a96, gray: 0x9a9a96, beige: 0xe6d8b8, cream: 0xf1e6cc, brown: 0x8a5a3c, red: 0xa63a2e, maroon: 0x7a2b25,
  yellow: 0xeed37a, blue: 0x4f78a8, green: 0x5f8f5a, pink: 0xe8b9b4, orange: 0xe08a3c, black: 0x333333, tan: 0xcfb48a, silver: 0xb8bcbe, terracotta: 0xc0643f, sand: 0xdcc8a0 };
/* v15.6: every city its own look, keyed to its real character where we know it (seeded variety otherwise). */
const LOOKS = {
  yoruba:   { walls: PAINT, roofs: ZINC, flat: 0.1, add: 0, haze: 0.4, ground: 0xffffff, trees: 1 },
  delta:    { walls: [0xf4efe4, 0xe9f0f4, 0xf6e7b8, 0xdfeee0, 0xf5d9c8, 0xd8e6f0], roofs: [0x2f5c86, 0x8c3429, 0x3e6a4c, 0x7a7d7f, 0x9da1a3, 0x6c4a38], flat: 0.2, add: 0, haze: 0.3, ground: 0xc8d8b0, trees: 1.5 },
  sahel:    { walls: [0xc08a5a, 0xb5794a, 0xd2a46e, 0xc99b6b, 0xe0c49a, 0xbf8f63], roofs: [0x9a968f, 0xa58f72, 0x8f7f68], flat: 0.85, add: 0, haze: 0.85, ground: 0xf0d7a8, trees: 0.5 },
  highland: { walls: [0xf2ede2, 0xe7dccb, 0xd9e2e8, 0xf1e3c6], roofs: [0x9c3b2b, 0x7a2f24, 0x6d6f70, 0x3e6a4c], flat: 0.15, add: 0, haze: 0.3, ground: 0xc9d6a8, trees: 1.4 },
  south:    { walls: [0xf5f5f2, 0xe8e2d4, 0xd9d2c3, 0xf0e6d0], roofs: [0x5e6266, 0x8c3a2e, 0x707377], flat: 0.2, add: 0, haze: 0.3, ground: 0xe0d6b0, trees: 1 },
  north:    { walls: [0xf4efe6, 0xe9dcc2, 0xd8c3a0, 0xffffff], roofs: [0xd8cfbe, 0xc9bda6], flat: 0.95, add: 0, haze: 0.7, ground: 0xf3e0b8, trees: 0.4 },
  coastal:  { walls: [0xf6f1e6, 0xf3dfa2, 0xcfe0ee, 0xf2cfa8, 0xe9c6b6, 0xd6ead2], roofs: [0x7a7d7f, 0x8b5b3e, 0x2f5c86, 0x9da1a3, 0x8c3429], flat: 0.35, add: 0, haze: 0.45, ground: 0xe6dcc0, trees: 1.1 },
};
const CITY = {
  ibadan: { base: 'yoruba', roofs: [0x7b4a33, 0x83533a, 0x6e4330, 0x8f5d40, 0x5c3a2c, 0x7d5037, 0x77797a], note: 'brown rusted roofs' },
  lagos: { base: 'coastal', add: 1, flat: 0.55, haze: 0.55, note: 'dense, taller, coastal haze' },
  abuja: { base: 'highland', walls: [0xf7f5ef, 0xefe7d6, 0xe2ecef, 0xf3eadb], roofs: [0x8c3429, 0x2f5c86, 0x3e6a4c, 0x6d6f70], add: 1, trees: 2, haze: 0.25, ground: 0xc4d8a4, note: 'planned, greener' },
  'port-harcourt': { base: 'delta', trees: 1.8, haze: 0.35 }, calabar: { base: 'delta', trees: 2, haze: 0.3 },
  kano: { base: 'sahel' }, sokoto: { base: 'sahel', haze: 0.95 }, maiduguri: { base: 'sahel', haze: 0.95 }, katsina: { base: 'sahel' },
  jos: { base: 'highland', walls: [0xd8cbb5, 0xc9b9a0, 0xe5dccb], roofs: [0x6d6f70, 0x8c3a2e, 0x5e6266], haze: 0.35, note: 'plateau stone' },
  enugu: { base: 'delta', roofs: [0x8c3429, 0x6c4a38, 0x7a7d7f, 0x2f5c86] },
};
Bd.look = (c) => { const k = (c && c.slug) || '', o = CITY[k] || {}, base = LOOKS[o.base || (FW.build && FW.build.styleFor ? FW.build.styleFor(c) : 'coastal')] || LOOKS.coastal;
  return Object.assign({ name: k }, base, o); };
Bd.L = LOOKS.yoruba;
Bd.city = (c) => { Bd.L = Bd.look(c); return Bd.L; };
const C = new THREE.Color();
const colour = (v, fb) => { if (!v) return fb; if (v[0] === '#') { try { return C.setStyle(v).getHex(); } catch (_) { return fb; } } return NAMED[v] !== undefined ? NAMED[v] : fb; };
const hash = (pts) => { const x = pts[0][0] * 12.9898 + pts[0][1] * 78.233 + pts.length * 37.719; const s = Math.sin(x) * 43758.5453; return s - Math.floor(s); };
const areaOf = (pts) => { let a = 0; for (let i = 0; i < pts.length; i++) { const [x0, z0] = pts[i], [x1, z1] = pts[(i + 1) % pts.length]; a += x0 * z1 - x1 * z0; } return a / 2; };

/** Oriented bounding rectangle (smallest area, from the convex hull): centre, unit axis u (long side), lengths L ≥ W. */
function obb(pts) {
  const p = pts.slice().sort((a, b) => a[0] - b[0] || a[1] - b[1]), cr = (o, a, b) => (a[0] - o[0]) * (b[1] - o[1]) - (a[1] - o[1]) * (b[0] - o[0]);
  const lo = [], up = []; for (const q of p) { while (lo.length >= 2 && cr(lo[lo.length - 2], lo[lo.length - 1], q) <= 0) lo.pop(); lo.push(q); }
  for (let i = p.length - 1; i >= 0; i--) { const q = p[i]; while (up.length >= 2 && cr(up[up.length - 2], up[up.length - 1], q) <= 0) up.pop(); up.push(q); }
  const hull = lo.slice(0, -1).concat(up.slice(0, -1)); let best = null;
  for (let i = 0; i < hull.length; i++) {
    const [ax, az] = hull[i], [bx, bz] = hull[(i + 1) % hull.length], L = Math.hypot(bx - ax, bz - az); if (L < 1e-6) continue;
    const ux = (bx - ax) / L, uz = (bz - az) / L; let a0 = 1e9, a1 = -1e9, b0 = 1e9, b1 = -1e9;
    for (const [x, z] of hull) { const a = x * ux + z * uz, b = -x * uz + z * ux; a0 = Math.min(a0, a); a1 = Math.max(a1, a); b0 = Math.min(b0, b); b1 = Math.max(b1, b); }
    const ar = (a1 - a0) * (b1 - b0); if (!best || ar < best.ar) best = { ar, ux, uz, a0, a1, b0, b1 };
  }
  if (!best) return null;
  let { ux, uz, a0, a1, b0, b1 } = best; if (a1 - a0 < b1 - b0) { [ux, uz] = [-uz, ux]; [a0, a1, b0, b1] = [b0, b1, -a1, -a0]; }   // make u the long axis
  const ca = (a0 + a1) / 2, cb = (b0 + b1) / 2;
  return { cx: ca * ux - cb * uz, cz: ca * uz + cb * ux, ux, uz, L: a1 - a0, W: b1 - b0, ar: best.ar };
}

/** What to draw for one OSM building {p, t, l, h, mh, r, rc, c, n}. pts are world metres. */
Bd.spec = (b, pts) => {
  const t = String(b.t || 'yes').toLowerCase(), A = Math.abs(areaOf(pts)), q = hash(pts);
  const LK = Bd.L, WP = LK.walls || PAINT, RP = LK.roofs || ZINC;
  let fl, H, roof, pitch = 22, est = true, storey = 3.2, wall = WP[Math.floor(q * 997) % WP.length], rcol = RP[Math.floor(((q * 7919.37) % 1) * RP.length)];
  if (LOW.has(t)) { fl = 1; storey = 2.8; roof = A < 60 ? 'skillion' : 'flat'; }
  else if (CHURCH.has(t)) { fl = 1; storey = 8 + q * 3; roof = 'gabled'; pitch = 34; rcol = [0x8c3429, 0x7a7d7f, 0x2f5c86][Math.floor(q * 3)]; wall = 0xf4efe4; }
  else if (MOSQUE.has(t)) { fl = 1; storey = 6.5 + q * 2; roof = 'dome'; wall = 0xf5f2ea; rcol = [0x3e8a5a, 0xd9b44a, 0xe8e6e0][Math.floor(q * 3)]; }
  else if (IND.has(t)) { fl = 1; storey = 6.5 + q * 2.5; roof = A > 4000 ? 'flat' : 'gabled'; pitch = 12; wall = [0xd9d6cf, 0xc9c3b6, 0xb9bec2][Math.floor(q * 3)]; rcol = 0xa9adb0; }
  else if (APT.has(t)) { fl = Math.max(3, Math.min(7, Math.round(2 + A / 300 + q * 2))); roof = 'flat'; }
  else if (COMM.has(t)) { fl = A < 200 ? 1 + (q < 0.5 ? 1 : 0) : A < 800 ? 2 + (q < 0.4 ? 1 : 0) : Math.min(6, 3 + Math.floor(q * 3)); roof = fl <= 2 && A < 500 ? 'hipped' : 'flat'; }
  else if (CIVIC.has(t)) { fl = t === 'hospital' ? 3 : t === 'stadium' ? 2 : 2; roof = A < 1500 ? 'hipped' : 'flat'; }
  else { fl = A < 150 ? 1 : A < 350 ? (q < 0.3 ? 2 : 1) : A < 900 ? (q < 0.35 ? 3 : 2) : (q < 0.3 ? 4 : 3); if (LK.add && A > 120) fl += LK.add; roof = fl <= 2 && ((q * 31.7) % 1) >= (LK.flat || 0) ? 'hipped' : 'flat'; }
  if (b.l) { fl = b.l; est = false; storey = 3.2; if (!b.r && fl > 2 && roof === 'hipped') roof = 'flat'; }
  H = fl * storey;
  const base = b.mh && b.mh < H ? b.mh : 0;
  if (b.r) roof = ({ flat: 'flat', hipped: 'hipped', hip: 'hipped', gabled: 'gabled', gable: 'gabled', pyramidal: 'pyramidal', dome: 'dome', onion: 'dome', skillion: 'skillion', 'half-hipped': 'hipped', mansard: 'hipped', gambrel: 'gabled', round: 'gabled' })[String(b.r).toLowerCase()] || roof;
  const box = obb(pts), fill = box ? A / box.ar : 0;
  if ((roof === 'hipped' || roof === 'gabled' || roof === 'pyramidal' || roof === 'skillion') && (!box || fill < 0.8 || box.W > 32 || box.W < 2.5)) roof = 'flat';
  if (roof === 'dome' && (!box || box.W < 5)) roof = 'flat';
  let rise = !box ? 0 : roof === 'hipped' || roof === 'gabled' ? Math.min(roof === 'gabled' && pitch > 30 ? 7 : 3.6, (box.W / 2 + 0.5) * Math.tan(pitch * Math.PI / 180))
    : roof === 'pyramidal' ? Math.min(4, box.W / 2 * 0.45) : roof === 'skillion' ? Math.min(1.5, box.W * 0.15) : roof === 'dome' ? box.W * 0.3 : 0;
  if (b.h) { est = false;
    if (!b.r && b.h > 9 && roof !== 'flat' && roof !== 'dome' && !CHURCH.has(t)) { roof = 'flat'; rise = 0; }   // a tall mapped building without a roof tag: flat roof
    H = Math.max(2.5, b.h - rise); fl = Math.max(1, Math.round(H / 3.2)); }
  if (b.c) wall = colour(b.c, wall);
  if (b.rc) rcol = colour(b.rc, rcol); else if (roof === 'flat' || roof === 'dome' && !MOSQUE.has(t)) rcol = [0x9a968f, 0x8f8b84, 0xa5a198][Math.floor(q * 3)];
  return { H, base, fl, roof, rise, box, wall, rcol, est, parapet: roof === 'flat' && fl >= 2 ? 0.8 : roof === 'flat' ? 0.4 : 0, A };
};

/** Appends walls (positions, uvs for window bays, colours) and roof triangles to the arrays in out. pts: world metres. */
Bd.emit = (pts, s, out) => {
  // counter-clockwise from above so wall normals face out
  if (areaOf(pts) > 0) pts = pts.slice().reverse();
  const top = s.H + s.parapet, y0 = s.base, cw = C.setHex(s.wall), wr = cw.r, wg = cw.g, wb = cw.b;
  for (let i = 0; i < pts.length; i++) {
    const [x0, z0] = pts[i], [x1, z1] = pts[(i + 1) % pts.length], L = Math.hypot(x1 - x0, z1 - z0); if (L < 0.2) continue;
    out.wp.push(x0, y0, z0, x1, y0, z1, x1, top, z1, x0, y0, z0, x1, top, z1, x0, top, z0);
    if (out.wuv) { const u = Math.max(1, Math.round(L / 3.2)), v0 = 0, v1 = s.fl + s.parapet / 3.2; out.wuv.push(0, v0, u, v0, u, v1, 0, v0, u, v1, 0, v1); }
    for (let k = 0; k < 6; k++) out.wc.push(wr, wg, wb);
    if (!y0 && out.wuv) {   // the red-earth splash band at the foot of the wall that rain leaves on Nigerian houses
      const nx = -(z1 - z0) / L * 0.03, nz = (x1 - x0) / L * 0.03, ph = 0.5, a0 = x0 + nx, b0 = z0 + nz, a1 = x1 + nx, b1 = z1 + nz;
      out.wp.push(a0, 0, b0, a1, 0, b1, a1, ph, b1, a0, 0, b0, a1, ph, b1, a0, ph, b0); out.wuv.push(0, 0, 0.02, 0, 0.02, 0.02, 0, 0, 0.02, 0.02, 0, 0.02);
      const pr = wr * 0.5 + 0.55 * 0.45, pg = wg * 0.5 + 0.36 * 0.45, pb = wb * 0.5 + 0.25 * 0.45; for (let k = 0; k < 6; k++) out.wc.push(pr, pg, pb);
    }
  }
  const rc = C.setHex(s.rcol), rr = rc.r, rg = rc.g, rb = rc.b, R = out.rp, RC = out.rc;
  const tri = (a, b, c, dark = 1) => { R.push(...a, ...b, ...c); for (let k = 0; k < 3; k++) RC.push(rr * dark, rg * dark, rb * dark); };
  if (s.roof === 'flat' || !s.box) {
    let tris; try { tris = THREE.ShapeUtils.triangulateShape(pts.map(([x, z]) => new THREE.Vector2(x, z)), []); } catch (_) { tris = []; }
    for (const t of tris) tri([pts[t[0]][0], s.H, pts[t[0]][1]], [pts[t[1]][0], s.H, pts[t[1]][1]], [pts[t[2]][0], s.H, pts[t[2]][1]]);
    // water tank or stair housing on some flat roofs (very common on Nigerian flat roofs)
    if (s.fl >= 2 && s.box && s.A > 80 && out.tanks && (s.A * 13) % 3 < 1.4) out.tanks.push([s.box.cx, s.H, s.box.cz]);
    return;
  }
  const b = s.box, e = 0.55, ux = b.ux, uz = b.uz, vx = -uz, vz = ux, hl = b.L / 2 + e, hw = b.W / 2 + e, y = s.H, Y = s.H + s.rise;
  const P = (a, c, h) => [b.cx + ux * a + vx * c, h, b.cz + uz * a + vz * c];
  const c1 = P(-hl, -hw, y), c2 = P(hl, -hw, y), c3 = P(hl, hw, y), c4 = P(-hl, hw, y);
  if (s.roof === 'hipped') {
    const r = Math.max(0, hl - hw), r1 = P(-r, 0, Y), r2 = P(r, 0, Y);
    tri(c1, c2, r2, 0.92); tri(c1, r2, r1, 0.92); tri(c3, c4, r1, 1.05); tri(c3, r1, r2, 1.05); tri(c2, c3, r2, 0.98); tri(c4, c1, r1, 0.98);
  } else if (s.roof === 'gabled') {
    const r1 = P(-hl, 0, Y), r2 = P(hl, 0, Y);
    tri(c1, c2, r2, 0.92); tri(c1, r2, r1, 0.92); tri(c3, c4, r1, 1.05); tri(c3, r1, r2, 1.05);
    // gable ends in wall colour, set back to the wall line
    const g1 = P(-b.L / 2, -b.W / 2, y), g2 = P(-b.L / 2, b.W / 2, y), g3 = P(-b.L / 2, 0, Y), g4 = P(b.L / 2, -b.W / 2, y), g5 = P(b.L / 2, b.W / 2, y), g6 = P(b.L / 2, 0, Y);
    R.push(...g1, ...g3, ...g2, ...g4, ...g5, ...g6); for (let k = 0; k < 6; k++) RC.push(wr * 0.95, wg * 0.95, wb * 0.95);
  } else if (s.roof === 'pyramidal') {
    const a = P(0, 0, Y); tri(c1, c2, a, 0.92); tri(c2, c3, a, 0.98); tri(c3, c4, a, 1.05); tri(c4, c1, a, 0.98);
  } else if (s.roof === 'skillion') {
    const d1 = P(-hl, hw, Y), d2 = P(hl, hw, Y); tri(c1, c2, d2); tri(c1, d2, d1);
    const side = (p, q, qq) => { R.push(...p, ...q, ...qq); for (let k = 0; k < 3; k++) RC.push(wr, wg, wb); }; side(c4, d1, c1); side(c2, d2, c3);
  } else if (s.roof === 'dome') {
    // flat roof first, then a dome on the middle
    let tris; try { tris = THREE.ShapeUtils.triangulateShape(pts.map(([x, z]) => new THREE.Vector2(x, z)), []); } catch (_) { tris = []; }
    const fr = C.setHex(0xe9e6df); for (const t of tris) { R.push(pts[t[0]][0], y, pts[t[0]][1], pts[t[1]][0], y, pts[t[1]][1], pts[t[2]][0], y, pts[t[2]][1]); for (let k = 0; k < 3; k++) RC.push(fr.r, fr.g, fr.b); }
    const rad = b.W * 0.36, n = 14, m = 6, cx = b.cx, cz = b.cz, pt = (i, j) => { const th = (i / n) * Math.PI * 2, ph = (j / m) * Math.PI / 2; return [cx + Math.cos(th) * Math.cos(ph) * rad, y + 0.6 + Math.sin(ph) * rad * 0.95, cz + Math.sin(th) * Math.cos(ph) * rad]; };
    for (let i = 0; i < n; i++) for (let j = 0; j < m; j++) { const a = pt(i, j), b2 = pt(i + 1, j), c = pt(i + 1, j + 1), d = pt(i, j + 1); tri(a, c, b2, 0.95 + j * 0.02); tri(a, d, c, 0.95 + j * 0.02); }
    if (out.minarets && s.A > 120) out.minarets.push([b.cx + ux * (b.L / 2 - 1.2) + vx * (b.W / 2 - 1.2), y, b.cz + uz * (b.L / 2 - 1.2) + vz * (b.W / 2 - 1.2)]);
  }
};

/** Fresh arrays for Bd.emit. */
Bd.buffers = (uv = true) => ({ wp: [], wuv: uv ? [] : null, wc: [], rp: [], rc: [], tanks: [], minarets: [] });

/** One merged mesh pair (walls, roofs) from buffers; wallMat/roofMat given by the caller. */
Bd.meshes = (o, wallMat, roofMat, track) => {
  const res = [];
  if (o.wp.length) { const g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.Float32BufferAttribute(o.wp, 3)); if (o.wuv) g.setAttribute('uv', new THREE.Float32BufferAttribute(o.wuv, 2));
    g.setAttribute('color', new THREE.Float32BufferAttribute(o.wc, 3)); g.computeVertexNormals(); if (track) track(g); const m = new THREE.Mesh(g, wallMat); m.castShadow = m.receiveShadow = true; res.push(m); }
  if (o.rp.length) { const g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.Float32BufferAttribute(o.rp, 3)); g.setAttribute('color', new THREE.Float32BufferAttribute(o.rc, 3));
    g.computeVertexNormals(); if (track) track(g); const m = new THREE.Mesh(g, roofMat); m.castShadow = true; m.receiveShadow = true; res.push(m); }
  return res;
};
})();
