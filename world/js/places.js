/* Farm World v15.23: the controls of IQP HQ, brought to the market world.
   - Quick-jump buttons along the bottom, like HQ's floor list: the start, the Grand Market, every market and landmark
     in this city. One tap takes you there, facing it.
   - On a phone, HQ's walking pad (▲ ◀ ▶ ▼, hold to walk) instead of the round joystick while you are on foot.
     The joystick comes back while you drive, where steering needs it.
   Loaded after main.js; it only reads the city layout that build.js made and moves S.me like the map's "go" does. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, $ = FW.$, h = FW.h, toast = FW.toast;
const TOUCH = matchMedia('(pointer:coarse)').matches || ('ontouchstart' in window && Math.min(innerWidth, innerHeight) < 820);

/* ───────────── quick-jump bar ───────────── */
const bar = h('nav', { id: 'places', class: 'panel', 'aria-label': 'Go to a place in this city' });
document.body.append(bar);
let list = [];
function placesNow() {
  const B = FW.build || {}, out = [];
  if (B.spawn) out.push({ key: 'start', name: '🏁 Start', x: B.spawn.x, z: B.spawn.z, face: Math.PI });
  if (B.grand) out.push({ key: 'grand', name: '🏛 Grand Market', x: 0, z: B.grand.z1 + 6, face: Math.PI, look: { x: 0, z: B.grand.z1 - 20 } });
  for (const mk of (S.city && S.city.markets) || []) {
    const P = B.mpos && B.mpos[mk.id]; if (!P) continue;
    out.push({ key: 'm' + mk.id, name: '🧺 ' + mk.name, x: P.mx, z: P.mz + (P.rows || 1) * 6.5 + 9, look: { x: P.mx, z: P.mz } });
  }
  for (const lm of S.landmarks || []) out.push({ key: 'l' + lm.name, name: '📍 ' + lm.name, x: lm.x, z: lm.z + 16, look: { x: lm.x, z: lm.z } });
  return out;
}
function draw() {
  list = placesNow(); bar.textContent = '';
  for (const p of list) {
    const b = h('button', { type: 'button', 'data-key': p.key }, p.name);
    b.addEventListener('click', () => go(p));
    bar.append(b);
  }
  bar.hidden = list.length < 2;
}
function go(p) {
  if (FW.drive && FW.drive.on) return toast('Park first (🅿️), then jump.');
  const at = FW.build.safeSpot ? FW.build.safeSpot(p.x, p.z) : { x: p.x, z: p.z };
  S.me.x = at.x; S.me.z = at.z; S.walkTo = null; if (S.goto) S.goto.auto = false;
  const L = p.look || { x: at.x, z: at.z - 10 }, yaw = Math.atan2(L.x - at.x, L.z - at.z); // facing -z is yaw π, as at the spawn
  S.me.ry = yaw; if (FW.cam) { FW.cam.yaw = yaw; FW.cam.pitch = 0.34; }
  mark(p.key); toast(p.name.replace(/^\S+\s/, '') + ' 👋');
}
function mark(key) { for (const b of bar.children) b.classList.toggle('on', b.dataset.key === key); const on = bar.querySelector('.on'); if (on) on.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' }); }
// highlight the place you are nearest, as HQ highlights the floor you are on
setInterval(() => {
  if (!list.length || !S.me) return;
  let best = null, bd = 40;
  for (const p of list) { const d = Math.hypot(S.me.x - p.x, S.me.z - p.z); if (d < bd) { bd = d; best = p; } }
  const cur = bar.querySelector('.on'); if ((cur && cur.dataset.key) !== (best && best.key)) for (const b of bar.children) b.classList.toggle('on', !!best && b.dataset.key === best.key);
}, 700);
// redraw when a city loads (build.js fills mpos and landmarks), checked cheaply
let sig = '';
setInterval(() => { const s = (S.city && S.city.slug) + ':' + ((S.city && S.city.markets) || []).length + ':' + (S.landmarks || []).length + ':' + !!(FW.build && FW.build.grand); if (s !== sig) { sig = s; draw(); } }, 800);

/* ───────────── HQ's walking pad on phones ───────────── */
if (TOUCH) {
  const pad = h('div', { id: 'walkpad', 'aria-label': 'Walk' }), held = new Set();
  const apply = () => { S.joy = { x: (held.has('r') ? 1 : 0) - (held.has('l') ? 1 : 0), y: (held.has('b') ? 1 : 0) - (held.has('f') ? 1 : 0) }; };
  for (const [k, txt, lbl] of [['f', '▲', 'Forward'], ['l', '◀', 'Left'], ['r', '▶', 'Right'], ['b', '▼', 'Back']]) {
    const b = h('button', { type: 'button', class: 'k' + k, 'aria-label': lbl }, txt);
    b.addEventListener('pointerdown', (e) => { e.preventDefault(); held.add(k); S.walkTo = null; if (S.goto) S.goto.auto = false; b.setPointerCapture && b.setPointerCapture(e.pointerId); apply(); });
    const off = () => { held.delete(k); apply(); };
    for (const ev of ['pointerup', 'pointercancel', 'lostpointercapture']) b.addEventListener(ev, off);
    pad.append(b);
  }
  pad.addEventListener('contextmenu', (e) => e.preventDefault());
  document.body.append(pad); document.body.classList.add('haspad');
  // on foot: the pad; driving: the joystick
  setInterval(() => document.body.classList.toggle('driving', !!(FW.drive && FW.drive.on)), 300);
}
FW.places = { draw, go, list: () => list.map((p) => p.name) };
})();
