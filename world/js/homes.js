/* Farm World v15.2 — homes, garages and interiors.
   - Every street building of house size gets a front door on the side facing the nearest road. Walk up to it and press F
     (or tap) to go in: homes, shops and warehouses have furnished rooms. Tall towers and market halls stay closed.
   - A signed-in visitor has a home of their own in each city (chosen from the houses near the market, the same one every
     visit), with their vehicle parked outside: okada, keke, car or truck. They can start the day at home and ride to market.
   - Inside, the city is hidden and the room is seen from above (no roof), so the camera never fights the walls. Other
     visitors see you standing at the front door while you are inside. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, T = FW.tex;
const H = (FW.homes = { inside: null, box: null, doors: [], mine: null, car: null });
const VEH = { okada: 'Okada (motorbike)', keke: 'Keke (tricycle)', car: 'Car', lorry: 'Truck', heli: 'Helicopter' };
H.VEH = VEH;
const ROOM = { x: 3000, z: 3000, w: 14, d: 10 };                   // rooms are built far outside the city
const pref = (k, d) => { try { return localStorage.getItem('fw_' + k) || d; } catch (_) { return d; } };
const setPref = (k, v) => { try { localStorage.setItem('fw_' + k, v); } catch (_) {} };
H.vehicle = () => (VEH[pref('vehicle', 'okada')] ? pref('vehicle', 'okada') : 'okada');
H.startAt = () => pref('start', 'home');
const hash = (s) => { let x = 2166136261; for (const ch of String(s)) { x ^= ch.charCodeAt(0); x = Math.imul(x, 16777619); } return x >>> 0; };

/** What other visitors should see: the front door while you are inside, else where you are. */
H.publicPos = () => (H.inside ? { x: H.inside.door.ox, z: H.inside.door.oz } : { x: S.me.x, z: S.me.z });

/* ── doors on the city's buildings ── */
function findDoors() {
  const B = FW.build, out = [], core = B.core;
  if (!B.onRoad) return out;
  for (const b of B.buildings || []) {
    if (b.w < 5 || b.d < 5 || b.w > 34 || b.d > 34 || (b.fl && b.fl > 4)) continue;   // sheds and towers stay closed
    if (Math.hypot(b.x, b.z) > 520) continue;
    if (core && b.x > core.x0 - 4 && b.x < core.x1 + 4 && b.z > core.z0 - 4 && b.z < core.z1 + 4) continue;
    if (B.inGrand && B.inGrand(b.x, b.z, 2)) continue;   // v15.6: Grand Market and market grid
    // generated rows store their width along the street: swap it for buildings that face a north-south road
    const alongX = b.nz === undefined || Math.abs(b.nz) > 0.5, ex = (alongX ? b.w : b.d) / 2, ez = (alongX ? b.d : b.w) / 2;
    let best = null;
    for (const [nx, nz] of [[0, 1], [0, -1], [1, 0], [-1, 0]]) {
      const ox = b.x + nx * (ex + 1.1), oz = b.z + nz * (ez + 1.1);
      if (B.inBldg && B.inBldg(ox + nx * 0.6, oz + nz * 0.6, 0.6)) continue;   // v15.4: the door must open onto open ground
      for (let reach = 0; reach <= 14; reach += 2) { if (B.onRoad(ox + nx * reach, oz + nz * reach, 0)) { if (!best || reach < best.reach) best = { nx, nz, ox, oz, reach }; break; } }
    }
    if (!best) continue;
    const h = hash(Math.round(b.x) + ',' + Math.round(b.z)), r = h % 100;
    out.push({ x: b.x, z: b.z, w: b.w, d: b.d, nx: best.nx, nz: best.nz, ox: best.ox, oz: best.oz, kind: r < 58 ? 'home' : r < 86 ? 'shop' : 'warehouse', id: h });
    if (out.length >= 1500) break;
  }
  return out;
}

