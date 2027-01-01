/* Ambient city life: moving traffic (danfo buses, keke tricycles, okada motorbikes, cars, mammy-wagon lorries),
   parked vehicles in motor parks, and a decorative crowd of shoppers.
   HONESTY: none of this is real activity. Ambient figures are never counted in "here" totals, cannot be clicked,
   and are not vendors. Real visitors are the named avatars from presence sync. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, rng = FW.rng;
const L = (FW.life = { cars: [], crowd: null, density: 0.7 });
const M4 = new THREE.Matrix4(), Q = new THREE.Quaternion(), V = new THREE.Vector3(), SC = new THREE.Vector3(), E = new THREE.Euler(), COL = new THREE.Color();

/* ───────────── vehicle models: merged geometry with vertex colours = one draw call each (+1 for lights) ───────────── */
const BOX = new THREE.BoxGeometry(1, 1, 1), CYL = new THREE.CylinderGeometry(1, 1, 1, 12), SPH = new THREE.SphereGeometry(1, 10, 8);
function part(list, g, color, x, y, z, sx, sy, sz, rx = 0, ry = 0, rz = 0) {
  const p = g.clone(); E.set(rx, ry, rz); Q.setFromEuler(E); M4.compose(V.set(x, y, z), Q, SC.set(sx, sy, sz)); p.applyMatrix4(M4);
  const n = p.attributes.position.count, c = new Float32Array(n * 3); COL.set(color); for (let i = 0; i < n; i++) { c[i * 3] = COL.r; c[i * 3 + 1] = COL.g; c[i * 3 + 2] = COL.b; }
  p.setAttribute('color', new THREE.BufferAttribute(c, 3)); list.push(p);
}
const wheel = (l, x, z, r = 0.42, w = 0.3) => { part(l, CYL, 0x161616, x, r, z, r, w, r, Math.PI / 2); part(l, CYL, 0x9a9a9a, x, r, z + Math.sign(z) * 0.02, r * 0.45, w + 0.02, r * 0.45, Math.PI / 2); };
const MODELS = {
  danfo(l, li) { const Y = 0xf2b705, K = 0x111111; part(l, BOX, Y, 0, 1.15, 0, 5.2, 1.55, 2.05); part(l, BOX, 0x1e2a33, -0.15, 1.6, 0, 4.4, 0.62, 2.08);
    part(l, BOX, K, 0, 0.98, 0, 5.22, 0.14, 2.07); part(l, BOX, K, 0, 0.78, 0, 5.22, 0.06, 2.07); part(l, BOX, 0x1e2a33, 2.58, 1.55, 0, 0.08, 0.75, 1.8);
    part(l, BOX, 0x333333, -0.2, 2.02, 0, 3.6, 0.08, 1.7); for (const z of [-0.8, 0.8]) part(l, BOX, 0x333333, -0.2, 2.12, z, 3.6, 0.08, 0.06); part(l, BOX, 0x5b3a1a, -0.6, 2.25, 0.2, 1.2, 0.3, 0.9);
    part(l, BOX, 0x2b2b2b, 2.62, 0.6, 0, 0.12, 0.25, 2.0); part(l, BOX, 0x2b2b2b, -2.62, 0.6, 0, 0.12, 0.25, 2.0); for (const x of [-1.7, 1.75]) for (const z of [-0.95, 0.95]) wheel(l, x, z);
    for (const z of [-0.7, 0.7]) { part(li, SPH, 0xffffff, 2.62, 0.85, z, 0.13, 0.13, 0.13); part(li, SPH, 0xff2a2a, -2.62, 0.85, z, 0.1, 0.1, 0.1); } return 5.2; },
  keke(l, li, r) { const C = [0xf2c200, 0x1f7a4d, 0x2563eb][Math.floor(r * 3)]; part(l, BOX, C, 0.1, 0.85, 0, 2.3, 0.9, 1.3); part(l, BOX, 0x151515, -0.05, 1.75, 0, 2.2, 0.1, 1.36);
    for (const x of [-1, 0.6]) for (const z of [-0.62, 0.62]) part(l, CYL, 0x222222, x, 1.3, z, 0.04, 0.9, 0.04); part(l, BOX, 0x1e2a33, 1.15, 1.35, 0, 0.06, 0.6, 1.1);
    wheel(l, 1.05, 0, 0.3, 0.18); wheel(l, -0.75, -0.6, 0.3, 0.18); wheel(l, -0.75, 0.6, 0.3, 0.18); part(li, SPH, 0xffffff, 1.28, 0.95, 0, 0.1, 0.1, 0.1); return 2.4; },
  okada(l, li, r) { const C = [0xb91c1c, 0x111111, 0x1d4ed8, 0x065f46][Math.floor(r * 4)]; part(l, BOX, C, 0, 0.72, 0, 1.4, 0.32, 0.32); part(l, BOX, 0x1a1a1a, -0.25, 0.95, 0, 0.8, 0.12, 0.3);
    wheel(l, 0.72, 0, 0.34, 0.1); wheel(l, -0.72, 0, 0.34, 0.1); part(l, CYL, 0x888888, 0.6, 1.1, 0, 0.03, 0.55, 0.03, 0, 0, 0.4); part(l, BOX, 0x333333, 0.72, 1.32, 0, 0.06, 0.04, 0.8);
    const shirt = [0x1f2937, 0x9a3412, 0x166534, 0xfbbf24, 0x1e40af][Math.floor(r * 50) % 5]; part(l, CYL, shirt, -0.15, 1.45, 0, 0.24, 0.7, 0.22, 0, 0, -0.15); part(l, SPH, 0x6b4423, -0.05, 1.95, 0, 0.17, 0.19, 0.17);
    part(l, SPH, r > 0.5 ? 0x111827 : 0xdc2626, -0.05, 2.02, 0, 0.19, 0.15, 0.19); part(l, BOX, 0x2f3a4a, 0.15, 1.05, 0.18, 0.5, 0.14, 0.12); part(l, BOX, 0x2f3a4a, 0.15, 1.05, -0.18, 0.5, 0.14, 0.12);
    part(li, SPH, 0xffffff, 0.82, 1.05, 0, 0.08, 0.08, 0.08); return 1.8; },
  car(l, li, r) { const C = [0xe5e7eb, 0x111827, 0x9ca3af, 0x7f1d1d, 0x1e3a8a, 0xd1d5db, 0x065f46, 0xb45309][Math.floor(r * 8)]; part(l, BOX, C, 0, 0.72, 0, 4.3, 0.62, 1.8); part(l, BOX, C, -0.2, 1.25, 0, 2.3, 0.5, 1.6);
    part(l, BOX, 0x1e2a33, -0.2, 1.27, 0, 2.32, 0.38, 1.62); part(l, BOX, 0x1e2a33, 0.98, 1.22, 0, 0.12, 0.42, 1.5); for (const x of [-1.35, 1.35]) for (const z of [-0.85, 0.85]) wheel(l, x, z, 0.36, 0.24);
    for (const z of [-0.6, 0.6]) { part(li, SPH, 0xffffff, 2.15, 0.8, z, 0.11, 0.08, 0.11); part(li, SPH, 0xff2a2a, -2.15, 0.82, z, 0.09, 0.07, 0.09); } return 4.3; },
  lorry(l, li, r) { const C = [0x1d4ed8, 0xb91c1c, 0x166534][Math.floor(r * 3)]; part(l, BOX, C, 2.3, 1.4, 0, 1.9, 1.9, 2.2); part(l, BOX, 0x1e2a33, 3.23, 1.75, 0, 0.06, 0.8, 1.9);
    part(l, BOX, 0x6b4a2b, -1.1, 1.75, 0, 4.6, 2.2, 2.3); for (let i = 0; i < 5; i++) part(l, BOX, [0xf1c40f, 0xc0392b, 0x27ae60, 0x2980b9, 0xffffff][i], -1.1, 1.0 + i * 0.36, 0, 4.62, 0.12, 2.32);
    part(l, BOX, 0x2b2b2b, 0, 0.62, 0, 6.6, 0.3, 1.9); for (const x of [-2.4, -1.2, 2.3]) for (const z of [-1.0, 1.0]) wheel(l, x, z, 0.5, 0.34);
    for (const z of [-0.8, 0.8]) part(li, SPH, 0xffffff, 3.28, 0.95, z, 0.13, 0.13, 0.13); return 6.8; },
};
const cache = new Map(); let bodyMat, lightMat;
const VEH_MODELS = { car: ['car', 'taxi', 'car', 'car'], danfo: ['bus'] };   // keke, okada, lorry: no CC0 model, procedural
function model(kind, variant) {
  const k = kind + variant; if (cache.has(k)) return cache.get(k);
  const l = [], li = [], len = MODELS[kind](l, li, variant / 10), merge = THREE.mergeGeometries;
  const res = { body: merge(l, false), lights: li.length ? merge(li, false) : null, len }; l.concat(li).forEach((g) => g.dispose()); cache.set(k, res); return res;
}
/* v15.4 helicopter: procedural (no CC0 model), faces +x like the other vehicles. userData.rotor / tail spin while flying. */
function makeHeli(variant) {
  const g = new THREE.Group(), cols = [0x12633a, 0xd94f1e, 0x1f4e9c, 0xf2c94c], body = new THREE.MeshStandardMaterial({ color: cols[variant % cols.length], roughness: 0.45, metalness: 0.35 });
  const dark = new THREE.MeshStandardMaterial({ color: 0x23272b, roughness: 0.6, metalness: 0.4 }), glass = new THREE.MeshStandardMaterial({ color: 0x8fd3ff, roughness: 0.05, metalness: 0.2, transparent: true, opacity: 0.55 });
  for (const m of [body, dark, glass]) m.userData.keep = true;
  const cab = new THREE.Mesh(new THREE.SphereGeometry(1, 20, 14), body); cab.scale.set(2.2, 1.25, 1.25); cab.position.y = 1.55; cab.castShadow = true; g.add(cab);
  const win = new THREE.Mesh(new THREE.SphereGeometry(1, 20, 14, 0, Math.PI * 2, 0, Math.PI / 2), glass); win.scale.set(1.25, 1.05, 1.15); win.position.set(1.05, 1.6, 0); win.rotation.z = -0.5; g.add(win);
  const boom = new THREE.Mesh(new THREE.CylinderGeometry(0.22, 0.42, 4.6, 10), body); boom.rotation.z = Math.PI / 2; boom.position.set(-3.6, 1.85, 0); boom.castShadow = true; g.add(boom);
  const fin = new THREE.Mesh(new THREE.BoxGeometry(0.9, 1.3, 0.12), body); fin.position.set(-5.8, 2.4, 0); g.add(fin);
  const tail = new THREE.Group(); tail.position.set(-5.85, 2.55, 0.2); for (let i = 0; i < 2; i++) { const bl = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.12, 0.04), dark); bl.rotation.z = i * Math.PI / 2; tail.add(bl); } g.add(tail);
  const mast = new THREE.Mesh(new THREE.CylinderGeometry(0.12, 0.16, 0.6, 8), dark); mast.position.set(0.1, 2.95, 0); g.add(mast);
  const rotor = new THREE.Group(); rotor.position.set(0.1, 3.27, 0); for (let i = 0; i < 4; i++) { const bl = new THREE.Mesh(new THREE.BoxGeometry(5.6, 0.05, 0.28), dark); bl.position.x = 2.8; const arm = new THREE.Group(); arm.rotation.y = i * Math.PI / 2; arm.add(bl); rotor.add(arm); } g.add(rotor);
  for (const sz of [-0.85, 0.85]) { const skid = new THREE.Mesh(new THREE.CylinderGeometry(0.07, 0.07, 3.6, 8), dark); skid.rotation.z = Math.PI / 2; skid.position.set(0.2, 0.12, sz); g.add(skid);
    for (const sx of [-0.8, 1.1]) { const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.05, 0.05, 0.75, 6), dark); leg.position.set(sx, 0.5, sz * 0.8); leg.rotation.x = sz * 0.35; g.add(leg); } }
  g.userData = { len: 9, glb: false, kind: 'heli', rotor, tail };
  return g;
}
function makeVehicle(kind, variant) {
  if (kind === 'heli') return makeHeli(variant || 0);
  if (!bodyMat) { bodyMat = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.55, metalness: 0.25 }); bodyMat.userData.keep = true;
    lightMat = new THREE.MeshStandardMaterial({ vertexColors: true, emissive: 0xffffff, emissiveIntensity: 0, roughness: 0.3 }); lightMat.userData.keep = true; lightMat.userData.base = 3.2; }
  const m = model(kind, variant), g = new THREE.Group();
  // v4: CC0 model when loaded (world/models), else the v3 procedural one. Lights stay procedural (night glow).
  const names = VEH_MODELS[kind], glb = names && FW.assets ? FW.assets.get(names[variant % names.length]) : null;
  if (glb) g.add(glb);
  else { const b = new THREE.Mesh(m.body, bodyMat); b.castShadow = true; b.receiveShadow = true; g.add(b); }
  if (m.lights) g.add(new THREE.Mesh(m.lights, lightMat)); g.userData.len = (glb && glb.userData.len) || m.len; g.userData.glb = !!glb; g.userData.kind = kind; return g;
}

