/* City construction: ground, roads, plaza + fountain, markets (stalls, gates, billboards, bunting), landmarks, town, trees, vehicles, birds.
   Layout: north = -z (markets), main road at z=20, landmarks south at z=75. Everything is generated; nothing is downloaded. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, T = FW.tex, rng = FW.rng;
const B = (FW.build = { anim: [], mats: [], texs: [], geos: [], matCache: new Map() });
/** Materials are shared by value within a city (same colour/texture/props = same material), which lets the static batcher merge meshes. */
const matKey = (o) => Object.keys(o).sort().map((k) => { const v = o[k]; return k + ':' + (v && v.isTexture ? v.uuid : v && v.isColor ? v.getHex() : v); }).join('|');
const std = (o, unique) => { const k = unique ? null : matKey(o); if (k && B.matCache.has(k)) return B.matCache.get(k); const m = new THREE.MeshStandardMaterial(Object.assign({ roughness: 0.88, metalness: 0 }, o)); B.mats.push(m); if (k) B.matCache.set(k, m); return m; };
const geo = (g) => { B.geos.push(g); return g; };
const shadow = (m, cast = true, recv = true) => { m.castShadow = cast; m.receiveShadow = recv; return m; };
const M4 = new THREE.Matrix4(), Q = new THREE.Quaternion(), V = new THREE.Vector3(), SC = new THREE.Vector3(), E = new THREE.Euler(), COL = new THREE.Color();
const unitBox = new THREE.BoxGeometry(1, 1, 1), unitCyl = new THREE.CylinderGeometry(1, 1, 1, 10), unitSph = new THREE.SphereGeometry(1, 10, 8);
// v15.20: a simple ball for the Grand Market's ~4,000 produce heaps (72 triangles, not 140): they were two thirds of every frame
const unitPile = new THREE.SphereGeometry(1, 9, 5), unitPost = new THREE.CylinderGeometry(1, 1, 1, 6, 1, true);   // v15.30 posts: 16 cm wide, no lids
function put(im, i, x, y, z, sx, sy, sz, ry = 0, color) { E.set(0, ry, 0); Q.setFromEuler(E); M4.compose(V.set(x, y, z), Q, SC.set(sx, sy, sz)); im.setMatrixAt(i, M4); if (color !== undefined) im.setColorAt(i, COL.set(color)); }
function inst(geom, mat, n) { const im = new THREE.InstancedMesh(geom, mat, n); im.frustumCulled = false; return im; }
/** v15.30: splits a city-wide set of small things into squares, so the ones behind you or far away are not drawn.
    B.nearUpdate hides the squares further than `far` metres. */
function squares(W, im, cell, far) {
  const by = new Map(), col = new THREE.Color();
  for (let i = 0; i < im.count; i++) { im.getMatrixAt(i, M4); const k = Math.floor(M4.elements[12] / cell) + ',' + Math.floor(M4.elements[14] / cell); if (!by.has(k)) by.set(k, []); by.get(k).push(i); }
  for (const ids of by.values()) { const q = new THREE.InstancedMesh(im.geometry, im.material, ids.length);
    ids.forEach((id, j) => { im.getMatrixAt(id, M4); q.setMatrixAt(j, M4); if (im.instanceColor) { im.getColorAt(id, col); q.setColorAt(j, col); } });
    q.castShadow = im.castShadow; q.receiveShadow = im.receiveShadow; q.computeBoundingSphere(); q.userData.noBatch = true; W.add(q);
    B.near.push({ m: q, x: q.boundingSphere.center.x, z: q.boundingSphere.center.z, far: far + q.boundingSphere.radius }); }
  im.removeFromParent(); im.dispose();
}
B.near = [];
B.nearUpdate = () => { const me = S.me; for (const q of B.near) q.m.visible = Math.hypot(q.x - me.x, q.z - me.z) < q.far; };
function box(w, h, d, mat, x = 0, y = 0, z = 0) { const m = shadow(new THREE.Mesh(unitBox, mat)); m.scale.set(w, h, d); m.position.set(x, y + h / 2, z); return m; }
function cyl(r, h, mat, x = 0, y = 0, z = 0, r2) { const m = shadow(new THREE.Mesh(geo(new THREE.CylinderGeometry(r2 === undefined ? r : r2, r, h, 14)), mat)); m.position.set(x, y + h / 2, z); return m; }

/* produce colours from the product name (visual flavour only) */
const PRODUCE = [[/tomato|pepper|chili|chilli|strawberr/i, [0xd63a2b, 0xe0522f, 0xc22b22]], [/onion|beet|eggplant|garden egg|aubergine/i, [0x7b3f8c, 0x9b59b6, 0xa8527a]],
  [/yam|cassava|potato|ginger|tuber|garri|gari/i, [0x9c6b3c, 0xb98a55, 0x8a5a2b]], [/maize|corn|plantain|banana|mango|pineapple|lemon|orange|citrus|pawpaw|papaya/i, [0xf2c230, 0xe8a817, 0xf6d55c]],
  [/bean|cocoa|coffee|groundnut|peanut|sesame|nut/i, [0x6b4423, 0x8a5a2b, 0x5a3820]], [/cabbage|lettuce|spinach|ugu|pumpkin|okra|cucumber|vegetable|herb|leaf|avocado|watermelon/i, [0x2f9e44, 0x56b948, 0x3f8f3a]],
  [/rice|wheat|millet|sorghum|grain|flour|oat/i, [0xe8dcc0, 0xd8c9a0, 0xefe6cf]]];
B.produceColors = (name, seed) => { for (const [re, cols] of PRODUCE) if (re.test(name || '')) return cols; const base = [[0xd63a2b, 0xf2c230, 0x2f9e44], [0x9c6b3c, 0xe8dcc0, 0x7b3f8c], [0x56b948, 0xe0522f, 0xf6d55c]]; return base[seed % 3]; };

/* ───────────── stall ───────────── */
function stallMesh(data, slot, marketId) {
  const g = new THREE.Group(), taken = !!data, theme = taken ? (+data.theme || 0) : 0;
  const wood = std({ map: T.wood(), color: taken ? 0xffffff : 0x9a9a9a }), fabMat = std({ map: taken ? T.fabric(theme, [3, 1]) : null, color: taken ? 0xffffff : 0x7f8c8d, side: THREE.DoubleSide, roughness: 0.95 });
  g.add(box(5.4, 1.1, 2.2, wood, 0, 0, 0.4)); const top = box(5.6, 0.12, 2.4, std({ color: taken ? 0xd8b98a : 0x8f8f8f }), 0, 1.1, 0.4); g.add(top);
  if (taken) { const ap = new THREE.Mesh(geo(new THREE.PlaneGeometry(5.3, 0.8)), std({ map: T.fabric(theme + 2, [3, 1]), side: THREE.DoubleSide })); ap.position.set(0, 0.62, 1.52); g.add(ap); }
  g.add(box(5.8, 3.3, 0.2, wood, 0, 0, -1.25)); g.add(box(5.2, 0.1, 0.6, wood, 0, 1.6, -0.95)); g.add(box(5.2, 0.1, 0.6, wood, 0, 2.3, -0.95));
  const aw = shadow(new THREE.Mesh(geo(new THREE.PlaneGeometry(6.6, 3.7)), fabMat)); aw.rotation.x = -Math.PI / 2 + 0.3; aw.position.set(0, 3.55, 0.3); g.add(aw);
  const vm = std({ color: taken ? new THREE.Color(T.themeColor(theme)).offsetHSL(0, 0, 0.12) : 0x6f7b7c, side: THREE.DoubleSide });
  for (let i = 0; i < 8; i++) { const sc = shadow(new THREE.Mesh(geo(new THREE.CircleGeometry(0.41, 10, Math.PI, Math.PI)), vm), true, false); sc.position.set(-2.88 + i * 0.825, 3.3, 2.1); g.add(sc); }
  for (const x of [-3, 3]) for (const z of [-1.1, 2.0]) g.add(cyl(0.09, z < 0 ? 3.3 : 3.5, wood, x, 0, z));
  if (taken) {
    const r = rng(data.id * 97 + slot * 7 + 3), cols = B.produceColors(data.featured_name, data.id), nC = 6;
    const crates = inst(unitBox, std({ map: T.wood(), color: 0xd8b98a }), nC), piles = inst(unitSph, std({ roughness: 0.6 }), nC * 9);
    for (let i = 0; i < nC; i++) { const cx = -2.1 + i * 0.84; put(crates, i, cx, 1.42, 0.5, 0.72, 0.3, 0.8);
      for (let k = 0; k < 9; k++) { const a = k < 6 ? (k / 6) * 6.283 : 0, rr = k < 6 ? 0.2 : 0, y = k < 6 ? 1.68 : 1.9; put(piles, i * 9 + k, cx + Math.cos(a) * rr, y + r() * 0.04, 0.5 + Math.sin(a) * rr, 0.22, 0.2, 0.22, 0, cols[(i + k) % cols.length]); } }
    crates.castShadow = piles.castShadow = true; g.add(crates, piles);
    for (let i = 0; i < 3; i++) { const s = shadow(new THREE.Mesh(unitBox, std({ color: 0xd9c9a2, roughness: 1 }))); s.scale.set(0.9, 0.5, 0.6); s.position.set(-2.4 + i * 0.5, 0.25, 1.9); s.rotation.y = r() * 0.5; g.add(s); }
    // sign board on the roof (readable from afar)
    const st = T.sign(data.title, data.tagline, theme), sm = new THREE.MeshBasicMaterial({ map: st, transparent: true }); B.texs.push(st); B.mats.push(sm);
    const sg = new THREE.Mesh(geo(new THREE.PlaneGeometry(4.6, 1.44)), sm); sg.position.set(0, 4.95, 1.2); g.add(sg);
    const sg2 = sg.clone(); sg2.rotation.y = Math.PI; sg2.position.z = 1.15; g.add(sg2);
    // seller banner on the back wall (approved image, otherwise generated from the tagline)
    const bw = new THREE.Mesh(geo(new THREE.PlaneGeometry(5.4, 1.8)), std({ color: 0xffffff }, true)); bw.position.set(0, 2.9, -1.12); g.add(bw);
    const bannerTex = bannerTexture(data); bw.material.map = bannerTex; bw.material.emissiveMap = bannerTex; bw.material.emissive = new THREE.Color(0xffffff); bw.material.emissiveIntensity = 0.12;
    if (data.featured_name) { const tag = T.labelSprite(data.featured_name, FW.money(data.featured_price) + ' / ' + (data.featured_unit || 'unit'), 0.42, { bg: 'rgba(20,50,30,.9)' }); tag.position.set(0, 2.05, 1.5); g.add(tag); }
    // lantern
    const lm = std({ color: 0x332200, emissive: 0xffc46b, emissiveIntensity: 0, roughness: 0.4 }); lm.userData.base = 2.2; FW.sky.emissive.push(lm);
    for (const x of [-2.4, 2.4]) { const l = shadow(new THREE.Mesh(geo(new THREE.SphereGeometry(0.16, 10, 8)), lm), false, false); l.position.set(x, 3.15, 2.0); g.add(l);
      const gl = new THREE.Sprite(new THREE.SpriteMaterial({ map: T.glow(), transparent: true, opacity: 0, depthWrite: false, blending: THREE.AdditiveBlending, fog: false })); gl.scale.set(2.4, 2.4, 1); gl.position.set(x, 3.15, 2.0); g.add(gl); FW.sky.lamps.push(gl); }
  } else {
    const sm = new THREE.MeshBasicMaterial({ map: T.sign('Open stall', 'Sellers: claim this spot', 0, false), transparent: true }); B.mats.push(sm);
    const sg = new THREE.Mesh(geo(new THREE.PlaneGeometry(3.6, 1.12)), sm); sg.position.set(0, 4.4, 1.2); g.add(sg);
    const ring = new THREE.Mesh(geo(new THREE.RingGeometry(2.6, 2.9, 40)), new THREE.MeshBasicMaterial({ color: 0x22c55e, transparent: true, opacity: 0.0, side: THREE.DoubleSide })); B.mats.push(ring.material);
    ring.rotation.x = -Math.PI / 2; ring.position.set(0, 0.06, 0.4); g.add(ring); g.userData.ring = ring;
  }
  if (taken) S.stallObjs[+data.id] = g;
  if (taken && +data.featured) { // paid "featured stall": gold marker that bobs above the sign (labelled in the stall panel)
    const star = T.labelSprite('★ Featured', null, 0.45, { bg: 'rgba(250,204,21,.95)', fg: '#1a1400' }); B.badge(g, 'featured', star); g.userData.dynamic = true;
    B.anim.push((t) => { star.position.y = 6.3 + Math.sin(t * 2 + slot) * 0.15; }); }
  const hit = new THREE.Mesh(new THREE.BoxGeometry(6.4, 4.4, 3.8), new THREE.MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false, visible: false })); B.geos.push(hit.geometry); B.mats.push(hit.material);
  hit.position.set(0, 2.2, 0.4); hit.userData.pick = { type: 'stall', marketId, slot, data, name: taken ? data.title : 'Open stall' }; g.add(hit); S.pickables.push(hit);
  return g;
}
function bannerTexture(data) {
  const c = document.createElement('canvas'); c.width = 600; c.height = 200; const g = c.getContext('2d'), t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; B.texs.push(t);
  const draw = () => { const f = T.fabric(+data.theme || 0, [1, 1]); g.drawImage(f.image, 0, 0, 600, 200); g.fillStyle = 'rgba(0,0,0,.4)'; g.fillRect(0, 0, 600, 200); g.fillStyle = '#fff'; g.textAlign = 'center'; g.font = '800 46px system-ui'; g.fillText(data.title.slice(0, 22), 300, 92);
    g.font = '28px system-ui'; g.fillStyle = '#ffeaa7'; g.fillText((data.tagline || 'Fresh from the farm').slice(0, 44), 300, 140); t.needsUpdate = true; };
  draw();
  if (data.banner_path) { const im = new Image(); im.onload = () => { g.drawImage(im, 0, 0, 600, 200); t.needsUpdate = true; }; im.src = FW.siteImg(data.banner_path); }
  return t;
}

/* ───────────── billboards ───────────── */
function billboardMesh(slotData, slot, marketId, mk) {
  const g = new THREE.Group(), steel = std({ color: 0x3b4650, metalness: 0.5, roughness: 0.5 });
  for (const x of [-3.2, 3.2]) g.add(cyl(0.18, 8.5, steel, x, 0, -0.2));
  g.add(box(10.8, 6.45, 0.45, steel, 0, 5.6, -0.15));
  const tx = T.board(slotData, null); B.texs.push(tx);
  const mat = std({ color: 0xffffff, map: tx, emissive: 0xffffff, emissiveMap: tx, emissiveIntensity: 0.25 }); mat.userData.base = 0.25; B.mats.push(mat);
  const p = new THREE.Mesh(geo(new THREE.PlaneGeometry(10, 5.625)), mat); p.position.set(0, 8.825, 0.1); p.userData.noBatch = true; g.add(p);
  if (slotData && slotData.image_path) { const im = new Image(); im.onload = () => { const c2 = T.board(slotData, im); mat.map = c2; mat.emissiveMap = c2; mat.needsUpdate = true; B.texs.push(c2); }; im.src = FW.siteImg(slotData.image_path); }
  const lamp = new THREE.Mesh(unitSph, std({ color: 0xffffff, emissive: 0xfff0c0, emissiveIntensity: 0 })); lamp.scale.setScalar(0.2); lamp.position.set(0, 12.4, 0.5); lamp.material.userData.base = 3; FW.sky.emissive.push(lamp.material); g.add(lamp);
  const hit = new THREE.Mesh(new THREE.BoxGeometry(10.4, 6, 1.2), new THREE.MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false, visible: false })); B.geos.push(hit.geometry); B.mats.push(hit.material);
  hit.position.set(0, 8.82, 0.2); hit.userData.pick = { type: 'board', marketId, slot, data: slotData, name: slotData ? slotData.headline : 'Advertise here' }; g.add(hit); S.pickables.push(hit);
  g.userData.panel = p; g.userData.board = slotData; return g;
}

