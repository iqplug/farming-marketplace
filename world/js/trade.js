/* Farm World v4 — Trade Desk: bulk buying inside the world. One desk on every market forecourt.
   Board of real open requests (this town first) → post a request → sellers quote from here → buyer compares, messages,
   accepts → order at the quoted price → pay into escrow → seller marks it dispatched (waybill or photo) → buyer confirms
   delivery (escrow released) or reports a problem (escrow held, dispute opened). Wholesalers' stalls get a warehouse
   marker with directions. Nothing here is invented: every row comes from the database. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, h = FW.h, UI = FW.ui;
const API = FW.BASE + 'api/trade.php', RFQ = FW.BASE + 'api/rfq.php', ORD = FW.BASE + 'api/orders.php';
const TD = (FW.trade = { desks: [], tab: 'board', open: false, timer: 0, markers: [] });
const money = (n) => '₦' + Number(n || 0).toLocaleString('en-NG', { maximumFractionDigits: 0 });
const get = (url) => fetch(url, { credentials: 'same-origin' }).then((r) => r.json()).catch(() => ({ success: false }));
const post = (url, data) => FW.api(url, data);
const UNITS = ['MT', 'kg', 'bags', 'crates', 'tonnes', 'litres', 'pieces', 'cartons'];

/* ── the desks: a small kiosk with a sign on each market forecourt ── */
/** v15.2: a free spot that is not on a road or pavement, not in a vehicle park and not against a wall or stall. */
function freeSpot(x, z) {
  const parks = (FW.build.layout && FW.build.layout.parks) || [];
  const ok = (px, pz) => !(FW.build.onRoad && FW.build.onRoad(px, pz, 2.2)) && !(FW.build.inBldg && FW.build.inBldg(px, pz, 2.4))
    && !parks.some((q) => px > q.x0 - 2.2 && px < q.x1 + 2.2 && pz > q.z0 - 1.8 && pz < q.z1 + 1.8)
    && !S.solids.some((s) => s.cx !== undefined ? Math.hypot(px - s.cx, pz - s.cz) < s.r + 2.6 : px > s.x0 - 2.4 && px < s.x1 + 2.4 && pz > s.z0 - 1.9 && pz < s.z1 + 1.9);
  for (let r = 0; r < 24; r += 1.5) for (let a = 0; a < 6.28; a += 0.5) { const px = x + Math.cos(a) * r, pz = z + Math.sin(a) * r; if (ok(px, pz)) return { x: px, z: pz }; }
  return null;
}
TD.city = () => {
  TD.desks = []; TD.markers = [];
  const lay = FW.build.lay, W = FW.build.world; if (!lay || !W) return;
  const body = new THREE.MeshStandardMaterial({ color: 0x12633a, roughness: 0.7 }), roof = new THREE.MeshStandardMaterial({ color: 0xf2c230, roughness: 0.6 });
  for (const q of lay.markets) {
    // the open strip on the forecourt between the motor park (ends mx+26) and the next street, half way to the main road
    const spot = freeSpot(q.mx + 30, lay.zFore != null && lay.ZM != null ? (lay.zFore + 7 + lay.ZM - 15) / 2 : q.z1 + 12); if (!spot) continue;
    const g = new THREE.Group(); g.position.set(spot.x, 0, spot.z); g.userData.dynamic = true;
    const box = new THREE.Mesh(new THREE.BoxGeometry(3.6, 2.5, 2.6), body); box.position.y = 1.25; box.castShadow = box.receiveShadow = true;
    const top = new THREE.Mesh(new THREE.BoxGeometry(4.2, 0.25, 3.2), roof); top.position.y = 2.62;
    const sign = FW.tex.labelSprite('🤝 Trade Desk', null, 0.7); sign.position.y = 3.4;
    g.add(box, top, sign); W.add(g);
    box.userData.pick = { type: 'trade', name: 'Trade Desk', x: spot.x, z: spot.z + 1.8, market: q.id || null };
    S.pickables.push(box); S.solids.push({ x0: spot.x - 1.8, x1: spot.x + 1.8, z0: spot.z - 1.3, z1: spot.z + 1.3 });
    TD.desks.push({ x: spot.x, z: spot.z, g });
  }
  loadWholesalers();
};

/* ── wholesalers: a warehouse marker above their stall ── */
async function loadWholesalers() {
  if (!S.city) return; const j = await get(API + '?action=wholesalers&city_id=' + S.city.id); TD.wholesalers = (j && j.wholesalers) || [];
  for (const w of TD.wholesalers) { const o = S.stallObjs && S.stallObjs[w.stall_id]; if (!o) continue;
    const v = new THREE.Vector3(); o.getWorldPosition(v); const m = FW.tex.labelSprite('🏭 Warehouse', null, 0.45); FW.build.badge(o, 'warehouse', m); m.userData.stall = o; TD.markers.push(m); w.x = v.x; w.z = v.z; }
}