/* ───────────── lanes (right-hand traffic, as in Nigeria and most of Africa) ───────────── */
function laneX(zc, dir, x0, x1, off, roundabout) {
  // dir +1 = eastbound (right-hand side is +z), -1 = westbound
  const side = dir > 0 ? 1 : -1, len = x1 - x0;
  return { len, at(s, out) { const x = dir > 0 ? x0 + s : x1 - s; let o = off; if (roundabout && Math.abs(x) < 6.2) o = Math.max(off, Math.sqrt(6.2 * 6.2 - x * x)); out.x = x; out.z = zc + side * o; return out; } };
}
function laneZ(xc, dir, z0, z1, off) {
  // dir +1 = southbound (+z, right-hand side is -x), -1 = northbound
  const len = z1 - z0; return { len, at(s, out) { out.z = dir > 0 ? z0 + s : z1 - s; out.x = xc + (dir > 0 ? -off : off); return out; } };
}

/* ───────────── crowd: instanced figures (5 draw calls for everyone) ───────────── */
const SKIN = [0x8d5524, 0x6b4423, 0x4a2c17, 0xa0662f, 0x5a3a1e], CLOTH = [0xc0392b, 0x1f7a4d, 0x1f4e9c, 0xe67e22, 0xf1c40f, 0x7d3c98, 0x16a085, 0xecf0f1, 0x2c3e50, 0xd35400, 0x922b21, 0x117864];
function buildCrowd(W, paths, n, seed) {
  const r = rng(seed), mk = (g, c) => { const im = new THREE.InstancedMesh(g, new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.85 }), n); im.castShadow = false; im.frustumCulled = false; FW.build.mats.push(im.material); W.add(im); return im; };
  const torso = mk(new THREE.CylinderGeometry(0.3, 0.38, 1, 10)), head = mk(new THREE.SphereGeometry(1, 8, 6)), legL = mk(new THREE.CylinderGeometry(0.09, 0.08, 1, 6)), legR = mk(new THREE.CylinderGeometry(0.09, 0.08, 1, 6)), load = mk(new THREE.CylinderGeometry(0.42, 0.3, 1, 12));
  torso.castShadow = true;   // v15.30: one shadow each is enough (legs, head and basin cast one too)
  FW.build.geos.push(torso.geometry, head.geometry, legL.geometry, legR.geometry, load.geometry);
  const ppl = [];
  for (let i = 0; i < n; i++) { const p = paths[Math.floor(r() * paths.length)], c = CLOTH[Math.floor(r() * CLOTH.length)];
    ppl.push({ p, s: r() * p.len, dir: r() < 0.5 ? 1 : -1, sp: 0.9 + r() * 0.7, ph: r() * 6, lat: (r() - 0.5) * p.w, pause: 0, skirt: r() < 0.5, basin: r() < 0.3, h: 0.9 + r() * 0.2 });
    torso.setColorAt(i, COL.set(c)); legL.setColorAt(i, COL.set(r() < 0.5 ? 0x2f3a4a : SKIN[i % 5])); legR.setColorAt(i, COL.set(r() < 0.5 ? 0x2f3a4a : SKIN[i % 5])); head.setColorAt(i, COL.set(SKIN[Math.floor(r() * 5)]));
    load.setColorAt(i, COL.set([0x9ca3af, 0x2563eb, 0xb8894c, 0xe11d48][i % 4])); }
  for (const im of [torso, head, legL, legR, load]) im.instanceColor.needsUpdate = true;
  return { ppl, torso, head, legL, legR, load, n };
}
function stepCrowd(C, t, dt, act) {
  const o = { x: 0, z: 0 }, o2 = { x: 0, z: 0 };
  for (let i = 0; i < C.n; i++) { const q = C.ppl[i];
    if (i >= act) { q.on = false; M4.makeScale(0, 0, 0); for (const im of [C.torso, C.head, C.legL, C.legR, C.load]) im.setMatrixAt(i, M4); continue; }
    if (q.pause > 0) q.pause -= dt; else { q.s += q.dir * q.sp * dt; if (q.s < 0 || q.s > q.p.len) { q.dir *= -1; q.s = Math.max(0, Math.min(q.p.len, q.s)); if (Math.random() < 0.4) q.pause = 1 + Math.random() * 4; } else if (Math.random() < dt * 0.03) q.pause = 2 + Math.random() * 5; }
    q.p.at(q.s, o); q.p.at(Math.min(q.p.len, Math.max(0, q.s + q.dir * 0.5)), o2); const ang = Math.atan2(o2.x - o.x, o2.z - o.z) || 0, nx = Math.cos(ang), nz = -Math.sin(ang), x = o.x + nx * q.lat, z = o.z + nz * q.lat;
    const walk = q.pause > 0 ? 0 : 1; q.on = true; q.x = x; q.z = z; q.a = ang; q.w = walk;
    const sw = Math.sin(t * 7 * q.sp + q.ph) * 0.45 * walk, bob = Math.abs(Math.sin(t * 7 * q.sp + q.ph)) * 0.05 * walk, h = q.h;
    E.set(0, ang, 0); Q.setFromEuler(E); M4.compose(V.set(x, 1.15 * h + bob, z), Q, SC.set(q.skirt ? 1.05 : 0.9, 0.95 * h, q.skirt ? 1.05 : 0.85)); C.torso.setMatrixAt(i, M4);
    M4.compose(V.set(x, 1.86 * h + bob, z), Q, SC.set(0.24, 0.27, 0.24)); C.head.setMatrixAt(i, M4);
    for (const [im, sgn] of [[C.legL, 1], [C.legR, -1]]) { E.set(sw * sgn, ang, 0, 'YXZ'); Q.setFromEuler(E); M4.compose(V.set(x + Math.cos(ang) * 0.14 * sgn, 0.36 * h, z - Math.sin(ang) * 0.14 * sgn), Q, SC.set(1, 0.72 * h, 1)); im.setMatrixAt(i, M4); }
    if (q.basin) { E.set(0, ang, 0); Q.setFromEuler(E); M4.compose(V.set(x, 2.2 * h + bob, z), Q, SC.set(1, 0.22, 1)); } else M4.makeScale(0, 0, 0); C.load.setMatrixAt(i, M4); }
  nearPeople(C, dt);
  for (const im of [C.torso, C.head, C.legL, C.legR, C.load]) im.instanceMatrix.needsUpdate = true;
}