/* ───────────── landmarks (stylised, not survey-accurate) ───────────── */
function landmark(kind, seed) {
  const g = new THREE.Group(), stone = std({ color: 0xdcd2ba, roughness: 0.8 }), dark = std({ color: 0x8a7a5a }), r = rng(seed);
  const glass = (floors, cols) => { const f = T.facade(floors, cols, 30 + (seed % 30)); const m = std({ map: f.map, emissiveMap: f.emissiveMap, emissive: 0xffffff, emissiveIntensity: 0, roughness: 0.6 }); m.userData.base = 1.1; FW.sky.emissive.push(m); return m; };
  if (kind === 'tower') { let y = 0; [[9, 16, 6], [7, 14, 5], [5, 12, 4]].forEach(([w, hh, fl]) => { g.add(box(w, hh, w, glass(fl, 5), 0, y, 0)); y += hh; g.add(box(w + 0.8, 0.8, w + 0.8, stone, 0, y, 0)); y += 0.8; });
    g.add(cyl(0.18, 14, dark, 0, y, 0)); g.userData.r = 7; g.userData.h = y + 14; g.userData.sink = 0; }
  else if (kind === 'hall') { g.add(box(28, 10, 16, glass(3, 9), 0, 0, 0)); g.add(box(30, 1.2, 18, stone, 0, 10, 0));
    for (let i = 0; i < 8; i++) g.add(cyl(0.7, 10, stone, -12.25 + i * 3.5, 0, 9.2)); g.add(box(28, 1, 3, stone, 0, 10, 9.2));
    const roof = shadow(new THREE.Mesh(geo(new THREE.ConeGeometry(14.5, 4.2, 3)), stone)); roof.rotation.y = Math.PI / 2; roof.scale.set(0.6, 1, 1.0); roof.position.set(0, 12.4, 9.2); roof.rotation.set(0, Math.PI / 2, 0); roof.scale.set(0.4, 1, 1.3); g.add(roof);
    const dome = shadow(new THREE.Mesh(geo(new THREE.SphereGeometry(7, 22, 12, 0, Math.PI * 2, 0, Math.PI / 2)), std({ color: 0x8fb4a2, metalness: 0.3, roughness: 0.4 }))); dome.position.y = 11.2; g.add(dome); g.add(cyl(0.3, 4, dark, 0, 18.2, 0)); g.userData.r = 15; g.userData.h = 23; }
  else if (kind === 'arch') { for (const x of [-9, 9]) g.add(box(3.4, 15, 3.4, stone, x, 0, 0)); const a = shadow(new THREE.Mesh(geo(new THREE.TorusGeometry(9, 1.7, 10, 28, Math.PI)), stone)); a.position.y = 14.5; a.scale.set(1, 0.9, 1.6); g.add(a); g.userData.r = 5; g.userData.h = 27; g.userData.pillars = [[-9, 2.2], [9, 2.2]]; }
  else if (kind === 'monument') { for (let i = 0; i < 4; i++) g.add(box(14 - i * 2, 1, 14 - i * 2, i % 2 ? stone : dark, 0, i, 0)); const ob = shadow(new THREE.Mesh(geo(new THREE.CylinderGeometry(1.6, 3.2, 26, 4)), stone)); ob.position.y = 17; ob.rotation.y = Math.PI / 4; g.add(ob);
    const cap = shadow(new THREE.Mesh(geo(new THREE.ConeGeometry(2.3, 4, 4)), std({ color: 0xd4af37, metalness: 0.7, roughness: 0.3 }))); cap.position.y = 32; cap.rotation.y = Math.PI / 4; g.add(cap); g.userData.r = 8; g.userData.h = 36; }
  else if (kind === 'hill') { const m = shadow(new THREE.Mesh(geo(new THREE.SphereGeometry(24, 24, 14, 0, Math.PI * 2, 0, Math.PI / 2)), std({ color: 0x7a8b4f, roughness: 1 })), false, true); m.scale.set(1.2, 0.78, 1); g.add(m);
    for (let i = 0; i < 14; i++) { const a = r() * 6.283, d = r() * 17, t = new THREE.Mesh(geo(new THREE.ConeGeometry(1.4, 4, 7)), std({ color: 0x2f6b34 })); t.position.set(Math.cos(a) * d * 1.2, 9 * (1 - (d / 24) ** 2) * 0.9, Math.sin(a) * d); g.add(t); } g.userData.r = 20; g.userData.h = 20; }
  else if (kind === 'rock') { const rm = std({ color: 0x7b6f63, roughness: 1, flatShading: true }); for (let i = 0; i < 6; i++) { const m = shadow(new THREE.Mesh(geo(new THREE.DodecahedronGeometry(6 + r() * 8, 1)), rm)); m.position.set((r() - 0.5) * 22, 4 + r() * 6, (r() - 0.5) * 14); m.scale.set(1.2, 0.9 + r() * 0.5, 1); m.rotation.set(r(), r(), r()); g.add(m); } g.userData.r = 16; g.userData.h = 18; }
  else if (kind === 'bridge') { const dm = std({ color: 0x9aa0a6, roughness: 0.7 }); g.add(box(48, 1.2, 7, dm, 0, 5.2, 0)); for (let i = 0; i < 4; i++) { const a = shadow(new THREE.Mesh(geo(new THREE.TorusGeometry(5, 0.8, 8, 16, Math.PI)), dm)); a.position.set(-18 + i * 12, 0.6, 0); g.add(a); }
    for (let i = 0; i <= 12; i++) { g.add(cyl(0.12, 1.4, dark, -22 + i * 4, 6.4, 3.2)); g.add(cyl(0.12, 1.4, dark, -22 + i * 4, 6.4, -3.2)); } g.userData.r = 6; g.userData.h = 8; g.userData.rects = [[-24, 24, -3.5, 3.5]]; }
  else { g.add(box(12, 20, 12, glass(6, 4), 0, 0, 0)); g.add(box(13, 1, 13, stone, 0, 20, 0)); g.userData.r = 8; g.userData.h = 21; }
  return g;
}

/* ───────────── trees (instanced) ───────────── */
function trees(biome, city, count, ok) {
  const r = rng(city.id * 7919 + 1), kinds = biome === 'tropical' ? ['palm', 'broad', 'broad'] : biome === 'savanna' ? ['acacia', 'acacia', 'baobab'] : ['palm', 'scrub', 'scrub'];
  const pts = []; for (let i = 0, tries = 0; i < count && tries < count * 8; tries++) { const x = (r() - 0.5) * 560, z = (r() - 0.5) * 300 - 10; if (ok(x, z)) { pts.push([x, z, kinds[Math.floor(r() * kinds.length)], r()]); i++; } }
  S.treeSpots = (S.treeSpots || []).concat(pts.map(([x, z]) => [x, z]));
  const trunkM = std({ color: 0x6b4a2b }), leafM = std({ color: biome === 'tropical' ? 0x2f7d3a : biome === 'savanna' ? 0x6b8a3a : 0x6f7a3f, roughness: 1 }), leafM2 = std({ color: 0x3d8f3f });
  const tr = inst(unitCyl, trunkM, pts.length), cr = inst(unitSph, leafM, pts.length), cr2 = inst(unitSph, leafM2, pts.length); tr.castShadow = cr.castShadow = cr2.castShadow = true;
  pts.forEach(([x, z, k, q], i) => { let h, w, ch, cw, cy;
    if (k === 'palm') { h = 9 + q * 5; w = 0.28; ch = 1.2; cw = 3.4; cy = h; } else if (k === 'baobab') { h = 7 + q * 3; w = 1.8; ch = 3.2; cw = 5.5; cy = h + 1.2; } else if (k === 'acacia') { h = 5 + q * 2.5; w = 0.28; ch = 1.0; cw = 4.8; cy = h + 0.4; } else if (k === 'scrub') { h = 1.2; w = 0.1; ch = 1.0; cw = 1.6; cy = 1.1; } else { h = 4 + q * 3; w = 0.4; ch = 3.4 + q * 1.5; cw = 3.2 + q; cy = h + 1.8; }
    put(tr, i, x, h / 2, z, w, h, w); put(cr, i, x, cy, z, cw, ch, cw, q * 6); put(cr2, i, x + 0.8, cy + ch * 0.55, z - 0.4, cw * 0.65, ch * 0.7, cw * 0.65); });
  const grp = new THREE.Group(); grp.add(tr, cr, cr2); pts.forEach(([x, z, k, q]) => { if (Math.abs(x) < 200 && z > -150 && z < 140 && k !== 'scrub') S.solids.push({ cx: x, cz: z, r: k === 'baobab' ? 2.2 : 0.7 }); }); return grp;
}

/* ───────────── bunting ───────────── */
function bunting(x0, x1, z, y, seed) {
  const n = Math.round((x1 - x0) / 1.1), cols = [0xe74c3c, 0xf1c40f, 0x2ecc71, 0x3498db, 0x9b59b6, 0xe67e22], mat = std({ side: THREE.DoubleSide, roughness: 1 }), tri = geo(new THREE.ConeGeometry(0.34, 0.7, 3));
  const im = inst(tri, mat, n), r = rng(seed); for (let i = 0; i < n; i++) { const t = i / (n - 1), x = x0 + (x1 - x0) * t, sag = Math.sin(t * Math.PI) * 1.1; put(im, i, x, y - sag - 0.35, z, 1, 1, 0.2, 0, cols[Math.floor(r() * cols.length)]); }
  for (let i = 0; i < n; i++) { const t = i / (n - 1), x = x0 + (x1 - x0) * t, sag = Math.sin(t * Math.PI) * 1.1; E.set(Math.PI, 0, 0); Q.setFromEuler(E); M4.compose(V.set(x, y - sag - 0.35, z), Q, SC.set(1, 1, 0.2)); im.setMatrixAt(i, M4); }
  im.instanceMatrix.needsUpdate = true; if (im.instanceColor) im.instanceColor.needsUpdate = true; const g = new THREE.Group(); g.add(im);
  const line = new THREE.Line(geo(new THREE.BufferGeometry().setFromPoints(Array.from({ length: 24 }, (_, i) => new THREE.Vector3(x0 + (x1 - x0) * i / 23, y - Math.sin(i / 23 * Math.PI) * 1.1, z)))), new THREE.LineBasicMaterial({ color: 0x3a2a14 })); B.mats.push(line.material); g.add(line);
  g.userData.dynamic = true; B.anim.push((t) => { g.rotation.z = Math.sin(t * 1.3 + seed) * 0.01; g.position.y = Math.sin(t * 2.1 + seed) * 0.03; }); return g;
}

/* ───────────── v3 district: roads, storey buildings, poles + wires (all instanced, all generated) ───────────── */
function putE(im, i, x, y, z, sx, sy, sz, rx, ry, color) { E.set(rx, ry, 0, 'YXZ'); Q.setFromEuler(E); M4.compose(V.set(x, y, z), Q, SC.set(sx, sy, sz)); im.setMatrixAt(i, M4); if (color !== undefined) im.setColorAt(i, COL.set(color)); }
const prism = (() => { const sh = new THREE.Shape([new THREE.Vector2(-0.5, 0), new THREE.Vector2(0.5, 0), new THREE.Vector2(0, 1)]); const g = new THREE.ExtrudeGeometry(sh, { depth: 1, bevelEnabled: false }); g.rotateY(Math.PI / 2); g.translate(-0.5, 0, 0); return g; })();
const PAINT = [0xf3e9d2, 0xcfe3f2, 0xf6d7b0, 0xd9ecc6, 0xffffff, 0xf0c987, 0xefc7c2, 0xc7d9d0, 0xe9d8a6, 0xbfe0e8, 0xf2d0a4];
const AWN = [0xc0392b, 0x1f7a4d, 0x1f4e9c, 0xe67e22, 0xf1c40f, 0x7d3c98, 0x16a085, 0x2c3e50];

/** Collects building specs, then emits instanced meshes grouped by (floors, width) so facade windows are never stretched. */
const STYLE = { coastal: { paint: PAINT, pitched: 0.8 }, sahel: { paint: [0xc98f5a, 0xb87a4b, 0xd9a874, 0xe3c193, 0xc4834f, 0xd7b58a], pitched: 0.12 }, north: { paint: [0xf4f1ea, 0xeee6d4, 0xe9dcc0, 0xffffff, 0xd9e6ee, 0xf1e5cf], pitched: 0.02 },
  // v14 regional kits: wall colours, share of pitched roofs and roof colour (multiplied over the zinc texture)
  yoruba: { paint: [0xe8d2b0, 0xd9b48a, 0xf0e0c4, 0xc9a37a, 0xefe6d6, 0xdcc6a6], pitched: 0.9, roof: 0x9c6b4e, maxF: 3 },
  delta: { paint: [0xf2e4cc, 0xcfe0d6, 0xf6d9b8, 0xe6efe0, 0xffffff, 0xd8e8ee], pitched: 0.75, roof: 0xb0b6b8, maxF: 4 },
  highland: { paint: [0xc8b9a6, 0xb5a28c, 0xd9cdbd, 0xa98f76, 0xe2d8c8, 0x9f8d7b], pitched: 0.95, roof: 0x8e3b2a, maxF: 5 },
  south: { paint: [0xf1ede4, 0xe5ddcf, 0xd9d2c4, 0xf7f3ec, 0xcfc6b6, 0xe9e2d6], pitched: 0.97, roof: 0x7d4a37, maxF: 2 } };
/** Regional building style from the city's location: North African white cubes, Sahel earth tones with flat roofs, zinc roofs elsewhere. */
B.styleFor = (c) => ['MA', 'DZ', 'TN', 'LY', 'EG', 'MR'].includes(c.cc) ? 'north' : (+c.lat > 10.5 && ['NG', 'NE', 'ML', 'BF', 'TD', 'SD', 'SN', 'GM', 'CM', 'ER', 'DJ'].includes(c.cc)) ? 'sahel'
  : ['ZA', 'BW', 'NA', 'LS', 'SZ', 'ZW', 'MZ', 'ZM', 'MW'].includes(c.cc) ? 'south' : ['KE', 'ET', 'RW', 'UG', 'BI', 'TZ'].includes(c.cc) ? 'highland'
  : c.cc === 'NG' && +c.lng < 5.2 ? 'yoruba' : c.cc === 'NG' ? 'delta' : 'coastal';
