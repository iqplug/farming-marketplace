/* UI: stall/shop pages, product search + navigation, seller tools (shop editor, billboards), Africa map, minimap, chat, activity feed. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, $ = FW.$, h = FW.h, T = FW.tex, api = FW.api, money = FW.money, toast = FW.toast;
const UI = (FW.ui = {});

/* ───────────── account + avatar ───────────── */
UI.renderAccount = () => {
  const b = $('bAccount'), t = FW.i18n ? FW.i18n.t : (k) => k; b.textContent = S.user ? '👤 ' + S.user.name.split(' ')[0] : t('signin');
  b.onclick = S.user ? UI.accountMenu : () => UI.openLogin();
  $('bShop').style.display = FW.isSeller() ? '' : 'none'; b.classList.toggle('pri', !S.user);
  $('chatIn').placeholder = S.user ? t('say') : t('signinChat');
};
UI.accountMenu = () => FW.modal(h('h3', null, S.user.name), h('div', { class: 'sub' }, S.user.role), h('button', { onclick: () => { FW.closeModal(); UI.openShop(); } }, FW.isSeller() ? '🏪 My shop & ads' : '🏪 Become a seller'),
  h('button', { onclick: async () => { FW.closeModal(); S.pause = true; while (S.busy) await new Promise((r) => setTimeout(r, 50)); try { try { await api(FW.AUTH, { action: 'logout' }); } catch (_) {} await FW.hooks.refreshSession(); toast('Signed out'); } finally { S.pause = false; } } }, 'Sign out'));
UI.openLogin = (msg) => {
  const em = h('input', { type: 'email', placeholder: 'Email', autocomplete: 'username' }), pw = h('input', { type: 'password', placeholder: 'Password', autocomplete: 'current-password' }), err = h('div', { class: 'err' }, typeof msg === 'string' ? msg : '');
  const go = h('button', { class: 'pri', onclick: async () => { go.disabled = true; S.pause = true; while (S.busy) await new Promise((r) => setTimeout(r, 50));
    try { const r = await api(FW.AUTH, { action: 'login', email: em.value.trim(), password: pw.value });
      if (r && r.need_code) { S.pause = false; UI.openLoginCode(r.sent_to); return; }
      await FW.hooks.refreshSession(); FW.closeModal(); toast('Welcome, ' + S.user.name.split(' ')[0]); } catch (e) { err.textContent = e.message; go.disabled = false; } finally { S.pause = false; } } }, 'Sign in');
  pw.addEventListener('keydown', (e) => { if (e.key === 'Enter') go.click(); });
  FW.modal(h('h3', null, 'Sign in'), em, pw, err, go, h('small', null, 'New here? ', h('a', { href: FW.BASE + '?tab=register' }, 'Create an account'), ' then come back.'));
  setTimeout(() => em.focus(), 50);
};
// Second sign-in step for accounts with sign-in codes on (v11.3)
UI.openLoginCode = (sentTo) => {
  const code = h('input', { type: 'text', inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '6', placeholder: '6-digit code', 'aria-label': '6-digit code' });
  const err = h('div', { class: 'err' }), note = h('small', null, 'We sent a code to ' + sentTo + '.');
  const go = h('button', { class: 'pri', onclick: async () => { go.disabled = true; S.pause = true; while (S.busy) await new Promise((r) => setTimeout(r, 50));
    try { await api(FW.AUTH, { action: 'login_code', code: code.value.replace(/\D/g, '') }); await FW.hooks.refreshSession(); FW.closeModal(); toast('Welcome, ' + S.user.name.split(' ')[0]); }
    catch (e) { err.textContent = e.message; go.disabled = false; } finally { S.pause = false; } } }, 'Sign in');
  const again = (channel) => async () => { err.textContent = ''; try { const r = await api(FW.AUTH, { action: 'login_code_resend', channel }); note.textContent = r.message; } catch (e) { err.textContent = e.message; } };
  code.addEventListener('keydown', (e) => { if (e.key === 'Enter') go.click(); });
  FW.modal(h('h3', null, 'Enter your code'), note, code, err, go, h('button', { onclick: again('sms') }, 'Text me a new code'), h('button', { onclick: again('email') }, 'Email me a code instead'));
  setTimeout(() => code.focus(), 50);
};
UI.openAvatar = () => {
  const a = Object.assign({}, S.avatar), A = FW.avatar;
  // v14.9: the body (man / woman) is chosen here and saved inside the hat number; a.hat below is the headwear only.
  a.g = A.body(a.hat, a.outfit) === 'woman' ? 1 : 0; a.hat = A.hatStyle(a.hat);
  const full = () => Object.assign({}, a, { hat: A.withBody(a.hat, a.g ? 'woman' : 'man') });
  const row = (lbl, n, key, fmt) => { const d = h('div', { class: 'opts' }, h('span', null, lbl)); for (let i = 0; i < n; i++) d.append(h('button', { class: a[key] === i ? 'on' : '', onclick: (e) => { a[key] = i; [...d.querySelectorAll('button')].forEach((b, j) => b.classList.toggle('on', j === i)); FW.hooks.previewAvatar(full()); } }, fmt(i))); return d; };
  FW.modal(h('h3', null, 'Your avatar'), row('Body', 2, 'g', (i) => A.BODY[i]), row('Skin', 6, 'skin', (i) => h('i', { style: { background: '#' + A.SKIN[i].toString(16).padStart(6, '0') }, class: 'sw' })), row('Outfit', 8, 'outfit', (i) => h('i', { style: { background: '#' + A.OUTFIT[i].toString(16).padStart(6, '0') }, class: 'sw' })),
    row('Headwear', 4, 'hat', (i) => ['None', 'Cap', 'Farm hat', 'Wrap'][i]),
    h('button', { class: 'pri', onclick: async () => { const f = full(); delete f.g; if (!S.user) { S.avatar = f; FW.hooks.rebuildMe(); FW.closeModal(); toast('Sign in to save your avatar'); return; } try { const r = await api(FW.API, { action: 'avatar_save', skin: f.skin, outfit: f.outfit, hat: f.hat }); S.avatar = r.avatar; FW.hooks.rebuildMe(); FW.closeModal(); } catch (e) { toast(e.message); } } }, 'Save'));
  FW.hooks.previewAvatar(full());
};

/* ───────────── stalls ───────────── */
const mkOf = (id) => S.city.markets.find((m) => m.id == id) || (S.city.grand && S.city.grand.id == id ? S.city.grand : undefined);   // v15.18: the Grand Market too
UI.addToCart = async (p, qty) => { if (!S.user) return UI.openLogin('Sign in to add items to your cart.');
  try { const r = await api(FW.MKT, { action: 'cart_add', product_id: p.id, qty }); if (r.cart) UI.setCart(r.cart.count); toast('Added to cart ✓'); if (FW.track) FW.track('add_to_cart', p.id); FW.sky.pop(); } catch (e) { if (e.status === 401) UI.openLogin(); else toast(e.message, 4000); } };
UI.setCart = (n) => { S.cart = n || 0; $('cartN').textContent = S.cart ? S.cart : ''; };
UI.refreshCart = async () => { if (!S.user) return UI.setCart(0); try { const r = await api(FW.MKT, { action: 'cart' }); if (r.cart) UI.setCart(r.cart.count); } catch (_) {} };

UI.productRow = (p, withCart = true) => {
  const q = h('input', { type: 'number', min: 1, value: Math.max(1, +p.moq || 1), 'aria-label': 'Quantity' }), img = h('div', { class: 'ph' }, '🌿');
  if (p.image_path) { img.textContent = ''; img.style.backgroundImage = 'url("' + FW.siteImg(p.image_path) + '")'; }
  return h('div', { class: 'prod' }, img, h('div', null, h('b', null, p.name), h('div', null, h('span', { class: 'price' }, money(p.price)), ' / ' + p.unit),
    h('small', null, 'Min order ' + p.moq + ' ' + p.unit + (+p.stock > 0 ? ' · ' + p.stock + ' in stock' : '')),
    withCart ? h('div', { class: 'row' }, q, h('button', { class: 'pri', onclick: () => UI.addToCart(p, q.value) }, 'Add to cart'), FW.v13 && FW.v13.shared ? h('button', { title: 'Add to the shared cart', onclick: () => FW.v13.shareAdd(p, q.value) }, '👥 Shared') : null, h('button', { title: 'Make an offer', onclick: () => UI.offer(p) }, '🤝')) : null));
};
UI.openStall = async (pick) => {
  const mk = mkOf(pick.marketId), d = pick.data;
  if (!d) {
    const title = h('input', { maxlength: 60, placeholder: 'Shop name (optional)' });
    FW.openSide(h('h3', null, 'Open stall'), h('div', { class: 'sub' }, (mk ? mk.name : '') + ' · stall ' + (pick.slot + 1)),
      FW.isSeller() ? h('div', null, h('p', null, 'List your produce here. You need at least one active product in the marketplace. After opening, you can brand your shop with a name, tagline, colours, a banner and billboards.'),
        h('p', null, 'No product yet? ', h('a', { href: '/dashboard#products', target: '_blank', rel: 'noopener' }, 'List a product'), ' in your dashboard. IQP staff approve it, then come back and claim the stall.'), title, ' ',
        h('button', { class: 'pri', onclick: async () => { try { await api(FW.API, { action: 'stall_claim', market_id: pick.marketId, slot: pick.slot, title: title.value }); toast('Stall opened! Customise it in 🏪 My shop.'); await FW.hooks.reload(); } catch (e) { toast(e.message, 4500); } } }, 'Claim this stall'))
      : h('p', null, 'Registered sellers can open a stall here to sell real produce. ', S.user ? 'Your account is a buyer account.' : '', ' ', h('a', { href: FW.BASE + '?tab=register' }, 'Register as a seller')));
    return;
  }
  FW.openSide(h('h3', null, d.title), h('div', { class: 'sub' }, 'Loading…'));
  if (FW.track) FW.track('stall_open', d.id);
  try {
    const r = await api(FW.API + '?action=stall&id=' + d.id), st = r.stall, list = h('div'), mine = S.user && +S.user.id === +st.seller_id; UI.curStall = st.id;
    if (!st.products.length) list.append(h('p', null, 'No products listed right now.'));
    for (const p of (FW.v13 && FW.v13.seasonFirst ? FW.v13.seasonFirst(st.products) : st.products)) list.append(UI.productRow(p));
    const feat = st.products.find((p) => d.featured_name && p.name === d.featured_name);
    const hero = h('div', { class: 'hero', style: { backgroundColor: T.themeColor(+st.theme) } }, h('h3', null, st.title));
    if (st.banner_path) hero.style.backgroundImage = 'url("' + FW.siteImg(st.banner_path) + '")'; else hero.style.backgroundImage = 'url("' + T.fabric(+st.theme, [1, 1]).image.toDataURL() + '")';
    const link = location.origin + location.pathname + '#' + S.city.slug + '/s' + st.id, first = st.seller_name.split(' ')[0];
    list.className = 'grid';
    FW.openSide(hero, st.tagline ? h('div', { class: 'tag' }, st.tagline) : null,
      h('div', { class: 'seller' }, h('div', { class: 'av' }, first.charAt(0).toUpperCase()), h('div', null, h('b', null, first), +st.verified ? h('span', { class: 'badge' }, '✓ verified') : null,
        h('small', null, (mk ? mk.name : '') + ' · ' + st.visits + ' visit' + (+st.visits === 1 ? '' : 's') + ' · ' + st.products.length + ' product' + (st.products.length === 1 ? '' : 's')))),
      S.liveStalls.has(+st.id) ? h('div', { class: 'live' }, '🟢 ' + first + ' is in the market now') : null,
      h('div', { class: 'actions' }, mine ? null : h('button', { class: 'pri', onclick: () => UI.openDm(+st.seller_id, first, st.id) }, '💬 Ask seller'), h('button', { onclick: () => { UI.setGoto({ x: pick.x, z: pick.z, label: st.title }); FW.closeSide(); } }, '📍 Directions'), h('a', { class: 'btn', href: '/farm/' + (+st.seller_id), target: '_blank', rel: 'noopener' }, '🎬 Farm journey'),
        h('button', { onclick: () => UI.qrCard(st, link) }, '🔳 QR'),
        h('button', { onclick: () => { (navigator.share ? navigator.share({ title: st.title, text: st.title + ' on IQP Farm World', url: link }) : navigator.clipboard ? navigator.clipboard.writeText(link).then(() => toast('Link copied')) : Promise.reject()).catch(() => prompt('Copy this link', link)); } }, '🔗 Share'),
        mine ? h('button', { onclick: () => UI.openShop(st.id) }, '✏️ Edit') : null,
        mine || FW.isAdmin() ? h('button', { onclick: async () => { if (!confirm('Release this stall?')) return; try { await api(FW.API, { action: 'stall_release', stall_id: st.id }); FW.closeSide(); await FW.hooks.reload(); } catch (e) { toast(e.message); } } }, 'Release') : null),
      feat ? h('div', { class: 'feat' }, h('small', null, '⭐ Featured'), UI.productRow(feat)) : null, h('h4', null, 'Products'), list,
      h('p', null, h('a', { href: FW.BASE + '?tab=cart' }, 'Go to cart & checkout →')));
  } catch (e) { FW.openSide(h('h3', null, d.title), h('p', null, e.message)); }
};