/* v4 LOD: the extras nearest to you are drawn with the CC0 animated people (no name tag, not clickable, never counted);
   the rest stay as the cheap instanced figures. Pool size: Low 6, Medium 14, High 24 (v14.9 lifelike people: 4 / 10 / 16). */
const POOL = { list: [], W: null };
function nearPeople(C, dt) {
  const names = FW.avatar && FW.avatar.people ? FW.avatar.people() : [];
  if (!names.length || !POOL.W) return;
  // v14.9 lifelike people cost more to draw than the v4 ones, so fewer are shown up close (the rest stay simple figures).
  const human = names[0] && /^human_/.test(names[0]), max = human ? (S.tier === 'low' ? 3 : S.tier === 'high' ? 16 : navigator.maxTouchPoints > 0 && Math.min(innerWidth, innerHeight) < 820 ? 5 : 8) : (S.tier === 'low' ? 6 : S.tier === 'high' ? 24 : 14);
  while (POOL.list.length < max) {
    const i = POOL.list.length, obj = FW.assets.get(names[i % names.length]); if (!obj) break;
    FW.avatar.dress(obj, 1 + (i % 5), (i * 3) % 8);
    if (/^human_/.test(obj.userData.model || '')) obj.traverse((o) => { if (o.isMesh) o.castShadow = S.tier === 'high'; }); obj.visible = false; obj.userData.extra = true; POOL.W.add(obj);
    POOL.list.push({ obj, anim: FW.assets.animate(obj) });
  }
  const me = S.me, order = [];
  for (let i = 0; i < C.n; i++) { const q = C.ppl[i]; if (q.on) order.push([(q.x - me.x) ** 2 + (q.z - me.z) ** 2, i]); }
  order.sort((a, b) => a[0] - b[0]);
  M4.makeScale(0, 0, 0);
  POOL.list.forEach((p, k) => {
    const hit = k < max && order[k] && order[k][0] < 70 * 70 ? order[k][1] : -1;
    p.obj.visible = hit >= 0; if (hit < 0) return;
    const q = C.ppl[hit]; p.obj.position.set(q.x, 0, q.z); p.obj.rotation.y = q.a;
    p.anim.play(q.w ? 'Walk' : 'Idle'); p.anim.mixer.update(dt * (q.w ? q.sp * 0.9 : 1));
    for (const im of [C.torso, C.head, C.legL, C.legR, C.load]) im.setMatrixAt(hit, M4);   // hide its cheap twin
  });
}