/* ── the single moving "door" pick: placed on the nearest door so F / tap works without thousands of pickables ── */
let doorPick = null;
function makeDoorPick() {
  const m = new THREE.Mesh(new THREE.BoxGeometry(1.6, 2.4, 0.4), new THREE.MeshBasicMaterial({ visible: false }));
  m.userData.pick = { type: 'door', name: 'Door', prompt: 'Enter', onOpen: () => H.enter(m.userData.door) };
  m.position.set(0, -50, 0); m.userData.wp = { x: 1e6, z: 1e6, cx: 1e6, cz: 1e6 };
  return m;
}
const LABEL = { home: 'house', shop: 'shop', warehouse: 'warehouse' };
/** Called by main.js every 15 frames: moves the door pick to the nearest door within 3.5 m. */
H.update = () => {
  if (!doorPick || H.inside || (FW.drive && FW.drive.on)) { if (doorPick) doorPick.userData.wp = { x: 1e6, z: 1e6, cx: 1e6, cz: 1e6 }; return; }
  let best = null, bd = 3.5;
  for (const d of H.doors) { const dd = Math.hypot(d.ox - S.me.x, d.oz - S.me.z); if (dd < bd) { bd = dd; best = d; } }
  if (!best) { doorPick.userData.wp = { x: 1e6, z: 1e6, cx: 1e6, cz: 1e6 }; return; }
  doorPick.userData.door = best; doorPick.position.set(best.ox, 1.2, best.oz);
  doorPick.userData.wp = { x: best.ox, z: best.oz, cx: best.ox, cz: best.oz };
  doorPick.userData.pick.prompt = best === H.mine ? 'Go into your home' : 'Enter this ' + LABEL[best.kind];
};

/* ── own home, garage vehicle, start of the day ── */
let homeSign = null;
function placeVehicle(door) {
  const L = FW.life; if (!L || !L.makeVehicle) return;
  removeCar();
  const kind = H.vehicle(), v = L.makeVehicle(kind, hash(S.user ? S.user.id : 0) % 10);
  // beside the door, a step towards the road, parked along it
  let px = door.ox + door.nx * 2.6 + door.nz * 2.2, pz = door.oz + door.nz * 2.6 - door.nx * 2.2;
  const BB = FW.build, room = kind === 'heli' ? 6 : 1.6;
  if (BB.inBldg && (BB.inBldg(px, pz, room) || kind === 'heli')) { const f = BB.safeSpot(px, pz, room); px = f.x; pz = f.z; }   // v15.4: never inside a building; a helicopter needs open ground
  // parked along the road, nose towards the market square, so riding off goes to town (vehicles face +x at rotation 0)
  v.position.set(px, 0, pz); v.rotation.y = door.nz !== 0 ? (px > 0 ? Math.PI : 0) : (pz > -27 ? Math.PI / 2 : -Math.PI / 2);
  Object.assign(v.userData, { kind, dynamic: true, drivable: true, mine: true, len: kind === 'heli' ? 9 : kind === 'lorry' ? 7 : kind === 'car' ? 4.4 : kind === 'keke' ? 2.8 : 2 });
  const so = { cx: px, cz: pz, r: kind === 'heli' ? 2.8 : kind === 'okada' ? 0.6 : kind === 'keke' ? 1.1 : 1.4 }; S.solids.push(so); v.userData.solid = so;
  FW.build.world.add(v); (L.parked = L.parked || []).push(v); H.car = v;
}
H.setVehicle = (kind) => { if (!VEH[kind]) return; setPref('vehicle', kind); if (H.mine) placeVehicle(H.mine); FW.toast('Your ' + VEH[kind].toLowerCase() + ' is parked outside your home.'); };
H.setStart = (where) => { setPref('start', where === 'market' ? 'market' : 'home'); };

