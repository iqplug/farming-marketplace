/* Farm World v4 — driving. Walk up to a parked vehicle and press E (or the 🚗 button) to drive; E again to park.
   No game layer: no missions, points, damage, fuel, police or races. Arcade handling, 40 km/h on streets, 15 km/h near
   markets, market cores are walk-only, and the vehicle stops for any person ahead and for walls and kerbs. */
(() => {
'use strict';
const FW = window.FW, S = FW.S;
const KMH = 1 / 3.6, LIMIT = 40 * KMH, LIMIT_MKT = 15 * KMH, REV = 8 * KMH, NEAR_MKT = 22;
const RAD = { car: 1.15, danfo: 1.3, keke: 0.9, okada: 0.55, lorry: 1.4, heli: 2.8 };
const D = (FW.drive = { on: false, car: null, kind: null, speed: 0, h: 0, why: '', lastWarn: 0, blocked: 0, stoppedFor: null, alt: 0 });
// v15.4 helicopter: Space (or ⬆️) climbs, Shift (or ⬇️) descends, W/S forward and back, A/D turn. It flies fast only above
// the rooftops (15 m), cannot taxi on the ground, and you can only get out once the skids are on the ground.
const HELI = { TOP: 120, SAFE: 15, VMAX: 34, VLOW: 7, CLIMB: 7 };
const flyInput = () => ((S.keys.Space || S.fly > 0) ? 1 : 0) - ((S.keys.ShiftLeft || S.keys.ShiftRight || S.fly < 0) ? 1 : 0);

const fwd = (h) => ({ x: Math.cos(h), z: -Math.sin(h) });        // vehicle models face +x; rotation.y = h
const core = () => (FW.build && FW.build.core) || null;
const inCore = (x, z, pad = 0) => { const c = core(); return (!!c && x > c.x0 - pad && x < c.x1 + pad && z > c.z0 - pad && z < c.z1 + pad) || !!(FW.build.inGrand && FW.build.inGrand(x, z, pad)); };   // v15.6: the Grand Market is walk-only too

function nearestParked(maxD = 4) {
  let best = null, bd = maxD;
  for (const v of (FW.life && FW.life.parked) || []) { if (!v.parent || v.userData.driven || !v.userData.drivable) continue; const d = Math.hypot(v.position.x - S.me.x, v.position.z - S.me.z) - (v.userData.kind === 'heli' ? 3 : 0); if (d < bd) { bd = d; best = v; } }
  return best;
}
const indoors = () => !!(FW.homes && (FW.homes.inside || FW.homes.entering));
D.near = () => !D.on && !indoors() && !!nearestParked();

/** A point is blocked if it is inside a wall, kerb, stall or post (the same solids people walk around). */
function hitsSolid(x, z, r) {
  if (FW.build.bldgHit && FW.build.bldgHit(x, z, r)) return true;   // v15.4: real building outlines
  for (const s of S.solids) {
    if (s === D.car?.userData.solid) continue;
    if (s.cx !== undefined) { if (Math.hypot(x - s.cx, z - s.cz) < s.r + r) return true; }
    else if (x > s.x0 - r && x < s.x1 + r && z > s.z0 - r && z < s.z1 + r) return true;
  }
  return false;
}
/** Nearest person in front of the vehicle within the stopping distance: extras on the street, other visitors. */
function personAhead(x, z, h, dist) {
  const f = fwd(h), lat = (RAD[D.kind] || 1.1) + 0.6;
  const test = (px, pz) => { const dx = px - x, dz = pz - z, along = dx * f.x + dz * f.z, side = Math.abs(-dx * f.z + dz * f.x); return along > 0 && along < dist && side < lat; };
  const C = FW.life && FW.life.crowd;
  if (C) for (let i = 0; i < C.n; i++) { const q = C.ppl[i]; if (q.on && test(q.x, q.z)) return 'extra'; }
  for (const o of S.peers.values()) if (!o.veh && test(o.g.position.x, o.g.position.z)) return 'visitor';
  return null;
}
function warn(msg) { const now = performance.now(); if (now - D.lastWarn > 3500) { D.lastWarn = now; FW.toast(msg); } }

D.enter = () => {
  if (indoors()) return false;   // v15.3: never drive from inside a building (the street is hidden there)
  const v = nearestParked(); if (!v) { FW.toast('Walk up to a parked car, danfo, keke or okada to drive it.'); return false; }
  D.on = true; D.car = v; D.kind = v.userData.kind || 'car'; D.speed = 0; D.h = v.rotation.y; v.userData.driven = true; D.alt = 0; S.me.y = 0;
  if (D.kind === 'heli') { D.camDist = FW.cam.dist; FW.cam.dist = Math.max(FW.cam.dist, 20); }
  if (v.userData.solid) { const i = S.solids.indexOf(v.userData.solid); if (i >= 0) S.solids.splice(i, 1); }
  S.me.x = v.position.x; S.me.z = v.position.z; S.me.veh = D.kind; S.walkTo = null; S.goto && (S.goto.auto = false);
  FW.toast(D.kind === 'heli' ? 'Flying. Space or ⬆️: climb · Shift or ⬇️: descend · W/S: forward/back · A/D: turn. Fast flight starts above the rooftops. Land, then E or 🅿️ to get out.'
    : 'Driving. W/S or the joystick: go and brake. A/D: steer. E or 🅿️ to park. Market areas are walk-only.');
  D.sync(); return true;
};
D.exit = () => {
  if (!D.on) return;
  if (D.kind === 'heli' && D.alt > 0.4) { warn('Land first: hold Shift or ⬇️ until the skids touch the ground.'); return; }
  if (D.kind === 'heli' && D.car.userData.rotor) D.car.position.y = 0;
  if (D.kind === 'heli' && D.camDist) FW.cam.dist = D.camDist;
  const v = D.car, f = fwd(D.h), side = { x: -f.z, z: f.x };
  v.userData.driven = false; v.rotation.y = D.h;
  const so = v.userData.solid;
  if (so) {
    if (so.cx !== undefined) { so.cx = v.position.x; so.cz = v.position.z; }
    else { const L = (v.userData.len || 5) / 2, W = 1.1, ex = Math.abs(f.x) * L + Math.abs(f.z) * W, ez = Math.abs(f.z) * L + Math.abs(f.x) * W;
      Object.assign(so, { x0: v.position.x - ex, x1: v.position.x + ex, z0: v.position.z - ez, z1: v.position.z + ez }); }
    S.solids.push(so);
  }
  // step out on the left; if that is blocked, the right; else behind
  const r = (RAD[D.kind] || 1.1) + 0.9;
  for (const [ox, oz] of [[side.x * r, side.z * r], [-side.x * r, -side.z * r], [-f.x * 3, -f.z * 3]]) { const x = v.position.x + ox, z = v.position.z + oz; if (!hitsSolid(x, z, 0.5)) { S.me.x = x; S.me.z = z; break; } }
  D.on = false; D.car = null; D.speed = 0; S.me.veh = null; S.me.spd = 0; S.me.y = 0; D.alt = 0; D.sync();
};
/** Leaving town while driving: stop driving without putting the old town's car back into the new town's walls. */
D.abandon = () => { if (!D.on) return; if (D.kind === 'heli' && D.camDist) FW.cam.dist = D.camDist; D.on = false; D.car = null; D.speed = 0; D.alt = 0; S.me.y = 0; S.me.veh = null; S.me.spd = 0; D.sync(); };

/** One frame of flight. */
function fly(dt, ix, iz) {
  const v = D.car, up = flyInput(), B = FW.BOUND || { x0: -380, x1: 380, z0: -380, z1: 380 };
  D.alt = Math.max(0, Math.min(HELI.TOP, D.alt + up * HELI.CLIMB * dt));
  const grounded = D.alt < 0.3, vmax = grounded ? 0 : D.alt >= HELI.SAFE ? HELI.VMAX : HELI.VLOW;
  const thr = -iz;
  if (Math.abs(thr) > 0.05) D.speed += thr * (D.alt >= HELI.SAFE ? 9 : 4) * dt; else D.speed -= Math.sign(D.speed) * Math.min(Math.abs(D.speed), 5 * dt);
  D.speed = Math.max(-vmax * 0.5, Math.min(vmax, D.speed));
  const turn = -ix * (grounded ? 0.6 : 1.3);
  D.h += turn * dt;
  const f = fwd(D.h), nx = v.position.x + f.x * D.speed * dt, nz = v.position.z + f.z * D.speed * dt;
  let ok = Math.abs(D.speed) > 0.01;
  if (ok && D.alt < HELI.SAFE && (hitsSolid(nx, nz, RAD.heli) )) { ok = false; D.speed = 0; D.why = 'solid'; warn('Too low: climb above the rooftops (Space or ⬆️).'); }
  if (ok && D.alt < 6 && (inCore(nx, nz) )) { ok = false; D.speed = 0; D.why = 'market'; warn('Markets are walk-only: fly over them above 6 m, or land outside.'); }
  if (ok) { v.position.x = nx; v.position.z = nz; D.why = ''; }
  v.position.x = FW.clamp(v.position.x, B.x0, B.x1); v.position.z = FW.clamp(v.position.z, B.z0, B.z1);
  // can only touch down on open ground (not a roof, not inside a market)
  if (D.alt < 0.3 && (hitsSolid(v.position.x, v.position.z, RAD.heli * 0.6) || inCore(v.position.x, v.position.z))) { D.alt = 0.3; warn('No room to land here: find open ground or a road.'); }
  v.position.y = D.alt; v.rotation.y = D.h; v.rotation.z = -D.speed / HELI.VMAX * 0.2; v.rotation.x = turn * 0.12 * Math.min(1, Math.abs(D.speed) / 6);
  if (v.userData.rotor) { v.userData.rotor.rotation.y += dt * (D.alt > 0 || up > 0 ? 30 : 14); v.userData.tail.rotation.z += dt * 40; }
  S.me.x = v.position.x; S.me.z = v.position.z; S.me.y = D.alt; S.me.ry = D.h + Math.PI / 2; S.me.mv = Math.abs(D.speed) > 0.3 ? 1 : 0; S.me.spd = +D.speed.toFixed(2);
}
D.toggle = () => (D.on ? D.exit() : D.enter());

/** One frame of driving. ix: steer (-1 left .. 1 right), iz: -1 throttle .. 1 brake/reverse (same axes as walking). */
D.step = (dt, ix, iz) => {
  if (!D.on || !D.car) return;
  if (D.kind === 'heli') { fly(dt, ix, iz); return; }
  const v = D.car, nearMkt = inCore(v.position.x, v.position.z, NEAR_MKT), lim = nearMkt ? LIMIT_MKT : LIMIT;
  // stop for anyone ahead (stopping distance grows with speed) and hold the brake while they are there
  const len0 = (v.userData.len || 4) / 2, who = personAhead(v.position.x, v.position.z, D.h, len0 + 3 + (D.stoppedFor ? 1.5 : 0) + Math.max(0, D.speed) * 0.9);   // hysteresis: no creeping
  D.stoppedFor = who;
  const thr = who ? Math.min(0, -iz) : -iz;
  if (thr > 0.05) D.speed += (D.speed < 0 ? 9 : 3.2) * thr * dt;
  else if (thr < -0.05) D.speed -= (D.speed > 0 ? 9 : 2.5) * -thr * dt;
  else D.speed -= Math.sign(D.speed) * Math.min(Math.abs(D.speed), 2.2 * dt);                 // rolls to a stop
  D.speed = Math.max(-REV, Math.min(lim, D.speed));
  if (D.speed > lim) D.speed = lim;
  // steering grows with speed, arcade style; reversing steers the other way
  const steer = -ix * Math.min(1, Math.abs(D.speed) / 3) * (D.kind === 'okada' ? 2.4 : 1.7);
  D.h += steer * Math.sign(D.speed || 1) * dt;
  const f = fwd(D.h), r = RAD[D.kind] || 1.1, len = (v.userData.len || 4) / 2;
  if (who) { D.speed = Math.min(D.speed, 0); warn('Stopped: someone is in front of you.'); }
  const step = D.speed * dt, nx = v.position.x + f.x * step, nz = v.position.z + f.z * step;
  const nose = { x: nx + f.x * Math.sign(step || 1) * (len - r * 0.4), z: nz + f.z * Math.sign(step || 1) * (len - r * 0.4) };
  let ok = Math.abs(step) > 0;
  if (ok && (inCore(nose.x, nose.z) || inCore(nx, nz))) { ok = false; D.why = 'market'; warn('Market areas are walk-only. Park here and walk in.'); }
  else if (ok && (hitsSolid(nose.x, nose.z, r * 0.7) || hitsSolid(nx, nz, r))) { ok = false; D.why = 'solid'; }
  else if (ok) D.why = '';
  if (ok) { v.position.x = nx; v.position.z = nz; }
  else if (Math.abs(step) > 0) { D.speed = 0; D.blocked++; }
  const B = FW.BOUND || { x0: -380, x1: 380, z0: -380, z1: 380 };
  v.position.x = FW.clamp(v.position.x, B.x0, B.x1); v.position.z = FW.clamp(v.position.z, B.z0, B.z1);
  v.rotation.y = D.h; if (D.kind === 'okada') v.rotation.x = -steer * 0.08;
  S.me.x = v.position.x; S.me.z = v.position.z; S.me.ry = D.h + Math.PI / 2; S.me.mv = Math.abs(D.speed) > 0.3 ? 1 : 0; S.me.spd = +D.speed.toFixed(2);
};
/** Runs the driving model for a number of seconds in fixed 1/30 s steps (used by tests and by slow devices' catch-up). */
D.sim = (secs, ix, iz) => { for (let t = 0; t < secs; t += 1 / 30) D.step(1 / 30, ix, iz); return { x: D.car.position.x, z: D.car.position.z, speed: D.speed, why: D.why, stoppedFor: D.stoppedFor }; };
/** Camera yaw that looks the way the vehicle points (for main.js chase camera). */
D.camYaw = () => { const f = fwd(D.h); return Math.atan2(f.x, f.z); };
D.sync = () => { const b = document.getElementById('bDrive'); const heli = D.on ? D.kind === 'heli' : (nearestParked() || {}).userData?.kind === 'heli';
  if (b) { b.hidden = !(D.on || D.near()); b.textContent = D.on ? (heli ? '🛬 Get out' : '🅿️ Park') : (heli ? '🚁 Fly' : '🚗 Drive'); b.setAttribute('aria-label', D.on ? (heli ? 'Get out of the helicopter' : 'Park the vehicle') : (heli ? 'Fly the helicopter' : 'Drive this vehicle')); }
  const fb = document.getElementById('flyBtns'); if (fb) fb.hidden = !(D.on && D.kind === 'heli'); };

/** Other visitors' vehicles (from presence: veh = kind, spd = m/s): a vehicle model under their avatar. */
D.peerVehicle = (o, kind) => {
  if ((o.veh || null) === (kind || null)) return;
  if (o.vehG) { o.g.remove(o.vehG); o.vehG = null; }
  o.veh = kind || null;
  if (o.g.userData.body) o.g.userData.body.visible = !kind;
  if (kind && FW.life && FW.life.makeVehicle) { const g = FW.life.makeVehicle(kind, 3); g.rotation.y = -Math.PI / 2; o.g.add(g); o.vehG = g; }
};

// HUD button (phones and mouse users)
const btn = FW.h('button', { id: 'bDrive', class: 'drivebtn', type: 'button', hidden: true, onclick: () => { D.toggle(); D.sync(); } }, '🚗 Drive');
document.body.append(btn);
// v15.4 climb / descend buttons for phones (held down)
const fbtn = (lab, dir, aria) => { const b = FW.h('button', { type: 'button', class: 'flybtn', 'aria-label': aria }, lab);
  const on = (e) => { e.preventDefault(); S.fly = dir; }, off = () => { if (S.fly === dir) S.fly = 0; };
  b.addEventListener('pointerdown', on); for (const ev of ['pointerup', 'pointercancel', 'pointerleave']) b.addEventListener(ev, off); return b; };
document.body.append(FW.h('div', { id: 'flyBtns', class: 'flybtns', hidden: true }, fbtn('⬆️', 1, 'Climb'), fbtn('⬇️', -1, 'Descend')));
addEventListener('keydown', (e) => {
  if (e.code !== 'KeyE' || e.repeat || /INPUT|TEXTAREA|SELECT/.test((e.target && e.target.tagName) || '')) return;
  if (D.on || D.near()) { e.stopImmediatePropagation(); D.toggle(); D.sync(); S.keys.KeyE = false; }
}, true);
setInterval(D.sync, 400);
})();