/* ───────────── build per city ───────────── */
L.build = (c, lay, W) => {
  POOL.list = []; POOL.W = W; FW.build.lay = lay;
  L.cars = []; L.parked = []; L.lit = null; const r = rng(c.id * 911 + 7), ZM = lay.ZM, XE = lay.XE - 10;
  // traffic lanes
  const lanes = [laneX(ZM, 1, -XE, XE, 2.9, true), laneX(ZM, -1, -XE, XE, 2.9, true), laneX(lay.zBack, 1, -XE, XE, 2, false), laneX(lay.zBack, -1, -XE, XE, 2, false)];
  for (const x of lay.streetsX) { const a = laneZ(x, 1, lay.zBack, 56, 2), b = laneZ(x, -1, lay.zBack, 56, 2); a.minor = b.minor = true; lanes.push(a, b); }
  lanes.forEach((ln, i) => { ln.id = i; if (ln.minor == null) ln.minor = false; });
  // v15.6 junction boxes where the side streets meet the main road and the back road: a car waits until the box is clear
  L.boxes = [];
  for (const x of lay.streetsX) { L.boxes.push({ x0: x - 6.5, x1: x + 6.5, z0: ZM - 9, z1: ZM + 9 }, { x0: x - 6.5, x1: x + 6.5, z0: lay.zBack - 5.5, z1: lay.zBack + 5.5 }); }
  const tmpP = { x: 0, z: 0 };
  for (const ln of lanes) { ln.cross = [];   // [s_in, s_out, box] along this lane
    L.boxes.forEach((bx, bi) => { let sIn = null, sOut = null; for (let s2 = 0; s2 <= ln.len; s2 += 0.5) { ln.at(s2, tmpP); const inside = tmpP.x > bx.x0 && tmpP.x < bx.x1 && tmpP.z > bx.z0 && tmpP.z < bx.z1;
        if (inside && sIn === null) sIn = s2; if (inside) sOut = s2; } if (sIn !== null) ln.cross.push([sIn, sOut, bi]); }); }
  L.lanes = lanes;
  const mix = ['danfo', 'danfo', 'keke', 'okada', 'okada', 'car', 'car', 'danfo', 'keke', 'lorry', 'okada', 'car'];
  // v15.18 busier: more traffic on every lane, and delivery bikes (okadas with a cargo box) among it. All of it is
  // ambient scenery like the rest of this file: real IQP Riders are the labelled vehicles from movers.js.
  const per = [13, 13, 7, 7]; lanes.forEach((ln, li) => { const n = li < 4 ? per[li] : 2; for (let i = 0; i < n; i++) { const kind = li >= 4 ? (i % 2 ? 'okada' : 'keke') : mix[(i * 5 + li * 3) % mix.length], v = makeVehicle(kind, Math.floor(r() * 10));
    if (kind === 'okada' && (i + li) % 2 === 0) { const bx = new THREE.Mesh(BOX, cargoMat()); bx.scale.set(0.55, 0.5, 0.55); bx.position.set(-0.6, 1.2, 0); v.add(bx); }
    v.userData.vehicle = true; W.add(v); L.cars.push({ g: v, ln, s: (i / n) * ln.len + r() * 8, sp: kind === 'okada' ? 9 + r() * 4 : kind === 'keke' ? 6 + r() * 2 : 7 + r() * 4, base: 0, pos: { x: 0, z: 0 }, ahead: { x: 0, z: 0 }, kind }); } });
  // v15.6: nobody starts inside a junction
  for (const q of L.cars) for (let k = 0; k < 20; k++) { q.ln.at(q.s, tmpP); if (!L.boxes.some((bx) => tmpP.x > bx.x0 - 3 && tmpP.x < bx.x1 + 3 && tmpP.z > bx.z0 - 3 && tmpP.z < bx.z1 + 3)) break; q.s = (q.s + 3) % q.ln.len; }
  // v15.18: ...and nobody starts on top of another: in each lane, every vehicle starts at least 3 m behind the one ahead
  // (nudging out of a junction used to pile several up just past it)
  const inBox = (ln, s2) => { ln.at(s2, tmpP); return L.boxes.some((bx) => tmpP.x > bx.x0 - 3 && tmpP.x < bx.x1 + 3 && tmpP.z > bx.z0 - 3 && tmpP.z < bx.z1 + 3); };
  for (const ln of lanes) {
    const qs = L.cars.filter((q) => q.ln === ln).sort((a, b) => a.s - b.s); let prev = null;
    for (const q of qs) { const half = (q.g.userData.len || 4) / 2;
      if (prev) { q.s = Math.max(q.s, prev.s + prev.half + half + 3); for (let k = 0; k < 40 && inBox(ln, q.s); k++) q.s += 1.5; }
      q.half = half; prev = q; }
    const over = qs.filter((q) => q.s > ln.len - 2);   // past the end of the lane: those are left out rather than doubled up
    for (const q of over) { q.g.visible = false; q.parked = true; L.cars.splice(L.cars.indexOf(q), 1); q.g.parent && q.g.parent.remove(q.g); }
  }
  // parked: motor park (danfo rows) and okada/keke park
  for (const p of lay.parks) { L.newPark(); const w = p.x1 - p.x0, d = p.z1 - p.z0;
    if (p.kind === 'motor') { const cols = Math.max(1, Math.floor(w / 2.8)), rowsN = Math.max(1, Math.floor(d / 6.5)); for (let rr = 0; rr < rowsN; rr++) for (let k = 0; k < cols; k++) { if (r() < 0.25) continue;
        const v = makeVehicle(r() < 0.8 ? 'danfo' : 'car', Math.floor(r() * 10)), x = p.x0 + 1.4 + k * 2.8, z = p.z0 + 3.2 + rr * 6.5; v.position.set(x, 0, z); v.rotation.y = Math.PI / 2 + (rr % 2 ? Math.PI : 0); W.add(v); L.parked.push(v); park(v); const so = { x0: x - 1.1, x1: x + 1.1, z0: z - 2.7, z1: z + 2.7 }; S.solids.push(so); v.userData.solid = so; } }
    else { for (let k = 0; k < Math.floor(w / 1.6); k++) { if (r() < 0.3) continue; const kind = r() < 0.7 ? 'okada' : 'keke', v = makeVehicle(kind, Math.floor(r() * 10)), x = p.x0 + 1 + k * 1.6, z = p.z0 + 2 + (k % 3) * 0.3 + (kind === 'keke' ? 1 : 0);
        v.position.set(x, 0, z); v.rotation.y = Math.PI / 2 + (r() - 0.5) * 0.3; W.add(v); L.parked.push(v); park(v); if (kind === 'keke') { const so = { cx: x, cz: z, r: 1.1 }; S.solids.push(so); v.userData.solid = so; } }
      for (let k = 0; k < Math.floor(w / 1.8); k++) { if (r() < 0.4) continue; const v = makeVehicle('okada', Math.floor(r() * 10)), x = p.x0 + 1 + k * 1.8, z = p.z1 - 2.5; v.position.set(x, 0, z); v.rotation.y = -Math.PI / 2 + (r() - 0.5) * 0.3; W.add(v); L.parked.push(v); park(v); } } }
  // pedestrian paths: main-road sidewalks, market road, market aisles, forecourt walkways
  const paths = [], seg = (x0, z0, x1, z1, w) => { const len = Math.hypot(x1 - x0, z1 - z0); return { len, w, at(s, o) { const t = s / len; o.x = x0 + (x1 - x0) * t; o.z = z0 + (z1 - z0) * t; return o; } }; };
  const PX = Math.min(160, lay.XE - 10); paths.push(seg(-PX, ZM - 10.8, PX, ZM - 10.8, 2), seg(-PX, ZM + 10.8, PX, ZM + 10.8, 2), seg(lay.streetsX[0], lay.zFore + 6.2, lay.streetsX.at(-1), lay.zFore + 6.2, 1.6));
  for (const q of lay.markets) { paths.push(seg(q.mx - 4.9, q.z0 + 2, q.mx - 4.9, q.z1 + 4, 1.4), seg(q.mx + 4.9, q.z0 + 2, q.mx + 4.9, q.z1 + 4, 1.4), seg(q.mx, q.z1 + 4, q.mx, ZM - 11, 2.4));
    for (let row = 0; row < q.rows - 1; row++) { const z = q.mz + (row - (q.rows - 1) / 2) * 13 + 6.5 - 1; paths.push(seg(q.x0 + 2, z, q.x1 - 2, z, 2.2)); } }
  // v15.18: shoppers in the Grand Market's central avenue and aisles too
  const GM = FW.build.grand, sheds = FW.build.grandStalls || [];
  if (GM) { paths.push(seg(0, GM.z1 - 2, 0, GM.z0 + 2, 5));
    for (const zc of [...new Set(sheds.map((sh) => sh.zc))]) for (const off of [-6.4, 6.4]) paths.push(seg(-125, zc + off, 125, zc + off, 3)); }
  L.crowd = buildCrowd(W, paths, GM ? 240 : 140, c.id * 5 + 3);
  // night lights on vehicles
  if (lightMat) FW.sky.emissive.push(lightMat);
  L.applyDensity();
};
L.makeVehicle = makeVehicle;
let cargo = null;
function cargoMat() { if (!cargo) { cargo = new THREE.MeshStandardMaterial({ color: 0x1f7a4d, roughness: 0.6 }); cargo.userData.keep = true; } return cargo; }
/* v4: one car, danfo, keke and okada in each motor park can be driven. They are kept out of the static batcher
   (userData.dynamic) so they can move; the rest stay merged for speed and are scenery. */