/* printable QR card for a stall: sellers stick it on their physical stall; scanning opens the stall in Farm World */
UI.qrCard = async (st, link) => {
  if (!window.qrcode) await new Promise((ok, bad) => { const sc = document.createElement('script'); sc.src = FW.BASE + 'world/vendor/qrcode.min.js'; sc.onload = ok; sc.onerror = bad; document.head.append(sc); }).catch(() => null);
  if (!window.qrcode) return toast('QR could not load.');
  const q = window.qrcode(0, 'M'); q.addData(link); q.make(); const n = q.getModuleCount(), px = 8, pad = 4, size = (n + pad * 2) * px;
  const c = document.createElement('canvas'); c.width = size + 80; c.height = size + 230; const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
  g.fillStyle = T.themeColor(+st.theme); g.fillRect(0, 0, c.width, 120); g.fillStyle = '#fff'; g.font = '800 40px system-ui'; g.textAlign = 'center'; g.fillText(st.title.slice(0, 22), c.width / 2, 62); g.font = '24px system-ui'; g.fillText('Visit my stall in IQP Farm World', c.width / 2, 100);
  g.fillStyle = '#000'; for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (q.isDark(y, x)) g.fillRect(40 + (x + pad) * px, 130 + (y + pad) * px, px, px);
  g.fillStyle = '#14532d'; g.font = '600 22px system-ui'; g.fillText('Scan to browse, chat and pay safely (escrow)', c.width / 2, size + 175); g.fillStyle = '#555'; g.font = '18px system-ui'; g.fillText(link.replace(/^https?:\/\//, '').slice(0, 48), c.width / 2, size + 205);
  const url = c.toDataURL('image/png');
  FW.modal(h('h3', null, '🔳 QR card'), h('img', { src: url, alt: 'QR card for ' + st.title, style: { width: '100%', borderRadius: '10px' } }), h('a', { href: url, download: 'stall-' + st.id + '-qr.png', class: 'btn' }, h('button', { class: 'pri', style: { width: '100%' } }, 'Download PNG to print')), h('button', { onclick: FW.closeModal }, 'Close'));
};
UI.offer = (p) => { if (!S.user) return UI.openLogin('Sign in to make an offer.');
  const qty = h('input', { type: 'number', min: 1, value: Math.max(1, +p.moq || 1) }), price = h('input', { type: 'number', min: 1, step: 50, value: Math.round(+p.price * 0.9) }), note = h('input', { maxlength: 300, placeholder: 'Delivery date, area, quality… (optional)' });
  FW.modal(h('h3', null, '🤝 Make an offer'), h('div', { class: 'sub' }, p.name + ' · listed at ' + money(p.price) + ' / ' + p.unit), h('label', null, 'Quantity (' + p.unit + ')', qty), h('label', null, 'Your price per ' + p.unit + ' (₦)', price), h('label', null, 'Note', note),
    h('button', { class: 'pri', onclick: async () => { try { const r = await api(FW.API, { action: 'offer', product_id: p.id, qty: qty.value, price: price.value, note: note.value, stall_id: UI.curStall || '' }); FW.closeModal(); toast(r.message, 6000); } catch (e) { toast(e.message, 5000); } } }, 'Send offer'),
    h('small', { class: 'note' }, 'The seller replies with a quote. If you accept it, you pay through IQP checkout with escrow.')); };

/* ───────────── billboards ───────────── */
UI.openBoard = (pick) => {
  const d = pick.data, mk = mkOf(pick.marketId), stall = d && mk && mk.stalls.find((s) => +s.seller_id === +d.seller_id);
  if (d && pick.fromClick) api(FW.API, { action: 'ad_event', kind: 'click', id: d.id }).catch(() => {});
  if (!d) return FW.openSide(h('h3', null, 'Billboard space'), h('div', { class: 'sub' }, (mk ? mk.name : '') + ' · board ' + (pick.slot + 1)), h('p', null, 'Sellers with a stall in this market can book this billboard for up to 14 days: headline, short text, optional image and a link to one of their products. Counts of views and clicks are shown to the advertiser.'),
    FW.isSeller() ? h('button', { class: 'pri', onclick: () => UI.openShop(null, 'ads', { market: pick.marketId, slot: pick.slot }) }, '📢 Book this billboard') : h('p', null, 'Open a stall first, then advertise.'));
  FW.openSide(h('h3', null, d.headline), d.body ? h('p', null, d.body) : null, h('div', { class: 'sub' }, 'Advertisement by ' + d.seller_name.split(' ')[0] + ' · ' + (mk ? mk.name : '')),
    stall ? h('button', { class: 'pri', onclick: () => { UI.setGoto({ x: stall.x, z: stall.z, label: stall.title }); UI.openStall({ type: 'stall', marketId: mk.id, slot: +stall.slot, data: stall, x: stall.x, z: stall.z }); } }, 'Visit their stall →') : null);
};

/* ───────────── landmark info ───────────── */
UI.openLandmark = (pick) => FW.openSide(h('h3', null, pick.data.name), h('div', { class: 'sub' }, 'Landmark · ' + S.city.name + ', ' + S.city.country),
  pick.data.blurb ? h('p', null, pick.data.blurb) : null, h('p', { class: 'note' }, 'Landmarks are real places used for orientation only. The 3D model is a stylised stand-in, not an architectural replica, and the place is not affiliated with IQP Farms.'));

/* ───────────── product search + waypoint ───────────── */
UI.setGoto = (g) => { S.goto = Object.assign({ at: performance.now(), auto: false }, g); FW.hooks.gotoChanged(); toast('📍 ' + (g.label || 'Destination') + ' marked. Follow the beam, or use Auto-walk.'); };
UI.openSearch = () => {
  const q = h('input', { type: 'search', placeholder: 'e.g. tomatoes, yam, maize…', 'aria-label': 'Search produce' }), out = h('div', null, h('small', null, 'Search products at stalls in ' + S.city.name + '. Cheapest first.'));
  let t; const run = async () => { const v = q.value.trim(); if (v.length < 2) { out.textContent = ''; return; } try { const r = await api(FW.API + '?action=search&city_id=' + S.city.id + '&q=' + encodeURIComponent(v)); out.textContent = '';
    if (!r.results.length) out.append(h('p', null, 'No stalls in ' + S.city.name + ' list "' + v + '" yet.'));
    else { const by = new Map(); for (const x of r.results) { const k = x.name.toLowerCase() + '|' + x.unit; if (!by.has(k)) by.set(k, []); by.get(k).push(+x.price); }
      const cmp = [...by].filter(([, a]) => a.length > 1).slice(0, 4); if (cmp.length) out.append(h('div', { class: 'compare' }, h('b', null, '📊 Price compare'), cmp.map(([k, a]) => h('div', null, k.split('|')[0].replace(/^./, (c) => c.toUpperCase()) + ' · ' + money(Math.min(...a)) + ' – ' + money(Math.max(...a)) + ' / ' + k.split('|')[1] + ' across ' + a.length + ' stalls')))); }
    for (const x of r.results) { const mk = mkOf(x.market_id), st = mk && mk.stalls.find((s) => +s.id === +x.stall_id), pos = st && FW.hooks.stallPos(mk, st);
      const spon = () => { if (+x.sponsored) api(FW.API, { action: 'ad_event', kind: 'pclick', id: x.sponsored }).catch(() => {}); };
      out.append(h('div', { class: 'prod' + (+x.sponsored ? ' sponsored' : '') }, h('div', { class: 'ph', style: x.image_path ? { backgroundImage: 'url("' + FW.siteImg(x.image_path) + '")' } : {} }, x.image_path ? '' : '🌿'), h('div', null, +x.sponsored ? h('span', { class: 'badge spon' }, 'Sponsored') : null, h('b', null, x.name), h('div', null, h('span', { class: 'price' }, money(x.price)), ' / ' + x.unit), h('small', null, x.stall + ' · ' + x.market),
        h('div', { class: 'row' }, pos ? h('button', { onclick: () => { spon(); UI.setGoto({ x: pos.x, z: pos.z + 4, label: x.stall, auto: true }); S.goto.auto = true; } }, '🚶 Walk me there') : null, st ? h('button', { onclick: () => spon() || UI.openStall({ type: 'stall', marketId: mk.id, slot: +st.slot, data: st, x: pos.x, z: pos.z }) }, 'Open stall') : null)))); } } catch (e) { out.textContent = e.message; } };
  q.addEventListener('input', () => { clearTimeout(t); t = setTimeout(run, 280); });
  FW.openSide(h('h3', null, '🔎 Find produce'), q, out); setTimeout(() => q.focus(), 50);
};
UI.openPrices = async () => {
  FW.openSide(h('h3', null, 'Price board'), h('div', null, 'Loading…'));
  try { const r = await api(FW.PRICES + '?action=latest'), rows = Array.isArray(r.data) ? r.data : [];
    FW.openSide(h('h3', null, 'Price board'), h('div', { class: 'sub' }, 'Reference prices entered by IQP admins, not live per-market data.'),
      rows.length ? h('div', null, rows.slice(0, 40).map((x) => h('div', { class: 'prod', style: { gridTemplateColumns: '1fr auto' } }, h('span', null, x.crop || '—'), h('b', null, x.price != null ? money(x.price) : '—')))) : h('p', null, 'No price entries yet.'));
  } catch (e) { FW.openSide(h('h3', null, 'Price board'), h('p', null, e.message)); }
};

/* ───────────── seller tools: my shop + ads ───────────── */
UI.openShop = async (stallId, tab, preset) => {
  if (!S.user) return UI.openLogin('Sign in to manage your shop.');
  if (!FW.isSeller()) return FW.openSide(h('h3', null, 'Become a seller'), h('p', null, 'Your account is a buyer account. Register as a farmer or seller to open stalls and advertise.'), h('a', { href: FW.BASE + '?tab=register' }, 'Register as a seller →'));
  FW.openSide(h('h3', null, '🏪 My shop'), h('div', null, 'Loading…'));
  let data; try { data = await api(FW.API + '?action=my_shop'); } catch (e) { return FW.openSide(h('h3', null, 'My shop'), h('p', null, e.message)); }
  const tabs = h('div', { class: 'tabs' }), body = h('div'); let cur = tab || 'shop';
  const draw = () => { tabs.textContent = ''; for (const [k, l] of [['shop', '🏪 Shop'], ['ads', '📢 Ads'], ['insights', '📈 Insights']]) tabs.append(h('button', { class: cur === k ? 'on' : '', onclick: () => { cur = k; draw(); } }, l)); body.textContent = ''; body.append(cur === 'shop' ? shopTab(data, stallId, () => UI.openShop(stallId, 'shop')) : cur === 'ads' ? adsTab(data, preset, () => UI.openShop(stallId, 'ads')) : UI.insightsTab(data)); };
  FW.openSide(h('h3', null, '🏪 My shop'), tabs, body); draw();
};
function shopTab(data, stallId, refresh) {
  if (!data.stalls.length) return h('div', null, h('p', null, 'You have no stalls yet. Walk to an "Open stall" in any market and claim it.'));
  const st = data.stalls.find((s) => +s.id === +stallId) || data.stalls[0], sel = h('select', { onchange: () => UI.openShop(+sel.value, 'shop') }, data.stalls.map((s) => h('option', { value: s.id, selected: +s.id === +st.id }, s.title + ' · ' + s.market + ', ' + s.city)));
  let theme = +st.theme; const title = h('input', { maxlength: 60, value: st.title }), tag = h('input', { maxlength: 100, value: st.tagline || '', placeholder: 'A short line shoppers see, e.g. "Fresh from Oyo farms"' });
  const feat = h('select', null, h('option', { value: 0 }, '— none —'), data.products.map((p) => h('option', { value: p.id, selected: +p.id === +st.featured_product_id }, p.name + ' · ' + money(p.price))));
  const sw = h('div', { class: 'swatches' }); const drawSw = () => { sw.textContent = ''; for (let i = 0; i < 12; i++) sw.append(h('button', { class: 'swb' + (i === theme ? ' on' : ''), title: 'Fabric ' + (i + 1), style: { backgroundImage: 'url(' + T.fabric(i, [1, 1]).image.toDataURL() + ')' }, onclick: () => { theme = i; drawSw(); } })); }; drawSw();
  const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp' }), status = { none: 'No banner (a fabric banner is generated)', pending: '⏳ Awaiting admin approval (only you can see it yet)', approved: '✓ Approved and live', rejected: '✗ Rejected: upload a different image' }[st.banner_status] || '';
  return h('div', null, sel, h('label', null, 'Shop name', title), h('label', null, 'Tagline', tag), h('label', null, 'Fabric & colour'), sw, h('label', null, 'Featured product (shown on your counter)', feat),
    h('button', { class: 'pri', onclick: async () => { try { await api(FW.API, { action: 'stall_update', stall_id: st.id, title: title.value, tagline: tag.value, theme, featured_product_id: feat.value }); toast('Saved ✓'); await FW.hooks.reload(); UI.openShop(st.id, 'shop'); } catch (e) { toast(e.message, 4500); } } }, 'Save shop'),
    h('hr'), h('label', null, 'Back-wall banner (3:1, JPG/PNG/WebP up to 4 MB)'), h('small', null, status), file,
    h('div', { class: 'row2' }, h('button', { onclick: async () => { if (!file.files[0]) return toast('Choose an image first.'); try { const r = await api(FW.API, { action: 'banner_set', stall_id: st.id, image: file.files[0] }); toast(r.banner_status === 'approved' ? 'Banner live ✓' : 'Banner sent for approval ✓'); await FW.hooks.reload(); refresh(); } catch (e) { toast(e.message, 4500); } } }, 'Upload banner'),
      st.banner_path ? h('button', { onclick: async () => { try { await api(FW.API, { action: 'banner_clear', stall_id: st.id }); await FW.hooks.reload(); refresh(); } catch (e) { toast(e.message); } } }, 'Remove banner') : null),
    h('p', { class: 'note' }, '👁 ' + st.visits + ' visit' + (+st.visits === 1 ? '' : 's') + ' to this stall. Images are re-encoded for safety and checked by an admin before others see them.'));
}
/* ───────────── payments (wallet, Paystack, Flutterwave via their hosted pages) ───────────── */
FW.PAY = FW.BASE + 'api/pay.php';
UI.pay = async (purpose, targetId, gateway, extra = {}) => {
  try { const r = await api(FW.PAY, Object.assign({ action: 'start', purpose, target_id: targetId, gateway, return_to: location.pathname + '#' + (S.city ? S.city.slug : '') }, extra));
    if (r.redirect) { toast('Opening ' + (gateway === 'paystack' ? 'Paystack' : 'Flutterwave') + '…'); location.href = r.redirect; return r; }
    toast(r.message || 'Paid ✓', 6000); FW.sky.pop(); return r; } catch (e) { toast(e.message, 5000); throw e; }
};
const payButtons = (purpose, id, amount, after, extra) => h('div', { class: 'paybox' }, h('div', null, 'Pay ', h('b', { class: 'price' }, money(amount)), ' with'),
  h('div', { class: 'row2' }, ['wallet', 'paystack', 'flutterwave'].map((g) => h('button', { class: g === 'wallet' ? 'pri' : '', onclick: async () => { try { const r = await UI.pay(purpose, id, g, extra); if (r && r.paid && after) after(); } catch (_) {} } }, { wallet: '👛 Wallet', paystack: '💳 Paystack', flutterwave: '🦋 Flutterwave' }[g]))));
const STATUS = { pending_payment: ['⏳', 'Waiting for payment'], review: ['🕵', 'Paid · awaiting admin approval'], live: ['🟢', 'Live'], ended: ['⚪', 'Ended'], cancelled: ['⚪', 'Cancelled'], expired: ['⚪', 'Hold expired'] };
const stat = (st) => { const v = STATUS[st] || ['', st]; return h('span', { class: 'badge s-' + st }, v[0] + ' ' + v[1]); };

function adsTab(data, preset, refresh) {
  const here = (S.city.markets || []).filter((m) => data.stalls.some((s) => +s.market_id === +m.id)), wrap = h('div'), vat = +data.vat_percent || 0;
  const rate = (pl, tier = 'standard') => (data.rates || []).find((r) => r.placement === pl && r.tier === tier);
  const placeholder = (data.rates || []).some((r) => +r.is_placeholder);
  // wallet
  const amt = h('input', { type: 'number', min: 100, step: 100, value: 2000, style: { width: '110px' } });
  wrap.append(h('div', { class: 'card wallet' }, h('div', { class: 'row2' }, h('b', null, '👛 Wallet ' + money(data.wallet || 0)), h('small', { class: 'note' }, 'Refunds for ads that are not approved land here.')),
    h('div', { class: 'row2' }, 'Top up ', amt, h('button', { onclick: () => UI.pay('wallet_topup', 0, 'paystack', { amount: amt.value }).catch(() => {}) }, '💳 Paystack'), h('button', { onclick: () => UI.pay('wallet_topup', 0, 'flutterwave', { amount: amt.value }).catch(() => {}) }, '🦋 Flutterwave'))));
  // rate card
  wrap.append(h('h4', null, 'Prices'), h('div', { class: 'rates' }, (data.rates || []).filter((r) => +r.active).map((r) => h('div', { class: 'rate' }, h('span', null, r.label), h('b', null, money(r.price_per_day) + '/day')))),
    h('p', { class: 'note' }, (vat ? 'VAT ' + vat + '% is added. ' : '') + 'Billboards: you pay, an admin approves the ad, then it runs for the booked days from approval. Not approved = full refund to your wallet. Unpaid bookings are held for ' + (data.hold_minutes || 30) + ' minutes.' + (placeholder ? ' Prices shown are provisional and may change before launch.' : '')));
  // your ads
  if (data.boards.length || (data.promos || []).length) {
    wrap.append(h('h4', null, 'Your ads'));
    for (const b of data.boards) wrap.append(h('div', { class: 'card' }, h('div', { class: 'row2' }, h('b', null, '📢 ' + b.headline), stat(b.status)),
      h('div', { class: 'sub' }, b.market + ' · board ' + (+b.slot + 1) + (b.status === 'live' ? ' · ends ' + b.ends_at.slice(0, 10) : ' · ' + b.days + ' days') + (+b.price_total ? ' · ' + money(b.price_total) : ' · free')),
      b.status === 'live' || b.status === 'ended' ? h('div', null, '👁 ' + b.impressions + ' · 👆 ' + b.clicks + (+b.impressions ? ' · CTR ' + (100 * b.clicks / b.impressions).toFixed(1) + '%' : '') + ' · 🛒 ' + (b.orders_7d || 0) + ' order' + (+b.orders_7d === 1 ? '' : 's') + ' within 7 days of a click') : null,
      b.image_status === 'pending' ? h('small', null, '⏳ Image awaiting approval') : b.image_status === 'rejected' ? h('small', null, '✗ Image rejected') : null,
      b.status === 'pending_payment' ? payButtons('ad_board', b.id, b.price_total, refresh) : null,
      h('div', { class: 'row2' }, h('button', { onclick: async () => { if (!confirm(b.status === 'review' ? 'Cancel and get a full refund to your wallet?' : b.status === 'live' && +b.price_total ? 'End this billboard now? Paid days already running are not refunded.' : 'Remove this billboard?')) return; try { await api(FW.API, { action: 'board_cancel', id: b.id }); await FW.hooks.reload(); refresh(); } catch (e) { toast(e.message); } } }, b.status === 'review' ? 'Cancel & refund' : b.status === 'pending_payment' ? 'Cancel' : 'End now'))));
    for (const p of data.promos || []) wrap.append(h('div', { class: 'card' }, h('div', { class: 'row2' }, h('b', null, (p.kind === 'featured' ? '⭐ Featured stall · ' + p.stall : '🔎 Sponsored · ' + (p.product || ''))), stat(p.status)),
      h('div', { class: 'sub' }, p.days + ' days · ' + money(p.price_total) + (p.ends_at ? ' · ends ' + p.ends_at.slice(0, 10) : '')),
      p.status !== 'pending_payment' ? h('div', null, '👁 ' + p.impressions + ' · 👆 ' + p.clicks + ' · 🛒 ' + (p.orders_7d || 0) + ' orders within 7 days of a click') : payButtons('ad_promo', p.id, p.price_total, refresh),
      p.status === 'pending_payment' ? h('button', { onclick: async () => { try { await api(FW.API, { action: 'promo_cancel', id: p.id }); refresh(); } catch (e) { toast(e.message); } } }, 'Cancel') : null));
  }
  if (!here.length) { wrap.append(h('p', null, 'You have no stall in ' + S.city.name + '. Travel to the city where your stall is to advertise there.')); return wrap; }
  // book a billboard
  let mId = preset && preset.market ? +preset.market : +here[0].id, slot = preset && preset.slot != null ? +preset.slot : 0, theme = 0;
  const quoteEl = h('div', { class: 'quote' }), prime = data.prime_slots || [1, 2];
  const msel = h('select', { onchange: () => { mId = +msel.value; drawSlots(); } }, here.map((m) => h('option', { value: m.id, selected: +m.id === mId }, m.name))), slots = h('div', { class: 'slots' });
  const hl = h('input', { maxlength: 70, placeholder: 'Headline, e.g. "Fresh tomatoes, 20 kg crates"' }), body = h('input', { maxlength: 140, placeholder: 'One line of detail (optional)' }), days = h('input', { type: 'number', min: 1, max: 14, value: 7, oninput: () => quote() });
  const quote = () => { const t = prime.includes(slot) ? 'prime' : 'standard', r = rate('billboard', t), d = Math.max(1, Math.min(14, +days.value || 1)); if (!r) { quoteEl.textContent = ''; return; } const sub = r.price_per_day * d, v = Math.round(sub * vat) / 100;
    quoteEl.textContent = (t === 'prime' ? 'Prime slot · ' : 'Standard slot · ') + money(r.price_per_day) + ' × ' + d + ' day' + (d === 1 ? '' : 's') + (vat ? ' + VAT ' + money(v) : '') + ' = ' + money(sub + v); };
  const drawSlots = () => { slots.textContent = ''; const mk = mkOf(mId); for (let i = 0; i < (mk.board_slots || 4); i++) { const b = (mk.boards || []).find((q) => +q.slot === i), mine = b && S.user && +b.seller_id === +S.user.id;
    slots.append(h('button', { class: (slot === i ? 'on ' : '') + (b ? 'busy' : ''), disabled: !!b, onclick: () => { slot = i; drawSlots(); } }, 'Board ' + (i + 1) + (prime.includes(i) ? ' ★' : '') + (b ? (mine ? ' (yours)' : ' (booked)') : ''))); } quote(); }; drawSlots();
  const prod = h('select', null, h('option', { value: 0 }, '— no product link —'), data.products.map((p) => h('option', { value: p.id }, p.name))), file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp' });
  const sw = h('div', { class: 'swatches' }); const drawSw = () => { sw.textContent = ''; for (let i = 0; i < 12; i++) sw.append(h('button', { class: 'swb' + (i === theme ? ' on' : ''), style: { backgroundImage: 'url(' + T.fabric(i, [1, 1]).image.toDataURL() + ')' }, onclick: () => { theme = i; drawSw(); } })); }; drawSw();
  const after = h('div');
  wrap.append(h('h4', null, 'Book a billboard'), h('label', null, 'Market', msel), slots, h('small', { class: 'note' }, '★ prime slots sit closest to the market gate.'), h('label', null, 'Headline', hl), h('label', null, 'Details', body), h('label', null, 'Background (used when there is no image)'), sw, h('label', null, 'Link to a product', prod), h('label', null, 'Image 16:9 (optional, approved by an admin first)', file), h('label', null, 'Days (1–14)', days), quoteEl,
    h('button', { class: 'pri', onclick: async () => { try { const r = await api(FW.API, { action: 'board_book', market_id: mId, slot, headline: hl.value, body: body.value, product_id: prod.value, theme, days: days.value, image: file.files[0] || undefined });
      if (r.needs_payment) { after.textContent = ''; after.append(h('p', null, 'Slot held for ' + r.hold_minutes + ' minutes. Pay to send it for approval:'), payButtons('ad_board', r.id, r.quote.total, refresh)); toast('Billboard held. Pay to continue.'); }
      else { toast('Billboard is live ✓'); await FW.hooks.reload(); refresh(); } } catch (e) { toast(e.message, 4500); } } }, 'Book billboard'), after);
  // featured stall + sponsored search
  const pst = h('select', null, data.stalls.map((s) => h('option', { value: s.id }, s.title + ' · ' + s.market))), pdays = h('input', { type: 'number', min: 1, max: 14, value: 7 }), pprod = h('select', null, data.products.map((p) => h('option', { value: p.id }, p.name))), pafter = h('div');
  const book = async (kind) => { try { const r = await api(FW.API, { action: 'promo_book', kind, stall_id: pst.value, product_id: pprod.value, days: pdays.value }); pafter.textContent = '';
    if (r.needs_payment) pafter.append(h('p', null, (kind === 'featured' ? 'Featured stall' : 'Sponsored product') + ' held. Pay to start it now:'), payButtons('ad_promo', r.id, r.quote.total, async () => { await FW.hooks.reload(); refresh(); })); else { toast('Started ✓'); await FW.hooks.reload(); refresh(); } } catch (e) { toast(e.message, 4500); } };
  const fr = rate('featured'), sr = rate('sponsored');
  wrap.append(h('h4', null, 'Promote'), h('label', null, 'Stall', pst), h('label', null, 'Product (for sponsored search)', pprod), h('label', null, 'Days (1–14)', pdays),
    h('div', { class: 'row2' }, fr && +fr.active ? h('button', { onclick: () => book('featured') }, '⭐ Feature my stall · ' + money(fr.price_per_day) + '/day') : null, sr && +sr.active ? h('button', { onclick: () => book('sponsored') }, '🔎 Sponsor in search · ' + money(sr.price_per_day) + '/day') : null), pafter,
    h('p', { class: 'note' }, 'Featured stalls get a gold marker in the market and on the radar. Sponsored products appear first when a shopper searches for them, always labelled "Sponsored". Both start as soon as payment is confirmed.'));
  if ((data.receipts || []).length) wrap.append(h('h4', null, 'Receipts'), h('div', null, data.receipts.map((r) => h('div', { class: 'rcpt' }, h('span', null, r.created_at.slice(0, 16) + ' · ' + { ad_board: 'Billboard', ad_promo: 'Promotion', wallet_topup: 'Top-up' }[r.purpose]), h('span', null, r.reference), h('b', null, money(r.amount)), h('span', null, r.status === 'paid' ? '✓ paid' : r.status)))));
  return wrap;
}

/* ───────────── cart + checkout inside the world ───────────── */
UI.openCart = async () => {
  if (!S.user) return UI.openLogin('Sign in to see your cart.');
  FW.openSide(h('h3', null, '🛒 Cart'), h('div', null, 'Loading…'));
  let cart; try { cart = (await api(FW.MKT, { action: 'cart' })).cart; } catch (e) { return FW.openSide(h('h3', null, '🛒 Cart'), h('p', null, e.message)); }
  UI.setCart(cart.count);
  const ordersBtn = h('button', { onclick: UI.openOrders }, '📦 My orders');
  if (!cart.items.length) return FW.openSide(h('h3', null, '🛒 Cart'), h('p', null, 'Your cart is empty. Walk up to a stall and add produce.'), ordersBtn);
  const list = h('div'), set = async (id, qty) => { try { await api(FW.MKT, { action: qty > 0 ? 'cart_update' : 'cart_remove', product_id: id, qty }); UI.openCart(); } catch (e) { toast(e.message); } };
  for (const it of cart.items) { const q = h('input', { type: 'number', min: Math.max(1, it.moq || 1), value: it.qty, style: { width: '64px' }, onchange: () => set(it.id, +q.value) });
    list.append(h('div', { class: 'cline' }, h('div', null, h('b', null, it.name), h('small', null, money(it.price) + ' / ' + it.unit + (it.seller ? ' · ' + it.seller : ''))), q, h('span', { class: 'price' }, money(it.line_total)), h('button', { 'aria-label': 'Remove', onclick: () => set(it.id, 0) }, '✕'))); }
  const f = (lbl, val, attrs = {}) => { const i = h('input', Object.assign({ value: val || '' }, attrs)); return [i, h('label', null, lbl, i)]; };
  const saved = (k) => { try { return localStorage.getItem(k) || ''; } catch (_) { return ''; } };
  const [nm, l1] = f('Full name', S.user.name), [em, l2] = f('Email', S.user.email || '', { type: 'email' }), [ph, l3] = f('Phone', S.user.phone || saved('fw_phone'), { type: 'tel' }), [ad, l4] = f('Delivery address', saved('fw_addr'), { placeholder: 'Street, area, city, state' });
  let gw = 'paystack'; const gws = h('div', { class: 'row2' }); const drawG = () => { gws.textContent = ''; for (const [k, l] of [['paystack', '💳 Paystack'], ['flutterwave', '🦋 Flutterwave'], ['wallet', '👛 Wallet']]) gws.append(h('button', { class: gw === k ? 'pri' : '', onclick: () => { gw = k; drawG(); } }, l)); }; drawG();
  // v14.9: say why an order cannot be placed (it used to fail without a word), and keep a placed order safe if paying fails.
  const msg = h('p', { class: 'err', role: 'alert' }), label = 'Place order & pay ' + money(cart.total);
  const need = [[nm, 'your full name'], [em, 'your email'], [ad, 'a delivery address']];
  const go = h('button', { class: 'pri big', onclick: async () => {
    msg.textContent = '';
    const miss = need.find(([el]) => !el.value.trim());
    if (miss) { msg.textContent = 'Please add ' + miss[1] + ' before placing the order.'; miss[0].focus(); return; }
    go.disabled = true; go.textContent = 'Placing your order…';
    let r;
    try { r = await api(FW.MKT, { action: 'checkout', gateway: gw, name: nm.value, email: em.value, phone: ph.value, address: ad.value }); }
    catch (e) { msg.textContent = e.message || 'The order could not be placed. Please try again.'; go.disabled = false; go.textContent = label; return; }
    try { localStorage.setItem('fw_addr', ad.value.trim()); if (ph.value.trim()) localStorage.setItem('fw_phone', ph.value.trim()); } catch (_) {}
    UI.setCart(0);
    try { const p = await UI.pay('order', 0, gw, { order_ref: r.order.order_ref, return_to: location.pathname + '#' + S.city.slug }); if (p && p.paid) UI.openOrders(); }
    catch (e) {
      FW.openSide(h('h3', null, '🛒 Order ' + r.order.order_ref), h('p', { class: 'err', role: 'alert' }, 'Your order is saved but not paid yet: ' + (e.message || 'the payment did not go through') + '.'),
        h('p', null, 'Open My orders to pay for it with another method. Nothing has been taken from you.'), h('button', { class: 'pri', onclick: UI.openOrders }, '📦 My orders'));
    } } }, label);
  FW.openSide(h('h3', null, '🛒 Cart'), list, h('div', { class: 'totals' }, h('span', null, 'Subtotal ' + money(cart.subtotal)), h('span', null, 'Service fee ' + money(cart.fee)), h('b', null, 'Total ' + money(cart.total))),
    h('h4', null, 'Delivery'), l1, l2, l3, l4, h('h4', null, 'Payment'), gws, msg, go,
    h('p', { class: 'note' }, '🔒 Your money is held in escrow and released to the seller only after you confirm delivery. Card payments open Paystack or Flutterwave\'s secure page.'), ordersBtn);
};
UI.openOrders = async () => {
  if (!S.user) return UI.openLogin();
  FW.openSide(h('h3', null, '📦 My orders'), h('div', null, 'Loading…'));
  try { const r = await api(FW.MKT + '?action=orders'), list = h('div');
    if (!r.orders.length) list.append(h('p', null, 'No orders yet.'));
    for (const o of r.orders.slice(0, 20)) { const paid = String(o.payment_status).toLowerCase() === 'paid';
      list.append(h('div', { class: 'card' }, h('div', { class: 'row2' }, h('b', null, o.order_ref), h('span', { class: 'badge' + (paid ? '' : ' s-pending_payment') }, paid ? '✓ Paid · in escrow' : 'Awaiting payment')), h('div', { class: 'sub' }, o.product + (o.qty ? ' · ' + o.qty : '') + ' · ' + money(o.total) + ' · ' + o.date + ' · ' + o.status),
        paid ? h('a', { href: FW.BASE + '?tab=order-detail&ref=' + encodeURIComponent(o.order_ref) }, 'Track delivery →') : h('div', { class: 'row2' }, ['paystack', 'flutterwave', 'wallet'].map((g) => h('button', { class: g === 'paystack' ? 'pri' : '', onclick: () => UI.pay('order', 0, g, { order_ref: o.order_ref }).then((p) => p && p.paid && UI.openOrders()).catch(() => {}) }, 'Pay · ' + { paystack: 'Paystack', flutterwave: 'Flutterwave', wallet: 'Wallet' }[g]))))); }
    FW.openSide(h('h3', null, '📦 My orders'), list);
  } catch (e) { FW.openSide(h('h3', null, '📦 My orders'), h('p', null, e.message)); }
};

/* ───────────── Africa map (accurate country outlines, real city coordinates, live day/night) ───────────── */
const MAP = { data: null };
const rad = Math.PI / 180, LAM = { lat0: 2 * rad, lng0: 17 * rad };
function lambert(lat, lng) { const p = lat * rad, l = lng * rad - LAM.lng0, k = Math.sqrt(2 / (1 + Math.sin(LAM.lat0) * Math.sin(p) + Math.cos(LAM.lat0) * Math.cos(p) * Math.cos(l)));
  return [k * Math.cos(p) * Math.sin(l), k * (Math.cos(LAM.lat0) * Math.sin(p) - Math.sin(LAM.lat0) * Math.cos(p) * Math.cos(l))]; }
function inverse(x, y) { const rho = Math.hypot(x, y); if (rho < 1e-9) return [LAM.lat0 / rad, LAM.lng0 / rad]; const c = 2 * Math.asin(Math.min(1, rho / 2));
  const p = Math.asin(Math.cos(c) * Math.sin(LAM.lat0) + (y * Math.sin(c) * Math.cos(LAM.lat0)) / rho), l = LAM.lng0 + Math.atan2(x * Math.sin(c), rho * Math.cos(LAM.lat0) * Math.cos(c) - y * Math.sin(LAM.lat0) * Math.sin(c)); return [p / rad, l / rad]; }
/* Africa map v2: drag to pan, wheel/pinch/double-click to zoom, click a country to see its states and Farm World cities,
   search any city, state or market. Labels are placed greedily by priority and never overlap; hidden ones show on hover. */
UI.openMap = async () => {
  if (!MAP.data) { try { MAP.data = await (await fetch(FW.BASE + 'world/africa.json')).json(); } catch (_) { return toast('Map data could not load.'); }
    let x0 = 9, x1 = -9, y0 = 9, y1 = -9; for (const c of MAP.data.countries) { let a = 9, b2 = -9, c0 = 9, d = -9; for (const poly of c.p) for (const [lng, lat] of poly[0]) { const [x, y] = lambert(lat, lng); x0 = Math.min(x0, x); x1 = Math.max(x1, x); y0 = Math.min(y0, y); y1 = Math.max(y1, y); a = Math.min(a, x); b2 = Math.max(b2, x); c0 = Math.min(c0, y); d = Math.max(d, y); } c.b = { x0: a, x1: b2, y0: c0, y1: d }; }
    MAP.b = { x0, x1, y0, y1 }; MAP.states = {}; MAP.dir = {}; }
  const ov = $('map'); ov.classList.add('on'); const cv = $('mapc'), g = cv.getContext('2d'), tip = $('maptip'), DPR = devicePixelRatio || 1; let hover = null, hoverCountry = null, focus = null;
  const size = () => { const r = ov.getBoundingClientRect(); cv.width = r.width * DPR; cv.height = (r.height - 56) * DPR; cv.style.height = (r.height - 56) + 'px'; }; size();
  const V = { s: 0, cx: 0, cy: 0 }; // view: projected centre + pixels per unit
  const fitTo = (b, pad = 0.9) => { const sw = innerWidth > 640 ? 345 * DPR : 0; V.s = Math.min((cv.width - sw) / (b.x1 - b.x0), cv.height / (b.y1 - b.y0)) * pad; V.cx = (b.x0 + b.x1) / 2 + sw / 2 / V.s; V.cy = (b.y0 + b.y1) / 2; };
  let anim = null; const flyTo = (b, pad) => { const from = Object.assign({}, V); fitTo(b, pad); const to = Object.assign({}, V); Object.assign(V, from); anim = { from, to, t0: performance.now() }; };
  fitTo(MAP.b, 0.92);
  const pr = (lat, lng) => { const [x, y] = lambert(lat, lng); return [cv.width / 2 + (x - V.cx) * V.s, cv.height / 2 - (y - V.cy) * V.s]; };
  const unpr = (px, py) => inverse((px - cv.width / 2) / V.s + V.cx, -(py - cv.height / 2) / V.s + V.cy);
  const decl = ((S.city && S.city.sun && S.city.sun.declination) || 0) * rad;
  const sunElev = (lat, lng) => { const d = new Date(), utc = d.getUTCHours() + d.getUTCMinutes() / 60, H = ((utc - 12) * 15 + lng) * rad; return Math.asin(Math.sin(lat * rad) * Math.sin(decl) + Math.cos(lat * rad) * Math.cos(decl) * Math.cos(H)) / rad; };
  const path = (rings) => { g.beginPath(); for (const ring of rings) { ring.forEach(([lng, lat], i) => { const [x, y] = pr(lat, lng); i ? g.lineTo(x, y) : g.moveTo(x, y); }); g.closePath(); } };
  const loadCountry = async (cc) => { if (!cc || MAP.states[cc]) return; MAP.states[cc] = 'loading';
    try { const [shp, dir] = await Promise.all([fetch(FW.BASE + 'world/geo/states/' + cc + '.json').then((r) => r.json()), api(FW.API + '?action=regions&cc=' + cc)]); MAP.states[cc] = shp; MAP.dir[cc] = dir; } catch (_) { MAP.states[cc] = null; } };
  const placed = []; const tryLabel = (text, x, y, r, font, color, force) => { g.font = font; const w = g.measureText(text).width, h = parseInt(font.match(/(\d+)px/)[1], 10);
    for (const [dx, dy, al] of [[r + 4, h / 3, 'left'], [-r - 4, h / 3, 'right'], [0, -r - 5, 'center'], [0, r + h + 2, 'center']]) {
      const bx = al === 'left' ? x + dx : al === 'right' ? x + dx - w : x - w / 2, by = y + dy - h, box = [bx - 2, by - 2, bx + w + 2, by + h + 4];
      if (!force && (box[0] < 0 || box[2] > cv.width || placed.some((q) => !(box[2] < q[0] || box[0] > q[2] || box[3] < q[1] || box[1] > q[3])))) continue;
      placed.push(box); g.textAlign = al; g.lineWidth = 3 * DPR; g.strokeStyle = 'rgba(4,16,26,.85)'; g.strokeText(text, x + dx, y + dy); g.fillStyle = color; g.fillText(text, x + dx, y + dy); return true; }
    return false; };
  let raf; const draw = () => { if (!ov.classList.contains('on')) return;
    if (anim) { const k = Math.min(1, (performance.now() - anim.t0) / 650), e = k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2; V.cx = anim.from.cx + (anim.to.cx - anim.from.cx) * e; V.cy = anim.from.cy + (anim.to.cy - anim.from.cy) * e; V.s = Math.exp(Math.log(anim.from.s) + (Math.log(anim.to.s) - Math.log(anim.from.s)) * e); if (k >= 1) anim = null; }
    const W = cv.width, H = cv.height; placed.length = 0; g.clearRect(0, 0, W, H); g.fillStyle = '#071a2b'; g.fillRect(0, 0, W, H);
    g.strokeStyle = 'rgba(120,170,200,.12)'; g.lineWidth = 1; for (let lat = -40; lat <= 40; lat += 10) { g.beginPath(); for (let lng = -30; lng <= 70; lng += 2) { const [x, y] = pr(lat, lng); lng === -30 ? g.moveTo(x, y) : g.lineTo(x, y); } g.stroke(); }
    for (let lng = -20; lng <= 60; lng += 10) { g.beginPath(); for (let lat = -40; lat <= 42; lat += 2) { const [x, y] = pr(lat, lng); lat === -40 ? g.moveTo(x, y) : g.lineTo(x, y); } g.stroke(); }
    for (const c of MAP.data.countries) { path(c.p.map((poly) => poly[0])); const hot = hoverCountry === c, home = S.city && S.city.cc === c.cc, foc = focus === c.cc;
      g.fillStyle = foc ? '#245c40' : hot ? '#2f7a4f' : home ? '#25613f' : '#1b4a33'; g.fill('evenodd'); g.strokeStyle = '#7fd9a0'; g.globalAlpha = 0.55; g.lineWidth = DPR; g.stroke(); g.globalAlpha = 1; }
    // states of the focused country (and of any country once zoomed in far enough)
    const zoomed = V.s > fitScale() * 2.4;
    for (const cc of Object.keys(MAP.states)) { const shp = MAP.states[cc]; if (!shp || shp === 'loading' || (cc !== focus && !zoomed)) continue;
      g.strokeStyle = 'rgba(250,204,21,.45)'; g.lineWidth = DPR; for (const st of shp.states) { path(st.p); g.stroke(); } }
    // night side from the real sun position
    const step = 12 * DPR; g.fillStyle = 'rgba(2,6,20,.42)'; for (let px = 0; px < W; px += step) for (let py = 0; py < H; py += step) { const [lat, lng] = unpr(px + step / 2, py + step / 2); if (lat > 50 || lat < -50 || isNaN(lat)) continue; const el = sunElev(lat, lng); if (el < 0) { g.globalAlpha = Math.min(1, -el / 9); g.fillRect(px, py, step, step); } } g.globalAlpha = 1;
    // cities (priority: current, people online, stalls, markets); labels never overlap
    const t = performance.now() / 1000, pts = S.cities.map((c) => { const [x, y] = pr(+c.lat, +c.lng); return { c, x, y }; }).filter((q) => q.x > -20 && q.y > -20 && q.x < W + 20 && q.y < H + 20);
    const pri = (c) => (S.city && c.slug === S.city.slug ? 1e6 : 0) + (+c.online || 0) * 1000 + (+c.stalls || 0) * 50 + (+c.markets || 0) + (focus && c.cc === focus ? 500 : 0);
    pts.sort((a, b) => pri(b.c) - pri(a.c));
    for (const { c, x, y } of pts) { const cur = S.city && c.slug === S.city.slug, r = (cur ? 7 : 3.5 + Math.min(3, +c.markets)) * DPR;
      if (+c.online) { g.strokeStyle = 'rgba(96,165,250,.7)'; g.lineWidth = 2; g.beginPath(); g.arc(x, y, r + 4 * DPR + Math.sin(t * 3) * 2, 0, 7); g.stroke(); }
      g.fillStyle = cur ? '#facc15' : hover === c ? '#ffffff' : +c.stalls ? '#22c55e' : '#7fbf98'; g.beginPath(); g.arc(x, y, r, 0, 7); g.fill(); g.strokeStyle = '#04210f'; g.lineWidth = 2; g.stroke(); }
    for (const { c, x, y } of pts) { const cur = S.city && c.slug === S.city.slug, r = (cur ? 7 : 3.5 + Math.min(3, +c.markets)) * DPR; tryLabel(c.name, x, y, r, (cur ? '700 ' : '') + Math.round(11.5 * DPR) + 'px system-ui', cur ? '#facc15' : '#eaf5ee', cur || hover === c); }
    if (focus && MAP.states[focus] && MAP.states[focus] !== 'loading') for (const st of MAP.dir[focus].states) { const [x, y] = pr(+st.lat, +st.lng); tryLabel(st.name, x, y, 0, 'italic ' + Math.round(10.5 * DPR) + 'px system-ui', 'rgba(253,230,138,.85)', false); }
    if (!focus && V.s < fitScale() * 1.6) for (const c of MAP.data.countries) { if (!c.cc) continue; const [x, y] = pr(...centre(c)); tryLabel(c.n.toUpperCase(), x, y, 0, '600 ' + Math.round(9.5 * DPR) + 'px system-ui', 'rgba(155,184,166,.75)', false); }
    g.fillStyle = '#9bb8a6'; g.font = Math.round(11 * DPR) + 'px system-ui'; g.textAlign = 'left'; g.fillText('Outlines: Natural Earth (public domain) · Lambert equal-area · shaded = night now · bright green = cities with open stalls', 12 * DPR, H - 10 * DPR);
    raf = requestAnimationFrame(draw); };
  const fitScale = () => Math.min(cv.width / (MAP.b.x1 - MAP.b.x0), cv.height / (MAP.b.y1 - MAP.b.y0)) * 0.92;
  const centre = (c) => { const b = c.b; return inverse((b.x0 + b.x1) / 2, (b.y0 + b.y1) / 2); };
  function inRing(ring, x, y) { let ins = false; for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) { const [xi, yi] = ring[i], [xj, yj] = ring[j]; if (yi > y !== yj > y && x < ((xj - xi) * (y - yi)) / (yj - yi) + xi) ins = !ins; } return ins; }
  const pick = (e) => { const r = cv.getBoundingClientRect(), mx = (e.clientX - r.left) * DPR, my = (e.clientY - r.top) * DPR; let best = null, bd = 16 * DPR;
    for (const c of S.cities) { const [x, y] = pr(+c.lat, +c.lng), d = Math.hypot(x - mx, y - my); if (d < bd) { bd = d; best = c; } }
    let cn = null; if (!best) { const [lat, lng] = unpr(mx, my); cn = MAP.data.countries.find((c) => c.p.some((poly) => inRing(poly[0], lng, lat))) || null; } return [best, cn, mx, my]; };
  const focusCountry = async (c) => { if (!c || !c.cc) return; focus = c.cc; flyTo(c.b, 0.86); await loadCountry(c.cc); drawSide(); };
  // pointer: drag = pan, wheel/pinch = zoom, click = city (travel) or country (zoom in)
  let drag = null; const pts2 = new Map();
  cv.onpointerdown = (e) => { cv.setPointerCapture(e.pointerId); pts2.set(e.pointerId, [e.clientX, e.clientY]); drag = { x: e.clientX, y: e.clientY, moved: 0 }; anim = null; };
  cv.onpointerup = (e) => { pts2.delete(e.pointerId); const click = drag && drag.moved < 6; drag = null; if (!click) return; const [c, cn] = pick(e); if (c) { close(); FW.hooks.travel(c.slug); } else if (cn) focusCountry(cn); };
  cv.onpointermove = (e) => { if (drag && pts2.size < 2) { const dx = e.clientX - drag.x, dy = e.clientY - drag.y; drag.moved += Math.abs(dx) + Math.abs(dy); drag.x = e.clientX; drag.y = e.clientY; V.cx -= dx * DPR / V.s; V.cy += dy * DPR / V.s; }
    if (pts2.has(e.pointerId) && pts2.size === 2) { const [a, b2] = [...pts2.values()], d0 = Math.hypot(a[0] - b2[0], a[1] - b2[1]); pts2.set(e.pointerId, [e.clientX, e.clientY]); const [a2, b3] = [...pts2.values()], d1 = Math.hypot(a2[0] - b3[0], a2[1] - b3[1]); if (d0 > 0) zoomAt(d1 / d0, (a2[0] + b3[0]) / 2, (a2[1] + b3[1]) / 2); drag = { x: e.clientX, y: e.clientY, moved: 99 }; return; }
    const [c, cn] = pick(e); hover = c; hoverCountry = cn; cv.style.cursor = c || cn ? 'pointer' : 'grab';
    if (c) { const tm = new Date().toLocaleTimeString('en-GB', { timeZone: c.tz, hour: '2-digit', minute: '2-digit' }); tip.textContent = c.name + (c.region ? ', ' + c.region : '') + ', ' + c.country + ' · ' + c.markets + ' market' + (+c.markets === 1 ? '' : 's') + (+c.stalls ? ' · ' + c.stalls + ' stall' + (+c.stalls === 1 ? '' : 's') : '') + ' · ' + (c.online || 0) + ' here · ' + tm; tip.style.display = 'block'; tip.style.left = Math.min(innerWidth - 320, e.clientX + 14) + 'px'; tip.style.top = e.clientY + 14 + 'px'; }
    else if (cn) { tip.textContent = cn.n + ' · click to see states and markets'; tip.style.display = 'block'; tip.style.left = Math.min(innerWidth - 260, e.clientX + 14) + 'px'; tip.style.top = e.clientY + 14 + 'px'; } else tip.style.display = 'none'; };
  const zoomAt = (k, cx, cy) => { const r = cv.getBoundingClientRect(), px = (cx - r.left) * DPR, py = (cy - r.top) * DPR, bx = (px - cv.width / 2) / V.s + V.cx, by = -(py - cv.height / 2) / V.s + V.cy;
    V.s = Math.max(fitScale() * 0.8, Math.min(fitScale() * 40, V.s * k)); V.cx = bx - (px - cv.width / 2) / V.s; V.cy = by + (py - cv.height / 2) / V.s;
    if (V.s > fitScale() * 2.4) { const [lat, lng] = unpr(cv.width / 2, cv.height / 2), c = MAP.data.countries.find((q) => q.p.some((poly) => inRing(poly[0], lng, lat))); if (c && c.cc) loadCountry(c.cc); } };
  cv.onwheel = (e) => { e.preventDefault(); anim = null; zoomAt(Math.exp(-e.deltaY * 0.0015), e.clientX, e.clientY); };
  cv.ondblclick = (e) => zoomAt(2, e.clientX, e.clientY);
  // side panel: search + focused country's states and markets
  let side = $('mapside'); if (!side) { side = h('div', { id: 'mapside', class: 'panel' }); ov.append(side); }
  const q = h('input', { type: 'search', placeholder: 'Search a city, state or market…', 'aria-label': 'Search the map' }), list = h('div', { class: 'mlist' });
  const go = (slug) => { close(); FW.hooks.travel(slug); };
  const drawSide = () => { list.textContent = ''; const v = q.value.trim().toLowerCase();
    if (v.length >= 2) { clearTimeout(drawSide.t); drawSide.t = setTimeout(async () => { let r; try { r = await api(FW.API + '?action=dir_search&q=' + encodeURIComponent(v)); } catch (_) { return; } if (q.value.trim().toLowerCase() !== v) return; list.textContent = '';
        for (const x of r.results) list.append(h('button', { onclick: () => go(x.slug) }, (x.type === 'market' ? '🧺 ' : '📍 ') + x.name, h('small', null, (x.type === 'market' ? x.city + ', ' : '') + (x.region ? x.region + ', ' : '') + x.country + (+x.verified ? '' : ' · name to confirm'))));
        if (!r.results.length) list.append(h('p', { class: 'note' }, 'Nothing matches "' + v + '" yet.')); }, 220); return; }
    if (!focus || !MAP.dir[focus]) { list.append(h('p', { class: 'note' }, 'Click a country to see its states or provinces and every Farm World city and market in it. Drag to pan, scroll or pinch to zoom.'), h('button', { onclick: () => focusCountry(MAP.data.countries.find((c) => c.cc === 'NG')) }, '🇳🇬 Nigeria · all 36 states + FCT')); return; }
    const d = MAP.dir[focus], byState = new Map(); for (const c of d.cities) { if (!byState.has(c.region_code)) byState.set(c.region_code, []); byState.get(c.region_code).push(c); }
    list.append(h('div', { class: 'row2' }, h('b', null, (MAP.data.countries.find((c) => c.cc === focus) || {}).n || focus), h('small', { class: 'note' }, d.states.length + ' ' + (focus === 'NG' ? 'states' : 'regions') + ' · ' + d.cities.length + ' Farm World cit' + (d.cities.length === 1 ? 'y' : 'ies')), h('button', { onclick: () => { focus = null; flyTo(MAP.b, 0.92); drawSide(); } }, '← Africa')));
    for (const st of d.states) { const cs = byState.get(st.code) || [];
      list.append(h('div', { class: 'mstate' + (cs.length ? '' : ' empty') }, h('div', { class: 'row2' }, h('b', null, st.name), h('small', null, cs.length ? '' : 'no market yet')),
        cs.map((c) => h('button', { onclick: () => go(c.slug) }, '📍 ' + c.name, h('small', null, c.markets.map((m) => m.name + (m.verified ? '' : ' (name to confirm)')).join(' · ')))))); } };
  q.oninput = drawSide; side.textContent = ''; side.append(q, h('button', { class: 'near', onclick: () => UI.nearest() }, '📍 Nearest market to me'), list);
  const close = () => { ov.classList.remove('on'); cancelAnimationFrame(raf); tip.style.display = 'none'; };
  $('mapx').onclick = close; ov.onkeydown = (e) => { if (e.key === 'Escape') close(); }; UI.closeMap = close; addEventListener('resize', () => { if (ov.classList.contains('on')) size(); });
  try { const r = await api(FW.API + '?action=cities'); S.cities = r.cities; } catch (_) {}
  if (S.city && S.city.cc) { const c = MAP.data.countries.find((x) => x.cc === S.city.cc); if (c) { focus = c.cc; fitTo(c.b, 0.86); loadCountry(c.cc).then(drawSide); } }
  drawSide(); draw();
};
UI.openMapFor = UI.openMap;

/* ───────────── minimap ───────────── */
UI.drawMini = () => {
  // GTA-style radar: centred on you, rotates with the camera (up = where you are looking), compass marker on the rim.
  const c = $('mini'), g = c.getContext('2d'), W = c.width, R = W / 2, zoom = (S.miniZoom ? 2.2 : 0.95) * (W / 160), yaw = FW.cam ? FW.cam.yaw : Math.PI, rot = yaw - Math.PI;
  const lay = FW.build.layout, cs = Math.cos(rot), sn = Math.sin(rot);
  const P = (x, z) => { const dx = (x - S.me.x) * zoom, dz = (z - S.me.z) * zoom; return [R + dx * cs - dz * sn, R + dx * sn + dz * cs]; };
  const poly = (pts, fill) => { g.beginPath(); pts.forEach(([x, z], i) => { const [u, v] = P(x, z); if (i) g.lineTo(u, v); else g.moveTo(u, v); }); g.closePath(); g.fillStyle = fill; g.fill(); };
  const rect = (x0, z0, x1, z1, fill) => poly([[x0, z0], [x1, z0], [x1, z1], [x0, z1]], fill);
  g.clearRect(0, 0, W, W); g.save(); g.beginPath(); g.arc(R, R, R - 2, 0, 7); g.clip(); g.fillStyle = 'rgba(20,32,24,.94)'; g.fillRect(0, 0, W, W);
  if (lay) { for (const q of lay.parks) rect(q.x0, q.z0, q.x1, q.z1, 'rgba(120,110,95,.55)');
    for (const r of lay.roads) { const hw = r.width / 2 + 0.7; if (r.axis === 'x') rect(r.from, r.c - hw - r.side, r.to, r.c + hw + r.side, 'rgba(190,180,150,.35)'); else rect(r.c - hw - r.side, r.from, r.c + hw + r.side, r.to, 'rgba(190,180,150,.35)'); }
    for (const r of lay.roads) { const hw = r.width / 2; if (r.axis === 'x') rect(r.from, r.c - hw, r.to, r.c + hw, '#4b4d52'); else rect(r.c - hw, r.from, r.c + hw, r.to, '#4b4d52'); } }
  if ((FW.build.realRoads || []).length) { g.strokeStyle = '#4b4d52'; g.lineCap = 'round'; for (const r of FW.build.realRoads) { g.lineWidth = Math.max(2, r.w * zoom); g.beginPath(); r.p.forEach(([x, z], i) => { const [u, v] = P(x, z); i ? g.lineTo(u, v) : g.moveTo(u, v); }); g.stroke(); } }
  for (const q of S.markets) rect(q.x0, q.z0, q.x1, q.z1, 'rgba(196,120,72,.55)');
  for (const b of FW.build.buildings || []) { const hw = Math.abs(b.nz) > 0.5 ? b.w / 2 : b.d / 2, hd = Math.abs(b.nz) > 0.5 ? b.d / 2 : b.w / 2; rect(b.x - hw, b.z - hd, b.x + hw, b.z + hd, 'rgba(225,215,190,.55)'); }
  g.fillStyle = '#e8c07a'; for (const s of S.solids) if (s.x0 !== undefined && s.z1 - s.z0 > 3 && s.z1 - s.z0 < 5 && s.x1 - s.x0 > 5 && s.x1 - s.x0 < 8) rect(s.x0, s.z0, s.x1, s.z1, '#e8c07a');
  g.fillStyle = '#facc15'; for (const f of S.featured || []) { const [u, v] = P(f.x, f.z); g.font = '800 ' + Math.round(W / 11) + 'px system-ui'; g.textAlign = 'center'; g.fillText('★', u, v + W / 30); }
  for (const l of S.landmarks || []) { const [u, v] = P(l.x, l.z); g.fillStyle = '#d8cdb4'; g.beginPath(); g.arc(u, v, W / 30, 0, 7); g.fill(); }
  g.textAlign = 'center'; g.font = '600 ' + Math.round(W / 15) + 'px system-ui'; g.fillStyle = '#fff'; g.shadowColor = '#000'; g.shadowBlur = 4;
  for (const q of S.markets) { const [u, v] = P(q.cx, q.cz); g.fillText(q.name.replace(/ Market$/, '').slice(0, 12), u, v); } g.shadowBlur = 0;
  g.fillStyle = '#60a5fa'; for (const o of S.peers.values()) { const [u, v] = P(o.g.position.x, o.g.position.z); g.beginPath(); g.arc(u, v, W / 42, 0, 7); g.fill(); }
  if (S.goto) { let [u, v] = P(S.goto.x, S.goto.z); const d = Math.hypot(u - R, v - R), lim = R - W / 16; if (d > lim) { u = R + (u - R) / d * lim; v = R + (v - R) / d * lim; }
    g.strokeStyle = '#facc15'; g.lineWidth = 3; g.setLineDash([6, 5]); g.beginPath(); g.moveTo(R, R); g.lineTo(u, v); g.stroke(); g.setLineDash([]);   // v14: route line from you
    g.beginPath(); g.arc(u, v, W / 26 + Math.sin(performance.now() / 200) * 2, 0, 7); g.stroke(); }
  // you: arrow pointing the way you face, relative to the camera
  g.save(); g.translate(R, R); g.rotate(-(S.me.ry - yaw)); g.fillStyle = '#22c55e'; g.strokeStyle = '#04210f'; g.lineWidth = 2; g.beginPath(); g.moveTo(0, -W / 18); g.lineTo(W / 26, W / 26); g.lineTo(0, W / 60); g.lineTo(-W / 26, W / 26); g.closePath(); g.fill(); g.stroke(); g.restore();
  g.restore();
  // compass: north marker rides the rim
  const na = rot - Math.PI / 2, nx = R + Math.cos(na) * (R - W / 13), ny = R + Math.sin(na) * (R - W / 13);
  g.fillStyle = 'rgba(8,24,16,.95)'; g.beginPath(); g.arc(nx, ny, W / 15, 0, 7); g.fill(); g.fillStyle = '#facc15'; g.font = '800 ' + Math.round(W / 12) + 'px system-ui'; g.textBaseline = 'middle'; g.fillText('N', nx, ny + 1); g.textBaseline = 'alphabetic';
};

/* ───────────── chat, feed, prompt, emotes ───────────── */
/* chat log: messages fade out once the conversation has been quiet for the fade time (default 60 s); click a name to message privately, report or block */
UI.logLine = (who, text, cls, tab = 'chat', meta) => { const l = $(tab === 'live' ? 'feed' : 'log');
  const nameEl = who ? h('b', { class: meta && meta.user_id ? 'who' : '', onclick: meta && meta.user_id ? (e) => UI.personMenu(e, meta) : null }, who + ': ') : null;
  const d = h('div', { class: cls || '' }, nameEl, text); l.append(d); while (l.children.length > 80) l.firstChild.remove(); l.scrollTop = l.scrollHeight;
  if (tab === 'live' && !$('tabLive').classList.contains('on')) $('tabLive').classList.add('dot'); if (tab !== 'live') S.chatLast = performance.now(); };
setInterval(() => { const fade = (S.chatFade || 60) * 1000; if (S.chatLast && performance.now() - S.chatLast > fade) { for (const d of $('log').children) d.classList.add('gone'); setTimeout(() => { if (performance.now() - S.chatLast > fade) $('log').textContent = ''; }, 1200); S.chatLast = 0; } }, 2000);
UI.personMenu = (e, m) => { e.stopPropagation(); const own = S.user && +m.user_id === +S.user.id; if (own) return;
  const pop = h('div', { class: 'pop panel' }, h('b', null, m.name), S.user ? [h('button', { onclick: () => { pop.remove(); UI.openDm(+m.user_id, m.name); } }, '💬 Message privately'),
    m.id ? h('button', { onclick: async () => { pop.remove(); const why = prompt('Why are you reporting this message? (optional)') || ''; try { const r = await api(FW.API, { action: 'report', kind: m.kind || 'chat', id: m.id, reason: why }); toast(r.message, 5000); } catch (er) { toast(er.message); } } }, '🚩 Report message') : null,
    h('button', { onclick: async () => { pop.remove(); if (!confirm('Block ' + m.name + '? You will not see each other\'s messages.')) return; try { await api(FW.API, { action: 'block', user_id: m.user_id, on: 1 }); toast(m.name + ' blocked.'); } catch (er) { toast(er.message); } } }, '🚫 Block')] : h('small', null, 'Sign in to message, report or block.'));
  pop.style.left = Math.min(innerWidth - 220, e.clientX) + 'px'; pop.style.top = Math.max(8, e.clientY - 150) + 'px'; document.body.append(pop); setTimeout(() => addEventListener('pointerdown', function off(ev) { if (!pop.contains(ev.target)) { pop.remove(); removeEventListener('pointerdown', off); } }), 0); };

/* private messages (with sellers or anyone you met); deleted from the server after 15 quiet minutes */
S.dms = new Map(); S.dmUnread = 0;
UI.dmIn = (d) => { const nm = d.other || (d.mine ? (S.dmNames && S.dmNames[d.with]) : d.name) || 'Seller'; if (!S.dms.has(d.with)) S.dms.set(d.with, { name: nm, msgs: [] }); const t = S.dms.get(d.with); if (d.other) t.name = d.other;
  if (t.msgs.some((m) => m.id === d.id)) return; t.msgs.push(d); t.last = Date.now();
  if (UI.dmOpen === d.with) UI.openDm(d.with, t.name, t.stall, true); else if (!d.mine) { S.dmUnread++; toast('💬 ' + d.name + ': ' + d.body.slice(0, 60), 5000); FW.sky.pop(); }
  const b = $('bDm'); b.hidden = false; $('dmN').textContent = S.dmUnread ? S.dmUnread : ''; };
UI.typing = (from, name) => { if (UI.dmOpen === +from) { const t = $('dmTyping'); if (t) { t.textContent = name + ' is typing…'; clearTimeout(UI.typT); UI.typT = setTimeout(() => (t.textContent = ''), 2500); } } };
UI.openDmList = () => { S.dmUnread = 0; $('dmN').textContent = ''; const list = h('div');
  if (!S.dms.size) list.append(h('p', null, 'No private conversations right now. Open a stall and tap "Ask seller", or click a name in chat.'));
  for (const [uid, t] of [...S.dms].sort((a, b) => b[1].last - a[1].last)) { const m = t.msgs.at(-1); list.append(h('button', { class: 'dmrow', onclick: () => UI.openDm(uid, t.name, t.stall) }, h('b', null, t.name), h('small', null, (m.mine ? 'You: ' : '') + m.body))); }
  FW.openSide(h('h3', null, '💬 Messages'), list, h('p', { class: 'note' }, 'Private messages disappear after 15 quiet minutes. Reported messages are kept 7 days for review only.')); UI.dmOpen = null; };
const QUICK = ['Is this available?', 'What is your last price?', 'Do you deliver to my area?', 'Can I see a photo?', 'Thank you!'];
/* v14.9: reply suggestions fit the person (the buyer who started the chat, or the seller) and answer the last message.
   Anything you already sent in this chat is not suggested again. '📷 Send a photo' opens the photo picker. */
const PHOTO_CHIP = '📷 Send a photo';
const dmRole = (t) => t.role || (t.msgs.length ? (t.msgs[0].mine ? 'buyer' : (FW.isSeller() ? 'seller' : 'buyer')) : (FW.isSeller() && !t.stall ? 'seller' : 'buyer'));
const has = (s, ...w) => w.some((x) => s.includes(x));
const quickFor = (t) => {
  const role = dmRole(t), last = [...t.msgs].reverse().find((m) => !m.mine), txt = last ? String(last.body || '').toLowerCase() : '';
  let out;
  if (role === 'seller') {
    if (!last) out = ['Hello! How can I help?', 'Yes, it is available.', PHOTO_CHIP];
    else if (has(txt, 'photo', 'picture', 'pic', 'image')) out = [PHOTO_CHIP, 'Sure, sending a photo now.'];
    else if (has(txt, 'price', 'discount', 'last', 'reduce', 'cheaper', 'how much')) out = ['That is my best price.', 'I can give a small discount for a bigger order.', 'Make me an offer on the stall.'];
    else if (has(txt, 'deliver', 'delivery', 'ship', 'transport', 'send to')) out = ['Yes, we deliver. Order through IQP checkout so escrow covers you.', 'Where are you? Delivery depends on your area.'];
    else if (has(txt, 'available', 'in stock', 'do you have', 'still')) out = ['Yes, it is available.', 'How many do you need?', 'Sorry, it is sold out right now.'];
    else if (has(txt, 'thank')) out = ['You are welcome!', 'Thank you for your order!'];
    else out = ['Yes, it is available.', 'How many do you need?', 'You can order with Add to cart.', PHOTO_CHIP, 'Thank you!'];
  } else {
    if (last && last.photo) out = ['Looks good!', 'I will order now.', 'Can I see another photo?'];
    else if (has(txt, 'sold out', 'not available')) out = ['When will you have more?', 'Okay, thank you.'];
    else if (has(txt, 'price', 'discount', 'offer')) out = ['Okay, I will take it.', 'Can you do a little less?', 'Thank you!'];
    else if (has(txt, 'deliver', 'area', 'where are you')) out = ['How long will delivery take?', 'Okay, I will order now.'];
    else if (has(txt, 'how many')) out = ['Just one for now.', 'I need a bulk order.'];
    else out = QUICK.slice();
  }
  const sent = new Set(t.msgs.filter((m) => m.mine).map((m) => String(m.body).trim()));
  return out.filter((q) => !sent.has(q)).slice(0, 5);
};
UI.openDm = (uid, name, stallId, keep) => { if (!S.user) return UI.openLogin('Sign in to message sellers.'); S.dmNames = S.dmNames || {}; S.dmNames[uid] = name;
  if (!S.dms.has(uid)) S.dms.set(uid, { name, msgs: [], last: Date.now() }); const t = S.dms.get(uid); if (name && name !== 'Seller') t.name = name; name = t.name; if (stallId) t.stall = stallId; UI.dmOpen = uid;
  if (stallId && uid && !t.role) t.role = 'buyer';      // opened from a stall's "Ask seller": you are the buyer
  const pic = (m) => m.photo ? h('a', { href: FW.BASE + m.photo, target: '_blank', rel: 'noopener', class: 'dmpic', title: 'Open the photo' },
    h('img', { src: FW.BASE + m.photo, alt: m.mine ? 'Your photo' : 'Photo from ' + name, loading: 'lazy', onload: () => { log.scrollTop = log.scrollHeight; } })) : m.body;
  const log = h('div', { class: 'dmlog' }, t.msgs.map((m) => h('div', { class: 'dm' + (m.mine ? ' me' : '') + (m.photo ? ' ph' : '') }, pic(m), m.mine ? null : h('button', { class: 'tiny', title: 'Report', onclick: async () => { try { const r = await api(FW.API, { action: 'report', kind: 'dm', id: m.id }); toast(r.message, 5000); } catch (er) { toast(er.message); } } }, '🚩'))));
  const inp = h('input', { maxlength: 200, placeholder: 'Message ' + name + '…', oninput: () => { const n = performance.now(); if (!UI.lastTyp || n - UI.lastTyp > 1500) { UI.lastTyp = n; FW.rtTyping(uid); } } });
  const send = async (txt) => { const v = (txt || inp.value).trim(); if (!v) return; try { const r = await api(FW.API, { action: 'dm_send', to: uid, body: v, stall_id: t.stall || '' }); inp.value = ''; UI.dmIn({ id: r.id, with: uid, mine: true, name: S.user.name, body: r.body, ts: Date.now() / 1000 }); } catch (er) { toast(er.message); } };
  inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') send(); });
  const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', hidden: true, onchange: async () => {
    const f = file.files && file.files[0]; file.value = ''; if (!f) return;
    if (f.size > 8 * 1024 * 1024) return toast('That photo is too large (8 MB at most).');
    toast('Sending photo…', 3000);
    try { const r = await api(FW.API, { action: 'dm_photo_send', to: uid, stall_id: t.stall || '', photo: f });
      UI.dmIn({ id: r.id, with: uid, mine: true, name: S.user.name, body: r.body, photo: r.photo, ts: Date.now() / 1000 }); } catch (er) { toast(er.message, 5000); } } });
  const picBtn = h('button', { 'aria-label': 'Send a photo', title: 'Send a photo from your gallery or camera', onclick: () => file.click() }, '📷');
  const chip = (q) => h('button', { onclick: () => (q === PHOTO_CHIP ? file.click() : send(q)) }, q);
  FW.openSide(h('h3', null, '💬 ' + name), h('div', { class: 'row2' }, h('button', { onclick: UI.openDmList }, '← All messages'), h('button', { onclick: async () => { if (!confirm('Block ' + name + '?')) return; try { await api(FW.API, { action: 'block', user_id: uid, on: 1 }); toast(name + ' blocked.'); FW.closeSide(); } catch (er) { toast(er.message); } } }, '🚫 Block')),
    log, h('small', { id: 'dmTyping', class: 'note' }), h('div', { class: 'quick' }, quickFor(t).map(chip)), h('div', { class: 'row2 dmsend' }, picBtn, inp, h('button', { class: 'pri', onclick: () => send() }, 'Send'), file),
    h('p', { class: 'note' }, 'Messages vanish after 15 quiet minutes. Never pay outside IQP checkout: escrow only protects payments made here.'));
  UI.dmOpen = uid; log.scrollTop = log.scrollHeight; if (!keep) setTimeout(() => inp.focus(), 50); };

