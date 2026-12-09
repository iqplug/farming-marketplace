/* Extras: simple 2D list mode (no 3D, for cheap phones and costly data), language picker, nearest market, first-visit tour,
   seller insights. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, $ = FW.$, h = FW.h, api = FW.api, money = FW.money, toast = FW.toast, UI = FW.ui;

/* 2D list: every market and stall in the city as plain cards; the 3D scene stops drawing while it is open */
UI.open2D = () => { const box = $('list2d'); S.paused3d = true; box.hidden = false; box.textContent = '';
  const close = () => { box.hidden = true; S.paused3d = false; };
  box.append(h('div', { class: 'row2 l2head' }, h('b', null, '📋 ' + S.city.name + ' · ' + FW.i18n.t('list2d')), h('button', { onclick: close }, '✕ Back to 3D')),
    h('p', { class: 'note' }, '3D is paused, so this uses almost no battery or data. Tap a stall to shop.'));
  box.append(h('p', { class: 'note' }, S.city.markets.length + ' market(s) in ' + S.city.name + '. The four in the middle form the IQP market square; the rest are on the streets north of it.'));
  for (const mk of S.city.markets) { const P = FW.build.mpos && FW.build.mpos[mk.id];
    box.append(h('div', { class: 'row2' }, h('h4', null, mk.name + (+mk.verified === 0 ? ' (name to confirm)' : '')),
      P ? h('button', { onclick: () => { close(); UI.setGoto({ x: P.mx, z: P.mz + 4, label: mk.name }); } }, '🚶 Walk there') : null), h('small', { class: 'note' }, mk.blurb || ''));
    const grid = h('div', { class: 'l2grid' }); const taken = mk.stalls || [];
    if (!taken.length) grid.append(h('p', { class: 'note' }, 'No stalls open yet.'));
    for (const st of taken) { const live = S.liveStalls && S.liveStalls.has(+st.id);
      grid.append(h('button', { class: 'l2card', onclick: () => { const pos = FW.hooks.stallPos(mk, st); close(); UI.openStall({ type: 'stall', marketId: mk.id, slot: +st.slot, data: st, x: pos.x, z: pos.z }); } },
        h('b', null, st.title), h('small', null, (st.tagline || '') + (st.featured_name ? ' · ' + st.featured_name + ' ' + money(st.featured_price) : '')), h('small', null, (+st.product_count || 0) + ' products' + (live ? ' · 🟢 seller here' : '') + (+st.featured ? ' · ⭐ featured' : '')))); }
    box.append(grid); } };

UI.chooseLang = () => FW.modal(h('h3', null, '🌐 ' + FW.i18n.t('language')), h('div', { class: 'langs' }, Object.entries(FW.i18n.NAMES).map(([k, n]) => h('button', { class: FW.i18n.lang === k ? 'pri' : '', onclick: () => { FW.i18n.set(k); FW.closeModal(); } }, n))),
  h('small', { class: 'note' }, 'Menus and buttons change language. Chat stays as people write it.'));

/* nearest Farm World city to you (asks the browser once; the location is not sent to us or stored) */
UI.nearest = () => { if (!navigator.geolocation) return toast('Location is not available on this device.');
  navigator.geolocation.getCurrentPosition((p) => { const { latitude: la, longitude: lo } = p.coords; let best = null, bd = 1e9;
    for (const c of S.cities) { if (!+c.markets) continue; const d = Math.hypot(+c.lat - la, (+c.lng - lo) * Math.cos(la * Math.PI / 180)); if (d < bd) { bd = d; best = c; } }
    if (!best) return toast('No market found.'); const km = Math.round(bd * 111); toast('Nearest: ' + best.name + ' (about ' + km + ' km). Travelling…', 4000); if (UI.closeMap) UI.closeMap(); FW.hooks.travel(best.slug); },
  () => toast('Location permission was not given.'), { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 }); };