/* ── panel ── */
const tabs = () => h('div', { class: 'row2 tdtabs', role: 'tablist' }, [['board', 'Requests'], ['post', 'Post a request'], ['mine', 'My requests'], ['quote', 'Quote (sellers)'], ['orders', 'My orders'], ['wholesale', 'Wholesalers']]
  .map(([k, l]) => h('button', { role: 'tab', 'aria-selected': TD.tab === k ? 'true' : 'false', class: TD.tab === k ? 'pri' : '', onclick: () => { TD.tab = k; TD.render(); } }, l)));
const signIn = (why) => h('div', { class: 'note' }, why + ' ', h('button', { class: 'pri', onclick: () => UI.openLogin(why) }, 'Sign in'));
const row = (r, extra) => h('div', { class: 'tdrow' }, h('b', null, r.title), h('div', { class: 'note' }, [r.qty + ' ' + r.unit, r.state ? 'to ' + r.state : null, r.target ? 'target ' + money(r.target) + '/' + r.unit : null, r.until ? 'open until ' + r.until : null, r.quotes != null ? r.quotes + (r.quotes === 1 ? ' quote' : ' quotes') : null].filter(Boolean).join(' · ')), extra || null);

TD.open = (pick) => { TD.isOpen = true; TD.tab = TD.tab || 'board'; TD.render(); clearInterval(TD.timer); TD.timer = setInterval(() => { if (!document.querySelector('.tdpanel')) { TD.isOpen = false; clearInterval(TD.timer); } else TD.refresh(); }, 20000); };
/** Live refresh (timer and realtime events): lists only, and never while you are typing in a form. */
const canRefresh = () => { const p = document.querySelector('.tdpanel'); if (!TD.isOpen || !p) return false;
  if (!['board', 'mine', 'orders'].includes(TD.tab)) return false;
  if (p.contains(document.activeElement) && /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) return false;
  return ![...p.querySelectorAll('input, textarea')].some((e) => e.type !== 'file' && e.value && e.value !== e.defaultValue); };