function District(seed, style = 'coastal') {
  const r = rng(seed), list = [], ST = STYLE[style] || STYLE.coastal;
  return {
    /** A row of buildings whose fronts sit on a line from (ax,az) going (dx,dz) for `len` metres; (nx,nz) points from the building to the road. */
    row(ax, az, dx, dz, len, nx, nz, o = {}) {
      let s = 0; const minF = o.minF || 1, maxF = Math.min(o.maxF || 4, ST.maxF || 9);
      while (s < len - 6) { const wi = Math.floor(r() * 3), w = [8, 10, 12][wi]; if (s + w > len) break; const depth = 9 + r() * 5, fl = minF + Math.floor(Math.pow(r(), 1.4) * (maxF - minF + 1));
        const cxl = s + w / 2; if (!(o.skip && o.skip(ax + dx * cxl, az + dz * cxl))) list.push({ x: ax + dx * cxl - nx * (depth / 2 + (o.setback || 0)), z: az + dz * cxl - nz * (depth / 2 + (o.setback || 0)), w, d: depth, fl, wi, ry: Math.atan2(nx, nz), nx, nz, paint: ST.paint[Math.floor(r() * ST.paint.length)], r: r(), solid: o.solid !== false });
        s += w + 0.6 + r() * 2.2; }
    },
    emit(grp) {
      B.genList = list;   // v15.6: rooftop billboards use these
      const groups = new Map(); for (const q of list) { const k = q.fl + '_' + q.wi; if (!groups.has(k)) groups.set(k, []); groups.get(k).push(q); }
      const FH = 3.3; let pitched = 0, flat = 0, tanks = 0, awn = 0, balc = 0, dishes = 0;
      for (const q of list) { if (q.fl <= 2 && q.r < ST.pitched) pitched++; else { flat++; tanks++; if (q.r > 0.55) dishes++; } if (q.r < 0.7 || q.fl === 1) awn++; if (q.fl >= 2 && q.r > 0.4) balc += q.fl - 1; }
      for (const [k, arr] of groups) { const [fl, wi] = k.split('_').map(Number), f = T.storey(fl, [3, 4, 5][wi], fl * 7 + wi), m = std({ map: f.map, emissiveMap: f.emissiveMap, emissive: 0xffffff, emissiveIntensity: 0, roughness: 0.92 }); m.userData.base = 1.2; FW.sky.emissive.push(m);
        const im = inst(unitBox, m, arr.length); im.castShadow = im.receiveShadow = true; arr.forEach((q, i) => put(im, i, q.x, (fl * FH + 0.3) / 2, q.z, q.w, fl * FH + 0.3, q.d, q.ry, q.paint)); im.instanceMatrix.needsUpdate = true; im.instanceColor.needsUpdate = true; grp.add(im); }
      const zinc = std({ map: T.zinc(0.6), color: ST.roof || 0xffffff, roughness: 0.55, metalness: 0.45, side: THREE.DoubleSide }), conc = std({ map: T.concrete(), color: 0xd8d2c4 }), black = std({ color: 0x1d1f22, roughness: 0.5 }), white = std({ color: 0xe8e8e8, roughness: 0.4, metalness: 0.3 });
      const roofs = inst(prism, zinc, pitched), para = inst(unitBox, conc, flat), tank = inst(unitCyl, black, tanks), dish = inst(unitSph, white, dishes), aw = inst(unitBox, std({ roughness: 0.9 }), awn), slab = inst(unitBox, conc, balc), rail = inst(unitBox, std({ color: 0x2b2b2b, metalness: 0.4, roughness: 0.6 }), balc);
      let a = 0, b2 = 0, c = 0, d = 0, e2 = 0, f2 = 0;
      for (const q of list) { const H = q.fl * FH + 0.3, sy = Math.sin(q.ry), cy = Math.cos(q.ry);
        const loc = (lx, lz) => [q.x + lx * cy + lz * sy, q.z - lx * sy + lz * cy];       // local building coords -> world (local +z = front)
        if (q.fl <= 2 && q.r < ST.pitched) putE(roofs, a++, q.x, H, q.z, q.w + 0.9, 1.4 + q.w * 0.06, q.d + 0.9, 0, q.ry + Math.PI / 2);
        else { putE(para, b2++, q.x, H + 0.3, q.z, q.w + 0.25, 0.6, q.d + 0.25, 0, q.ry); const [tx, tz] = loc((q.r - 0.5) * q.w * 0.6, -q.d * 0.25); putE(tank, c++, tx, H + 1.05, tz, 0.75, 1.5, 0.75, 0, 0);
          if (q.r > 0.55) { const [dx2, dz2] = loc(q.w * 0.35, q.d * 0.3); putE(dish, d++, dx2, H + 0.9, dz2, 0.45, 0.45, 0.12, -0.5, q.ry); } }
        if (q.r < 0.7 || q.fl === 1) { const [ax2, az2] = loc(0, q.d / 2 + 0.75); putE(aw, e2++, ax2, 3.05, az2, q.w * 0.92, 0.07, 1.5, 0.22, q.ry, AWN[Math.floor(q.r * 97) % AWN.length]); }
        if (q.fl >= 2 && q.r > 0.4) for (let fl = 1; fl < q.fl; fl++) { const [bx, bz] = loc((q.r - 0.5) * q.w * 0.3, q.d / 2 + 0.5); putE(slab, f2, bx, fl * FH + 0.1, bz, q.w * 0.55, 0.16, 1.0, 0, q.ry); const [rx, rz] = loc((q.r - 0.5) * q.w * 0.3, q.d / 2 + 0.98); putE(rail, f2++, rx, fl * FH + 0.65, rz, q.w * 0.55, 0.95, 0.06, 0, q.ry); }
        if (q.solid) { const hw = Math.abs(q.nz) > 0.5 ? q.w / 2 : q.d / 2, hd = Math.abs(q.nz) > 0.5 ? q.d / 2 : q.w / 2; S.solids.push({ x0: q.x - hw, x1: q.x + hw, z0: q.z - hd, z1: q.z + hd }); } }
      for (const im of [roofs, para, tank, dish, aw, slab, rail]) { im.castShadow = true; im.receiveShadow = true; im.instanceMatrix.needsUpdate = true; if (im.instanceColor) im.instanceColor.needsUpdate = true; grp.add(im); }
      B.buildings = list; return list.length;
    },
  };
}

/** A road strip with gutters, kerbs and sidewalks. axis 'x' = runs east-west at z=c; 'z' = runs north-south at x=c. */
function roadStrip(W, axis, c, from, to, width, side = 2.6, gaps = [], cutRoad = false) {
  // split [from,to] around crossings so sidewalks/kerbs never run across another road
  const segs = []; let a = from; for (const [g0, g1] of gaps.slice().sort((p, q) => p[0] - q[0])) { if (g1 <= a || g0 >= to) continue; if (g0 > a) segs.push([a, g0]); a = Math.max(a, g1); } if (a < to) segs.push([a, to]);
  const g = new THREE.Group(), gut = std({ color: 0x2a2620, roughness: 1 }), kerb = std({ map: T.concrete(), color: 0xcfc8b8 });
  const pv = T.paving('#bfb194').clone(); pv.needsUpdate = true; pv.repeat.set((to - from) / 3, side / 3); B.texs.push(pv); const swm = std({ map: pv });
  const strip = (s0, s1, w, mat, y, off) => { const m = new THREE.Mesh(geo(new THREE.PlaneGeometry(s1 - s0, w)), mat); m.rotation.x = -Math.PI / 2; m.position.set((s0 + s1) / 2, y, off); m.receiveShadow = true; g.add(m); return m; };
  const rt = T.road().clone(); rt.needsUpdate = true; B.texs.push(rt); const rm = std({ map: rt, roughness: 0.9 }); rm.userData.road = true;
  if (cutRoad) { for (const [s0, s1] of segs) { const t2 = rt.clone(); t2.needsUpdate = true; t2.repeat.set((s1 - s0) / 48, 1); B.texs.push(t2); const m2 = std({ map: t2, roughness: 0.9 }); m2.userData.road = true; strip(s0, s1, width, m2, 0, 0); } const at = T.road().clone(); }
  else { rt.repeat.set((to - from) / 48, 1); strip(from, to, width, rm, 0, 0); }
  for (const [s0, s1] of segs) for (const sgn of [-1, 1]) { strip(s0, s1, 0.5, gut, 0.005, sgn * (width / 2 + 0.25));
    const kb = box(s1 - s0, 0.16, 0.22, kerb, (s0 + s1) / 2, 0, sgn * (width / 2 + 0.61)); kb.castShadow = false; g.add(kb);
    const pv2 = pv.clone(); pv2.needsUpdate = true; pv2.repeat.set((s1 - s0) / 3, side / 3); B.texs.push(pv2); strip(s0, s1, side, std({ map: pv2 }), 0.07, sgn * (width / 2 + 0.72 + side / 2)); }
  if (axis === 'x') g.position.set(0, 0.02, c); else { g.rotation.y = -Math.PI / 2; g.position.set(c, 0.03, 0); }
  W.add(g); return { axis, c, from, to, width, side, half: width / 2 + 0.72 + side };
}

/** Concrete electricity poles with sagging wires along a line (very much part of the West African streetscape). */
function powerLine(W, pts) {
  const conc = std({ map: T.concrete(), color: 0xc9c2b2 }), poles = inst(unitCyl, conc, pts.length), arms = inst(unitBox, std({ color: 0x3a3a3a, metalness: 0.4 }), pts.length);
  const wire = []; pts.forEach(([x, z, ry], i) => { put(poles, i, x, 4.6, z, 0.14, 9.2, 0.14); put(arms, i, x, 8.7, z, 1.8, 0.12, 0.12, ry); });
  for (let i = 0; i < pts.length - 1; i++) { const [x0, z0, ry] = pts[i], [x1, z1] = pts.at(i + 1); if (Math.hypot(x1 - x0, z1 - z0) > 45) continue;
    for (const o of [-0.8, 0, 0.8]) { const ox = Math.cos(ry) * o, oz = -Math.sin(ry) * o; for (let k = 0; k < 12; k++) { const t0 = k / 12, t1 = (k + 1) / 12, sag = (t) => 8.75 - Math.sin(t * Math.PI) * 0.9;
      wire.push(x0 + (x1 - x0) * t0 + ox, sag(t0), z0 + (z1 - z0) * t0 + oz, x0 + (x1 - x0) * t1 + ox, sag(t1), z0 + (z1 - z0) * t1 + oz); } } }
  poles.castShadow = true; poles.instanceMatrix.needsUpdate = true; arms.instanceMatrix.needsUpdate = true; W.add(poles, arms);
  const wg = geo(new THREE.BufferGeometry()); wg.setAttribute('position', new THREE.Float32BufferAttribute(wire, 3)); const wm = new THREE.LineBasicMaterial({ color: 0x141414 }); B.mats.push(wm); W.add(new THREE.LineSegments(wg, wm));
  pts.forEach(([x, z]) => S.solids.push({ cx: x, cz: z, r: 0.25 }));
}


/* ───────────── real surroundings from an OpenStreetMap tile (world/tiles/<city>.json, made by scripts/world/fetch_osm.py) ─────────────
   The market core (squares, market road, forecourt, roundabout) keeps the standard layout so stalls and links never move;
   everything outside it is drawn from real roads and building footprints, anchored on the real position of the main market. */
// v15.4 building collision on the real outline (not a box around it), indexed on a 24 m grid, and never on a road:
// OSM outlines often touch the street, and a turned building's box used to block half the road beside it.
const GRID = 24, gkey = (i, j) => i * 100003 + j;
function addBldg(pts, x0, x1, z0, z1) {
  const k = B.bpolys.length; B.bpolys.push({ pts, x0, x1, z0, z1 });
  for (let i = Math.floor(x0 / GRID); i <= Math.floor(x1 / GRID); i++) for (let j = Math.floor(z0 / GRID); j <= Math.floor(z1 / GRID); j++) { const g = gkey(i, j); (B.bgrid.get(g) || B.bgrid.set(g, []).get(g)).push(k); }
}
function nearPolys(x, z) { const out = new Set(); const i0 = Math.floor(x / GRID), j0 = Math.floor(z / GRID); for (let i = i0 - 1; i <= i0 + 1; i++) for (let j = j0 - 1; j <= j0 + 1; j++) for (const k of B.bgrid.get(gkey(i, j)) || []) out.add(k); return out; }
function inPoly(pts, x, z) { let c = false; for (let i = 0, j = pts.length - 1; i < pts.length; j = i++) { const [xi, zi] = pts[i], [xj, zj] = pts[j]; if ((zi > z) !== (zj > z) && x < ((xj - xi) * (z - zi)) / (zj - zi) + xi) c = !c; } return c; }
/** Nearest point on the outline and the distance to it. */
function edge(pts, x, z) { let best = 1e9, bx = x, bz = z; for (let i = 0, j = pts.length - 1; i < pts.length; j = i++) { const [ax, az] = pts[j], [cx, cz] = pts[i], dx = cx - ax, dz = cz - az, L = dx * dx + dz * dz || 1; let t = ((x - ax) * dx + (z - az) * dz) / L; t = t < 0 ? 0 : t > 1 ? 1 : t; const px = ax + t * dx, pz = az + t * dz, d = Math.hypot(x - px, z - pz); if (d < best) { best = d; bx = px; bz = pz; } } return { d: best, x: bx, z: bz }; }
/** True when a circle of radius r at (x, z) overlaps a building (roads are always free). */
B.bldgHit = (x, z, r = 0.5) => {
  if (!B.bpolys.length || B.onRoad(x, z, 0)) return false;
  for (const k of nearPolys(x, z)) { const q = B.bpolys[k]; if (x < q.x0 - r || x > q.x1 + r || z < q.z0 - r || z > q.z1 + r) continue; if (inPoly(q.pts, x, z) || edge(q.pts, x, z).d < r) return true; }
  return false;
};
B.inBldg = (x, z, pad = 0) => { if (!B.bpolys.length) return false; for (const k of nearPolys(x, z)) { const q = B.bpolys[k]; if (x < q.x0 - pad || x > q.x1 + pad || z < q.z0 - pad || z > q.z1 + pad) continue; if (inPoly(q.pts, x, z) || (pad > 0 && edge(q.pts, x, z).d < pad)) return true; } return false; };
/** Pushes a walker (radius r) out of any building it walked into, along the shortest way out. */
B.bldgPush = (p, r = 0.55) => {
  if (!B.bpolys.length || B.onRoad(p.x, p.z, 0)) return;
  for (const k of nearPolys(p.x, p.z)) {
    const q = B.bpolys[k]; if (p.x < q.x0 - r || p.x > q.x1 + r || p.z < q.z0 - r || p.z > q.z1 + r) continue;
    const inside = inPoly(q.pts, p.x, p.z), e = edge(q.pts, p.x, p.z);
    if (!inside && e.d >= r) continue;
    let nx = p.x - e.x, nz = p.z - e.z, L = Math.hypot(nx, nz) || 1; nx /= L; nz /= L; if (inside) { nx = -nx; nz = -nz; }
    p.x = e.x + nx * r; p.z = e.z + nz * r;
  }
};
/** The nearest free spot (outside buildings and solids, preferably on a road) within 60 m, for spawning and arriving. */
B.safeSpot = (x, z, pad = 0.8) => {
  const free = (a, b) => !B.inBldg(a, b, pad) && !S.solids.some((s) => s.cx !== undefined ? Math.hypot(a - s.cx, b - s.cz) < s.r + pad - 0.2 : a > s.x0 - pad + 0.2 && a < s.x1 + pad - 0.2 && b > s.z0 - pad + 0.2 && b < s.z1 + pad - 0.2)
    && !(B.core && a > B.core.x0 - pad && a < B.core.x1 + pad && b > B.core.z0 - pad && b < B.core.z1 + pad) && !(B.inGrand && B.inGrand(a, b, pad));
  if (free(x, z)) return { x, z };
  for (let rad = 2; rad <= 90; rad += 2) { let best = null; for (let a = 0; a < 24; a++) { const t = (a / 24) * Math.PI * 2, px = x + Math.cos(t) * rad, pz = z + Math.sin(t) * rad; if (free(px, pz)) { if (B.onRoad(px, pz, 0)) return { x: px, z: pz }; best = best || { x: px, z: pz }; } } if (best) return best; }
  return { x, z };
};