/* sellers who are in the world now: "Live" marker on their stall + "Ask seller" */
S.liveStalls = new Set();
UI.setLive = (ids) => { const next = new Set(ids.map(Number)); for (const id of next) if (!S.liveStalls.has(id)) FW.build.setLive && FW.build.setLive(id, true); for (const id of S.liveStalls) if (!next.has(id)) FW.build.setLive && FW.build.setLive(id, false); S.liveStalls = next; };
UI.sale = (s) => (FW.build.ticker && FW.build.ticker.push(s), UI.logLine('', '🛒 Someone bought ' + s.qty + ' ' + (s.unit || '') + ' ' + s.product_name + ' at ' + s.stall + ' (' + s.market + ')', 'sale', 'live'));
UI.setTab = (t) => { $('tabChat').classList.toggle('on', t === 'chat'); $('tabLive').classList.toggle('on', t === 'live'); $('tabLive').classList.remove('dot'); $('log').style.display = t === 'chat' ? '' : 'none'; $('feed').style.display = t === 'live' ? '' : 'none'; $('chatForm').style.display = t === 'chat' ? '' : 'none'; };
UI.updateWhere = (force) => {
  if (FW.homes && FW.homes.inside) { const w = $('where'); if (!force) return; w.textContent = ''; w.append(h('b', null, FW.homes.where()), h('small', null, 'Walk to the door and press F (or tap) to go out.')); w.classList.add('on'); clearTimeout(UI.whereT); UI.whereT = setTimeout(() => w.classList.remove('on'), 7000); return; }
  const m = S.markets.find((q) => S.me.x > q.x0 && S.me.x < q.x1 && S.me.z > q.z0 && S.me.z < q.z1), id = m ? m.id : null; if (!force && id === S.market && $('where').dataset.ok) return; S.market = id; $('where').dataset.ok = 1; S.nearMarket = !!m;
  const w = $('where'); w.textContent = '';
  if (m) w.append(h('b', null, '📍 ' + m.name), h('small', null, m.blurb || ''), h('div', { class: 'row2' }, h('small', null, 'Open: ' + m.days), h('button', { onclick: UI.openPrices }, '📊 Prices')), h('small', null, (+((S.city.markets.find((q) => q.id == m.id) || {}).verified) === 0 ? 'Market name not yet verified. ' : 'Real place name, ') + 'not affiliated. Click a stall or press F near one.'));
  else if (force) w.append(h('b', null, '📍 ' + S.city.name + ', ' + S.city.country), h('small', null, 'Markets are north of the main road. Drag to look, WASD or click the ground to walk. ☰ → Controls for more.'));
  else return w.classList.remove('on');
  w.classList.add('on'); clearTimeout(UI.whereT); UI.whereT = setTimeout(() => w.classList.remove('on'), m ? 9000 : 7000);
};
UI.prompt = (text) => { const p = $('prompt'); if (text) { p.textContent = text; p.classList.add('on'); } else p.classList.remove('on'); };
UI.buildEmotes = () => { const b = $('emotes'); b.textContent = ''; FW.avatar.EMOTES.forEach((e, i) => { if (!i) return; b.append(h('button', { title: FW.avatar.EMOTE_NAMES[i] + ' (' + i + ')', onclick: () => FW.hooks.emote(i) }, e)); }); };
})();