/** v15.4: a public helipad by the market (open ground found by safeSpot), with a helicopter anyone may fly. */
function placeHelipad() {
  const L = FW.life, B = FW.build;
  if (H.pad) { H.pad.parent && H.pad.parent.remove(H.pad); const v = H.pad.userData.heli; if (L && v) { L.parked = (L.parked || []).filter((x) => x !== v); if (FW.drive && FW.drive.on && FW.drive.car === v) FW.drive.abandon(); }
    const i = S.solids.indexOf(H.pad.userData.solid); if (i >= 0) S.solids.splice(i, 1); H.pad = null; }
  if (!L || !L.makeVehicle || !B.safeSpot || !B.core) return;
  const c = B.core, spot = B.safeSpot(c.x1 + 26, (c.z0 + c.z1) / 2, 7);
  const g = new THREE.Group(); g.position.set(spot.x, 0, spot.z);
  const pad = new THREE.Mesh(new THREE.CircleGeometry(6, 40), new THREE.MeshStandardMaterial({ color: 0x3b4043, roughness: 0.9 })); pad.rotation.x = -Math.PI / 2; pad.position.y = 0.07; pad.receiveShadow = true; g.add(pad);
  const ring = new THREE.Mesh(new THREE.RingGeometry(4.6, 5.1, 40), new THREE.MeshBasicMaterial({ color: 0xf2c94c })); ring.rotation.x = -Math.PI / 2; ring.position.y = 0.08; g.add(ring);
  const hm = new THREE.MeshBasicMaterial({ color: 0xffffff });
  for (const [w, d, x] of [[0.5, 4, -1.1], [0.5, 4, 1.1], [2.2, 0.5, 0]]) { const b = new THREE.Mesh(new THREE.PlaneGeometry(w, d), hm); b.rotation.x = -Math.PI / 2; b.position.set(x, 0.09, 0); g.add(b); }
  const v = L.makeVehicle('heli', 0); v.position.set(spot.x, 0, spot.z); v.rotation.y = Math.PI / 2;
  Object.assign(v.userData, { kind: 'heli', dynamic: true, drivable: true, len: 9 });
  const so = { cx: spot.x, cz: spot.z, r: 2.8 }; S.solids.push(so); v.userData.solid = so;
  const sign = FW.tex.labelSprite('🚁 Helipad', 'anyone can fly', 0.6); sign.position.set(0, 5.2, 0); g.add(sign);
  B.world.add(g); B.world.add(v); (L.parked = L.parked || []).push(v);
  g.userData = { heli: v, solid: null }; H.pad = g;
}

function removeCar() {
  if (!H.car) return; const L = FW.life;
  if (FW.drive && FW.drive.on && FW.drive.car === H.car) FW.drive.abandon();
  H.car.parent && H.car.parent.remove(H.car); if (L) L.parked = (L.parked || []).filter((v) => v !== H.car);
  const i = S.solids.indexOf(H.car.userData.solid); if (i >= 0) S.solids.splice(i, 1); H.car = null;
}
H.city = (c, opts = {}) => {
  if (H.inside) H.exit(true);
  // safe to call again for the same city: take away the previous door marker, sign and vehicle first
  removeCar(); if (homeSign && homeSign.parent) homeSign.parent.remove(homeSign);
  if (doorPick) { doorPick.parent && doorPick.parent.remove(doorPick); const i = S.pickables.indexOf(doorPick); if (i >= 0) S.pickables.splice(i, 1); }
  H.doors = findDoors(); H.mine = null; homeSign = null;
  doorPick = makeDoorPick(); FW.build.world.add(doorPick); S.pickables.push(doorPick);
  placeHelipad();
  if (!S.user || !H.doors.length) return;
  // your home: one of the 40 houses nearest the market square, the same one every visit
  const homes = H.doors.filter((d) => d.kind === 'home').sort((a, b) => Math.hypot(a.x, a.z - 20) - Math.hypot(b.x, b.z - 20)).slice(0, 40);
  if (!homes.length) return;
  H.mine = homes[hash('home:' + S.user.id + ':' + c.slug) % homes.length];
  homeSign = FW.tex.labelSprite('🏠 Your home', null, 0.6); homeSign.position.set(H.mine.ox, 4.2, H.mine.oz); FW.build.world.add(homeSign);
  placeVehicle(H.mine);
  if (opts.spawn && H.startAt() === 'home') {
    const sp = FW.build.safeSpot ? FW.build.safeSpot(H.mine.ox + H.mine.nx * 1.2, H.mine.oz + H.mine.nz * 1.2) : { x: H.mine.ox + H.mine.nx * 1.2, z: H.mine.oz + H.mine.nz * 1.2 };
    S.me.x = sp.x; S.me.z = sp.z; S.me.ry = Math.atan2(H.mine.nx, H.mine.nz);
    FW.cam.yaw = Math.atan2(H.mine.nx, H.mine.nz) + Math.PI;
    setTimeout(() => FW.toast('Good morning! You are outside your home. Your ' + VEH[H.vehicle()].toLowerCase() + ' is parked beside you: walk up to it and press E (or 🚗 Drive) to ride to the market.'), 1500);
  }
};
H.goHome = () => { if (!H.mine) return FW.toast(S.user ? 'This city has no house for you yet.' : 'Sign in to have a home in Farm World.'); FW.ui.setGoto({ x: H.mine.ox, z: H.mine.oz, label: 'Your home' }); FW.toast('Follow the arrow home.'); };