TD.refresh = () => { if (canRefresh()) TD.render(true); };   // live: realtime 'trade' events
TD.render = async (quiet) => {
  const body = h('div', { class: 'tdbody', 'aria-live': 'polite' }, quiet ? null : h('p', { class: 'note' }, 'Loading…'));
  if (!quiet || !document.querySelector('.tdpanel')) FW.openSide(h('h3', null, '🤝 Trade Desk' + (S.city ? ' · ' + S.city.name : '')), h('div', { class: 'tdpanel' }, tabs(), body));
  const target = document.querySelector('.tdbody') || body; const put = (...k) => { target.textContent = ''; target.append(...k); };
  try { put(...(await VIEWS[TD.tab]())); } catch (e) { put(h('p', { class: 'note' }, e.message || 'Could not load. Try again.')); }
};
const VIEWS = {
  async board() {
    const j = await get(API + '?action=board&city_id=' + (S.city ? S.city.id : 0)); const out = [];
    out.push(h('h4', null, 'Requests in ' + (j.state || j.city || 'this town')));
    out.push(...(j.local && j.local.length ? j.local.map((r) => row(r, quoteBtn(r))) : [h('p', { class: 'note' }, 'No open requests here yet. Need something in bulk? Post the first one.')]));
    if (j.other && j.other.length) { out.push(h('h4', null, 'Elsewhere')); out.push(...j.other.slice(0, 12).map((r) => row(r, quoteBtn(r)))); }
    return out;
  },
  async post() {
    if (!S.user) return [signIn('Sign in to post a request.')];
    const f = { title: h('input', { maxlength: 140, required: true, 'aria-label': 'What you need', placeholder: 'e.g. Dried cassava chips, grade A' }),
      qty: h('input', { type: 'number', min: '0.1', step: 'any', required: true, 'aria-label': 'Quantity' }), unit: h('select', { 'aria-label': 'Unit' }, UNITS.map((u) => h('option', null, u))),
      state: h('input', { 'aria-label': 'Deliver to (state)', value: (S.city && S.city.state) || '' }), days: h('select', { 'aria-label': 'Open for' }, [3, 7, 14, 30].map((d) => h('option', { value: d, selected: d === 7 }, d + ' days'))),
      target: h('input', { type: 'number', min: '0', step: 'any', 'aria-label': 'Target price per unit (optional)' }), details: h('textarea', { rows: 3, maxlength: 2000, 'aria-label': 'Details (grade, packaging, delivery)' }) };
    const lab = (t, el) => h('label', { class: 'tdfield' }, t, el);
    return [h('form', { class: 'tdform', onsubmit: async (e) => { e.preventDefault();
      try { const r = await post(API, { action: 'post', city_id: S.city ? S.city.id : 0, title: f.title.value, qty: f.qty.value, unit: f.unit.value, state: f.state.value, days: f.days.value, target: f.target.value, details: f.details.value });
        FW.toast(r.message || 'Request posted.'); TD.tab = 'mine'; TD.render(); } catch (err) { FW.toast(err.message, 5000); } } },
      lab('What you need', f.title), h('div', { class: 'row2' }, lab('Quantity', f.qty), lab('Unit', f.unit)), lab('Deliver to (state)', f.state), h('div', { class: 'row2' }, lab('Open for', f.days), lab('Target price per unit (optional)', f.target)), lab('Details', f.details),
      h('button', { class: 'pri', type: 'submit' }, 'Post request'), h('p', { class: 'note' }, 'Sellers send quotes. You pick one and pay into escrow like any other order.'))];
  },
  async mine() {
    if (!S.user) return [signIn('Sign in to see your requests.')];
    const j = await get(RFQ + '?action=my_rfqs'); const list = (j && j.rfqs) || [];
    if (!list.length) return [h('p', { class: 'note' }, 'You have not posted a request yet.')];
    return list.map((r) => h('div', { class: 'tdrow' }, h('b', null, r.title), h('div', { class: 'note' }, r.qty + ' · ' + r.status + ' · ' + r.created),
      r.quotes.length ? h('div', { class: 'tdquotes' }, r.quotes.map((q) => h('div', { class: 'tdq' },
        h('div', null, h('b', null, money(q.price) + '/unit'), ' · ' + q.qty + ' · ' + q.lead + ' days · ' + q.seller), q.msg ? h('div', { class: 'note' }, q.msg) : null,
        h('div', { class: 'row2' }, r.status === 'open' && q.status !== 'declined' ? h('button', { class: 'pri', onclick: async () => { if (!confirm('Accept this quote? An order for ' + money(q.price * q.qty) + ' will be created for you to pay into escrow.')) return;
            try { const a = await post(RFQ, { action: 'accept', quote_id: q.id }); FW.toast(a.message, 6000); TD.tab = 'orders'; TD.render(); } catch (e) { FW.toast(e.message, 5000); } } }, 'Accept') : h('span', { class: 'badge' }, q.status),
          q.seller_id ? h('button', { onclick: () => UI.openDm(q.seller_id, q.seller) }, 'Message') : null)))) : h('div', { class: 'note' }, 'No quotes yet.')));
  },
  async quote() {
    if (!S.user) return [signIn('Sign in as a seller to quote.')];
    const j = await get(API + '?action=matching'); const list = (j && j.requests) || [];
    if (!list.length) return [h('p', { class: 'note' }, 'No open requests match your products right now.')];
    return list.map((r) => row(r, r.quoted ? h('span', { class: 'badge' }, 'Quoted') : quoteForm(r)));
  },
  async orders() {
    if (!S.user) return [signIn('Sign in to see your orders.')];
    const [b, s] = await Promise.all([get(FW.MKT + '?action=orders'), get(ORD + '?action=seller_orders')]);
    const refs = [...new Set([...((b && b.orders) || []).map((o) => o.order_ref || o.ref || o.id), ...((s && s.orders) || []).map((o) => o.ref)].filter((x) => typeof x === 'string'))].slice(0, 12);
    if (!refs.length) return [h('p', { class: 'note' }, 'No orders yet.')];
    const cards = await Promise.all(refs.map((ref) => get(API + '?action=stages&ref=' + encodeURIComponent(ref)).then((x) => (x && x.order ? orderCard(x.order) : null))));
    return cards.filter(Boolean);
  },
  async wholesale() {
    const list = (TD.wholesalers || []).filter((w) => w.x != null);
    if (!list.length) return [h('p', { class: 'note' }, 'No wholesalers have a stall in this town yet.')];
    return list.map((w) => h('div', { class: 'tdrow' }, h('b', null, '🏭 ' + w.name), h('div', { class: 'note' }, w.seller), h('button', { onclick: () => { UI.setGoto({ x: w.x, z: w.z, label: w.name }); FW.closeSide && FW.closeSide(); } }, 'Directions')));
  },
};
function quoteBtn(r) { return r.mine ? h('span', { class: 'badge' }, 'Your request') : h('button', { onclick: () => { TD.tab = 'quote'; TD.render(); } }, 'Quote'); }
function quoteForm(r) {
  const price = h('input', { type: 'number', min: '1', step: 'any', 'aria-label': 'Your price per ' + r.unit, placeholder: 'Price per ' + r.unit }), qty = h('input', { type: 'number', min: '0.1', step: 'any', value: r.qty, 'aria-label': 'Quantity you can supply' }),
    lead = h('input', { type: 'number', min: '1', max: '120', value: '7', 'aria-label': 'Days to deliver' }), msg = h('input', { maxlength: 300, 'aria-label': 'Message to the buyer', placeholder: 'Grade, packaging, delivery…' });
  return h('form', { class: 'tdform', onsubmit: async (e) => { e.preventDefault();
    try { const q = await post(RFQ, { action: 'quote', rfq_id: r.id, unit_price: price.value, qty_offer: qty.value, lead_time_days: lead.value, message: msg.value }); FW.toast(q.message || 'Quote sent.'); TD.render(); } catch (err) { FW.toast(err.message, 5000); } } },
    h('div', { class: 'row2' }, price, qty, lead), msg, h('button', { class: 'pri', type: 'submit' }, 'Send quote'));
}
const ESC = { holding: 'Held in escrow', partial_release: 'Partly released', released: 'Released to the seller', refunded: 'Refunded to you', disputed: 'On hold: problem reported' };
function orderCard(o) {
  const steps = [['Paid into escrow', o.payment === 'paid'], ['Dispatched', !!o.dispatch || ['shipped', 'delivered', 'completed'].includes(o.status)], ['Delivered', ['delivered', 'completed'].includes(o.status)]];
  const acts = [];
  if (o.role === 'buyer' && o.payment !== 'paid' && o.status === 'pending') acts.push(h('button', { class: 'pri', onclick: () => UI.openOrders() }, 'Pay now'));
  const live = o.escrow.filter((w) => w.status === 'holding' || w.status === 'partial_release');
  if (o.role === 'buyer' && o.payment === 'paid' && live.length) {
    acts.push(h('button', { class: 'pri', onclick: async () => { if (!confirm('Confirm the goods arrived as agreed? The sellers will be paid.')) return; try { const r = await post(ORD, { action: 'confirm_delivery', ref: o.ref }); FW.toast(r.message, 6000); TD.render(); } catch (e) { FW.toast(e.message, 5000); } } }, 'Confirm delivery'));
    for (const w of live) acts.push(h('button', { onclick: async () => { const why = prompt('What went wrong with ' + w.seller + "'s part? Their payment stays in escrow while IQP staff look at it."); if (!why) return; try { const r = await post(API, { action: 'report', ref: o.ref, reason: why, seller_id: w.seller_id }); FW.toast(r.message, 7000); TD.render(); } catch (e) { FW.toast(e.message, 5000); } } }, live.length > 1 ? 'Report a problem: ' + w.seller : 'Report a problem'));
  }
  if (o.role === 'seller' && o.payment === 'paid' && o.escrow.length && !o.escrow[0].dispatched && o.status !== 'cancelled') {
    const wb = h('input', { maxlength: 80, 'aria-label': 'Waybill number', placeholder: 'Waybill number' }), ph = h('input', { type: 'file', accept: 'image/*', 'aria-label': 'Photo of the dispatch' });
    acts.push(h('form', { class: 'tdform', onsubmit: async (e) => { e.preventDefault(); const fd = new FormData(); fd.append('action', 'dispatch'); fd.append('ref', o.ref); fd.append('waybill', wb.value); if (ph.files[0]) fd.append('photo', ph.files[0]); fd.append('csrf_token', S.csrf);
      const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' }).then((x) => x.json()).catch(() => ({})); FW.toast(r.message || 'Could not save.', 5000); if (r.success) TD.render(); } }, h('div', { class: 'row2' }, wb, ph), h('button', { class: 'pri', type: 'submit' }, 'Mark as dispatched')));
  }
  return h('div', { class: 'tdrow' }, h('b', null, 'Order ' + o.ref), h('ol', { class: 'tdsteps' }, steps.map(([l, done]) => h('li', { class: done ? 'done' : '' }, (done ? '✓ ' : '') + l))),
    o.escrow.map((w) => h('div', { class: 'note' }, w.seller + ': ' + money(w.amount) + ' · ' + (ESC[w.status] || w.status) + (w.auto_release && w.status === 'holding' ? ' · released automatically on ' + new Date(String(w.auto_release).replace(' ', 'T')).toLocaleDateString('en-NG', { day: 'numeric', month: 'short' }) + ' unless you report a problem' : ''))),
    o.dispatch ? h('div', { class: 'note' }, 'Dispatched' + (o.dispatch.waybill ? ' · waybill ' + o.dispatch.waybill : ''), o.dispatch.photo ? h('a', { href: o.dispatch.photo, target: '_blank', rel: 'noopener' }, ' · photo') : null) : null,
    o.dispute ? h('div', { class: 'note' }, 'Problem reported · IQP staff are looking at it') : null, acts.length ? h('div', { class: 'row2' }, ...acts) : null);
}
TD.orderCard = orderCard;
})();