// v15.20: street segments by 24 m grid square, rebuilt whenever B.realRoads is replaced or grows
const SEG_CELL = 24, SEG_PAD = 3;   // SEG_PAD covers the largest pad any caller passes (0.6), with room to spare
let segIdx = null, segFor = null, segLen = -1;
function nearSegs(x, z) {
  const rr = B.realRoads || [];
  if (!rr.length) return [];
  if (segFor !== rr || segLen !== rr.length) {
    segIdx = new Map(); segFor = rr; segLen = rr.length;
    for (const r of rr) for (let i = 0; i < r.p.length - 1; i++) {
      const [x0, z0] = r.p[i], [x1, z1] = r.p[i + 1], reach = r.w / 2 + 2, m = reach + SEG_PAD, g = { x0, z0, x1, z1, reach };
      for (let cx = Math.floor((Math.min(x0, x1) - m) / SEG_CELL); cx <= Math.floor((Math.max(x0, x1) + m) / SEG_CELL); cx++)
        for (let cz = Math.floor((Math.min(z0, z1) - m) / SEG_CELL); cz <= Math.floor((Math.max(z0, z1) + m) / SEG_CELL); cz++) {
          const k = cx * 100003 + cz; let a = segIdx.get(k); if (!a) segIdx.set(k, (a = [])); a.push(g);
        }
    }
  }
  return segIdx.get(Math.floor(x / SEG_CELL) * 100003 + Math.floor(z / SEG_CELL)) || [];
}

function realLayer(W, tile, ox, oz, core) {
  B.realRoads = [];
  // v15.2: real GPS → world metres on this tile (same projection as tools/fetch_osm), for live riders and pickup trips
  const o0 = tile.origin, kx = 111320 * Math.cos(o0[0] * Math.PI / 180);
  B.geo = (lat, lng) => [(lng - o0[1]) * kx + ox, (o0[0] - lat) * 111320 + oz];
  const inCore = (x, z, pad = 0) => (x > core.x0 - pad && x < core.x1 + pad && z > core.z0 - pad && z < core.z1 + pad) || (B.inGrand && B.inGrand(x, z, pad + 4));
  // v15.2: buildings in full detail out to 330 m (beyond: the streaming layer), real roads out to 900 m so there is a city to drive through
  const far = (x, z) => Math.abs(x) > 330 || Math.abs(z) > 330, farRoad = (x, z) => Math.abs(x) > 900 || Math.abs(z) > 900;
  // roads: one ribbon mesh for asphalt (road texture along the centreline) + one for verges
  const rp = [], ruv = [], vp = [];
  const ribbon = (pts, w, outP, outUV) => { let acc = 0;
    for (let i = 0; i < pts.length - 1; i++) { const [x0, z0] = pts[i], [x1, z1] = pts[i + 1], dx = x1 - x0, dz = z1 - z0, L = Math.hypot(dx, dz); if (L < 0.01) continue;
      const nx = -dz / L * w / 2, nz = dx / L * w / 2, u0 = acc / 48, u1 = (acc + L) / 48; acc += L;
      outP.push(x0 + nx, 0, z0 + nz, x0 - nx, 0, z0 - nz, x1 + nx, 0, z1 + nz, x1 + nx, 0, z1 + nz, x0 - nx, 0, z0 - nz, x1 - nx, 0, z1 - nz);
      if (outUV) outUV.push(u0, 1, u0, 0, u1, 1, u1, 1, u0, 0, u1, 0); } };
  for (const r of tile.roads) { const pts = r.p.map(([x, z]) => [x + ox, z + oz]).filter(([x, z]) => !farRoad(x, z)); const segs = []; let cur = [];
    for (const q of pts) { if (inCore(q[0], q[1], 2)) { if (cur.length > 1) segs.push(cur); cur = []; } else cur.push(q); } if (cur.length > 1) segs.push(cur);
    for (const sg of segs) { ribbon(sg, r.w + 4, vp, null); ribbon(sg, r.w, rp, ruv); B.realRoads.push({ w: r.w, p: sg }); } }
  const mk = (pos, uv, mat, y) => { if (!pos.length) return; const g2 = geo(new THREE.BufferGeometry()); g2.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); if (uv) g2.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2)); g2.computeVertexNormals();
    const m = new THREE.Mesh(g2, mat); m.position.y = y; m.receiveShadow = true; W.add(m); };
  const rt = T.road().clone(); rt.needsUpdate = true; rt.wrapT = THREE.ClampToEdgeWrapping; B.texs.push(rt);
  mk(vp, null, std({ map: T.paving('#bfb194'), roughness: 1, side: THREE.DoubleSide }), 0.045); mk(rp, ruv, std({ map: rt, roughness: 0.9, side: THREE.DoubleSide }), 0.065);
  // water + parks
  const flat = (polys, mat, y) => { const pos = []; for (const p of polys) { const pts = p.map(([x, z]) => new THREE.Vector2(x + ox, z + oz)); if (pts.some((v) => inCore(v.x, v.y))) continue; let tris; try { tris = THREE.ShapeUtils.triangulateShape(pts, []); } catch (_) { continue; }
    for (const t of tris) for (const k of t) pos.push(pts[k].x, 0, pts[k].y); } mk(pos, null, mat, y); };
  flat(tile.water || [], std({ color: 0x2f6f8f, roughness: 0.15, metalness: 0.3, side: THREE.DoubleSide }), 0.02); flat(tile.parks || [], std({ map: T.ground('tropical'), roughness: 1, side: THREE.DoubleSide }), 0.012);
  // v15.5 buildings: real outlines; height and roof from OpenStreetMap detail (world/tiles/live, fetched on the server) where mapped,
  // otherwise worked out from the building's type and size (FW.bldg.spec). Near town in full detail with window bays; farther out
  // the streaming layer draws the same shapes in plain colour. Every building is solid, out to the edge of the walkable town.
  const list = (tile.detail && tile.detail.buildings && tile.detail.buildings.length) ? tile.detail.buildings : tile.buildings;
  const out = FW.bldg.buffers(true), farList = [], RB = (FW.BOUND && FW.BOUND.x1) || 1200;
  let n = 0, nEst = 0, nMeasured = 0; B.named = [];
  for (const b of list) {
    const pts = b.p.map(([x, z]) => [x + ox, z + oz]); if (pts.length < 3 || pts.some(([x, z]) => inCore(x, z, 1))) continue;
    let x0 = 1e9, x1 = -1e9, z0 = 1e9, z1 = -1e9; for (const [x, z] of pts) { x0 = Math.min(x0, x); x1 = Math.max(x1, x); z0 = Math.min(z0, z); z1 = Math.max(z1, z); }
    if (x1 - x0 > 160 || z1 - z0 > 160) continue;   // a mis-mapped giant outline
    const sp = FW.bldg.spec(b, pts); if (sp.est) nEst++; else nMeasured++;
    if (b.n) B.named.push({ x: (x0 + x1) / 2, z: (z0 + z1) / 2, y: sp.H + sp.rise, n: b.n, t: b.t, u: b.u });
    if (Math.abs((x0 + x1) / 2) < RB + 40 && Math.abs((z0 + z1) / 2) < RB + 40) addBldg(pts, x0, x1, z0, z1);
    if (pts.some(([x, z]) => far(x, z)) || n >= 3200) { farList.push({ x0, x1, z0, z1, h: sp.H, pts, s: sp, c: farList.length }); continue; }
    ++n; FW.bldg.emit(pts, sp, out);
    B.buildings.push({ x: (x0 + x1) / 2, z: (z0 + z1) / 2, w: x1 - x0, d: z1 - z0, nz: 1, nx: 0 }); }
  B.heightStats = { measured: nMeasured, estimated: nEst, detail: !!(tile.detail && tile.detail.buildings && tile.detail.buildings.length), at: tile.detail && tile.detail.at };
  { const bt = T.bay(), mt = bt.map.clone(), et = bt.emissiveMap.clone(); for (const t of [mt, et]) { t.wrapS = t.wrapT = THREE.RepeatWrapping; t.needsUpdate = true; B.texs.push(t); }
    const wm = std({ map: mt, emissiveMap: et, emissive: 0xffffff, emissiveIntensity: 0, vertexColors: true, roughness: 0.92, side: THREE.DoubleSide }, true); wm.userData.base = 1.1; FW.sky.emissive.push(wm);
    const rm = std({ vertexColors: true, roughness: 0.72, metalness: 0.18, side: THREE.DoubleSide }, true);
    for (const m of FW.bldg.meshes(out, wm, rm, geo)) W.add(m); }
  // black plastic water tanks on flat roofs, minarets beside domes
  if (out.tanks.length) { const im = inst(unitCyl, std({ color: 0x1d1f22, roughness: 0.6 }), out.tanks.length); out.tanks.forEach(([x, y, z], i) => put(im, i, x, y + 0.75, z, 0.75, 1.5, 0.75)); im.castShadow = true; im.instanceMatrix.needsUpdate = true; W.add(im); }
  if (out.minarets.length) { const n2 = out.minarets.length, sh = inst(unitCyl, std({ color: 0xf2efe6 }), n2), cap = inst(geo(new THREE.ConeGeometry(1, 1, 10)), std({ color: 0x3e8a5a }), n2);
    out.minarets.forEach(([x, y, z], i) => { put(sh, i, x, (y + 9) / 2, z, 0.9, y + 9, 0.9); put(cap, i, x, y + 9 + 1.2, z, 1.1, 2.4, 1.1); }); sh.castShadow = true; sh.instanceMatrix.needsUpdate = cap.instanceMatrix.needsUpdate = true; W.add(sh, cap); }
  // trees mapped in OpenStreetMap stand where they really are
  if (tile.detail && tile.detail.trees && tile.detail.trees.length) { const pts = tile.detail.trees.map(([x, z]) => [x + ox, z + oz]).filter(([x, z]) => !far(x, z) && !inCore(x, z, 2) && !B.inBldg(x, z, 0.5));
    if (pts.length) { const tr = inst(unitCyl, std({ color: 0x6b4a2b }), pts.length), cr = inst(unitSph, std({ color: 0x2f7d3a, roughness: 1 }), pts.length), r2 = rng(pts.length);
      pts.forEach(([x, z], i) => { const h = 4 + r2() * 4, w = 2.6 + r2() * 2; put(tr, i, x, h / 2, z, 0.22, h, 0.22); put(cr, i, x, h + 0.6, z, w, w * 0.7, w, r2() * 6); }); tr.castShadow = cr.castShadow = true; tr.instanceMatrix.needsUpdate = cr.instanceMatrix.needsUpdate = true; W.add(tr, cr);
      S.treeSpots = (S.treeSpots || []).concat(pts); } }
  B.places = ((tile.detail && tile.detail.places) || []).map((q) => ({ x: q.x + ox, z: q.z + oz, n: q.n, k: q.k }));
  if (FW.stream) FW.stream.load(W, farList, tile.radius || 700);
  return n;
}

/* market floor clutter: sacks, baskets, crates, buckets (decor only) */
function clutter(W, mk, seed) {
  const r = rng(seed), n = 70, sack = inst(unitSph, std({ color: 0xd9c9a2, roughness: 1 }), n), bask = inst(geo(new THREE.CylinderGeometry(1, 0.75, 1, 12, 1, true)), std({ color: 0xb8894c, roughness: 1, side: THREE.DoubleSide }), n), buck = inst(unitCyl, std({ roughness: 0.5 }), Math.round(n / 2));
  for (let i = 0; i < n; i++) { const x = mk.x0 + 2 + r() * (mk.x1 - mk.x0 - 4), z = mk.z0 + 2 + r() * (mk.z1 - mk.z0 - 4); put(sack, i, x, 0.32, z, 0.5, 0.42, 0.38, r() * 3);
    put(bask, i, x + 0.9, 0.22, z + 0.4, 0.42, 0.42, 0.42); if (i < n / 2) put(buck, i, x - 0.8, 0.25, z - 0.3, 0.26, 0.5, 0.26, 0, [0x2e86de, 0xe74c3c, 0x27ae60, 0xf39c12, 0x8e44ad][i % 5]); }
  for (const im of [sack, bask, buck]) { im.castShadow = true; im.instanceMatrix.needsUpdate = true; if (im.instanceColor) im.instanceColor.needsUpdate = true; W.add(im); }
}


/** Static batching: merges every non-interactive, non-animated mesh that shares a material into one mesh.
    Cuts draw calls by roughly 5-10x, which is what makes Medium/Low usable on phones. */
B.batch = (W, dynamicRoots) => {
  W.updateMatrixWorld(true); const groups = new Map(), victims = [], skip = new Set();
  for (const r of dynamicRoots) r.traverse((o) => skip.add(o));
  W.traverse((o) => { if (!o.isMesh || o.isInstancedMesh || skip.has(o) || o.userData.pick || o.userData.noBatch || Array.isArray(o.material) || !o.visible) return;
    const g = o.geometry, sig = Object.keys(g.attributes).sort().join(','); if (!g.attributes.normal) return;
    const k = o.material.uuid + '#' + sig + '#' + (o.castShadow ? 1 : 0) + (o.receiveShadow ? 1 : 0); if (!groups.has(k)) groups.set(k, []); groups.get(k).push(o); });
  let before = 0, after = 0;
  for (const [, list] of groups) { before += list.length; if (list.length < 2) { after++; continue; }
    const geos = list.map((o) => { const gg = (o.geometry.index ? o.geometry.toNonIndexed() : o.geometry.clone()); gg.applyMatrix4(o.matrixWorld); for (const n of Object.keys(gg.morphAttributes)) delete gg.morphAttributes[n]; return gg; });
    const merged = THREE.mergeGeometries(geos, false); geos.forEach((gg) => gg.dispose()); if (!merged) { after += list.length; continue; }
    const mesh = new THREE.Mesh(merged, list[0].material); mesh.castShadow = list[0].castShadow; mesh.receiveShadow = list[0].receiveShadow; mesh.matrixAutoUpdate = false; B.geos.push(merged); W.add(mesh); after++;
    for (const o of list) victims.push(o); }
  for (const o of victims) o.parent && o.parent.remove(o);
  B.batchStats = { before, after }; return B.batchStats;
};

/* ───────────── v14: see-through for whatever stands between the camera and you ─────────────
   Every world material gets a small shader addition: fragments above ground level that sit within about a metre of the
   line from the camera to the player's head are cut away (a dithered edge, a clear centre). It works on merged and
   instanced meshes too, so poles, trees, stalls and signs never hide the player. */