// v12: market days. A banner for events running now or within a week in this city; "Go there" walks to the market.
FW.marketDays = function (c) {
  const old = document.getElementById('mday'); if (old) old.remove();
  const days = (c && c.market_days) || []; if (!days.length) return;
  const d = days.find((x) => x.live) || days[0], h = FW.h;
  const when = (s) => { const t = new Date(String(s).replace(' ', 'T')); return isNaN(t) ? s : t.toLocaleString([], { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }); };
  const k = c.markets.findIndex((m) => +m.id === +d.market_id), n = c.markets.length;
  const box = h('div', { id: 'mday', class: 'panel', role: 'region', 'aria-label': 'Market day',
      style: 'position:fixed;top:64px;left:50%;transform:translateX(-50%);z-index:30;max-width:min(92vw,420px);padding:12px 14px;font-size:14px;line-height:1.45' },
    h('b', null, (d.live ? '🎉 On now: ' : '📅 Coming up: ') + d.title),
    h('div', null, d.market + ' · ' + (d.live ? 'until ' + when(d.ends_at) : when(d.starts_at))),
    d.description ? h('div', { class: 'note' }, d.description) : null,
    d.sellers.length ? h('div', { class: 'note' }, d.sellers.length + ' seller(s) taking part' + (d.sellers.some((s) => s.offer) ? ': ' + d.sellers.filter((s) => s.offer).slice(0, 3).map((s) => s.name + ' (' + s.offer + ')').join(', ') : '')) : null,
    h('div', { style: 'display:flex;gap:8px;margin-top:8px' },
      k >= 0 ? h('button', { class: 'pri', onclick: () => { const P = (FW.build.mpos && FW.build.mpos[d.market_id]) || { mx: 0, mz: -45 }; FW.ui.setGoto({ x: P.mx, z: P.mz, label: d.market, auto: true }); FW.S.goto.auto = true; box.remove(); } }, 'Go there') : null,
      h('button', { onclick: () => box.remove() }, 'Close')));
  document.body.appendChild(box);
};

