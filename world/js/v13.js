/* Farm World v13 (Phase B): the live market in the world.
   Price board at each market (checked prices only, with sources) · auction stand and group-buy crate at the seller's stall
   · live screen at a live stall (YouTube / Facebook embed, muted until tapped; a link on Data saver or Low graphics)
   · motor park with open haulage loads (no phone numbers) · shop with a friend (shared list, each pays their own part)
   · one "Today" box · measurement events (api/events.php). Every number comes from api/world_live.php; nothing invented. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, h = FW.h, UI = FW.ui, T = FW.tex;
const LIVE = FW.BASE + 'api/world_live.php';
const V = (FW.v13 = { objs: [], data: null, timer: 0, follow: null, shared: null });
const money = (n) => '₦' + Number(n || 0).toLocaleString('en-NG', { maximumFractionDigits: 0 });
const left = (s) => s <= 0 ? 'ended' : s >= 3600 ? Math.floor(s / 3600) + 'h ' + Math.floor(s % 3600 / 60) + 'm' : Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');

/* ── measurement: a random session id kept 30 days; no IP or device details ── */
FW.track = (event, target) => {
  try {
    let s = null; try { s = JSON.parse(localStorage.getItem('iqp_ws') || 'null'); } catch (_) {}
    if (!s || !s.id || s.exp < Date.now()) { s = { id: Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join(''), exp: Date.now() + 30 * 864e5 }; try { localStorage.setItem('iqp_ws', JSON.stringify(s)); } catch (_) {} }
    const fd = new FormData(); fd.append('session', s.id); fd.append('event', event); if (target) fd.append('target_id', String(target)); if (S.city) fd.append('city_id', String(S.city.id));
    if (!(navigator.sendBeacon && navigator.sendBeacon(FW.BASE + 'api/events.php', fd))) fetch(FW.BASE + 'api/events.php', { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).catch(() => {});
  } catch (_) {}
};

/* ── scene objects ── */
const W = () => FW.build.world;
function clear() {
  for (const o of V.objs) { if (o.parent) o.parent.remove(o); o.traverse && o.traverse((m) => { if (m.geometry) m.geometry.dispose(); if (m.material) { if (m.material.map) m.material.map.dispose(); m.material.dispose(); } }); }
  const gone = new Set(V.objs); V.objs = [];
  S.pickables = S.pickables.filter((p) => { let x = p; while (x) { if (gone.has(x)) return false; x = x.parent; } return true; });
  S.solids = S.solids.filter((s) => !s.v13);
}
function add(o, pick, solid) { W().add(o); V.objs.push(o); if (pick) { const m = pick.mesh; m.userData.pick = Object.assign({ name: '' }, pick.data); S.pickables.push(m); } if (solid) S.solids.push(Object.assign({ v13: true }, solid)); }
function stallPos(id) { const o = S.stallObjs && S.stallObjs[+id]; if (!o) return null; const v = new THREE.Vector3(); o.getWorldPosition(v); return v; }
const mat = (c, o) => new THREE.MeshStandardMaterial(Object.assign({ color: c, roughness: 0.75 }, o || {}));
function label(text, scale, opts) { const s = T.labelSprite(text, null, scale || 0.5, opts || {}); return s; }

function priceCanvas(rows, place) {
  const cv = document.createElement('canvas'); cv.width = 512; cv.height = 640; const g = cv.getContext('2d');
  g.fillStyle = '#12391f'; g.fillRect(0, 0, 512, 640); g.fillStyle = '#f6f3ea'; g.font = 'bold 34px system-ui, sans-serif'; g.fillText('Market prices', 24, 54);
  g.font = '20px system-ui, sans-serif'; g.fillStyle = '#cfe8d6'; g.fillText('Checked prices with sources · ' + place, 24, 86);
  g.font = '24px system-ui, sans-serif';
  rows.slice(0, 8).forEach((r, i) => { const y = 136 + i * 62; g.fillStyle = '#f6f3ea'; g.fillText(String(r.name).slice(0, 26), 24, y); g.fillStyle = '#f2c230'; g.fillText(money(r.price) + ' / ' + r.unit, 24, y + 28); g.fillStyle = '#cfe8d6'; g.font = '18px system-ui, sans-serif'; g.fillText(String(r.date || ''), 360, y + 28); g.font = '24px system-ui, sans-serif'; });
  if (!rows.length) { g.fillStyle = '#cfe8d6'; g.fillText('No checked prices yet.', 24, 150); }
  const t = new THREE.CanvasTexture(cv); t.colorSpace = THREE.SRGBColorSpace || t.colorSpace; return t;
}

function build(d) {
  if (!W()) return; clear();
  // price board beside each Trade Desk
  for (const desk of (FW.trade && FW.trade.desks) || []) {
    if (!d.prices.length) break;
    const g = new THREE.Group(); g.position.set(desk.x - 6.5, 0, desk.z); g.userData.dynamic = true;
    const board = new THREE.Mesh(new THREE.PlaneGeometry(3.2, 4), new THREE.MeshBasicMaterial({ map: priceCanvas(d.prices, S.city.name) })); board.position.y = 3.2;
    const back = new THREE.Mesh(new THREE.BoxGeometry(3.4, 4.2, 0.12), mat(0x5b3a1e)); back.position.set(0, 3.2, -0.08);
    const p1 = new THREE.Mesh(new THREE.BoxGeometry(0.15, 1.2, 0.15), mat(0x5b3a1e)); p1.position.set(-1.4, 0.6, -0.08); const p2 = p1.clone(); p2.position.x = 1.4;
    g.add(back, board, p1, p2);
    add(g, { mesh: board, data: { type: 'v13price', name: 'Market price board', prompt: 'Market prices' } }, { x0: desk.x - 8.3, x1: desk.x - 4.7, z0: desk.z - 0.4, z1: desk.z + 0.4 });
  }
  // auction stands
  for (const a of d.auctions) {
    const v = stallPos(a.stall_id); if (!v) continue;
    const g = new THREE.Group(); g.position.set(v.x - 3.6, 0, v.z + 2.6); g.userData.dynamic = true;
    const pole = new THREE.Mesh(new THREE.CylinderGeometry(0.08, 0.08, 2.4, 8), mat(0x444444)); pole.position.y = 1.2;
    const sign = new THREE.Mesh(new THREE.BoxGeometry(1.4, 0.9, 0.12), mat(0xc58a1b, { emissive: 0x3a2400 })); sign.position.y = 2.6;
    const sp = label('🔨 ' + (a.top != null ? 'Top ' + money(a.top) : 'From ' + money(a.start_price)) + '/' + a.unit + ' · ' + left(+a.seconds_left), 0.42, { bg: 'rgba(197,138,27,.95)', fg: '#ffffff' }); sp.position.y = 3.5;
    g.add(pole, sign, sp);
    add(g, { mesh: sign, data: { type: 'v13auction', name: 'Auction: ' + a.product, prompt: 'Auction: ' + a.product, id: +a.id } });
  }
  // group-buy crates
  for (const gb of d.group_buys) {
    const v = stallPos(gb.stall_id); if (!v) continue;
    const frac = Math.max(0, Math.min(1, gb.target ? gb.pledged / gb.target : 0));
    const g = new THREE.Group(); g.position.set(v.x + 3.6, 0, v.z + 2.6); g.userData.dynamic = true;
    const crate = new THREE.Mesh(new THREE.BoxGeometry(1.2, 1.2, 1.2), new THREE.MeshStandardMaterial({ color: 0x8b5a2b, transparent: true, opacity: 0.45 })); crate.position.y = 0.6;
    const fill = new THREE.Mesh(new THREE.BoxGeometry(1.1, Math.max(0.02, 1.1 * frac), 1.1), mat(0x2e7d32)); fill.position.y = 0.05 + 0.55 * frac;
    const sp = label('👥 ' + Number(gb.pledged).toLocaleString() + ' of ' + Number(gb.target).toLocaleString() + ' ' + gb.unit + ' pledged', 0.4, { bg: 'rgba(46,125,50,.95)', fg: '#ffffff' }); sp.position.y = 2;
    g.add(crate, fill, sp);
    add(g, { mesh: crate, data: { type: 'v13group', name: 'Group buy: ' + gb.product, prompt: 'Group buy: ' + gb.product, id: +gb.id } });
  }
  // live screens
  for (const l of d.live_stalls) {
    const v = stallPos(l.stall_id); if (!v) continue;
    const g = new THREE.Group(); g.position.set(v.x, 0, v.z + 3.4); g.userData.dynamic = true;
    const scr = new THREE.Mesh(new THREE.BoxGeometry(1.8, 1.1, 0.1), mat(0x111111, { emissive: 0x0b3d17 })); scr.position.y = 2.2;
    const sp = label('● LIVE · tap to watch', 0.38, { bg: 'rgba(220,38,38,.95)', fg: '#ffffff' }); sp.position.y = 3.1;
    g.add(scr, sp);
    add(g, { mesh: scr, data: { type: 'v13live', name: 'Live: ' + l.seller, prompt: 'Watch ' + l.seller + ' live', stall: +l.stall_id } });
  }
  // quality corner beside each Trade Desk, only when an inspection partner is on (C2)
  if (d.inspection) for (const desk of (FW.trade && FW.trade.desks) || []) {
    const g = new THREE.Group(); g.position.set(desk.x + 6.5, 0, desk.z); g.userData.dynamic = true;
    const box = new THREE.Mesh(new THREE.BoxGeometry(2.6, 2.2, 2), mat(0x2f5d8a)); box.position.y = 1.1;
    const sp = label('🔍 Quality corner', 0.55); sp.position.y = 3;
    g.add(box, sp);
    add(g, { mesh: box, data: { type: 'v13quality', name: 'Quality corner', prompt: 'Quality grades and inspection' } }, { x0: desk.x + 5.2, x1: desk.x + 7.8, z0: desk.z - 1, z1: desk.z + 1 });
  }
  // cooperative halls: a sign over the cooperative admin's stall (C3)
  for (const hl of d.halls || []) {
    const v = stallPos(hl.stall_id); if (!v) continue;
    const sp = label('🏛 ' + hl.name + ' · ' + hl.members + ' members', 0.5, { bg: 'rgba(91,58,30,.95)', fg: '#ffffff' }); sp.position.set(v.x, 7.6, v.z); add(sp);
  }
  // motor park: open loads as trucks near the city plaza
  d.loads.slice(0, 6).forEach((ld, i) => {
    const x = -40 + i * 8, z = 34;
    const g = new THREE.Group(); g.position.set(x, 0, z); g.userData.dynamic = true;
    const bed = new THREE.Mesh(new THREE.BoxGeometry(2.2, 1.4, 4.2), mat(0x2f5d8a)); bed.position.set(0, 1.2, -0.8);
    const cab = new THREE.Mesh(new THREE.BoxGeometry(2.2, 1.6, 1.6), mat(0xf2c230)); cab.position.set(0, 1.3, 2.2);
    const sp = label('🚚 ' + ld.from_place + ' → ' + ld.to_place + ' · ' + Number(ld.weight_kg).toLocaleString() + ' kg', 0.38); sp.position.y = 3.2;
    g.add(bed, cab, sp);
    add(g, { mesh: cab, data: { type: 'v13load', name: 'Load ' + ld.from_place + ' → ' + ld.to_place, prompt: 'Haulage load: quote', id: +ld.id } }, { x0: x - 1.3, x1: x + 1.3, z0: z - 3.2, z1: z + 3.2 });
  });
  if (FW.fade) for (const o of V.objs) FW.fade.patch(o);   // v14: v13 objects fade when they stand in the way too
}

/* ── panels ── */
const find = (list, id) => (list || []).find((x) => +x.id === +id);
async function post(url, body, okMsg) { try { const r = await FW.api(url, body); FW.toast(r.message || okMsg, 4000); return r; } catch (e) { if (e.status === 401) UI.openLogin(); else FW.toast(e.message, 5000); return null; } }
const input = (attrs) => h('input', Object.assign({ style: 'padding:8px;font-size:16px;border-radius:8px;border:1px solid #ccc;width:100%;box-sizing:border-box' }, attrs));
function priceRows(d) { return h('table', { class: 'v13t', style: 'width:100%;font-size:14px;border-collapse:collapse' }, h('tbody', null, d.prices.map((r) => h('tr', null, h('td', null, r.name), h('td', null, money(r.price) + '/' + r.unit), h('td', null, r.url ? h('a', { href: r.url, target: '_blank', rel: 'noopener noreferrer' }, r.date || 'source') : (r.date || '')))))); }
function embedUrl(u) {
  try { const x = new URL(u); const host = x.hostname.replace(/^www\.|^m\./, '');
    let id = null; if (host === 'youtu.be') id = x.pathname.slice(1); else if (host === 'youtube.com') id = x.searchParams.get('v') || (x.pathname.match(/^\/(live|embed|shorts)\/([\w-]{6,})/) || [])[2];
    if (id && /^[\w-]{6,20}$/.test(id)) return 'https://www.youtube-nocookie.com/embed/' + id + '?mute=1&playsinline=1';
    if (host === 'facebook.com' || host === 'fb.watch') return 'https://www.facebook.com/plugins/video.php?href=' + encodeURIComponent(u) + '&show_text=false';
  } catch (_) {} return null;
}
V.open = (pk) => {
  const d = V.data || { prices: [], auctions: [], group_buys: [], live_stalls: [], loads: [] };
  if (pk.type === 'v13price') { FW.track('board_tap'); FW.openSide(h('h3', null, 'Market prices'), h('div', { class: 'sub' }, 'Checked market prices with their sources and dates. Estimates are never shown.'), priceRows(d), h('p', null, h('a', { href: FW.BASE + 'prices', target: '_blank', rel: 'noopener' }, 'All prices and sources →'))); return true; }
  if (pk.type === 'v13auction') { const a = find(d.auctions, pk.id); if (!a) return FW.toast('This auction has ended.'), true;
    const amt = input({ inputmode: 'decimal', placeholder: String(a.min_next), 'aria-label': 'Your bid per ' + a.unit });
    FW.openSide(h('h3', null, '🔨 ' + a.product), h('div', { class: 'sub' }, a.qty + ' ' + a.unit + ' lot · ' + (a.top != null ? 'top ' + money(a.top) + ' (' + a.bids + ' bids)' : 'starts at ' + money(a.start_price)) + ' per ' + a.unit + ' · ends in ' + left(+a.seconds_left)),
      h('p', null, 'Bid per ' + a.unit + ', at least ' + money(a.min_next) + '. Nothing is charged unless you win; then you get an order to pay into escrow.'), amt,
      h('div', { class: 'actions' }, h('button', { class: 'pri', onclick: async () => { const r = await post(FW.BASE + 'api/auctions.php', { action: 'bid', id: a.id, amount: amt.value || a.min_next }); if (r) { FW.track('bid', a.id); V.refresh(); } } }, 'Place bid'),
        h('a', { href: FW.BASE + 'product/' + encodeURIComponent(a.slug), target: '_blank', rel: 'noopener' }, 'Product page')));
    return true; }
  if (pk.type === 'v13group') { const g = find(d.group_buys, pk.id); if (!g) return FW.toast('This group buy has closed.'), true;
    const q = input({ inputmode: 'numeric', placeholder: String(g.min_pledge), 'aria-label': 'Quantity to pledge' });
    FW.openSide(h('h3', null, '👥 ' + g.product), h('div', { class: 'sub' }, money(g.group_price) + ' per ' + g.unit + ' if ' + g.target + ' ' + g.unit + ' are pledged by ' + g.deadline),
      h('p', null, g.pledged + ' of ' + g.target + ' ' + g.unit + ' pledged so far. Pledge at least ' + g.min_pledge + '. Nothing is charged unless the target is reached; then you get an order to pay.'), q,
      h('div', { class: 'actions' }, h('button', { class: 'pri', onclick: async () => { const r = await post(FW.BASE + 'api/group_buys.php', { action: 'pledge', id: g.id, qty: q.value || g.min_pledge }); if (r) { FW.track('pledge', g.id); V.refresh(); } } }, 'Pledge')));
    return true; }
  if (pk.type === 'v13live') { const l = (d.live_stalls || []).find((x) => +x.stall_id === +pk.stall); if (!l) return FW.toast('This seller is no longer live.'), true;
    FW.track('live_view', l.stall_id);
    const src = l.video_url && !S.dataSaver && S.tier !== 'low' ? embedUrl(l.video_url) : null;
    FW.openSide(h('h3', null, '● ' + l.seller + ' is live'), h('div', { class: 'sub' }, l.note),
      src ? h('iframe', { src, title: 'Live video from ' + l.seller, allow: 'autoplay; encrypted-media; picture-in-picture', allowfullscreen: 'true', referrerpolicy: 'strict-origin-when-cross-origin', style: 'width:100%;aspect-ratio:16/9;border:0;border-radius:8px' }) : null,
      l.video_url ? h('p', null, h('a', { href: l.video_url, target: '_blank', rel: 'noopener noreferrer' }, src ? 'Open on the video site' : 'Watch the video (opens the video site)')) : h('p', null, 'No video link: visit the stall to chat with the seller.'),
      l.slug ? h('p', null, h('a', { href: FW.BASE + 'product/' + encodeURIComponent(l.slug), target: '_blank', rel: 'noopener' }, l.product)) : null);
    return true; }
  if (pk.type === 'v13quality') {
    const body = h('div', null, h('p', null, 'Loading grade guides…'));
    FW.openSide(h('h3', null, '🔍 Quality corner'), h('div', { class: 'sub' }, 'Inspections by ' + ((V.data && V.data.inspection) || 'a partner') + ' (a partner; they set their own fee). Ask for one from your order page.'), body);
    FW.api(FW.BASE + 'api/quality.php?action=guides').then((r) => { body.textContent = ''; const gs = r.guides || [];
      body.append(gs.length ? h('table', { style: 'width:100%;font-size:14px' }, h('tbody', null, gs.map((g) => h('tr', null, h('td', null, g.category), h('td', null, g.grade), h('td', null, g.description))))) : h('p', null, 'No grade guides yet.')); }).catch(() => { body.textContent = 'Could not load the guides.'; });
    return true; }
  if (pk.type === 'v13load') { const ld = find(d.loads, pk.id); if (!ld) return FW.toast('This load is no longer open.'), true;
    const pr = input({ inputmode: 'decimal', placeholder: 'Price ₦', 'aria-label': 'Your price (₦)' }), vh = input({ placeholder: 'Vehicle, e.g. 5t truck', 'aria-label': 'Vehicle' });
    FW.openSide(h('h3', null, '🚚 ' + ld.from_place + ' → ' + ld.to_place), h('div', { class: 'sub' }, ld.cargo + ' · ' + Number(ld.weight_kg).toLocaleString() + ' kg · pickup ' + ld.pickup_date + (ld.budget ? ' · budget ' + money(ld.budget) : '')),
      h('p', null, 'IQP only connects you; the fare and payment are agreed with the customer. Their phone number is shown only if they accept your quote.'),
      ld.my_quote ? h('p', null, 'You quoted ' + money(ld.my_quote.price) + ' (' + ld.my_quote.status + ').') : null, pr, vh,
      h('div', { class: 'actions' }, h('button', { class: 'pri', onclick: async () => { const r = await post(FW.BASE + 'api/haulage.php', { action: 'quote', load_id: ld.id, price: pr.value, vehicle: vh.value, note: '' }); if (r) { FW.track('quote', ld.id); V.refresh(); } } }, 'Send quote'),
        h('a', { href: FW.BASE + 'haulage', target: '_blank', rel: 'noopener' }, 'Haulage board')));
    return true; }
  return false;
};

/* ── shop with a friend ── */
V.shareAdd = async (p, qty) => { if (!V.shared) return; try { const r = await FW.api(LIVE, { action: 'share_add', cart_id: V.shared.id, product_id: p.id, qty: qty || 1 }); V.shared = r.shared; FW.toast('Added to the shared cart ✓'); FW.track('shared_cart', p.id); V.today(); } catch (e) { FW.toast(e.message, 4000); } };
V.openShare = async () => {
  if (!S.user) return UI.openLogin('Sign in to shop with a friend.');
  const body = h('div', null);
  const draw = () => { body.textContent = '';
    const sh = V.shared;
    if (!sh) { body.append(h('p', null, 'Make a link your friend can open within 1 hour. You walk the market together and each add to one shared list; each of you pays only for your own items.'),
      h('button', { class: 'pri', onclick: async () => { try { const r = await FW.api(LIVE, { action: 'share_create' }); V.shared = r.shared; V.link = location.origin + FW.BASE + 'world/?join=' + r.token + '#' + S.city.slug; draw(); } catch (e) { FW.toast(e.message, 4000); } } }, 'Make an invite link')); return; }
    if (V.link) body.append(h('p', null, 'Send this link (works for 1 hour):'), h('input', { value: V.link, readonly: 'true', 'aria-label': 'Invite link', style: 'width:100%;padding:8px', onfocus: (e) => e.target.select() }));
    body.append(h('h4', null, 'People'), h('ul', null, sh.members.map((m) => h('li', null, m.name + (S.user && m.id === S.user.id ? ' (you)' : ''), S.user && m.id !== S.user.id ? h('button', { style: 'margin-left:8px', onclick: () => V.followUser(m.id, m.name) }, V.follow === m.id ? 'Following' : 'Follow') : null))));
    body.append(h('h4', null, 'Shared list'), sh.items.length ? h('ul', null, sh.items.map((it) => h('li', null, it.qty + ' ' + it.unit + ' ' + it.name + ' · ' + money(it.price * it.qty) + ' · ' + ((sh.members.find((m) => m.id === +it.user_id) || {}).name || '')))) : h('p', null, 'Empty. Use "👥 Shared" next to Add to cart at any stall.'));
    body.append(h('div', { class: 'actions' }, h('button', { class: 'pri', onclick: async () => { try { const r = await FW.api(LIVE, { action: 'share_take', cart_id: sh.id }); FW.toast(r.message, 5000); UI.refreshCart(); V.refresh(); } catch (e) { FW.toast(e.message, 4000); } } }, 'Move my items to my cart'),
      sh.owner ? h('button', { onclick: async () => { try { await FW.api(LIVE, { action: 'share_revoke', cart_id: sh.id }); V.shared = null; V.link = null; draw(); V.today(); } catch (e) { FW.toast(e.message, 4000); } } }, 'End shared cart') : null)); };
  draw(); FW.openSide(h('h3', null, '👥 Shop with a friend'), body);
};
V.followUser = (uid, name) => {
  V.follow = V.follow === uid ? null : uid; clearInterval(V.followTimer);
  if (!V.follow) return FW.toast('Stopped following.');
  const step = () => { const o = S.peers.get('u' + uid); if (!o) return; UI.setGoto({ x: o.g.position.x, z: o.g.position.z + 2, label: name }); };
  step(); V.followTimer = setInterval(step, 2000); FW.toast('Following ' + name + '. Tap Follow again to stop.');
};

/* ── one "Today" box: market days, live now, auctions, group buys, loads, shop with a friend ── */
V.today = () => {
  const c = S.city, d = V.data; if (!c) return;
  let box = document.getElementById('today');
  if (!box && V.todayClosed === c.id && !(innerWidth <= 640)) return;
  if (!box && V.todayBox && V.todayBox.dataset.city === String(c.id)) { box = V.todayBox; box.style.cssText = V.todayCss; const x = box.querySelector('button[aria-label=Close]'); if (x) x.style.display = ''; document.body.appendChild(box); }   // back from the side panel
  if (box && box.dataset.city && box.dataset.city !== String(c.id)) { box.remove(); box = null; }
  const narrow = innerWidth <= 640;   // v14: on phones the Today panel lives in the menu (📅 Today), so it never covers the minimap, prompt or chat
  V.todayCss = 'position:fixed;top:64px;right:12px;z-index:5;max-width:min(92vw,380px);max-height:46vh;overflow:auto;padding:10px 12px;font-size:14px;line-height:1.45';
  if (!box) { box = h('div', { id: 'today', class: 'panel', role: 'region', 'aria-label': 'Today in this market', style: (narrow ? 'display:none;' : '') + 'position:fixed;top:64px;right:12px;z-index:5;max-width:min(92vw,380px);max-height:46vh;overflow:auto;padding:10px 12px;font-size:14px;line-height:1.45' }); document.body.appendChild(box); } V.todayBox = box;
  if (!box.dataset.city || box.dataset.city !== String(c.id)) {
    box.textContent = ''; box.dataset.city = String(c.id);
    const panel = box; box.append(h('div', { class: 'row2' }, h('b', null, 'Today in ' + c.name), h('button', { 'aria-label': 'Close', onclick: () => { V.todayClosed = c.id; panel.remove(); } }, '✕')), h('div', { id: 'todayFixed' }), h('div', { id: 'todayLive' }));   // v14: ✕ closes the whole panel (it used to empty only its live part) and it stays closed in this city
  }
  const fixed = document.getElementById('todayFixed');
  for (const id of ['mday', 'livenow']) { const el = document.getElementById(id); if (el && el.parentNode !== fixed) { el.style.position = 'static'; el.style.transform = 'none'; el.style.maxWidth = 'none'; el.style.boxShadow = 'none'; el.style.margin = '6px 0'; const x = el.querySelector('button:last-child'); if (x && /Close/.test(x.textContent)) x.remove(); fixed.append(el); } }
  const live = document.getElementById('todayLive'); live.textContent = ''; box = live;
  if (d) {
    if (d.group_buys.length) box.append(h('div', null, h('b', null, 'Group buys'), h('ul', { style: 'margin:4px 0;padding-left:16px' }, d.group_buys.slice(0, 3).map((g) => h('li', null, g.product + ': ' + g.pledged + '/' + g.target + ' ' + g.unit + ' at ' + money(g.group_price))))));
    if (d.loads.length) box.append(h('div', null, h('b', null, 'Loads at the motor park: '), String(d.loads.length)));
  }
  box.append(h('div', { class: 'actions', style: 'margin-top:6px' }, h('button', { onclick: V.openShare }, V.shared ? '👥 Shared cart (' + V.shared.members.length + ')' : '👥 Shop with a friend')));
  const tb = document.getElementById('today'), menu = document.getElementById('menu');
  if (tb && tb.parentNode === document.body) tb.style.display = narrow ? 'none' : '';
  if (menu && !document.getElementById('bToday')) {
    // phones: the real panel (its buttons keep working) moves into the side panel; it stays there and keeps updating
    const b = h('button', { id: 'bToday', role: 'menuitem', onclick: () => { menu.hidden = true; const t = document.getElementById('today'); if (!t) return;
      t.style.cssText = 'font-size:14px;line-height:1.45'; const x = t.querySelector('button[aria-label=Close]'); if (x) x.style.display = 'none';
      FW.openSide(h('h3', null, '📅 Today in ' + S.city.name), t); } }, '📅 Today in this city');
    menu.insertBefore(b, menu.firstChild);
  }
};

/* ── 2D list: the same live data as plain text ── */
const open2D = UI.open2D;
UI.open2D = () => { open2D(); const box = FW.$('list2d'), d = V.data; if (!box || !d) return;
  box.append(h('h4', null, 'Today'));
  if (d.prices.length) box.append(h('p', null, h('b', null, 'Market prices (checked)')), priceRows(d));
  for (const a of d.auctions) box.append(h('p', null, '🔨 ' + a.product + ': ' + (a.top != null ? 'top ' + money(a.top) : 'from ' + money(a.start_price)) + '/' + a.unit + ', ends in ' + left(+a.seconds_left) + ' ', h('a', { href: FW.BASE + 'product/' + encodeURIComponent(a.slug), target: '_blank', rel: 'noopener' }, 'Bid')));
  for (const g of d.group_buys) box.append(h('p', null, '👥 ' + g.product + ': ' + g.pledged + ' of ' + g.target + ' ' + g.unit + ' pledged ', h('a', { href: FW.BASE + 'product/' + encodeURIComponent(g.slug), target: '_blank', rel: 'noopener' }, 'Pledge')));
  for (const l of d.live_stalls) box.append(h('p', null, '● ' + l.seller + ' is live: ' + l.note + ' ', l.video_url ? h('a', { href: l.video_url, target: '_blank', rel: 'noopener noreferrer' }, 'Watch') : null));
  for (const ld of d.loads) box.append(h('p', null, '🚚 ' + ld.from_place + ' → ' + ld.to_place + ', ' + ld.weight_kg + ' kg ', h('a', { href: FW.BASE + 'haulage', target: '_blank', rel: 'noopener' }, 'Quote')));
};

/* ── in season first (C5): products whose names match an in-season crop come first ── */
V.seasonFirst = (list) => { const ss = (V.data && V.data.season) || []; if (!ss.length) return list;
  const hit = (p) => ss.some((c) => c.keywords.some((k) => k && new RegExp('\\b' + k.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\b', 'i').test(p.name)));
  return list.slice().sort((a, b) => (hit(b) ? 1 : 0) - (hit(a) ? 1 : 0)); };

/* ── stall extras: grade record, cooperative, "Visit the farm" (C1, C2, C3) ── */
const openStall = UI.openStall;
UI.openStall = async (pick) => { await openStall(pick); const st = pick && pick.data; if (!st || !st.seller_id) return;
  const side = FW.$('side'); if (!side) return; const box = h('div', { class: 'v13extras', style: 'margin-top:10px;font-size:14px' }); side.append(box);
  const hall = ((V.data && V.data.halls) || []).find((x) => +x.stall_id === +st.id); if (hall) box.append(h('p', null, '🏛 Cooperative hall: ' + hall.name + ' (' + hall.members + ' members, each paid separately)'));
  try { const r = await FW.api(FW.BASE + 'api/quality.php?action=record&seller_id=' + st.seller_id); const g = r.record || {}, n = (g.A || 0) + (g.B || 0) + (g.C || 0);
    if (n) box.append(h('p', null, '🏷 ' + n + ' lots graded: ' + (g.A || 0) + ' A, ' + (g.B || 0) + ' B, ' + (g.C || 0) + ' C')); } catch (_) {}
  if (((V.data && V.data.farms) || []).indexOf(+st.seller_id) !== -1) box.append(h('button', { class: 'pri', onclick: () => V.visitFarm(+st.seller_id) }, '🌾 Visit the farm'));
};

/* ── farm visit (C1): a small scene of the seller's own photos; a plain gallery on Data saver or Low graphics ── */
V.visitFarm = async (sellerId) => {
  let f; try { f = (await FW.api(FW.BASE + 'api/farm.php?seller_id=' + sellerId)).farm; } catch (_) { f = null; }
  if (!f) return FW.toast('This seller has not added a farm page yet.');
  FW.track('farm_visit', sellerId);
  const M = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const info = h('div', null, h('p', null, f.name + "'s farm in " + f.lga + ', ' + f.state + ' · grows ' + f.crops + (f.harvest_months.length ? ' · harvests in ' + f.harvest_months.map((m) => M[m - 1]).join(', ') : '')),
    f.about ? h('p', { class: 'note' }, f.about) : null,
    f.lots.length ? h('div', null, h('b', null, 'Recent lots'), h('ul', null, f.lots.map((l) => h('li', null, (l.product || l.batch_label || 'Lot') + ' · ' + (l.quantity ? l.quantity + ' ' + (l.unit || '') : '') + (l.packed_on ? ' · packed ' + l.packed_on : '') + ' ', h('a', { href: FW.BASE + 'bag/' + encodeURIComponent(l.code), target: '_blank', rel: 'noopener' }, 'Bag record'))))) : null);
  const light = S.dataSaver || S.tier === 'low' || !f.photos.length;
  if (light) { FW.openSide(h('h3', null, '🌾 Visit the farm'), info, h('div', { class: 'grid' }, f.photos.map((p) => h('img', { src: FW.siteImg(p.path), alt: p.caption || 'Farm photo', loading: 'lazy', style: 'width:100%;border-radius:8px' })))); return; }
  const cv = h('canvas', { width: 640, height: 400, 'aria-label': 'Photos of the farm in a field; drag to look around', style: 'width:100%;height:auto;border-radius:8px;touch-action:none;background:#cfe8d6' });
  FW.openSide(h('h3', null, '🌾 Visit the farm'), cv, h('div', { class: 'note' }, 'Photos from the seller, set out in a field. Drag to look around.'), info);
  const R = new THREE.WebGLRenderer({ canvas: cv, antialias: true }); R.setPixelRatio(Math.min(2, devicePixelRatio || 1)); R.setSize(cv.clientWidth || 640, (cv.clientWidth || 640) * 0.625, false);
  const sc = new THREE.Scene(); sc.background = new THREE.Color(0xbfe0f5); sc.add(new THREE.HemisphereLight(0xffffff, 0x557744, 1.2));
  const cam = new THREE.PerspectiveCamera(60, 1.6, 0.1, 200); cam.position.set(0, 1.7, 0);
  const ground = new THREE.Mesh(new THREE.PlaneGeometry(80, 80), new THREE.MeshLambertMaterial({ color: 0x6b8f3a })); ground.rotation.x = -Math.PI / 2; sc.add(ground);
  for (let k = 0; k < 40; k++) { const c = new THREE.Mesh(new THREE.ConeGeometry(0.25, 0.9, 5), new THREE.MeshLambertMaterial({ color: 0x3d7a2a })); const a = k * 2.4, r = 4 + (k % 7); c.position.set(Math.cos(a) * r, 0.45, Math.sin(a) * r); sc.add(c); }
  const loader = new THREE.TextureLoader(), n = f.photos.length;
  f.photos.forEach((p, i) => { const a = (i / n) * Math.PI * 2, r = 5; loader.load(FW.siteImg(p.path), (t) => { t.colorSpace = THREE.SRGBColorSpace || t.colorSpace;
    const w = 2.4, hh = w * (t.image.height / t.image.width || 0.75); const m = new THREE.Mesh(new THREE.PlaneGeometry(w, hh), new THREE.MeshBasicMaterial({ map: t, side: THREE.DoubleSide }));
    m.position.set(Math.sin(a) * r, 1.2 + hh / 2, -Math.cos(a) * r); m.lookAt(0, m.position.y, 0); sc.add(m); }); });
  let yaw = 0, drag = null, alive = true;
  cv.addEventListener('pointerdown', (e) => { drag = e.clientX; cv.setPointerCapture(e.pointerId); });
  cv.addEventListener('pointermove', (e) => { if (drag != null) { yaw -= (e.clientX - drag) * 0.008; drag = e.clientX; } });
  cv.addEventListener('pointerup', () => { drag = null; });
  const tick = () => { if (!alive) return; if (!document.body.contains(cv)) { alive = false; R.dispose(); sc.traverse((o) => { if (o.geometry) o.geometry.dispose(); if (o.material) { if (o.material.map) o.material.map.dispose(); o.material.dispose(); } }); return; }
    if (drag == null) yaw += 0.002; cam.lookAt(Math.sin(yaw) * 5, 1.9, -Math.cos(yaw) * 5); R.render(sc, cam); requestAnimationFrame(tick); };
  tick();
};

/* ── load and refresh ── */
V.rebuild = () => { if (V.data) build(V.data); };   // v14: after a district market is built near the player
V.refresh = async () => {
  if (!S.city) return; const cid = S.city.id;
  try { const r = await FW.api(LIVE + '?city_id=' + cid); if (!S.city || S.city.id !== cid) return; V.data = r; V.shared = r.shared || null; build(r); V.today(); } catch (_) {}
};
V.city = (c) => {
  FW.marketDays(c); FW.liveNow(c); V.data = null; V.refresh(); FW.track('world_enter');
  clearInterval(V.timer); V.timer = setInterval(() => { if (!document.hidden) V.refresh(); }, 15000);
  const join = new URLSearchParams(location.search).get('join');
  if (join && /^[a-f0-9]{40}$/.test(join)) {
    if (!S.user) UI.openLogin('Sign in to join your friend.');
    else FW.api(LIVE, { action: 'share_join', token: join }).then((r) => { V.shared = r.shared; FW.toast('You joined the shared cart.'); history.replaceState(null, '', location.pathname + location.hash); V.today(); V.openShare(); }).catch((e) => FW.toast(e.message, 5000));
  }
};
})();