const FU = { uFadeA: { value: new THREE.Vector3() }, uFadeB: { value: new THREE.Vector3() }, uFadeOn: { value: 0 } };
function fadeMat(m) {
  if (!m || (m.userData && (m.userData.fade || m.userData.noFade)) || !(m.isMeshStandardMaterial || m.isMeshBasicMaterial || m.isMeshLambertMaterial)) return;
  m.userData.fade = true; const prev = m.onBeforeCompile, key = m.customProgramCacheKey ? m.customProgramCacheKey.bind(m) : () => '';
  m.onBeforeCompile = (sh, r) => { if (prev) prev(sh, r);
    sh.uniforms.uFadeA = FU.uFadeA; sh.uniforms.uFadeB = FU.uFadeB; sh.uniforms.uFadeOn = FU.uFadeOn;
    sh.vertexShader = 'varying vec3 vFadeW;\n' + sh.vertexShader.replace('#include <project_vertex>', '#include <project_vertex>\n{ vec4 fw = vec4(transformed, 1.0);\n#ifdef USE_INSTANCING\nfw = instanceMatrix * fw;\n#endif\nvFadeW = (modelMatrix * fw).xyz; }');
    sh.fragmentShader = 'varying vec3 vFadeW;\nuniform vec3 uFadeA;\nuniform vec3 uFadeB;\nuniform float uFadeOn;\n' + sh.fragmentShader.replace('void main() {', 'void main() {\nif (uFadeOn > 0.5 && vFadeW.y > 0.3) { vec3 ab = uFadeB - uFadeA; float L = length(ab); vec3 dd = ab / max(L, 0.001); float tt = dot(vFadeW - uFadeA, dd);\n if (tt > 0.2 && tt < L - 1.2) { float dist = length(vFadeW - (uFadeA + dd * tt)); if (dist < 1.15 && (dist < 0.7 || mod(floor(gl_FragCoord.x) + floor(gl_FragCoord.y), 2.0) < 1.0)) discard; } }');
  };
  m.customProgramCacheKey = () => key() + '|fade'; m.needsUpdate = true;
}
FW.fade = { u: FU, patch(root) { root.traverse((o) => { const ms = Array.isArray(o.material) ? o.material : o.material ? [o.material] : []; ms.forEach(fadeMat); }); } };

/* ───────────── main city build ───────────── */
/** "Live now" marker over a stall whose seller is in the world (green pulsing pill, removed when they leave). */
/* v14.9: small tags over a stall (★ Featured, ● LIVE, 🏭 Warehouse) stand in one tidy column just above its name board,
   one row each, so none of them covers the stall's name or another tag. */
const BADGE_ORDER = ['featured', 'live', 'warehouse'], SIGN_TOP = 5.72, BADGE_GAP = 0.14;
B.badge = (g, key, sprite) => {
  const all = g.userData.badges || (g.userData.badges = {});
  if (all[key]) { g.remove(all[key]); delete all[key]; }
  if (sprite) { all[key] = sprite; g.add(sprite); if (sprite.material.map) B.texs.push(sprite.material.map); B.mats.push(sprite.material); }
  let y = SIGN_TOP + BADGE_GAP;
  for (const k of BADGE_ORDER) { const sp = all[k]; if (!sp) continue; const hgt = sp.scale.y; sp.position.set(0, y + hgt / 2, 1.2); y += hgt + BADGE_GAP; }
};
B.setLive = (id, on) => { const g = S.stallObjs && S.stallObjs[id]; if (!g) return;
  if (on && !g.userData.live) { const sp = T.labelSprite('● LIVE · seller here', null, 0.45, { bg: 'rgba(22,163,74,.95)', fg: '#ffffff' }); B.badge(g, 'live', sp); g.userData.live = sp; }
  else if (!on && g.userData.live) { B.badge(g, 'live', null); g.userData.live = null; } };
B.dispose = () => { if (B.world) { FW.scene.remove(B.world); B.world.traverse((o) => { if (o.material && o.material.dispose && !o.material.userData.keep) o.material.dispose(); }); }
  B.geos.forEach((g) => g.dispose()); B.texs.forEach((t) => t.dispose()); B.mats.forEach((m) => m.dispose()); B.geos = []; B.near = []; B.texs = []; B.mats = []; B.anim = []; B.matCache = new Map(); B.named = []; B.places = []; B.heightStats = null; FW.sky.emissive = []; FW.sky.lamps = []; };