/* ── rooms ── */
const rooms = {};
function mat(o) { return new THREE.MeshStandardMaterial(Object.assign({ roughness: 0.85 }, o)); }
function boxIn(g, solids, w, h, d, m, x, y, z, solid = true, ry = 0) {
  const b = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), m); b.position.set(x, y + h / 2, z); b.rotation.y = ry; b.castShadow = b.receiveShadow = true; g.add(b);
  if (solid) { const ex = ry ? d / 2 : w / 2, ez = ry ? w / 2 : d / 2; solids.push({ x0: ROOM.x + x - ex, x1: ROOM.x + x + ex, z0: ROOM.z + z - ez, z1: ROOM.z + z + ez }); }
  return b;
}
function buildRoom(kind) {
  const g = new THREE.Group(), solids = [], W2 = ROOM.w / 2, D2 = ROOM.d / 2;
  g.position.set(ROOM.x, 0, ROOM.z);
  const floor = new THREE.Mesh(new THREE.PlaneGeometry(ROOM.w, ROOM.d), mat(kind === 'warehouse' ? { map: T.concrete(), color: 0xbdb6a8 } : { map: T.wood(), color: kind === 'home' ? 0xd9b48a : 0xc9b59a }));
  floor.rotation.x = -Math.PI / 2; floor.position.y = 0.02; floor.receiveShadow = true; g.add(floor);
  const yard = new THREE.Mesh(new THREE.PlaneGeometry(60, 60), mat({ color: 0x6b5b45, roughness: 1 })); yard.rotation.x = -Math.PI / 2; yard.position.y = -0.02; g.add(yard);
  const wall = mat({ color: kind === 'home' ? 0xf1e3c8 : kind === 'shop' ? 0xe7efe0 : 0xd6d0c4, side: THREE.DoubleSide });
  boxIn(g, solids, ROOM.w, 3, 0.3, wall, 0, 0, -D2);                                             // back
  boxIn(g, solids, 0.3, 3, ROOM.d, wall, -W2, 0, 0); boxIn(g, solids, 0.3, 3, ROOM.d, wall, W2, 0, 0);
  boxIn(g, solids, W2 - 1, 3, 0.3, wall, -(W2 + 1) / 2, 0, D2); boxIn(g, solids, W2 - 1, 3, 0.3, wall, (W2 + 1) / 2, 0, D2);   // front, with the door gap
  const doorFrame = mat({ color: 0x5b3a1a, map: T.wood() }); boxIn(g, solids, 0.2, 2.5, 0.4, doorFrame, -1, 0, D2, false); boxIn(g, solids, 0.2, 2.5, 0.4, doorFrame, 1, 0, D2, false);
  const glass = new THREE.MeshStandardMaterial({ color: 0xbfe3ff, emissive: 0x8fc7ef, emissiveIntensity: 0.6 });
  for (const x of [-4, 4]) { const w = new THREE.Mesh(new THREE.PlaneGeometry(2.2, 1.2), glass); w.position.set(x, 1.7, -D2 + 0.17); g.add(w); }
  const wood = mat({ map: T.wood() }), dark = mat({ color: 0x2b2b2b, roughness: 0.4 }), fab = (i) => mat({ map: T.fabric(i, [1, 1]) });
  if (kind === 'home') {
    boxIn(g, solids, 3.4, 0.5, 1.1, fab(3), -3.8, 0, -3.6); boxIn(g, solids, 3.4, 0.8, 0.3, fab(3), -3.8, 0.4, -4.1, false);        // sofa
    boxIn(g, solids, 1.6, 0.45, 0.9, wood, -3.8, 0, -1.8);                                                                          // low table
    const rug = new THREE.Mesh(new THREE.PlaneGeometry(4.2, 2.8), fab(7)); rug.rotation.x = -Math.PI / 2; rug.position.set(-3.8, 0.04, -2.2); g.add(rug);
    boxIn(g, solids, 2.2, 0.6, 0.45, wood, -3.8, 0, 1.4); const tv = boxIn(g, solids, 1.9, 1.05, 0.08, dark, -3.8, 0.65, 1.42, false);
    tv.material = new THREE.MeshStandardMaterial({ color: 0x111111, emissive: 0x1f5f8b, emissiveIntensity: 0.55 });
    boxIn(g, solids, 2.2, 0.55, 3.1, fab(11), 4.6, 0, -3.1); boxIn(g, solids, 2.2, 0.25, 0.7, mat({ color: 0xffffff }), 4.6, 0.55, -4.2, false);   // bed + pillow
    boxIn(g, solids, 1.2, 2.2, 0.6, wood, 6.2, 0, 0.8);                                                                            // wardrobe
    boxIn(g, solids, 1.8, 0.75, 1.1, wood, 2.2, 0, 2.2);                                                                           // dining table
    for (const [x, z] of [[1.5, 3.1], [2.9, 3.1], [1.5, 1.3], [2.9, 1.3]]) boxIn(g, solids, 0.45, 0.45, 0.45, wood, x, 0, z, false);
    const pot = boxIn(g, solids, 0.5, 0.5, 0.5, mat({ color: 0xa0522d }), 6.2, 0, 3.8); const leaf = new THREE.Mesh(new THREE.SphereGeometry(0.55, 10, 8), mat({ color: 0x2f9e44 })); leaf.position.set(6.2, 1.1, 3.8); g.add(leaf);
  } else if (kind === 'shop') {
    boxIn(g, solids, 4.5, 1.0, 0.8, wood, 0, 0, 1.6);                                                                              // counter
    const crate = new THREE.InstancedMesh(new THREE.BoxGeometry(0.6, 0.35, 0.45), mat({ vertexColors: false }), 36); crate.castShadow = true;
    const m4 = new THREE.Matrix4(), col = new THREE.Color(), cols = [0xd63a2b, 0xf2c230, 0x2f9e44, 0x9c6b3c, 0xe8dcc0, 0x7b3f8c];
    for (const sx of [-6.3, 6.3]) boxIn(g, solids, 0.6, 2.4, 7.5, wood, sx, 0, -0.5);
    let i = 0; for (const sx of [-6.3, 6.3]) for (let lv = 0; lv < 3; lv++) for (let k = 0; k < 6; k++) { m4.makeTranslation(sx, 0.45 + lv * 0.75, -3.6 + k * 1.25); crate.setMatrixAt(i, m4); crate.setColorAt(i, col.set(cols[(i * 7) % cols.length])); i++; }
    g.add(crate);
    for (let k = 0; k < 6; k++) { const s = new THREE.Mesh(new THREE.SphereGeometry(0.45, 10, 8), mat({ color: 0xd9c9a2, roughness: 1 })); s.scale.set(1, 0.85, 0.8); s.position.set(-3 + k * 1.2, 0.38, -4.2); s.castShadow = true; g.add(s); }
    solids.push({ x0: ROOM.x - 3.6, x1: ROOM.x + 3.6, z0: ROOM.z - 4.7, z1: ROOM.z - 3.7 });
  } else {
    const pal = mat({ map: T.wood(), color: 0xb08a5a }), sack = new THREE.InstancedMesh(new THREE.SphereGeometry(0.42, 10, 8), mat({ color: 0xd9c9a2, roughness: 1 }), 72); sack.castShadow = true;
    const m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), sc = new THREE.Vector3(1, 0.7, 0.8), p = new THREE.Vector3(); let i = 0;
    for (const [px, pz] of [[-4.5, -2.8], [-1.5, -2.8], [1.5, -2.8], [4.5, -2.8]]) { boxIn(g, solids, 2.4, 0.15, 2.4, pal, px, 0, pz);
      for (let lv = 0; lv < 3; lv++) for (let a = 0; a < 2; a++) for (let b = 0; b < 3; b++) { if (i >= 72) break; m4.compose(p.set(px - 0.5 + a * 1, 0.45 + lv * 0.55, pz - 0.75 + b * 0.75), q, sc); sack.setMatrixAt(i++, m4); } }
    sack.count = i; g.add(sack);
    for (const px of [-4.5, 4.5]) boxIn(g, solids, 2.4, 1.2, 1.2, mat({ color: 0x2e86de }), px, 0, 2.2);   // crates of produce
  }
  const lamp = new THREE.PointLight(0xfff0d6, 1.6, 20, 1.6); lamp.position.set(0, 2.9, 0); g.add(lamp);
  const exit = new THREE.Mesh(new THREE.BoxGeometry(1.8, 2.4, 0.4), new THREE.MeshBasicMaterial({ visible: false })); exit.position.set(0, 1.2, D2 + 0.4);
  exit.userData.pick = { type: 'door', name: 'Door', prompt: 'Go outside', onOpen: () => H.exit() }; exit.userData.wp = { x: ROOM.x, z: ROOM.z + D2 + 0.4, cx: ROOM.x, cz: ROOM.z + D2 + 0.4 }; g.add(exit);
  g.visible = false; FW.scene.add(g);
  if (FW.fade && FW.fade.patch) FW.fade.patch(g);
  return { g, solids, picks: [exit] };
}

