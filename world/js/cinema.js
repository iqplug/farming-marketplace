/* Farm World v15.5 — cinema mode (V, or Menu → 🎬 Cinema mode). A virtual camera crew films you while you walk, drive
   or fly: low tracking shots, side dollies, crane shots over the rooftops, fixed street cameras you pass, slow orbits
   when you stand still and wide drone shots in the air. Hard cuts every 5–9 s like a film edit, letterbox 2.39:1 bars,
   longer lenses. You keep full control of your character; Esc or the button leaves. Turned off for reduced motion. */
(() => {
'use strict';
const FW = window.FW, S = FW.S;
const CI = (FW.cinema = { on: false, shot: null, fov: 55 });
const V3 = () => new THREE.Vector3();
const p = V3(), look = V3(), tmp = V3();
let bars = null, exitBtn = null, last = '', cutAt = 0, t0 = 0;

function ui() {
  if (bars) return;
  bars = [FW.h('div', { class: 'lbox lbox-t', 'aria-hidden': 'true' }), FW.h('div', { class: 'lbox lbox-b', 'aria-hidden': 'true' })];
  exitBtn = FW.h('button', { type: 'button', class: 'lbox-exit', onclick: () => CI.toggle(false) }, '✕ Leave cinema mode');
  document.body.append(...bars, exitBtn);
}
CI.toggle = (on = !CI.on) => {
  if (on && window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) { FW.toast('Cinema mode is off because your device asks for reduced motion.'); return; }
  ui(); CI.on = on; CI.shot = null; if (on) FW.closeSide(); document.body.classList.toggle('cinema', on);
  if (on) FW.toast('Cinema mode: keep walking, driving or flying; the camera crew follows you. V or Esc to leave.');
};

const ctx = () => {
  const D = FW.drive, drv = !!(D && D.on), heli = drv && D.kind === 'heli', sp = drv ? Math.abs(D.speed || 0) : (S.me.mv ? 4 : 0);
  const h = drv ? D.h : (S.me.ry - Math.PI / 2);   // vehicles face +x at h = 0; walkers use ry
  return { drv, heli, sp, fx: Math.cos(h), fz: -Math.sin(h), y: S.me.y || 0 };
};
const blocked = (x, y, z) => { const B = FW.build; return y < 14 && ((B.inBldg && B.inBldg(x, z, 0.6)) || (B.bldgHit && B.bldgHit(x, z, 0.4))); };

const SHOTS = {
  chase: { ok: (c) => c.sp > 1 && !c.heli, fov: 42, init(c) { return {}; },
    at(c, s) { const back = c.drv ? 8.5 : 4.2; p.set(S.me.x - c.fx * back, c.y + (c.drv ? 1.7 : 1.15), S.me.z - c.fz * back); look.set(S.me.x + c.fx * 6, c.y + 1.2, S.me.z + c.fz * 6); } },
  side: { ok: (c) => !c.heli, fov: 38, init(c) { return { side: Math.random() < 0.5 ? 1 : -1 }; },
    at(c, s) { const d = c.drv ? 9 : 5.5, lead = c.sp > 1 ? 2 : 0; p.set(S.me.x - c.fz * d * s.side + c.fx * lead, c.y + 1.5, S.me.z + c.fx * d * s.side + c.fz * lead); look.set(S.me.x + c.fx * lead, c.y + 1.1, S.me.z + c.fz * lead); } },
  crane: { ok: () => true, fov: 50, init(c) { return { a: Math.atan2(-c.fx, -c.fz) + (Math.random() - 0.5), h0: c.heli ? c.y + 30 : 38 }; },
    at(c, s, u) { const a = s.a + u * 0.35, r = 34 - u * 10, h = s.h0 - u * (c.heli ? 5 : 22); p.set(S.me.x + Math.sin(a) * r, Math.max(h, c.y + 6), S.me.z + Math.cos(a) * r); look.set(S.me.x, c.y + 1, S.me.z); } },
  street: { ok: (c) => c.sp > 2 && !c.heli, fov: 34, init(c) { const d = c.drv ? 32 : 16, x = S.me.x + c.fx * d - c.fz * 3.5, z = S.me.z + c.fz * d + c.fx * 3.5; return blocked(x, 1.4, z) ? null : { x, z }; },
    at(c, s) { p.set(s.x, 1.45, s.z); look.set(S.me.x, c.y + 1.1, S.me.z); }, done: (c, s) => Math.hypot(S.me.x - s.x, S.me.z - s.z) > 30 && ((S.me.x - s.x) * c.fx + (S.me.z - s.z) * c.fz) > 0 },
  orbit: { ok: (c) => c.sp < 1 && !c.drv, fov: 45, init() { return { a: Math.random() * 6.28 }; },
    at(c, s, u, t) { const a = s.a + t * 0.12; p.set(S.me.x + Math.sin(a) * 7, 2.6, S.me.z + Math.cos(a) * 7); look.set(S.me.x, 1.2, S.me.z); } },
  drone: { ok: (c) => c.heli, fov: 55, init(c) { return { a: Math.atan2(-c.fx, -c.fz) + 0.6 }; },
    at(c, s, u) { const a = s.a + u * 0.25; p.set(S.me.x + Math.sin(a) * 45, c.y + 14, S.me.z + Math.cos(a) * 45); look.set(S.me.x, c.y, S.me.z); } },
  low: { ok: (c) => c.sp > 1 && c.drv && !c.heli, fov: 30, init() { return {}; },
    at(c) { p.set(S.me.x + c.fx * 7 - c.fz * 1.6, 0.45, S.me.z + c.fz * 7 + c.fx * 1.6); look.set(S.me.x, c.y + 1.2, S.me.z); }, done: (c) => false },
};

function pick(c, now) {
  const names = Object.keys(SHOTS).filter((k) => k !== last && SHOTS[k].ok(c));
  for (let i = 0; i < 6 && names.length; i++) {
    const k = names.splice(Math.floor(Math.random() * names.length), 1)[0], st = SHOTS[k].init(c); if (!st) continue;
    CI.shot = { k, st, sm: null }; last = k; t0 = now; cutAt = now + 5000 + Math.random() * 4000; CI.fov = SHOTS[k].fov; return;
  }
  CI.shot = { k: 'crane', st: SHOTS.crane.init(c), sm: null }; last = 'crane'; t0 = now; cutAt = now + 6000; CI.fov = 50;
}

/** Called every frame after the normal camera; returns true when cinema mode placed the camera. */
CI.update = (dt, now, camera) => {
  if (!CI.on) return false;
  const c = ctx();
  if (!CI.shot || now > cutAt || (SHOTS[CI.shot.k].done && SHOTS[CI.shot.k].done(c, CI.shot.st)) || !SHOTS[CI.shot.k].ok(c) && now - t0 > 1500) pick(c, now);
  const sh = SHOTS[CI.shot.k], u = Math.min(1, (now - t0) / (cutAt - t0)), t = (now - t0) / 1000;
  sh.at(c, CI.shot.st, u, t);
  if (blocked(p.x, p.y, p.z)) { tmp.copy(p); p.y = Math.max(p.y, 16); }   // never film from inside a wall: lift the camera over the roofs
  // operator smoothing: a heavy camera on a dolly, not a rigid stick (first frame of a shot is a hard cut)
  const s = CI.shot; if (!s.sm) s.sm = { p: p.clone(), l: look.clone() };
  else { const k = 1 - Math.exp(-dt * (s.k === 'street' || s.k === 'low' ? 30 : 4)), kl = 1 - Math.exp(-dt * 6); s.sm.p.lerp(p, k); s.sm.l.lerp(look, kl); }
  camera.position.copy(s.sm.p); camera.lookAt(s.sm.l);
  return true;
};

addEventListener('keydown', (e) => {
  if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
  if (e.code === 'KeyV' && !e.ctrlKey && !e.metaKey) CI.toggle();
  else if (e.code === 'Escape' && CI.on) CI.toggle(false);
});
const menu = document.getElementById('menu');
if (menu) menu.insertBefore(FW.h('button', { id: 'bCinema', role: 'menuitem', onclick: () => CI.toggle() }, '🎬 Cinema mode (V)'), menu.firstChild);
})();