B.buildCity = (c) => {
  if (FW.stream) FW.stream.reset();
  B.dispose(); const scene = FW.scene, W = (B.world = new THREE.Group()); scene.add(W);
  S.solids = []; S.pickables = []; S.markets = []; S.boards = []; S.treeSpots = []; S.landmarks = []; S.featured = []; S.stallObjs = {}; S.liveStalls && S.liveStalls.clear();
  const LOOK = FW.bldg.city(c);   // v15.6 this city's own palette and character
  const biome = T.biome(c), SQ = c.markets.slice(0, 4), EXTRA = c.markets.slice(4), m = Math.max(1, SQ.length), ZM = 20;   // v14: the first four are the market square; the rest stand on the district grid
  // ground: laterite with grass verges in tropical/savanna cities, sand in desert ones
  const gt = biome === 'desert' ? T.ground('desert') : T.laterite(1).clone(); if (biome !== 'desert') { gt.needsUpdate = true; gt.repeat.set(130, 130); B.texs.push(gt); }
  const ground = new THREE.Mesh(geo(new THREE.PlaneGeometry(2600, 2600)), std({ map: gt, roughness: 1, color: LOOK.ground || 0xffffff })); ground.rotation.x = -Math.PI / 2; ground.receiveShadow = true; W.add(ground);
  B.realRoads = [];
  if (biome !== 'desert' && !(c.tile && c.tile.roads)) { const gg = T.ground(biome), patches = inst(geo(new THREE.CircleGeometry(1, 18)), std({ map: gg, roughness: 1 }), 60), rr = rng(c.id * 3 + 1);
    for (let i = 0; i < 60; i++) { const a = rr() * 6.283, d = 120 + rr() * 260; E.set(-Math.PI / 2, 0, 0); Q.setFromEuler(E); M4.compose(V.set(Math.cos(a) * d, 0.012, Math.sin(a) * d * 0.8), Q, SC.set(14 + rr() * 30, 10 + rr() * 22, 1)); patches.setMatrixAt(i, M4); }
    patches.receiveShadow = true; W.add(patches); }
  // market geometry (positions unchanged from v2 so stall links and search keep working)
  B.mpos = {}; B.district = [];
  // v15.2: markets grow north as they get more rows; the gate line (zS = -27) and the forecourt in front never move
  const mks = SQ.map((mk, k) => { const rows = Math.ceil(mk.slots / 6), depth = rows * 13 + 10, mx = (k - (m - 1) / 2) * 82, mz = -27 - depth / 2; B.mpos[mk.id] = { mx, mz, rows }; return { mk, k, rows, depth, mx, mz, zS: mz + depth / 2, z0: mz - depth / 2 }; });
  const zFore = Math.max(...mks.map((q) => q.zS)) + 9, zBack = Math.min(...mks.map((q) => q.z0)) - 9, streetsX = Array.from({ length: m + 1 }, (_, j) => -(m * 82) / 2 + j * 82);
  const XE = 300, roads = [], real = c.tile && Array.isArray(c.tile.roads) ? c.tile : null; B.buildings = []; B.bpolys = []; B.bgrid = new Map();
  const core = { x0: streetsX[0] - 14, x1: streetsX.at(-1) + 14, z0: zBack - 10, z1: ZM + 22 };
  // v14 district grid: the city's other markets on streets north of the square (GC columns, GP metres between rows)
  const GC = 6, GW = 90, GP = 100, gRows = Math.ceil(EXTRA.length / GC), gx = (j) => (j - (GC - 1) / 2) * GW, zNorth = zBack - gRows * GP;
  // v15.6: the market grid north of the square is its own walk-only area (it no longer widens the square's core over the main road)
  const DG = EXTRA.length ? { x0: gx(0) - GW / 2 - 6, x1: gx(GC - 1) + GW / 2 + 6, z0: zNorth - 10, z1: zBack + 6 } : null;
  // v15.6 the Grand Market: a long covered market of about 1,000 stalls north of the square (and of the market grid)
  const gTop = DG ? DG.z0 : core.z0, GM = (B.grand = { x0: -131, x1: 131, z1: gTop - 6, z0: gTop - 6 - 172 });
  B.district = B.district || []; B.dgrid = DG;
  // inGrand: inside the Grand Market or the market grid (both walk-only, no buildings, no billboards)
  B.inGrand = (x, z, pad = 0) => (x > GM.x0 - pad && x < GM.x1 + pad && z > GM.z0 - pad && z < GM.z1 + pad) || (!!DG && x > DG.x0 - pad && x < DG.x1 + pad && z > DG.z0 - pad && z < DG.z1 + pad);
  B.core = core;   // v4: market cores are walk-only for vehicles (drive.js)
  const XR = real ? Math.max(core.x1, -core.x0) + 6 : XE;   // with real streets, generated roads stop at the edge of the market core
  // roads: main road (with roundabout), market front road, back road, north-south streets between markets
  const cross = (half) => streetsX.map((x) => [x - half, x + half]), nsHalf = 4 + 0.72 + 2.6, gant = [[-48 - 1, -48 + 1]];
  roads.push(roadStrip(W, 'x', ZM, -XR, XR, 14, 3, cross(nsHalf)));
  roads.push(roadStrip(W, 'x', zFore, streetsX[0] - nsHalf, streetsX.at(-1) + nsHalf, 8, 2.6, cross(nsHalf)));
  const XBk = DG ? Math.max(XR, DG.x1) : XR; roads.push(roadStrip(W, 'x', zBack, -XBk, XBk, 8, 2.6, cross(nsHalf)));   // v15.6: the back road also serves the market grid
  const ewGaps = [[zBack - 7.4, zBack + 7.4], [zFore - 7.4, zFore + 7.4], [ZM - 10.8, ZM + 10.8]];
  for (const x of streetsX) roads.push(roadStrip(W, 'z', x, zBack - 7.4, real ? ZM + 11 : 58, 8, 2.6, ewGaps, true));
  // roundabout with fountain
  const pz = T.paving('#d3c29b').clone(); pz.repeat.set(5, 5); pz.needsUpdate = true; B.texs.push(pz); const plaza = new THREE.Mesh(geo(new THREE.CircleGeometry(3.4, 40)), std({ map: pz })); plaza.rotation.x = -Math.PI / 2; plaza.position.set(0, 0.08, ZM); plaza.receiveShadow = true; W.add(plaza);
  const kerbRing = new THREE.Mesh(geo(new THREE.TorusGeometry(3.4, 0.18, 6, 40)), std({ map: T.concrete(), color: 0xe8e2d4 })); kerbRing.rotation.x = Math.PI / 2; kerbRing.position.set(0, 0.1, ZM); W.add(kerbRing);
  const stone = std({ color: 0xcfc6b0 }); W.add(cyl(2.6, 1.1, stone, 0, 0, ZM)); const water = new THREE.Mesh(geo(new THREE.CircleGeometry(2.3, 32)), std({ color: 0x3a8fb8, roughness: 0.05, metalness: 0.4, emissive: 0x0b3a52, emissiveIntensity: 0.4 })); water.rotation.x = -Math.PI / 2; water.position.set(0, 1.05, ZM); W.add(water);
  W.add(cyl(0.6, 3.6, stone, 0, 0, ZM, 0.35)); const spr = new THREE.Points(geo(new THREE.BufferGeometry()), new THREE.PointsMaterial({ color: 0xcfeeff, size: 0.18, transparent: true, opacity: 0.8 })); const sp = new Float32Array(90); spr.geometry.setAttribute('position', new THREE.BufferAttribute(sp, 3)); spr.frustumCulled = false; W.add(spr); B.mats.push(spr.material);
  B.anim.push((t) => { for (let i = 0; i < 30; i++) { const ph = (t * 0.9 + i / 30) % 1, a = i * 2.4, rr = Math.sin(ph * Math.PI) * 1.4; sp[i * 3] = Math.cos(a) * rr; sp[i * 3 + 1] = 3.6 + Math.sin(ph * Math.PI) * 2.0 - ph * ph * 2.8; sp[i * 3 + 2] = ZM + Math.sin(a) * rr; } spr.geometry.attributes.position.needsUpdate = true; water.material.emissiveIntensity = 0.35 + Math.sin(t * 2) * 0.05; });
  S.solids.push({ cx: 0, cz: ZM, r: 3.3 });
  // city welcome gantry over the main road, west of the roundabout
  const ws = T.sign(c.name, c.country + ' · IQP Farm World', 1); B.texs.push(ws); const wsm = new THREE.MeshBasicMaterial({ map: ws, transparent: true }); B.mats.push(wsm); const gm2 = std({ color: 0x2f3a40, metalness: 0.5, roughness: 0.5 });
  for (const z of [ZM - 8, ZM + 8]) W.add(cyl(0.3, 8.6, gm2, -48, 0, z)); W.add(box(0.5, 0.5, 16.6, gm2, -48, 8.4, ZM)); for (const sgn of [1, -1]) { const wp = new THREE.Mesh(geo(new THREE.PlaneGeometry(9, 2.8)), wsm); wp.position.set(-48 + sgn * 0.3, 7.0, ZM); wp.rotation.y = sgn * Math.PI / 2; W.add(wp); }
  S.solids.push({ cx: -48, cz: ZM - 8, r: 0.4 }, { cx: -48, cz: ZM + 8, r: 0.4 });
  // markets
  S.nearMarket = false;
  mks.forEach(({ mk, k, rows, depth, mx, mz, zS }) => {
    const mf = T.laterite(k % 3).clone(); mf.repeat.set(5, depth / 13); mf.needsUpdate = true; B.texs.push(mf);
    const pad = new THREE.Mesh(geo(new THREE.PlaneGeometry(68, depth + 4)), std({ map: mf, roughness: 1 })); pad.rotation.x = -Math.PI / 2; pad.position.set(mx, 0.05, mz); pad.receiveShadow = true; W.add(pad);
    const aisle = T.paving('#a89878').clone(); aisle.repeat.set(1, depth / 4); aisle.needsUpdate = true; B.texs.push(aisle);
    for (const ax of [-0.5, 0.5]) { const ap = new THREE.Mesh(geo(new THREE.PlaneGeometry(3.4, depth)), std({ map: aisle })); ap.rotation.x = -Math.PI / 2; ap.position.set(mx + ax * 9.8, 0.07, mz); ap.receiveShadow = true; W.add(ap); }
    // gate + name
    const gm = std({ color: 0x5b3a1a, map: T.wood() }); for (const x of [-6.5, 6.5]) W.add(cyl(0.45, 9, gm, mx + x, 0, zS + 1)); W.add(box(15, 0.9, 1.2, gm, mx, 9, zS + 1));
    const gs = T.sign(mk.name, +mk.verified === 0 ? 'Name to be confirmed · not affiliated' : mk.market_days === 'Daily' ? 'Open daily · not affiliated' : mk.market_days + ' · not affiliated', k + 2); B.texs.push(gs); const gsm = new THREE.MeshBasicMaterial({ map: gs, transparent: true }); B.mats.push(gsm);
    const gp = new THREE.Mesh(geo(new THREE.PlaneGeometry(12, 3.75)), gsm); gp.position.set(mx, 11.4, zS + 1.05); W.add(gp); const gp2 = gp.clone(); gp2.rotation.y = Math.PI; gp2.position.z = zS + 0.95; W.add(gp2);
    S.solids.push({ x0: mx - 7, x1: mx - 6, z0: zS + 0.5, z1: zS + 1.5 }, { x0: mx + 6, x1: mx + 7, z0: zS + 0.5, z1: zS + 1.5 });
    // low perimeter wall with the gate opening
    const wall = std({ map: T.concrete(), color: 0xd8cbb0 }); for (const [x0, x1] of [[mx - 34, mx - 7], [mx + 7, mx + 34]]) { W.add(box(x1 - x0, 1.1, 0.35, wall, (x0 + x1) / 2, 0, zS + 1.6)); S.solids.push({ x0, x1, z0: zS + 1.4, z1: zS + 1.8 }); }
    const mrec = { id: mk.id, name: mk.name, kind: mk.kind, days: mk.market_days, blurb: mk.blurb, x0: mx - 33, x1: mx + 33, z0: mz - depth / 2, z1: mz + depth / 2, cx: mx, cz: mz }; S.markets.push(mrec);
    // stalls
    for (let s = 0; s < mk.slots; s++) { const col = s % 6, row = Math.floor(s / 6), data = mk.stalls.find((x) => +x.slot === s) || null, st = stallMesh(data, s, mk.id), x = mx + (col - 2.5) * 9.8, z = mz + (row - (rows - 1) / 2) * 13 - 1;
      st.position.set(x, 0, z); if (row % 2) st.rotation.y = Math.PI; W.add(st); if (data && +data.featured) S.featured.push({ x, z, id: +data.id }); S.solids.push({ x0: x - 3.2, x1: x + 3.2, z0: z - 1.9, z1: z + 1.9 }); st.userData.pos = { x, z }; }
    for (let row = 0; row < rows - 1; row++) { const z = mz + (row - (rows - 1) / 2) * 13 + 6.5 - 1; W.add(bunting(mx - 30, mx + 30, z, 5.6, k * 10 + row)); }
    W.add(bunting(mx - 31, mx + 31, zS - 2.5, 8.2, k * 10 + 9));
    clutter(W, mrec, c.id * 31 + k);
    // billboards: 4 per market on the main-road verge, facing the traffic (no longer blocking the market view)
    const bx = [-30, -19, 19, 30];
    // v14: only booked boards stand, plus the first free slot so a seller can still book one; no rows of empty "Advertise here" boards
    const freeSlot = Array.from({ length: mk.board_slots || 4 }, (_, b) => b).find((b) => !(mk.boards || []).some((q) => +q.slot === b));
    for (let b = 0; b < (mk.board_slots || 4); b++) { const data = (mk.boards || []).find((q) => +q.slot === b) || null; if (!data && b !== freeSlot) continue; const bm = billboardMesh(data, b, mk.id, mk), x = mx + bx[b % 4], z = ZM - 13; bm.position.set(x, 0, z); W.add(bm);
      S.boards.push({ id: data ? +data.id : 0, g: bm, x, z, seen: 0, sent: false }); S.solids.push({ cx: x - 3.2, cz: z - 0.2, r: 0.35 }, { cx: x + 3.2, cz: z - 0.2, r: 0.35 }); }
    for (const lx of [-31, -10, 10, 31]) W.add(lamp(mx + lx, zS + 3.2));
  });
  // forecourts between the market road and the main road: motor park / okada park / shade trees (life.js fills the parks)
  const parks = []; mks.forEach(({ mx }, k) => { parks.push({ kind: k % 2 ? 'okada' : 'motor', x0: mx - 26, x1: mx - 5, z0: zFore + 7, z1: ZM - 15 }, { kind: k % 2 ? 'motor' : 'okada', x0: mx + 5, x1: mx + 26, z0: zFore + 7, z1: ZM - 15 }); });
  const parkTex = T.paving('#9d9384').clone(); parkTex.repeat.set(10, 3); parkTex.needsUpdate = true; B.texs.push(parkTex);
  for (const q of parks) { const pm = new THREE.Mesh(geo(new THREE.PlaneGeometry(q.x1 - q.x0, q.z1 - q.z0)), std({ map: parkTex, roughness: 1 })); pm.rotation.x = -Math.PI / 2; pm.position.set((q.x0 + q.x1) / 2, 0.04, (q.z0 + q.z1) / 2); pm.receiveShadow = true; W.add(pm); }
  // lamp posts along the main road
  for (let x = -161; x <= 168; x += 28) { if (Math.abs(x) < 12) continue; W.add(lamp(x, ZM - 9.6)); W.add(lamp(x + 14, ZM + 9.6)); }
  if (EXTRA.length) districtGrid(W, EXTRA, { GC, GW, GP, gx, zBack, zNorth, roads, ZM });
  grandMarket(W, GM, c);
  // surroundings: real streets and buildings from OpenStreetMap when this city has a tile, otherwise a generated district
  B.geo = null;
  if (real) { B.realCount = realLayer(W, real, mks[0].mx, mks[0].mz, core); B.real = true; }
  else { B.real = false;
    const D = District(c.id * 131 + 5, B.styleFor(c)), outer = streetsX.at(-1) + 4 + 3, sideZ = ZM + 11.2;
    const onStreet = (x) => streetsX.some((sx) => Math.abs(x - sx) < 10) || Math.abs(x + 48) < 6;
    D.row(-XE + 20, sideZ, 1, 0, 2 * XE - 40, 0, -1, { skip: (x) => onStreet(x), maxF: 4 });                    // south side of the main road, facing north
    D.row(-XE + 20, GM.z0 - 4 - 3 - 0.3, 1, 0, 2 * XE - 40, 0, 1, { maxF: 3 });   // v15.6: north of the Grand Market
    D.row(-XE + 20, ZM - 11.2, 1, 0, -outer - (-XE + 20) - 4, 0, 1, { maxF: 3 });                        // north side of the main road, west of the markets
    D.row(outer + 4, ZM - 11.2, 1, 0, XE - 20 - outer - 4, 0, 1, { maxF: 3 });                           // ... and east
    D.row(-XE + 20, zBack + 4 + 3 + 0.3, 1, 0, -outer - (-XE + 20) - 4, 0, -1, { maxF: 2 });                    // south side of the back road, outskirts
    D.row(outer + 4, zBack + 4 + 3 + 0.3, 1, 0, XE - 20 - outer - 4, 0, -1, { maxF: 2 });
    D.row(-XE + 20, 46, 1, 0, 2 * XE - 40, 0, 1, { skip: (x) => onStreet(x), maxF: 2 });                         // second row south, backing on the first
    D.emit(W);
  }
  // electricity: poles along the main road (north verge), market road and back road
  const pp = []; for (let x = -XR + 26; x <= XR - 10; x += 32) pp.push([x, ZM - 10.4, 0]); powerLine(W, pp);
  const pb = []; for (let x = -XR + 10; x <= XR - 10; x += 32) pb.push([x, zBack + 5.4, 0]); powerLine(W, pb);
  // landmarks: a civic park south of the buildings
  const L = c.landmarks.length;
  c.landmarks.forEach((lm, k) => { const g = landmark(lm.kind, FW.hash(lm.slug || lm.name) + k), x = (k - (L - 1) / 2) * (L > 3 ? 62 : 74), z = 92 + (k % 2 ? 8 : 0); g.position.set(x, 0, z); W.add(g);
    const sp2 = T.labelSprite(lm.name, 'Landmark · simplified model', 1.3); sp2.position.set(x, (g.userData.h || 20) + 4, z); W.add(sp2);
    const pickBox = new THREE.Mesh(new THREE.BoxGeometry((g.userData.r || 8) * 2, g.userData.h || 20, (g.userData.r || 8) * 2), new THREE.MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false, visible: false })); B.geos.push(pickBox.geometry); B.mats.push(pickBox.material);
    pickBox.position.set(x, (g.userData.h || 20) / 2, z); pickBox.userData.pick = { type: 'landmark', data: lm, name: lm.name }; W.add(pickBox); S.pickables.push(pickBox);
    if (g.userData.rects) for (const [x0, x1, z0, z1] of g.userData.rects) S.solids.push({ x0: x + x0, x1: x + x1, z0: z + z0, z1: z + z1 }); else if (g.userData.pillars) for (const [px, pr] of g.userData.pillars) S.solids.push({ cx: x + px, cz: z, r: pr }); else S.solids.push({ cx: x, cz: z, r: g.userData.r || 6 });
    S.landmarks.push({ x, z, name: lm.name, kind: lm.kind }); });
  const parkG = T.ground(biome === 'desert' ? 'savanna' : biome).clone(); parkG.repeat.set(30, 10); parkG.needsUpdate = true; B.texs.push(parkG);
  const lawn = new THREE.Mesh(geo(new THREE.PlaneGeometry(2 * XE - 60, 70)), std({ map: parkG, roughness: 1 })); lawn.rotation.x = -Math.PI / 2; lawn.position.set(0, 0.03, 96); lawn.receiveShadow = true; W.add(lawn);
  // far skyline ring (cheap boxes beyond the playable area)
  if (!real) { const r2 = rng(c.id * 17 + 3), n = 160, far = inst(unitBox, std({ color: 0xffffff, roughness: 1 }), n); for (let i = 0; i < n; i++) { const a = r2() * 6.283, d = 330 + r2() * 160, hh = 6 + Math.pow(r2(), 2) * 26; put(far, i, Math.cos(a) * d, hh / 2, Math.sin(a) * d * 0.85, 10 + r2() * 14, hh, 10 + r2() * 14, r2() * 3, PAINT[i % PAINT.length]); } far.instanceMatrix.needsUpdate = true; far.instanceColor.needsUpdate = true; W.add(far); }
  // trees: street trees, forecourt shade, civic park, outskirts
  const inBuilding = (x, z) => S.solids.some((q) => q.x0 !== undefined && x > q.x0 - 2 && x < q.x1 + 2 && z > q.z0 - 2 && z < q.z1 + 2);
  const onRoad = (x, z) => roads.some((q) => (q.axis === 'x' ? Math.abs(z - q.c) < q.width / 2 + 1.5 && x > q.from && x < q.to : Math.abs(x - q.c) < q.width / 2 + 1.5 && z > q.from && z < q.to));
  const inMarket = (x, z) => S.markets.some((q) => x > q.x0 - 3 && x < q.x1 + 3 && z > q.z0 - 3 && z < q.z1 + 6) || parks.some((q) => x > q.x0 - 1 && x < q.x1 + 1 && z > q.z0 - 1 && z < q.z1 + 1) || Math.hypot(x, z - ZM) < 8;
  // v15.2: one test for "is this point on a road or its pavement" (generated strips and real OSM streets)
  // v15.20: real streets are indexed by 24 m squares once, so each check looks at the few segments nearby instead of
  // every segment in the city (this check runs thousands of times while the city is built; it was the slowest part)
  B.onRoad = (x, z, pad = 0) => roads.some((q) => (q.axis === 'x' ? Math.abs(z - q.c) < q.half + pad && x > q.from - pad && x < q.to + pad : Math.abs(x - q.c) < q.half + pad && z > q.from - pad && z < q.to + pad))
    || nearSegs(x, z).some((g) => { const dx = g.x1 - g.x0, dz = g.z1 - g.z0, L2 = dx * dx + dz * dz || 1, t = Math.max(0, Math.min(1, ((x - g.x0) * dx + (z - g.z0) * dz) / L2));
        return Math.hypot(x - (g.x0 + t * dx), z - (g.z0 + t * dz)) < g.reach + pad; });
  // v15.6: about 100 billboards along the city's roads (one instanced set), facing the traffic
  adBoards(W, c, roads, inBuilding);
  // v14.9: keep a clear view of every billboard: no tree in a 18 m wide strip in front of it (the road side) or just behind it
  const nearBoard = (x, z) => S.boards.some((b) => Math.abs(x - b.x) < 9 && z > b.z - 16 && z < b.z + 12) || (B.ads || []).some((b) => Math.hypot(x - b.x, z - b.z) < 10) || B.inGrand(x, z, 3);
  const okTree = (x, z) => !onRoad(x, z) && !inBuilding(x, z) && !inMarket(x, z) && !nearBoard(x, z) && !S.landmarks.some((l) => Math.hypot(x - l.x, z - l.z) < 26);
  W.add(trees(biome, c, Math.round((real ? 90 : 220) * (LOOK.trees || 1)), real ? (x, z) => okTree(x, z) && x > core.x0 - 40 && x < core.x1 + 40 && z > core.z0 - 30 && z < core.z1 + 50 : okTree));

  B.layout = { roads, streetsX, zFore, zBack, ZM, XE: XR, real: !!real, parks, markets: mks.map((q) => ({ x0: q.mx - 33, x1: q.mx + 33, z0: q.z0, z1: q.zS, mx: q.mx, rows: q.rows, mz: q.mz, depth: q.depth })) };
  FW.sky.setCity(c, biome); if (LOOK.haze != null) FW.sky.haze = LOOK.haze; S.biome = biome;
  if (FW.life) FW.life.build(c, B.layout, W);
  { const dyn = []; W.traverse((o) => { if (o.userData.dynamic || o.userData.vehicle) dyn.push(o); }); B.batch(W, dyn); }
  // v14 spawn: on open ground in front of the most central market's gate, facing it (no pole or monument in the view)
  { const q = mks.slice().sort((a, b) => Math.abs(a.mx) - Math.abs(b.mx))[0]; S.me.x = q ? q.mx : 0; S.me.z = zFore + 2.5; S.me.ry = Math.PI; FW.cam.yaw = Math.PI; B.spawn = { x: S.me.x, z: S.me.z }; }
  FW.fade.patch(W);
};
/* ───────────── v14 district grid: every other market in the city, built when you come near ───────────── */
/* ───────────── v15.6 Grand Market: ~1,000 stalls in long covered rows ─────────────
   13 rows of sheds; each row has two columns of two 60 m sheds (10 stalls a side, back to back), with a 10 m central
   avenue, 6 m cross passages and ~7 m aisles you can walk. Everything is instanced (one draw per part). These stalls
   are scenery: sellers' real stalls (with their listings, signs and trade desk) stay in the market squares, and the
   entrance sign says so. */