let parkKinds = new Set();
function park(v) { const k = v.userData.kind; if (parkKinds.has(k)) return; parkKinds.add(k); v.userData.dynamic = true; v.userData.drivable = true; }
L.newPark = () => { parkKinds = new Set(); };
L.setDensity = (d) => { L.density = d; L.applyDensity(); };
L.applyDensity = () => { const n = L.cars.length; L.cars.forEach((q, i) => (q.g.visible = i < Math.ceil(n * L.density))); L.active = L.crowd ? Math.round(L.crowd.n * L.density) : 0; };
L.update = (t, dt) => {
  const lit = FW.sky.night > 0.15 || FW.sky.elev < 4; if (lit !== L.lit) { L.lit = lit; for (const q of L.cars) if (q.g.children[1]) q.g.children[1].visible = lit; for (const v of L.parked || []) if (v.children && v.children[1]) v.children[1].visible = lit; }
  const me = S.me, drv = FW.drive && FW.drive.on;
  // v15.6 traffic rules: keep your distance in the lane, and wait for a clear junction (side streets give way to the main road)
  const live = L.cars.filter((q) => q.g.visible), byLane = new Map(), occ = (L.boxes || []).map(() => []), near = (L.boxes || []).map(() => []);
  for (const q of live) { if (!byLane.has(q.ln)) byLane.set(q.ln, []); byLane.get(q.ln).push(q); q.half = (q.g.userData.len || 4) / 2; }
  for (const arr of byLane.values()) arr.sort((a, b) => a.s - b.s);
  for (const q of live) for (const [sIn, sOut, bi] of q.ln.cross || []) {
    if (q.s + q.half > sIn - 1 && q.s - q.half < sOut + 1) occ[bi].push(q);
    else { const d = (sIn - (q.s + q.half) + q.ln.len) % q.ln.len; if (d < 16 && !q.ln.minor) near[bi].push(q); } }
  for (const q of live) { let kr = 1;
    const arr = byLane.get(q.ln); if (arr.length > 1) { const i = arr.indexOf(q), n = arr[(i + 1) % arr.length], gap = ((n.s - q.s + q.ln.len) % q.ln.len) - q.half - n.half; kr = Math.min(kr, FW.clamp((gap - 2.5) / 6, 0, 1)); }
    for (const [sIn, sOut, bi] of q.ln.cross || []) { if (occ[bi].includes(q)) continue;
      const d = (sIn - (q.s + q.half) + q.ln.len) % q.ln.len; if (d > 9) continue;
      const blocked = occ[bi].some((o) => o !== q && o.ln !== q.ln) || (q.ln.minor && near[bi].some((o) => o !== q));
      if (blocked) kr = Math.min(kr, FW.clamp((d - 1) / 5, 0, 1)); }
    q.rule = kr; }
  for (const q of L.cars) { if (!q.g.visible) continue;
    // v4: traffic yields — slows and stops for you (walking on the road or driving) a few metres ahead in its lane
    const fx = q.ahead.x - q.pos.x, fz = q.ahead.z - q.pos.z, fl = Math.hypot(fx, fz) || 1, dx = me.x - q.pos.x, dz = me.z - q.pos.z;
    const along = (dx * fx + dz * fz) / fl, side = Math.abs((-dx * fz + dz * fx) / fl), gap = (q.g.userData.len || 4) / 2 + (drv ? 3.5 : 2);
    const want = Math.min(q.rule == null ? 1 : q.rule, along > 0 && along < gap + 6 && side < (drv ? 2.4 : 1.6) ? Math.max(0, (along - gap) / 6) : 1);
    q.k = q.k == null ? want : want < q.k ? Math.max(want, q.k - dt * 3) : q.k + (want - q.k) * Math.min(1, dt * 2);   // v15.6: brakes firmly, pulls away gently
    q.s = (q.s + q.sp * q.k * dt) % q.ln.len; q.ln.at(q.s, q.pos); q.ln.at((q.s + 1.5) % q.ln.len, q.ahead);
    const ang = Math.atan2(q.ahead.x - q.pos.x, q.ahead.z - q.pos.z); q.g.position.set(q.pos.x, 0, q.pos.z); if (Math.abs(q.ahead.x - q.pos.x) + Math.abs(q.ahead.z - q.pos.z) < 3) q.g.rotation.y = ang - Math.PI / 2;
    if (q.kind === 'okada') q.g.rotation.z = Math.sin(t * 3 + q.s) * 0.03; }
  // One extra steps off the street for each real visitor here, so the street never looks busier than it is.
  L.shown = Math.max(0, (L.active || 0) - (S.peers ? S.peers.size : 0));
  if (L.crowd) stepCrowd(L.crowd, t, dt, L.shown);
};
})();