/* first visit: a gentle fly-in and three tips, once */
UI.tour = () => { let seen = false; try { seen = localStorage.getItem('fw.tour') === '1'; } catch (_) {} if (seen || /[?&]notour\b/.test(location.search)) return;
  const cam = FW.cam, d0 = cam.dist, p0 = cam.pitch; cam.dist = 60; cam.pitch = 1.0; const t0 = performance.now();
  (function fly() { const k = Math.min(1, (performance.now() - t0) / 2600), e = 1 - Math.pow(1 - k, 3); cam.dist = 60 + (d0 - 60) * e; cam.pitch = 1.0 + (p0 - 1.0) * e; if (k < 1) requestAnimationFrame(fly); })();
  const steps = [['👋 Welcome to ' + S.city.name, 'This is an African market town in 3D, laid out from map data where it is available. Walk with WASD, the joystick, or tap the ground.'], ['🏪 Shop at a stall', 'Walk up to a stall and tap it. Ask the seller, make an offer, or add to cart. Payment is held in escrow until delivery.'], ['🔎 Find anything', 'Use Find produce to compare prices, and Map to travel to any of the 36 states + FCT or across Africa.']];
  const box = $('tour'); let i = 0; const show = () => { box.textContent = ''; const [tt, tx] = steps[i]; box.append(h('b', null, tt), h('p', null, tx), h('div', { class: 'row2' }, h('small', { class: 'note' }, (i + 1) + ' / ' + steps.length), h('button', { onclick: done }, 'Skip'), h('button', { class: 'pri', onclick: () => { if (++i >= steps.length) done(); else show(); } }, i === steps.length - 1 ? 'Start' : 'Next'))); };
  const done = () => { box.hidden = true; try { localStorage.setItem('fw.tour', '1'); } catch (_) {} }; setTimeout(() => { box.hidden = false; show(); }, 2800); };

/* seller insights: 14 days of visits, chats, offers and paid sales */
UI.insightsTab = (data) => { const wrap = h('div', null, h('p', null, 'Loading…'));
  api(FW.API + '?action=insights').then((r) => { wrap.textContent = ''; const days = []; for (let k = 13; k >= 0; k--) { const d = new Date(Date.now() - k * 864e5); days.push(d.toISOString().slice(0, 10)); }
    const sum = (key) => days.map((d) => r.days.filter((x) => x.day === d).reduce((a, x) => a + +x[key], 0)), sales = days.map((d) => +((r.sales.find((x) => x.day === d) || {}).orders || 0)), rev = r.sales.reduce((a, x) => a + +x.revenue, 0);
    const chart = (label, vals, col) => { const c = document.createElement('canvas'); c.width = 340; c.height = 70; c.className = 'spark'; const g = c.getContext('2d'), mx = Math.max(1, ...vals); g.fillStyle = col;
      vals.forEach((v, i) => { const hh = (v / mx) * 52; g.fillRect(4 + i * 24, 60 - hh, 18, Math.max(1, hh)); }); g.fillStyle = '#9bb8a6'; g.font = '11px system-ui'; g.fillText(days[0].slice(5) + ' → ' + days[13].slice(5), 4, 69);
      return h('div', { class: 'ins' }, h('div', { class: 'row2' }, h('b', null, label), h('span', null, vals.reduce((a, b) => a + b, 0) + ' in 14 days')), c); };
    wrap.append(chart('👁 Stall visits', sum('visits'), '#22c55e'), chart('💬 Private chats', sum('chats'), '#60a5fa'), chart('🤝 Offers received', sum('offers'), '#facc15'), chart('🛒 Paid orders', sales, '#f97316'),
      h('p', null, 'Paid sales in 14 days: ', h('b', { class: 'price' }, money(rev))), h('p', { class: 'note' }, 'Counts only real activity: visits are stall panels opened, chats are private messages to you, offers come from "Make an offer". Ad results are under 📢 Ads.')); })
    .catch((e) => { wrap.textContent = e.message; });
  return wrap; };
})();