const LOOKOF = (c) => FW.bldg.L || {};
function grandMarket(W, GM, c) {
  // v15.6: three layouts so cities differ: four 60 m sheds a row, three 84 m sheds, or two long 126 m halls
  const VAR = [[[-131, -71], [-65, -5], [5, 65], [71, 131]], [[-131, -47], [-42, 42], [47, 131]], [[-131, -5], [5, 131]]], cols = VAR[(+c.id || 0) % 3], ROWS = 13, PITCH = 12.8;
  const sheds = []; for (let r = 0; r < ROWS; r++) { const zc = GM.z1 - 10 - r * PITCH; for (const [a, b] of cols) sheds.push({ x0: a, x1: b, zc, per: Math.floor((b - a) / 6) }); }
  const nSt = sheds.reduce((n, sh) => n + sh.per * 2, 0), nPost = sheds.reduce((n, sh) => n + (sh.per + 1) * 2, 0), r = rng(c.id * 911 + 7);
  B.grandVariant = (+c.id || 0) % 3;
  // ground: one paved floor
  const pv = T.paving('#b3a487').clone(); pv.repeat.set((GM.x1 - GM.x0) / 4, (GM.z1 - GM.z0) / 4); pv.needsUpdate = true; B.texs.push(pv);
  const fl = new THREE.Mesh(geo(new THREE.PlaneGeometry(GM.x1 - GM.x0, GM.z1 - GM.z0)), std({ map: pv, roughness: 1 })); fl.rotation.x = -Math.PI / 2; fl.position.set((GM.x0 + GM.x1) / 2, 0.045, (GM.z0 + GM.z1) / 2); fl.receiveShadow = true; W.add(fl);
  const counters = inst(unitBox, std({ map: T.wood(), color: 0xd2b48c }), nSt), backs = inst(unitBox, std({ map: T.wood(), color: 0xa98a63 }), sheds.length);
  const val = inst(unitBox, std({ map: T.fabric(1, [2, 1]), roughness: 0.95 }), nSt), piles = inst(unitPile, std({ roughness: 0.6 }), nSt * 4), crates = inst(unitBox, std({ map: T.wood(), color: 0xc8a878 }), nSt);
  const roofs = inst(unitBox, std({ roughness: 0.55, metalness: 0.35 }), sheds.length * 2), posts = inst(unitPost, std({ color: 0x5a5148, metalness: 0.4 }), nPost);
  let iS = 0, iP = 0, iR = 0, iQ = 0;
  const ZINC = (LOOKOF(c).roofs) || [0x7b4a33, 0x8a5a3c, 0x77797a, 0x8a8c8d, 0x6e4330];
  const slots = [];   // v15.18: stall number -> where it stands (numbers follow this build order; the server uses the same count)
  sheds.forEach((sh, k) => {
    const cx = (sh.x0 + sh.x1) / 2, zc = sh.zc, SH = sh.x1 - sh.x0, PER = sh.per, pad = (SH - PER * 6) / 2;
    put(backs, k, cx, 1.3, zc, SH, 2.6, 0.25);
    for (const side of [-1, 1]) for (let i = 0; i < PER; i++) {
      const x = sh.x0 + pad + 3 + i * 6, z = zc + side * 2.0, cols2 = B.produceColors('', (k * 31 + i * 7 + (side > 0 ? 1 : 0)) % 9);
      put(counters, iS, x, 0.5, z, 5.4, 1.0, 1.6);
      put(val, iS, x, 2.75, zc + side * 4.05, 5.7, 0.5, 0.06, 0, AWN[(k + i * 3 + (side > 0 ? 5 : 0)) % AWN.length]);
      put(crates, iS, x - 1.9, 0.25, zc + side * 3.25, 0.8, 0.5, 0.6, r() * 0.5);
      for (let q = 0; q < 4; q++) put(piles, iP++, x - 1.8 + q * 1.2, 1.13, z, 0.42, 0.26, 0.42, 0, cols2[q % cols2.length]);
      slots.push({ x, zc, side, front: { x, z: zc + side * 5.3 } });
      iS++;
    }
    // gabled corrugated roof over both rows (eaves 3.2 m, ridge 4.6 m)
    const col = ZINC[k % ZINC.length];
    for (const side of [-1, 1]) { E.set(side * 0.3, 0, 0); Q.setFromEuler(E); M4.compose(V.set(cx, 3.95, zc + side * 2.25), Q, SC.set(SH + 1, 0.1, 4.75)); roofs.setMatrixAt(iR, M4); roofs.setColorAt(iR++, COL.set(col)); }
    for (let i = 0; i <= PER; i++) for (const side of [-1, 1]) put(posts, iQ++, sh.x0 + pad + i * 6, 1.6, zc + side * 4.3, 0.08, 3.2, 0.08);
    S.solids.push({ x0: sh.x0 - 0.3, x1: sh.x1 + 0.3, z0: zc - 2.9, z1: zc + 2.9 });   // counters and back wall: walk the aisles
  });
  for (const m of [counters, backs, val, piles, crates, roofs, posts]) { m.castShadow = m === roofs;   // v15.30: what stands under a roof has no shadow of its own to see
    m.receiveShadow = true; m.instanceMatrix.needsUpdate = true; if (m.instanceColor) m.instanceColor.needsUpdate = true; W.add(m); }
  // entrance arch on the south side, with an honest sign
  const gm = std({ color: 0x5b3a1a, map: T.wood() }); for (const x of [-8, 8]) W.add(cyl(0.5, 9.5, gm, x, 0, GM.z1 + 1)); W.add(box(18, 1, 1.3, gm, 0, 9.5, GM.z1 + 1));
  const G = c.grand && +c.grand.slots === nSt ? c.grand : null;   // v15.18: open to sellers (the server's count matches this layout)
  const taken = G ? G.stalls.filter((st) => +st.slot < nSt) : [];
  const gs = T.sign(c.name + ' Grand Market', G ? nSt.toLocaleString() + ' stalls · ' + taken.length.toLocaleString() + ' with sellers · open stalls can be claimed'
    : nSt.toLocaleString() + ' stalls · scenery; sellers\u2019 stalls are in the squares', 3); B.texs.push(gs);
  const gsm = new THREE.MeshBasicMaterial({ map: gs, transparent: true }); B.mats.push(gsm);
  const gp = new THREE.Mesh(geo(new THREE.PlaneGeometry(14, 4.4)), gsm); gp.position.set(0, 12.1, GM.z1 + 1.05); W.add(gp); const gp2 = gp.clone(); gp2.rotation.y = Math.PI; gp2.position.z = GM.z1 + 0.95; W.add(gp2);
  S.solids.push({ cx: -8, cz: GM.z1 + 1, r: 0.55 }, { cx: 8, cz: GM.z1 + 1, r: 0.55 });
  B.grandStalls = sheds.map((sh) => sh);   // for tests: shed footprints
  B.grandCount = nSt;
  B.grandSlots = slots;
  grandGate(W, GM, c);
  B.grandSellers = G ? grandSellers(W, G, slots, taken, piles, val) : null;   // (B.grand is the market's outline)
  squares(W, piles, 32, 60); squares(W, crates, 32, 80);   // v15.30: after the sellers' colours are in
}

/* ───────────── v15.18 sellers in the Grand Market ─────────────
   Claimed stalls get the seller's name board, their awning and produce in their colours, and cards for their newest
   four products on the counter. One tap target moves to the stall you are standing at (like the doors in homes.js), so
   a thousand stalls cost one pickable; an "Open stall · tap to claim" label shows on a free stall you are near. */
function grandSellers(W, G, slots, taken, piles, val) {
  const bySlot = new Map(taken.map((st) => [+st.slot, st])), cards = [];
  for (const st of taken) {
    const at = slots[+st.slot]; if (!at) continue;
    const { x, zc, side } = at, theme = +st.theme || 0, first = (st.products && st.products[0]) || {};
    const cols = B.produceColors(st.featured_name || first.name || '', +st.id);
    for (let q = 0; q < 4; q++) piles.setColorAt(+st.slot * 4 + q, COL.set(cols[q % cols.length]));
    val.setColorAt(+st.slot, COL.set(T.themeColor(theme)));
    // name board hanging at the front of the awning, readable from the aisle
    const sg = T.sign(st.title, st.tagline || (st.seller_name ? 'by ' + String(st.seller_name).split(' ')[0] : ''), theme); B.texs.push(sg);
    const sm = new THREE.MeshBasicMaterial({ map: sg, transparent: true, side: THREE.DoubleSide }); B.mats.push(sm);
    const board = new THREE.Mesh(geo(new THREE.PlaneGeometry(4.2, 1.31)), sm); board.position.set(x, 3.75, zc + side * 4.55); board.rotation.y = side > 0 ? 0 : Math.PI; W.add(board);
    // the seller's real products, newest first, on the counter
    (st.products || []).slice(0, 4).forEach((pr, q) => {
      const card = productCard(pr); card.position.set(x - 1.95 + q * 1.3, 1.95, zc + side * 2.75); card.visible = false; W.add(card); cards.push(card);
    });
  }
  piles.instanceColor.needsUpdate = true; if (val.instanceColor) val.instanceColor.needsUpdate = true;
  // one tap target and one "open stall" label, moved to the stall you are at
  const hit = new THREE.Mesh(new THREE.BoxGeometry(5.8, 3.4, 3.6), new THREE.MeshBasicMaterial({ visible: false })); B.geos.push(hit.geometry); B.mats.push(hit.material);
  hit.position.set(0, -50, 0); hit.userData.pick = { type: 'stall', marketId: +G.id, slot: -1, data: null, name: 'Open stall' }; hit.userData.wp = { x: 1e6, z: 1e6, cx: 1e6, cz: 1e6 };
  W.add(hit); S.pickables.push(hit);
  const open = T.labelSprite('Open stall', 'Sellers: tap to claim it', 0.5, { bg: 'rgba(20,83,45,.92)' }); open.visible = false; W.add(open);
  return { G, bySlot, hit, open, cards, slots };
}
function productCard(pr) {
  const c = document.createElement('canvas'); c.width = 256; c.height = 300; const g = c.getContext('2d'), t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; B.texs.push(t);
  const draw = (img) => {
    g.clearRect(0, 0, 256, 300); g.fillStyle = 'rgba(255,253,245,.97)'; g.beginPath(); g.roundRect(4, 4, 248, 292, 18); g.fill();
    if (img) { const k = Math.max(232 / img.width, 170 / img.height), w = img.width * k, h = img.height * k; g.save(); g.beginPath(); g.roundRect(12, 12, 232, 170, 12); g.clip(); g.drawImage(img, 128 - w / 2, 97 - h / 2, w, h); g.restore(); }
    else { const cols = B.produceColors(pr.name, pr.id); cols.forEach((col, i) => { g.fillStyle = '#' + new THREE.Color(col).getHexString(); g.beginPath(); g.arc(70 + i * 58, 100, 34, 0, 7); g.fill(); }); }
    g.fillStyle = '#14301f'; g.font = '700 26px system-ui'; let n = String(pr.name || ''); while (g.measureText(n).width > 228 && n.length > 3) n = n.slice(0, -2); g.fillText(n === pr.name ? n : n + '…', 14, 222);
    g.fillStyle = '#b45309'; g.font = '800 30px system-ui'; g.fillText(FW.money(pr.price) + (pr.unit ? ' / ' + pr.unit : ''), 14, 268);
    t.needsUpdate = true; };
  draw(null);
  if (pr.image_path) { const im = new Image(); im.onload = () => draw(im); im.src = FW.siteImg(pr.image_path); }
  const sp = new THREE.Sprite(new THREE.SpriteMaterial({ map: t, transparent: true })); B.mats.push(sp.material); sp.scale.set(1.15, 1.35, 1);
  return sp;
}
/** Called every 15 frames: moves the tap target and the "open stall" label to the stall you are at; shows product cards near you. */
B.grandUpdate = () => {
  const R = B.grandSellers; if (!R) return;
  const me = S.me, far = { x: 1e6, z: 1e6, cx: 1e6, cz: 1e6 };
  if (FW.drive && FW.drive.on) { R.hit.userData.wp = far; R.open.visible = false; return; }
  let best = -1, bd = 4.2;
  if (B.inGrand && B.inGrand(me.x, me.z, 4)) R.slots.forEach((q, i) => { const d = Math.hypot(q.front.x - me.x, q.front.z - me.z); if (d < bd) { bd = d; best = i; } });
  for (const cd of R.cards) cd.visible = Math.hypot(cd.position.x - me.x, cd.position.z - me.z) < 30;
  if (best < 0) { R.hit.position.set(0, -50, 0); R.hit.userData.wp = far; R.open.visible = false; return; }
  const q = R.slots[best], st = R.bySlot.get(best) || null;
  R.hit.position.set(q.x, 1.7, q.zc + q.side * 2.6);
  R.hit.userData.wp = { x: q.front.x, z: q.front.z, cx: q.x, cz: q.zc };
  Object.assign(R.hit.userData.pick, { slot: best, data: st, name: st ? st.title : 'Open stall', at: q.front });
  R.open.visible = !st; if (!st) R.open.position.set(q.x, 3.35, q.zc + q.side * 4.3);
};
B.grandStallPos = (slot) => { const q = B.grandSlots && B.grandSlots[+slot]; return q ? { x: q.front.x, z: q.front.z } : null; };

/* ───────────── v15.18 at the Grand Market gate: today's prices and a ticker of real sales in this city ───────────── */
function grandGate(W, GM, c) {
  // prices board (checked prices from IQP's price records, the same ones the Farm Operations agent watches)
  const pc = document.createElement('canvas'); pc.width = 640; pc.height = 760; const g = pc.getContext('2d'), pt = new THREE.CanvasTexture(pc); pt.colorSpace = THREE.SRGBColorSpace; B.texs.push(pt);
  g.fillStyle = '#10261a'; g.fillRect(0, 0, 640, 760); g.strokeStyle = '#d9a93f'; g.lineWidth = 8; g.strokeRect(8, 8, 624, 744);
  g.fillStyle = '#f0c766'; g.font = '800 46px system-ui'; g.fillText('Today\u2019s market prices', 32, 72);
  const rows = (c.prices || []).slice(0, 10);
  g.font = '600 30px system-ui';
  if (!rows.length) { g.fillStyle = '#f3ebd3'; g.fillText('Prices show here once IQP', 32, 150); g.fillText('has checked them.', 32, 190); }
  rows.forEach((r, i) => { const y = 136 + i * 58;
    g.fillStyle = i % 2 ? 'rgba(255,255,255,.04)' : 'rgba(255,255,255,.08)'; g.fillRect(22, y - 38, 596, 54);
    g.fillStyle = '#f3ebd3'; let n = String(r.name); while (g.measureText(n).width > 300 && n.length > 3) n = n.slice(0, -2); g.fillText(n, 34, y);
    g.fillStyle = '#7cd992'; g.textAlign = 'right'; g.fillText(FW.money(r.price) + (r.unit ? ' / ' + r.unit : ''), 606, y); g.textAlign = 'left'; });
  g.fillStyle = 'rgba(243,235,211,.6)'; g.font = '500 22px system-ui'; g.fillText('Checked prices from IQP price records. Sources and dates in 📊 Prices.', 32, 730);
  pt.needsUpdate = true;
  const pm = new THREE.MeshBasicMaterial({ map: pt }); B.mats.push(pm);
  const board = new THREE.Mesh(geo(new THREE.PlaneGeometry(5.6, 6.65)), pm); board.position.set(-17, 5.2, GM.z1 + 4); W.add(board);
  const gm = std({ color: 0x3a2a14, map: T.wood() }); W.add(box(6.2, 7.3, 0.3, gm, -17, 1.55, GM.z1 + 3.8)); W.add(cyl(0.18, 1.6, gm, -19.6, 0, GM.z1 + 3.8)); W.add(cyl(0.18, 1.6, gm, -14.4, 0, GM.z1 + 3.8));
  S.solids.push({ x0: -20, x1: -14, z0: GM.z1 + 3.4, z1: GM.z1 + 4.2 });
  // the sales ticker under the gate sign: real paid orders at stalls in this city (buyers are never named)
  const tc = document.createElement('canvas'); tc.width = 1024; tc.height = 96; const tg = tc.getContext('2d'), tt = new THREE.CanvasTexture(tc); tt.colorSpace = THREE.SRGBColorSpace; B.texs.push(tt);
  const tm = new THREE.MeshBasicMaterial({ map: tt }); B.mats.push(tm);
  const strip = new THREE.Mesh(geo(new THREE.PlaneGeometry(15, 1.4)), tm); strip.position.set(0, 8.3, GM.z1 + 1.7); W.add(strip);
  const line = (s) => '🛒 ' + s.qty + ' ' + (s.unit || '') + ' ' + s.product_name + ' · ' + s.stall + ', ' + s.market;
  const T2 = (B.ticker = { items: (c.sales || []).slice(0, 12).map(line), x: 0, last: 0 });
  T2.push = (s) => { const l = line(s); if (T2.items.includes(l)) return; T2.items.unshift(l); T2.items = T2.items.slice(0, 12); };
  B.anim.push((t) => {
    if (t - T2.last < 0.05) return; T2.last = t;
    const text = T2.items.length ? T2.items.join('      ') + '      ' : 'Real sales in ' + c.name + ' show here as they happen.      ';
    tg.fillStyle = '#050b07'; tg.fillRect(0, 0, 1024, 96); tg.font = '700 46px ui-monospace, monospace'; tg.fillStyle = '#7cd992';
    const w = tg.measureText(text).width; T2.x = (T2.x + 3) % Math.max(w, 1); tg.fillText(text, -T2.x, 64); tg.fillText(text, w - T2.x, 64);
    tt.needsUpdate = true; });
}

/* ───────────── v15.6 ~100 roadside billboards per city (one instanced set) ─────────────
   They show the same "Advertise here · Book this space" poster as the market boards; tapping one opens the booking
   panel for the nearest market's first free board slot (real bookings run on the market boards). */