// v12 Later: who is live at a stall and which auctions are running in this city. Links open the product page.
FW.liveNow = function (c) {
  const old = document.getElementById('livenow'); if (old) old.remove();
  const live = (c && c.live_stalls) || [], auc = (c && c.auctions) || []; if (!live.length && !auc.length) return;
  const h = FW.h, money = (n) => '₦' + Number(n).toLocaleString();
  const safe = (u) => /^https:\/\//.test(u || '') ? u : null;
  const rows = live.slice(0, 3).map((l) => h('li', null, '🔴 ', h('b', null, l.seller), ' at ' + l.stall + ': ' + l.note + ' ',
      safe(l.video_url) ? h('a', { href: l.video_url, target: '_blank', rel: 'noopener noreferrer' }, 'Watch') : null,
      l.slug ? h('span', null, ' · ', h('a', { href: '/product/' + encodeURIComponent(l.slug), target: '_blank', rel: 'noopener' }, l.product)) : null))
    .concat(auc.slice(0, 3).map((a) => h('li', null, '🔨 ', h('a', { href: '/product/' + encodeURIComponent(a.slug), target: '_blank', rel: 'noopener' }, a.product),
      ' · ' + a.qty + ' ' + a.unit + ' · ' + (a.top ? 'top ' + money(a.top) : 'from ' + money(a.start_price)) + ' per ' + a.unit + ' · ' + a.seller)));
  const box = h('div', { id: 'livenow', class: 'panel', role: 'region', 'aria-label': 'Live now',
      style: 'position:fixed;bottom:84px;left:12px;z-index:30;max-width:min(92vw,360px);padding:10px 12px;font-size:14px;line-height:1.45' },
    h('b', null, 'Live now in ' + c.name),
    h('ul', { style: 'margin:6px 0;padding-left:16px' }, rows),
    h('button', { onclick: () => box.remove() }, 'Close'));
  document.body.appendChild(box);
};