function fade(on) { let f = document.getElementById('fwFade'); if (!f) { f = document.createElement('div'); f.id = 'fwFade'; f.setAttribute('aria-hidden', 'true'); document.body.append(f); } f.classList.toggle('on', on); }

H.enter = (door) => {
  if (!door || H.inside) return;
  if (FW.drive && FW.drive.on) return FW.toast('Park first (E), then walk in.');
  const kind = door === H.mine ? 'home' : door.kind, room = rooms[kind] || (rooms[kind] = buildRoom(kind));
  H.entering = true; fade(true);
  setTimeout(() => {
    H.entering = false;
    if (FW.drive && FW.drive.on) { fade(false); return; }   // they got into a vehicle during the fade: stay outside
    H.inside = { door, kind, room, saved: { x: S.me.x, z: S.me.z, ry: S.me.ry, solids: S.solids, pickables: S.pickables, pitch: FW.cam.pitch, dist: FW.cam.dist, yaw: FW.cam.yaw } };
    S.solids = room.solids; S.pickables = room.picks.slice(); S.walkTo = null; if (S.goto) S.goto.auto = false;
    H.box = { x0: ROOM.x - ROOM.w / 2 + 0.6, x1: ROOM.x + ROOM.w / 2 - 0.6, z0: ROOM.z - ROOM.d / 2 + 0.6, z1: ROOM.z + ROOM.d / 2 + 0.2 };
    FW.build.world.visible = false; room.g.visible = true;
    S.me.x = ROOM.x; S.me.z = ROOM.z + ROOM.d / 2 - 1.2; S.me.ry = Math.PI;
    FW.cam.pitch = 0.95; FW.cam.dist = 12; FW.cam.yaw = Math.PI;
    document.body.classList.add('indoors');
    fade(false);
    const name = door === H.mine ? 'your home' : 'this ' + LABEL[door.kind];
    FW.toast('You are inside ' + name + '. Walk back to the door (F or tap) to go out.');
    if (FW.ui && FW.ui.updateWhere) FW.ui.updateWhere(true);
  }, 260);
};
H.exit = (instant) => {
  const I = H.inside; if (!I) return;
  const go = () => {
    S.solids = I.saved.solids; S.pickables = I.saved.pickables; I.room.g.visible = false; FW.build.world.visible = true;
    const sp = FW.build.safeSpot ? FW.build.safeSpot(I.door.ox + I.door.nx * 1.4, I.door.oz + I.door.nz * 1.4) : { x: I.door.ox + I.door.nx * 1.4, z: I.door.oz + I.door.nz * 1.4 };
    S.me.x = sp.x; S.me.z = sp.z; S.me.ry = Math.atan2(I.door.nx, I.door.nz);
    FW.cam.pitch = I.saved.pitch; FW.cam.dist = I.saved.dist; FW.cam.yaw = Math.atan2(I.door.nx, I.door.nz) + Math.PI;
    H.inside = null; H.box = null; document.body.classList.remove('indoors'); fade(false);
    if (FW.ui && FW.ui.updateWhere) FW.ui.updateWhere(true);
  };
  if (instant) return go();
  fade(true); setTimeout(go, 260);
};
H.where = () => (H.inside ? (H.inside.door === H.mine ? '🏠 Your home' : H.inside.kind === 'shop' ? '🛍️ Inside a shop' : H.inside.kind === 'warehouse' ? '📦 Inside a warehouse' : '🏠 Inside a house') : null);