function adBoards(W, c, roads, inBuilding) {
  const TARGET = 100, out = [], near = (x, z, d) => out.some((b) => Math.hypot(x - b.x, z - b.z) < d) || S.boards.some((b) => Math.hypot(x - b.x, z - b.z) < d);
  const ok = (x, z, tx, tz) => {
    if (Math.abs(x) > 680 || Math.abs(z) > 680) return false;
    if (B.inGrand(x, z, 8) || (B.core && x > B.core.x0 - 8 && x < B.core.x1 + 8 && z > B.core.z0 - 8 && z < B.core.z1 + 8)) return false;
    if (S.landmarks.some((l) => Math.hypot(x - l.x, z - l.z) < 30)) return false;
    for (const s2 of [-5.4, -3.2, 0, 3.2, 5.4]) { const px = x + tx * s2, pz = z + tz * s2;
      if (B.onRoad(px, pz, 0.6) || (B.inBldg && B.inBldg(px, pz, 1.2)) || inBuilding(px, pz)) return false; }
    return !near(x, z, 38);
  };
  const tryAt = (x0, z0, tx, tz, off) => { // tx,tz: road direction (unit); board stands off the road, facing it
    for (const sgn of [1, -1]) { const nx = -tz * sgn, nz = tx * sgn, x = x0 + nx * off, z = z0 + nz * off;
      if (ok(x, z, tx, tz)) { out.push({ x, z, ry: Math.atan2(-nx, -nz) }); return true; } }
    return false; };
  const lines = [];
  for (const q of roads) { const half = q.half || q.width / 2 || 4; if (q.axis === 'x') lines.push({ p: [[q.from, q.c], [q.to, q.c]], w: half * 2 + 3 }); else lines.push({ p: [[q.c, q.from], [q.c, q.to]], w: half * 2 + 3 }); }
  for (const rr of (B.realRoads || []).slice().sort((a, b) => b.w - a.w)) lines.push(rr);
  for (let pass = 0; pass < 3 && out.length < TARGET; pass++) {
    for (const L of lines) { if (out.length >= TARGET) break; if (pass === 0 && L.w < 6) continue;
      let acc = pass * 15;
      for (let i = 0; i < L.p.length - 1 && out.length < TARGET; i++) { const [x0, z0] = L.p[i], [x1, z1] = L.p[i + 1], dx = x1 - x0, dz = z1 - z0, len = Math.hypot(dx, dz); if (len < 1) continue;
        const tx = dx / len, tz = dz / len;
        for (; acc < len && out.length < TARGET; acc += 48) tryAt(x0 + tx * acc, z0 + tz * acc, tx, tz, L.w / 2 + 4.5);
        acc -= len; } } }
  // generated towns: their streets are lined wall to wall, so the rest go on flat roofs facing the street (very Lagos)
  if (out.length < TARGET) for (const q of (B.genList || []).slice().sort((a, b) => (b.fl - a.fl) || (Math.hypot(a.x, a.z) - Math.hypot(b.x, b.z)))) {
    if (out.length >= TARGET) break; if (q.w < 8 || near(q.x, q.z, 13) || B.inGrand(q.x, q.z, 8)) continue;
    out.push({ x: q.x, z: q.z, ry: q.ry || 0, y: q.fl * 3.3 + 0.3, roof: true }); }
  B.ads = out; B.adCount = out.length; if (!out.length) return;
  const n = out.length, steel = std({ color: 0x3b4650, metalness: 0.5, roughness: 0.5 }), posts = inst(unitCyl, steel, n * 2), frames = inst(unitBox, steel, n);
  const tx = T.board(null, null); B.texs.push(tx);
  const mat = std({ color: 0xffffff, map: tx, emissive: 0xffffff, emissiveMap: tx, emissiveIntensity: 0.25 }); mat.userData.base = 0.25; FW.sky.emissive.push(mat);
  const panels = inst(geo(new THREE.PlaneGeometry(10, 5.625)), mat, n);
  out.forEach((b, i) => { const cs = Math.cos(b.ry), sn = Math.sin(b.ry);
    const y = b.y || 0, ph = b.roof ? 2.5 : 8.5, py = y + ph / 2;
    const by = b.roof ? y + ph + 3.225 : 8.825;
    put(posts, i * 2, b.x - cs * 3.2, py, b.z + sn * 3.2, 0.18, ph, 0.18); put(posts, i * 2 + 1, b.x + cs * 3.2, py, b.z - sn * 3.2, 0.18, ph, 0.18);
    put(frames, i, b.x, by, b.z, 10.8, 6.45, 0.45, b.ry);
    put(panels, i, b.x + sn * 0.26, by, b.z + cs * 0.26, 1, 1, 1, b.ry);
    if (!b.roof) S.solids.push({ cx: b.x - cs * 3.2, cz: b.z + sn * 3.2, r: 0.35 }, { cx: b.x + cs * 3.2, cz: b.z - sn * 3.2, r: 0.35 }); });
  for (const m of [posts, frames, panels]) { m.castShadow = true; m.instanceMatrix.needsUpdate = true; m.userData.noBatch = true; W.add(m); }
  // tapping a roadside board: book a board slot in the nearest market that has one free (the bookable boards)
  panels.userData.pick = { type: 'board', name: 'Advertise here', data: null, onOpen: () => {
    const mk = (c.markets || []).map((m) => ({ m, free: Array.from({ length: m.board_slots || 4 }, (_, k) => k).find((k) => !(m.boards || []).some((q) => +q.slot === k)) })).find((q) => q.free !== undefined);
    if (mk) FW.ui.openBoard({ type: 'board', marketId: mk.m.id, slot: mk.free, data: null, fromClick: true }); else FW.toast('All billboard spaces in this city are booked right now.'); } };
  panels.userData.wp = { x: 1e6, z: 1e6, cx: 1e6, cz: 1e6 };   // no walk-up prompt for the whole set (it is one object)
  S.pickables.push(panels);
}

function districtGrid(W, list, g) {
  const rowsN = Math.ceil(list.length / g.GC), wDist = std({ map: T.concrete(), color: 0xd8cbb0 }), gm = std({ color: 0x5b3a1a, map: T.wood() });
  // streets: an east-west road in front of each row after the first (the first row faces the square's back road) and north-south streets between columns
  for (let r = 1; r <= rowsN; r++) g.roads.push(roadStrip(W, 'x', g.zBack - r * g.GP, g.gx(0) - g.GW / 2 - 4, g.gx(g.GC - 1) + g.GW / 2 + 4, 8, 2.6, []));
  for (let j = 0; j <= g.GC; j++) { const x = g.gx(0) - g.GW / 2 + j * g.GW; g.roads.push(roadStrip(W, 'z', x, g.zNorth - 4, g.zBack - 4.5, 8, 2.6, [])); }
  // one instanced set of stall roofs so far markets read as markets before they are built
  const roofCount = list.length * 12, roofs = inst(unitBox, std({ roughness: 0.9 }), roofCount); let ri = 0;
  const padMats = [0, 1, 2].map((k) => { const t = T.laterite(k).clone(); t.repeat.set(5, 5); t.needsUpdate = true; B.texs.push(t); return std({ map: t, roughness: 1 }); });
  list.forEach((mk, i) => {
    const r = Math.floor(i / g.GC), col = i % g.GC, rows = Math.max(1, Math.min(6, Math.ceil((+mk.slots || 24) / 6))), depth = rows * 13 + 10, mx = g.gx(col), road = g.zBack - r * g.GP, zS = road - 6, mz = zS - depth / 2;
    B.mpos[mk.id] = { mx, mz, rows };
    const pad = new THREE.Mesh(geo(new THREE.PlaneGeometry(68, depth + 4)), padMats[i % 3]); pad.rotation.x = -Math.PI / 2; pad.position.set(mx, 0.05, mz); pad.receiveShadow = true; W.add(pad);   // shared materials merge into 3 draws
    for (const x of [-6.5, 6.5]) W.add(cyl(0.45, 9, gm, mx + x, 0, zS + 1)); W.add(box(15, 0.9, 1.2, gm, mx, 9, zS + 1));
    const gs = T.sign(mk.name, +mk.verified === 0 ? 'Name to be confirmed · not affiliated' : (mk.market_days === 'Daily' ? 'Open daily' : (mk.market_days || 'Market')) + ' · not affiliated', i + 7); B.texs.push(gs);
    const gsm = new THREE.MeshBasicMaterial({ map: gs, transparent: true }); B.mats.push(gsm);
    const gp = new THREE.Mesh(geo(new THREE.PlaneGeometry(12, 3.75)), gsm); gp.position.set(mx, 11.4, zS + 1.05); gp.userData.noBatch = true; W.add(gp); const gp2 = gp.clone(); gp2.rotation.y = Math.PI; gp2.position.z = zS + 0.95; W.add(gp2);
    for (const [x0, x1] of [[mx - 34, mx - 7], [mx + 7, mx + 34]]) { W.add(box(x1 - x0, 1.1, 0.35, wDist, (x0 + x1) / 2, 0, zS + 1.6)); S.solids.push({ x0, x1, z0: zS + 1.4, z1: zS + 1.8 }); }
    S.solids.push({ x0: mx - 7, x1: mx - 6, z0: zS + 0.5, z1: zS + 1.5 }, { x0: mx + 6, x1: mx + 7, z0: zS + 0.5, z1: zS + 1.5 });
    const mrec = { id: mk.id, name: mk.name, kind: mk.kind, days: mk.market_days, blurb: mk.blurb, x0: mx - 33, x1: mx + 33, z0: mz - depth / 2, z1: mz + depth / 2, cx: mx, cz: mz, district: true }; S.markets.push(mrec);
    const r0 = ri; for (let k = 0; k < 12; k++) { const cx = mx + ((k % 6) - 2.5) * 9.8, cz = mz + (Math.floor(k / 6) - 0.5) * 13; put(roofs, ri++, cx, 2.6, cz, 6.2, 0.25, 3.6, 0, AWN[(i + k) % AWN.length]); }
    B.district.push({ mk, mx, mz, rows, depth, zS, built: null, roofs: [r0, ri], rec: mrec, signs: [gp, gp2] });
  });
  roofs.count = ri; roofs.instanceMatrix.needsUpdate = true; if (roofs.instanceColor) roofs.instanceColor.needsUpdate = true; roofs.castShadow = true; W.add(roofs); B.districtRoofs = roofs;
  B.layoutDistrict = { rows: rowsN };
  let last = 0;
  B.anim.push((t) => { if (t - last < 0.5) return; last = t; districtTick(W); });
}
const Z4 = new THREE.Matrix4().makeScale(0, 0, 0);
function districtTick(W) {
  let builds = 0;
  for (const d of B.district) {
    const dist = Math.hypot(S.me.x - d.mx, S.me.z - d.mz);
    const sv = dist < 240; if (d.signs[0].visible !== sv) { d.signs[0].visible = sv; d.signs[1].visible = sv; }   // far signs are unreadable anyway; they cost a draw each
    if (!d.built && dist < 75 && builds < 1) { buildDistrictMarket(W, d); builds++; }   // about 45 m before its gate: built before you arrive, not drawn from across the city
    else if (d.built && dist > 150) unbuildDistrictMarket(W, d);
  }
}
function buildDistrictMarket(W, d) {
  const grp = new THREE.Group(), s0 = S.solids.length, p0 = S.pickables.length, ids = [];
  for (let s = 0; s < d.rows * 6 && s < (+d.mk.slots || 24); s++) {
    const col = s % 6, row = Math.floor(s / 6), data = (d.mk.stalls || []).find((x) => +x.slot === s) || null, st = stallMesh(data, s, d.mk.id), x = d.mx + (col - 2.5) * 9.8, z = d.mz + (row - (d.rows - 1) / 2) * 13 - 1;
    st.position.set(x, 0, z); if (row % 2) st.rotation.y = Math.PI; grp.add(st); S.solids.push({ x0: x - 3.2, x1: x + 3.2, z0: z - 1.9, z1: z + 1.9 }); st.userData.pos = { x, z }; if (data) ids.push(+data.id);
  }
  for (let row = 0; row < d.rows - 1; row++) grp.add(bunting(d.mx - 30, d.mx + 30, d.mz + (row - (d.rows - 1) / 2) * 13 + 5.5, 5.6, d.mk.id * 7 + row));
  for (const lx of [-31, 31]) grp.add(lamp(d.mx + lx, d.zS + 3.2));
  W.add(grp); const g0 = B.geos.length; B.batch(grp, []);
  d.built = { grp, solids: S.solids.slice(s0), picks: S.pickables.slice(p0), ids, geos: B.geos.slice(g0) };
  for (let i = d.roofs[0]; i < d.roofs[1]; i++) B.districtRoofs.setMatrixAt(i, Z4); B.districtRoofs.instanceMatrix.needsUpdate = true;
  if (FW.fade) FW.fade.patch(grp);
  if (FW.v13 && FW.v13.rebuild) FW.v13.rebuild();
}
function unbuildDistrictMarket(W, d) {
  const b = d.built; if (!b) return; W.remove(b.grp);
  const so = new Set(b.solids), pk = new Set(b.picks), gs = new Set(b.geos);
  S.solids = S.solids.filter((q) => !so.has(q)); S.pickables = S.pickables.filter((q) => !pk.has(q));
  for (const id of b.ids) delete S.stallObjs[id];
  b.geos.forEach((g) => g.dispose()); B.geos = B.geos.filter((g) => !gs.has(g));
  for (let i = d.roofs[0], k = 0; i < d.roofs[1]; i++, k++) { const cx = d.mx + ((k % 6) - 2.5) * 9.8, cz = d.mz + (Math.floor(k / 6) - 0.5) * 13; put(B.districtRoofs, i, cx, 2.6, cz, 6.2, 0.25, 3.6, 0, AWN[(d.mk.id + k) % AWN.length]); }
  B.districtRoofs.instanceMatrix.needsUpdate = true; d.built = null;
}
B.districtStats = () => ({ total: (B.district || []).length, built: (B.district || []).filter((d) => d.built).length });
function lamp(x, z) { const g = new THREE.Group(), m = std({ color: 0x2a2f33, metalness: 0.5, roughness: 0.5 }); g.add(cyl(0.12, 6.4, m, 0, 0, 0)); g.add(box(1.4, 0.12, 0.12, m, 0.6, 6.3, 0));
  const hm = std({ color: 0xffffff, emissive: 0xffe2a0, emissiveIntensity: 0 }); hm.userData.base = 3; FW.sky.emissive.push(hm); const hd = new THREE.Mesh(unitSph, hm); hd.scale.set(0.35, 0.18, 0.35); hd.position.set(1.2, 6.2, 0); g.add(hd);
  const gl = new THREE.Sprite(new THREE.SpriteMaterial({ map: T.glow(), transparent: true, opacity: 0, depthWrite: false, blending: THREE.AdditiveBlending, fog: false })); gl.scale.set(3.4, 3.4, 1); gl.position.set(1.2, 6.1, 0); g.add(gl); FW.sky.lamps.push(gl);
  // fake light pool on the ground (cheap, and it is what makes streets read at night)
  if (!B.poolMat || !B.mats.includes(B.poolMat)) { B.poolMat = new THREE.MeshBasicMaterial({ map: T.glow(), color: 0xffc070, transparent: true, opacity: 0, depthWrite: false, blending: THREE.AdditiveBlending }); B.mats.push(B.poolMat); }
  const pool = new THREE.Mesh(geo(new THREE.CircleGeometry(7.5, 24)), B.poolMat); pool.rotation.x = -Math.PI / 2; pool.position.set(1.2, 0.14, 0); pool.renderOrder = 2; g.add(pool); FW.sky.lamps.push(pool);
  g.position.set(x, 0, z); return g; }
})();
