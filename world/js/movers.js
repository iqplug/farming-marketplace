/* v15.2 Live movers: real IQP Riders and self-pickup trips, placed on the real streets from their phones' GPS.
   - Polls api/world.php?action=movers every 15 s (only on cities built from real streets; a generated city has no GPS map).
   - Everyone sees on-duty riders as anonymous "IQP Rider" vehicles (okada for a bike, keke, car, danfo for a van, lorry for a
     truck) with what they are doing. The buyer and seller of an order, and the rider, see that rider's name and the order.
   - A buyer collecting their order is shown only to that seller (and to the buyer as "You, real position").
   - Between reports a vehicle glides to its new spot; positions older than 10 minutes are dropped by the server. */
(() => {
const FW = window.FW, S = FW.S, api = FW.api, h = FW.h, $ = FW.$;
const M = (FW.movers = { list: new Map(), last: null, timer: null });
const KIND = { bike: 'okada', tricycle: 'keke', car: 'car', van: 'danfo', truck: 'lorry' };
const DOING = { free: 'Available', to_pickup: 'Going to a pickup', delivering: 'Carrying a delivery' };

function label(d) {
  if (d.type === 'pickup') return d.role === 'buyer' ? ['🚶 You · real position', 'Collecting ' + d.ref + ' · ' + d.km_left + ' km left'] : ['🚶 ' + d.buyer + ' is coming', 'To collect ' + d.ref + ' · ' + d.km_left + ' km away'];
  if (d.mine) return [(d.you ? '🛵 You' : '🛵 ' + d.name) + ' · IQP Rider', (d.ref ? d.ref + ' · ' : '') + DOING[d.doing]];
  return ['🛵 IQP Rider', DOING[d.doing] || ''];
}
function sig(d) { return [d.type, d.doing, d.mine, d.ref, d.km_left, d.vehicle].join('|'); }

function make(d) {
  const kind = d.type === 'pickup' ? (FW.homes && FW.homes.VEH ? (FW.homes.vehicle() || 'okada') : 'okada') : (KIND[d.vehicle] || 'okada');
  const g = new THREE.Group(), v = FW.life.makeVehicle(kind, d.mine || d.type === 'pickup' ? 3 : 7);
  g.add(v); g.userData.kind = kind;
  const ring = new THREE.Mesh(new THREE.RingGeometry(1.6, 2.1, 28), new THREE.MeshBasicMaterial({ color: d.mine || d.type === 'pickup' ? 0x2ecc71 : 0xf2c94c, transparent: true, opacity: 0.75, depthWrite: false }));
  ring.rotation.x = -Math.PI / 2; ring.position.y = 0.06; g.add(ring);
  const pick = new THREE.Mesh(new THREE.BoxGeometry(2.4, 2, 2.4), new THREE.MeshBasicMaterial({ visible: false })); pick.position.y = 1; g.add(pick);
  pick.userData.pick = { type: 'mover', name: 'IQP Rider', prompt: 'About this rider', onOpen: () => info(g.userData.d) };
  g.userData.pick = pick;
  return g;
}
function setLabel(e) {
  if (e.sign) { e.g.remove(e.sign); e.sign.material.map.dispose(); e.sign.material.dispose(); }
  const [a, b] = label(e.d); e.sign = FW.tex.labelSprite(a, b, 0.95); e.sign.position.y = e.g.userData.kind === 'lorry' ? 5.4 : 3.6; e.g.add(e.sign); e.sig = sig(e.d);
}
function info(d) {
  if (!d) return;
  if (d.type === 'pickup') return FW.toast(d.role === 'buyer' ? 'This is where your phone is now, on the way to collect ' + d.ref + '. The seller sees you coming.' : d.buyer + ' is on the way to collect ' + d.ref + ' (about ' + d.km_left + ' km away). Ask for their 6-digit code at handover.');
  if (d.mine) return FW.toast((d.you ? 'This is you' : d.name + ' is the IQP Rider for ' + (d.ref || 'your order')) + ' · ' + (DOING[d.doing] || '') + '. Positions come from the rider\'s phone every 15 seconds or so.');
  FW.toast('An IQP Rider at work: ' + (DOING[d.doing] || '').toLowerCase() + '. Riders are shown without names; positions are rounded to about 10 m.');
}
function remove(key) {
  const e = M.list.get(key); if (!e) return;
  e.g.parent && e.g.parent.remove(e.g);
  const i = S.pickables.indexOf(e.g.userData.pick); if (i >= 0) S.pickables.splice(i, 1);
  if (e.sign) { e.sign.material.map.dispose(); e.sign.material.dispose(); }
  M.list.delete(key);
}
M.clear = () => { for (const k of [...M.list.keys()]) remove(k); M.last = null; chip(); };

function apply(r) {
  const B = FW.build, seen = new Set();
  if (!B.geo) { M.clear(); return; }
  const all = (r.riders || []).map((d) => Object.assign({ type: 'rider' }, d)).concat((r.pickups || []).map((d) => Object.assign({ type: 'pickup' }, d)));
  for (const d of all) {
    const [x, z] = B.geo(d.lat, d.lng);
    if (Math.abs(x) > 1400 || Math.abs(z) > 1400) continue;   // outside the built streets
    seen.add(d.key);
    let e = M.list.get(d.key);
    if (!e) {
      const g = make(d); g.position.set(x, 0, z); B.world.add(g); S.pickables.push(g.userData.pick);
      e = { g, d, x, z, tx: x, tz: z, ry: 0 }; M.list.set(d.key, e); setLabel(e);
    } else {
      const dx = x - e.tx, dz = z - e.tz; if (Math.hypot(dx, dz) > 1.5) e.ry = Math.atan2(-dz, dx);   // vehicles face +x at rotation 0
      e.tx = x; e.tz = z; e.d = d; if (sig(d) !== e.sig) setLabel(e);
    }
    e.g.userData.d = d;
  }
  for (const k of [...M.list.keys()]) if (!seen.has(k)) remove(k);
  M.last = r; chip();
}

/** Each frame: glide towards the last reported spot (about 12 s to arrive, so the next report keeps it moving). */
M.step = (dt) => {
  for (const e of M.list.values()) {
    const g = e.g, k = Math.min(1, dt / 12), dx = e.tx - g.position.x, dz = e.tz - g.position.z, far = Math.hypot(dx, dz);
    if (far > 300) g.position.set(e.tx, 0, e.tz);
    else if (far > 0.05) { g.position.x += dx * Math.max(k, Math.min(1, 0.9 * dt / far)); g.position.z += dz * Math.max(k, Math.min(1, 0.9 * dt / far)); }
    let dr = e.ry - g.children[0].rotation.y; dr = Math.atan2(Math.sin(dr), Math.cos(dr)); g.children[0].rotation.y += dr * Math.min(1, dt * 3);
    g.userData.pick.userData.wp = { x: g.position.x, z: g.position.z, cx: g.position.x, cz: g.position.z };
  }
};

function chip() {
  let c = $('fwMovers');
  const r = M.last, riders = r ? (r.riders || []).length : 0, trips = r ? (r.pickups || []).length : 0;
  if (!riders && !trips) { if (c) c.hidden = true; return; }
  if (!c) { c = h('button', { id: 'fwMovers', type: 'button', class: 'fwchip', onclick: M.panel }); document.body.append(c); }
  c.hidden = false;
  c.textContent = '🛵 ' + riders + ' rider' + (riders === 1 ? '' : 's') + ' live' + (trips ? ' · 🚶 ' + trips + ' pickup trip' + (trips === 1 ? '' : 's') : '');
}
/** List of live movers; tapping one points the way to it. */
M.panel = () => {
  const items = [...M.list.values()];
  FW.openSide(h('h3', null, '🛵 Live on the streets'),
    h('p', { class: 'sub' }, 'Real IQP Riders and pickup trips, from their phones\' location in the last 10 minutes.'),
    items.length ? h('ul', { class: 'movers' }, items.map((e) => { const [a, b] = label(e.d);
      return h('li', null, h('button', { type: 'button', onclick: () => { FW.ui.setGoto({ x: e.g.position.x, z: e.g.position.z, label: a.replace(/^\S+\s/, '') }); FW.closeSide && FW.closeSide(); } }, a + ' — ' + b)); }))
      : h('p', null, 'Nobody live in this part of the city right now.'));
};

async function poll() {
  clearTimeout(M.timer);
  try {
    if (S.city && FW.build.geo && !document.hidden) {
      const id = S.city.id, r = await api(FW.API + '?action=movers&city_id=' + id);
      if (S.city && S.city.id === id) apply(r);
    } else if (!FW.build.geo) M.clear();
  } catch (e) { /* offline: keep the last positions */ }
  M.timer = setTimeout(poll, document.hidden ? 60000 : 15000);
}
/** main.js calls this after a city loads. */
M.city = () => { M.clear(); poll(); };
M.poll = poll;
})();