/* ── panel: home and vehicle ── */
H.openPanel = () => {
  const h = FW.h, v = H.vehicle(), st = H.startAt();
  const radio = (name, val, label, on, cb) => h('label', { class: 'vehopt' }, h('input', { type: 'radio', name, value: val, checked: on, onchange: () => cb(val) }), ' ' + label);
  FW.openSide(h('h3', null, '🏠 My home & vehicle'),
    S.user ? h('p', null, H.mine ? 'Your home is near the market square, with your vehicle parked outside.' : 'This city has no house for you yet.') : h('p', null, 'Sign in to have a home and your own vehicle in Farm World.'),
    h('fieldset', { class: 'vehset' }, h('legend', null, 'My vehicle'), ...Object.entries(VEH).map(([k, l]) => radio('veh', k, l, k === v, (x) => H.setVehicle(x)))),
    h('fieldset', { class: 'vehset' }, h('legend', null, 'Start my visit'), radio('start', 'home', 'At home', st === 'home', H.setStart), radio('start', 'market', 'At the market gate', st === 'market', H.setStart)),
    h('div', { class: 'row2' }, h('button', { class: 'pri', onclick: () => { FW.closeSide(); H.goHome(); }, disabled: !H.mine }, 'Go home'),
      h('button', { onclick: () => { FW.closeSide(); const q = S.markets[0]; if (q) FW.ui.setGoto({ x: q.cx, z: q.z1 + 4, label: q.name }); } }, 'Go to the market')),
    h('p', { class: 'muted' }, 'Ride with W/S/A/D or the joystick; E or 🅿️ parks. Market squares are walk-only. Most houses, shops and warehouses along the streets can be entered: walk to the door and press F.'));
};
const mb = FW.h('button', { id: 'bHome', role: 'menuitem', onclick: () => H.openPanel() }, '🏠 My home & vehicle');
const menuEl = document.getElementById('menu'); if (menuEl) menuEl.insertBefore(mb, document.getElementById('bAvatar'));
})();
