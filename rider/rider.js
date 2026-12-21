/* IQP Rider (v15.0, on rider.iqpbox.com since v15.1): sign in → apply → approved → go online → take nearby deliveries
   (several at once make a trip) → collect with the seller's pickup code → deliver with the buyer's handover code →
   earnings and ratings → withdraw to bank. Talks to /api/auth.php, /api/rider.php, /api/payouts.php and /api/push.php.
   Location is read only while the app is open: for nearby jobs when online, and every 15 s while carrying deliveries
   (the buyer sees it on their map only while the rider has their goods). Nothing tracks in the background. */
(function () {
  'use strict';
  const STATES = ['Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu',
    'FCT (Abuja)', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo',
    'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara'];
  const S = { me: null, csrf: '', tab: new URLSearchParams(location.search).get('tab') || 'jobs', pos: null, jobs: [], active: [], trip: null, timer: 0, watch: null, lastSent: 0, confirm: {}, login: {}, earn: null, map: null };
  if (!['jobs', 'active', 'earn', 'shifts', 'me'].includes(S.tab)) S.tab = 'jobs';
  S.helpOpen = new URLSearchParams(location.search).get('help') === '1';   // v15.7: a staff reply notification opens the help chat
  try { S.heatOn = localStorage.getItem('iqp_heat') !== '0'; } catch (_) { S.heatOn = true; }
  try { S.phoneLater = localStorage.getItem('iqp_phone_later') === '1'; } catch (_) {}
  const SITE = location.hostname.startsWith('rider.') ? location.protocol + '//' + location.host.replace(/^rider\./, '') : '';
  const $app = document.getElementById('app'), $tabs = document.getElementById('tabs'), $online = document.getElementById('online'), $toast = document.getElementById('toast');
  const naira = (n) => '₦' + Number(n || 0).toLocaleString('en-NG', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

  function h(tag, attrs, ...kids) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') el.className = v; else if (k.startsWith('on')) el.addEventListener(k.slice(2), v); else if (k === 'html') el.innerHTML = v; else el.setAttribute(k, v === true ? '' : v);
    }
    for (const k of kids.flat()) if (k != null && k !== false) el.append(k.nodeType ? k : document.createTextNode(String(k)));
    return el;
  }
  const toast = (t) => { $toast.textContent = t; $toast.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => $toast.classList.remove('on'), 3200); };

  async function get(action, params) {
    const q = new URLSearchParams(Object.assign({ action }, params || {}));
    const r = await fetch('/api/rider.php?' + q, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const d = await r.json().catch(() => ({ success: false, message: 'No connection. Check your data and try again.' }));
    if (r.status === 401) { S.me = null; render(); throw new Error(d.message); }
    if (!d.success) throw new Error(d.message || 'Something went wrong.');
    return d;
  }
  async function post(url, fields) {
    const fd = new FormData();
    for (const [k, v] of Object.entries(fields)) if (v != null) fd.append(k, v);
    fd.append('csrf_token', S.csrf);
    let r;
    try { r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': S.csrf } }); }
    catch (e) { throw new Error('No connection. Check your data and try again.'); }
    const d = await r.json().catch(() => ({ success: false, message: 'Something went wrong. Please try again.' }));
    if (!d.success) throw new Error(d.message || 'Something went wrong.');
    return d;
  }
  const act = (action, fields) => post('/api/rider.php', Object.assign({ action }, fields));
  const auth = (action, fields) => post('/api/auth.php', Object.assign({ action }, fields));

  /** Runs a button's job with a busy state and shows errors in $err (or a toast). */
  function busy(btn, $err, fn) {
    return async (e) => {
      if (e) e.preventDefault();
      if (btn.disabled) return;
      const label = btn.textContent; btn.disabled = true; btn.textContent = 'Please wait…'; if ($err) $err.textContent = '';
      try { await fn(); } catch (err) { if ($err) { $err.textContent = err.message; $err.focus && $err.focus(); } else toast(err.message); }
      finally { btn.disabled = false; btn.textContent = label; }
    };
  }

  const here = () => new Promise((ok) => {
    if (!navigator.geolocation) return ok(null);
    navigator.geolocation.getCurrentPosition((p) => ok({ lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy) }), () => ok(null), { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 });
  });
  const dirLink = (lat, lng) => 'https://www.google.com/maps/dir/?api=1&destination=' + lat + ',' + lng;

  // ── load ────────────────────────────────────────────────────────────
  async function load() {
    try {
      const a = await fetch('/api/auth.php?action=me', { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((r) => r.json());
      S.csrf = a.csrf_token || S.csrf; if (a.legal_version) S.legal = a.legal_version;
      if (!a.user) { S.me = null; render(); return; }
      const d = await get('me');
      S.me = d; S.csrf = d.csrf_token || S.csrf;
    } catch (e) { if (S.me) toast(e.message); S.me = null; }
    render();
    if (S.me && S.me.rider && S.me.rider.status === 'approved') { loadEarn(); await refresh(); if (S.me.rider.online || S.active.length) startOnline(false); }
  }

  async function refresh() {
    if (!(S.me && S.me.rider && S.me.rider.status === 'approved')) return;
    try {
      const a = await get('active'); S.active = a.jobs;
      S.trip = S.active.length > 1 ? await get('trip', S.pos ? { lat: S.pos.lat, lng: S.pos.lng } : {}) : null;
      if (S.active.length && S.watch == null) startOnline(false);
      if (S.me.rider.online) { const j = await get('jobs', S.pos ? { lat: S.pos.lat, lng: S.pos.lng } : {}); S.jobs = j.jobs;
        const offer = S.jobs.find((x) => x.offer);
        if (offer && S.lastOffer !== offer.id) { S.lastOffer = offer.id; try { navigator.vibrate && navigator.vibrate([300, 150, 300]); } catch (_) {} if (S.tab !== 'jobs') { S.tab = 'jobs'; S.sig = ''; } } }
    } catch (e) { toast(e.message); }
    // Redraw only when something changed, and never while the rider is typing a code or picking a photo.
    const sig = JSON.stringify([S.tab, S.active, S.jobs, S.me.rider.online]);
    const typing = $app.contains(document.activeElement) && /^(INPUT|SELECT)$/.test(document.activeElement.tagName);
    const filled = [...$app.querySelectorAll('input')].some((i) => (i.type === 'file' ? i.files.length : i.value));
    if (sig === S.sig || typing || filled) { renderTabs(); return; }
    S.sig = sig;
    if (S.tab !== 'earn') render(); else renderTabs();
  }

  // ── online / location ───────────────────────────────────────────────
  async function setOnline(on) {
    const pos = on ? await here() : S.pos;
    if (on && !pos) toast('Allow location so IQP can show deliveries near you.');
    S.pos = pos || S.pos;
    await act('online', { online: on ? '1' : '0', lat: S.pos ? S.pos.lat : '', lng: S.pos ? S.pos.lng : '' });
    S.me.rider.online = on;
    if (on) startOnline(true); else stopOnline();
    await refresh();
  }
  function startOnline(fresh) {
    clearInterval(S.timer); S.timer = setInterval(() => { if (!document.hidden) refresh(); }, 8000);   // v15.8: offers last 45 s
    if (navigator.geolocation && S.watch == null) {
      S.watch = navigator.geolocation.watchPosition((p) => {
        S.pos = { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy) }; moveMe();
        const busy = S.active.length > 0, gap = busy ? 15000 : 60000;
        if (Date.now() - S.lastSent > gap) {
          S.lastSent = Date.now();
          (busy ? act('ping', { lat: S.pos.lat, lng: S.pos.lng, accuracy: S.pos.acc }) : act('online', { online: '1', lat: S.pos.lat, lng: S.pos.lng })).catch(() => {});
        }
      }, () => {}, { enableHighAccuracy: true, maximumAge: 30000 });
    }
    if (!fresh && !S.pos) here().then((p) => { if (p) { S.pos = p; refresh(); } });
  }
  function stopOnline() {
    S.jobs = [];
    if (S.active.length) return;   // still carrying deliveries: keep sharing the position with those buyers
    clearInterval(S.timer); S.timer = 0; if (S.watch != null && navigator.geolocation) navigator.geolocation.clearWatch(S.watch); S.watch = null;
  }

  // ── map (v15.3) ──────────────────────────────────────────────────────
  let leafletP = null;
  const leaflet = () => leafletP || (leafletP = new Promise((ok, bad) => {
    if (window.L) return ok(window.L);
    const css = document.createElement('link'); css.rel = 'stylesheet'; css.href = '/assets/vendor/leaflet/leaflet.css'; document.head.append(css);
    const sc = document.createElement('script'); sc.src = '/assets/vendor/leaflet/leaflet.js'; sc.onload = () => ok(window.L); sc.onerror = () => { leafletP = null; bad(new Error('map')); }; document.head.append(sc);
  }));
  /** Draws a map into el: the rider (blue dot) and stops [{lat,lng,kind:'pick'|'drop',n}]. */
  function drawMap(el, stops, opts) {
    leaflet().then((L) => {
      if (!el.isConnected) return;
      if (S.map) { try { S.map.remove(); } catch (_) {} S.map = null; }
      const m = L.map(el, { zoomControl: false, attributionControl: false }); S.map = m;
      L.control.attribution({ position: 'topright', prefix: false }).addTo(m);
      const t = (S.me && S.me.tiles) || { url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: '© OpenStreetMap contributors' };
      L.tileLayer(t.url, { maxZoom: 19, attribution: t.attribution }).addTo(m);
      const pts = [];
      if (S.pos) { S.meMark = L.marker([S.pos.lat, S.pos.lng], { icon: L.divIcon({ className: '', html: '<div class="me-pin"></div>', iconSize: [22, 22], iconAnchor: [11, 11] }), keyboard: false, title: 'You' }).addTo(m); pts.push([S.pos.lat, S.pos.lng]); }
      for (const st of stops || []) {
        if (st.lat == null) continue;
        L.marker([st.lat, st.lng], { icon: L.divIcon({ className: '', html: '<div class="stop-pin ' + st.kind + '"><span>' + (st.n || (st.kind === 'pick' ? 'P' : 'D')) + '</span></div>', iconSize: [34, 34], iconAnchor: [17, 34] }), keyboard: false, title: st.kind === 'pick' ? 'Pickup' : 'Drop-off' }).addTo(m);
        pts.push([st.lat, st.lng]);
      }
      if (opts && opts.heat && S.heatOn) for (const c of opts.heat) {   // v15.7 busy areas (real deliveries, last 14 days)
        L.circle([c.lat, c.lng], { radius: 350 + 650 * c.w, color: c.open ? '#e8590c' : '#f59f00', weight: 1, fillOpacity: 0.12 + 0.3 * c.w, interactive: false }).addTo(m);
      }
      if (pts.length > 1) m.fitBounds(L.latLngBounds(pts).pad(0.25), { maxZoom: 16 }); else if (pts.length) m.setView(pts[0], 15); else m.setView([7.3775, 3.947], 12);   // Ibadan until we know where you are
      if (opts && opts.recenter) opts.recenter.onclick = () => { if (S.pos) m.setView([S.pos.lat, S.pos.lng], 16); else here().then((p) => { if (p) { S.pos = p; m.setView([p.lat, p.lng], 16); moveMe(); } }); };
    }).catch(() => { el.textContent = ''; el.append(h('p', { class: 'muted pad' }, 'The map could not load. Deliveries still work below.')); });
  }
  function moveMe() { if (S.meMark && S.pos) S.meMark.setLatLng([S.pos.lat, S.pos.lng]); }

  // ── earnings summary for the top strip ─────────────────────────────
  async function loadEarn() { try { S.earn = await get('earnings'); if (S.tab === 'jobs') { const t = document.querySelector('.today'); if (t) t.replaceWith(todayStrip()); } } catch (_) {} }
  const dayKey = (d) => d.toISOString().slice(0, 10);
  function sums() {
    const e = S.earn; if (!e) return null;
    const today = dayKey(new Date()), weekAgo = Date.now() - 6 * 864e5; let t = 0, tn = 0, w = 0;
    for (const j of e.jobs || []) { const d = String(j.delivered_at || '').slice(0, 10); if (!d) continue; const v = +j.fee + (+j.bonus || 0) + (+j.tip || 0); if (d === today) { t += v; tn++; } if (new Date(d).getTime() >= weekAgo - 864e5) w += v; }
    return { today: t, todayN: tn, week: w, balance: e.balance };
  }
  function todayStrip() {
    const x = sums();
    return h('div', { class: 'today', 'aria-label': 'Today' },
      h('div', { class: 'money' }, h('small', null, 'Today'), h('b', null, x ? naira(x.today) : '—')),
      h('div', null, h('small', null, 'Trips today'), h('b', null, x ? String(x.todayN) : '—')),
      h('div', { class: 'money' }, h('small', null, 'Balance'), h('b', null, x ? naira(x.balance) : '—')));
  }

  // ── screens ─────────────────────────────────────────────────────────
  function render() {
    S.sig = JSON.stringify([S.tab, S.active, S.jobs, S.me && S.me.rider && S.me.rider.online]);
    if (S.map) { try { S.map.remove(); } catch (_) {} S.map = null; S.meMark = null; }
    $app.textContent = '';
    $online.textContent = '';
    const r = S.me && S.me.rider;
    if (!S.me) return $app.append(signedOut());
    const outBtn = () => { const b = h('button', { class: 'btn alt small', style: 'margin-top:8px' }, 'Sign out'); b.addEventListener('click', busy(b, null, signOut)); return b; };
    const padded = (...k) => h('div', { class: 'pad' }, ...k);
    if (!r || r.status === 'rejected') { $tabs.hidden = true; return $app.append(padded(applyForm(r), outBtn())); }
    if (S.showPhone) { $tabs.hidden = true; return $app.append(padded(phoneCard(false))); }
    if (r.status === 'applied') {   // v15.4: the whole app while the documents are checked; only going online waits
      $online.append(h('span', { class: 'status' }, h('span', { class: 'dot' }), 'Being checked'));
      renderTabs();
      return $app.append(...[backBar()].filter(Boolean), S.tab === 'earn' ? earnView() : S.tab === 'shifts' ? shiftsView() : S.tab === 'me' ? profileView() : S.tab === 'active' ? activeView() : jobsView());
    }
    if (r.status === 'suspended') { $tabs.hidden = true; return $app.append(padded(h('div', { class: 'card' }, h('h1', null, 'Your rider account is suspended'), h('p', null, r.reason ? 'Reason: ' + r.reason : ''), h('p', { class: 'muted' }, 'Contact the IQP team from the Help page on iqpbox.com.')), outBtn())); }
    const sw = h('button', { class: 'status' + (r.online ? ' on' : ''), 'aria-pressed': r.online ? 'true' : 'false', 'aria-label': 'Status: ' + (r.online ? 'online' : 'offline') + ' (tap to switch)' }, h('span', { class: 'dot' }), r.online ? 'Online' : 'Offline');
    sw.addEventListener('click', busy(sw, null, () => setOnline(!r.online)));
    $online.append(sw);
    renderTabs();
    $app.append(...[backBar()].filter(Boolean), S.tab === 'active' ? activeView() : S.tab === 'earn' ? earnView() : S.tab === 'shifts' ? shiftsView() : S.tab === 'me' ? profileView() : jobsView());
  }

  // v15.11 Back: a button at the top of every tab except Home, and the phone's own back gesture, go to the tab before.
  S.hist = [];
  function go(tab) {
    if (tab !== S.tab) { S.hist.push(S.tab); try { history.pushState({ riderTab: tab }, ''); } catch (_) {} }
    S.tab = tab; render(); window.scrollTo(0, 0);
  }
  window.addEventListener('popstate', () => { if (!S.hist.length) return; S.tab = S.hist.pop(); render(); window.scrollTo(0, 0); });
  function backBar() {
    if (S.tab === 'jobs') return null;
    const b = h('button', { class: 'backbtn', type: 'button', 'aria-label': S.hist.length ? 'Back to the previous screen' : 'Back to Home' }, '← ', S.hist.length ? 'Back' : 'Home');
    b.addEventListener('click', () => { if (S.hist.length) history.back(); else go('jobs'); });
    return b;
  }

  function renderTabs() {
    $tabs.hidden = false; $tabs.textContent = '';
    const unread = (S.me && S.me.extras && S.me.extras.help_unread) || 0;
    for (const [id, i, l] of [['jobs', '🗺️', 'Home'], ['active', '📦', 'Orders'], ['earn', '💰', 'Earnings'], ['shifts', '📅', 'Shifts'], ['me', '👤', 'Profile']]) {
      const b = h('button', { 'aria-current': S.tab === id ? 'page' : null }, h('span', { class: 'i', 'aria-hidden': 'true' }, i), h('span', null, l, id === 'active' && S.active.length ? h('span', { class: 'n' }, S.active.length) : id === 'me' && unread ? h('span', { class: 'n', 'aria-label': unread + ' new help messages' }, unread) : null));
      b.addEventListener('click', () => go(id));
      $tabs.append(b);
    }
  }

  function signedOut() {
    $tabs.hidden = true;
    const L = S.login, $err = h('p', { class: 'err', role: 'alert', tabindex: '-1' });
    const wrap = h('div', null, h('div', { class: 'hero' }, h('h1', null, 'Deliver farm produce. Get paid for every trip.'),
      h('p', { class: 'muted' }, 'Collect from sellers\' shops and farms and bring the goods to buyers near you, by bike, car or truck.'),
      h('div', { class: 'perks' }, h('div', null, h('b', null, '₦'), 'See the fee before you accept'), h('div', null, h('b', null, '🔐'), 'Paid when the buyer gives the code'), h('div', null, h('b', null, '🕑'), 'Go online when you want'))));
    const body = h('div', { class: 'pad overlap' }); wrap.append(body);
    if (L.code) {
      const code = h('input', { id: 'lcode', class: 'code', inputmode: 'numeric', maxlength: '6', autocomplete: 'one-time-code' });
      const keep = h('input', { id: 'lkeep', type: 'checkbox', checked: true });
      const b = h('button', { class: 'btn', type: 'submit' }, 'Sign in');
      const f = h('form', { class: 'card', novalidate: true }, h('h2', { style: 'margin-top:0' }, '🔐 Check it\'s you'),
        h('p', { class: 'muted' }, L.how === 'app' ? 'Enter the 6-digit code from your authenticator app.' : 'We sent a 6-digit code to ' + L.code + '.'),
        h('label', { for: 'lcode' }, 'Code'), code, h('label', { class: 'check', for: 'lkeep' }, keep, h('span', null, 'Remember this phone for 30 days')), $err, b);
      f.addEventListener('submit', busy(b, $err, async () => { await auth('login_code', { code: code.value, remember: keep.checked ? '1' : '0' }); S.login = {}; await load(); }));
      const mail = h('button', { class: 'btn alt small', type: 'button' }, L.how === 'email' ? 'Email me a new code' : 'Email me a code instead');
      mail.addEventListener('click', busy(mail, $err, async () => { const d = await auth('login_code_resend', { channel: 'email' }); L.code = d.sent_to; L.how = 'email'; toast(d.message); render(); }));
      body.append(f, mail); return wrap;
    }
    if (L.join) { body.append(joinForm(L)); return wrap; }
    const email = h('input', { id: 'lemail', type: 'email', autocomplete: 'username', required: true, value: L.email || '' });
    const pass = h('input', { id: 'lpass', type: 'password', autocomplete: 'current-password', required: true });
    const b = h('button', { class: 'btn', type: 'submit' }, 'Sign in');
    const f = h('form', { class: 'card', novalidate: true }, h('h2', { style: 'margin-top:0' }, 'Sign in to IQP Rider'), h('p', { class: 'muted' }, 'Use your IQP Farms account (the same as on ' + (SITE ? SITE.replace(/^https?:\/\//, '') : 'iqpbox.com') + ').'),
      h('label', { for: 'lemail' }, 'Email'), email, h('label', { for: 'lpass' }, 'Password'), pass, $err, b);
    f.addEventListener('submit', busy(b, $err, async () => {
      if (!email.value || !pass.value) { (email.value ? pass : email).focus(); throw new Error('Enter your email and password.'); }
      L.email = email.value;
      const d = await auth('login', { email: email.value, password: pass.value });
      if (d.csrf_token) S.csrf = d.csrf_token;
      if (d.need_code) { L.code = d.sent_to; L.how = d.method || 'email'; render(); return; }
      await load();
    }));
    const join = h('button', { class: 'btn alt', type: 'button' }, 'New rider? Create your account');
    join.addEventListener('click', () => { L.join = true; render(); window.scrollTo(0, 0); });
    body.append(f, join, h('p', { class: 'muted', style: 'margin-top:16px' }, 'To ride you need a phone number, your NIN, a photo of your ID and a selfie. Already buy or sell on IQP? Sign in with that account.'));
    return wrap;
  }

  /** v15.3: create an IQP account without leaving the rider app (the same account works on iqpbox.com). */
  function joinForm(L) {
    const $err = h('p', { class: 'err', role: 'alert', tabindex: '-1' });
    const name = h('input', { id: 'jname', autocomplete: 'name', required: true, maxlength: '80' });
    const email = h('input', { id: 'jemail', type: 'email', autocomplete: 'email', required: true, value: L.email || '' });
    const phone = h('input', { id: 'jphone', type: 'tel', autocomplete: 'tel-national', inputmode: 'tel', required: true, placeholder: 'e.g. 0803 123 4567' });
    const pass = h('input', { id: 'jpass', type: 'password', autocomplete: 'new-password', required: true, minlength: '8' });
    const pass2 = h('input', { id: 'jpass2', type: 'password', autocomplete: 'new-password', required: true });
    const ok = h('input', { id: 'jok', type: 'checkbox', required: true });
    const legal = (SITE || '');
    const b = h('button', { class: 'btn', type: 'submit' }, 'Create my account');
    const f = h('form', { class: 'card', novalidate: true, 'data-rider': 'join' }, h('h2', { style: 'margin-top:0' }, 'Create your IQP account'),
      h('p', { class: 'muted' }, 'One account for IQP Rider and iqpbox.com. Next you confirm your phone and send your rider documents.'),
      h('label', { for: 'jname' }, 'Full name (as on your ID)'), name,
      h('label', { for: 'jemail' }, 'Email'), email,
      h('label', { for: 'jphone' }, 'Phone number (Nigeria)'), phone, h('p', { class: 'hint' }, 'Buyers and sellers call you on this number during a delivery.'),
      h('label', { for: 'jpass' }, 'Password'), pass, h('p', { class: 'hint' }, 'At least 8 characters, with a letter and a number.'),
      h('label', { for: 'jpass2' }, 'Password again'), pass2,
      h('label', { class: 'check', for: 'jok' }, ok, h('span', null, 'I have read and accept the ',
        h('a', { href: legal + '/terms', target: '_blank', rel: 'noopener' }, 'Terms'), ' and the ', h('a', { href: legal + '/privacy', target: '_blank', rel: 'noopener' }, 'Privacy Policy'), '.')),
      $err, b);
    f.addEventListener('submit', busy(b, $err, async () => {
      const miss = [[name.value.trim().length < 2, name, 'Enter your full name.'], [!/^\S+@\S+\.\S+$/.test(email.value.trim()), email, 'Enter a valid email.'],
        [phone.value.replace(/\D/g, '').length < 10, phone, 'Enter your phone number.'], [pass.value.length < 8 || !/[A-Za-z]/.test(pass.value) || !/\d/.test(pass.value), pass, 'Use at least 8 characters with a letter and a number.'],
        [pass.value !== pass2.value, pass2, 'The two passwords are not the same.'], [!ok.checked, ok, 'Tick the box to accept the Terms and Privacy Policy.']].find((m) => m[0]);
      if (miss) { miss[1].focus(); throw new Error(miss[2]); }
      if (!S.legal) { const a = await fetch('/api/auth.php?action=me', { credentials: 'same-origin' }).then((r) => r.json()); S.csrf = a.csrf_token || S.csrf; S.legal = a.legal_version; }
      const d = await auth('register', { name: name.value.trim(), email: email.value.trim(), phone: phone.value, country: 'NG', password: pass.value, password2: pass2.value, confirm_password: pass2.value,
        role: 'buyer', accept_terms: S.legal || '' });
      if (d.csrf_token) S.csrf = d.csrf_token;
      S.login = {};
      if (d.phone && d.phone.sms_ready && !d.phone.verified) S.phone = { num: phone.value, sent: 'We texted a code to ' + (d.phone.masked || 'your phone') + '.' };
      toast('Welcome to IQP Rider.'); await load();
    }));
    const back = h('button', { class: 'btn alt small', type: 'button', style: 'margin-top:4px' }, 'I already have an account: sign in');
    back.addEventListener('click', () => { L.join = false; render(); });
    return h('div', null, f, back);
  }

  /** Confirm the phone number inside the app (texted code), since buyers and sellers call riders. */
  function phoneCard(fromApply) {
    const $err = h('p', { class: 'err', role: 'alert', tabindex: '-1' }), P = S.phone || (S.phone = {});
    const ph = (S.me && S.me.phone) || {};
    const card = h('div', { class: 'card', 'data-rider': 'phone' }, h('h1', null, 'Confirm your phone number'),
      h('p', null, 'Buyers and sellers call riders, so your number must be confirmed before your first delivery.'),
      ph.texts === false ? h('p', { class: 'muted' }, 'Text messages are not working on IQP yet. Carry on now: IQP staff will call ' + (ph.masked || 'your number') + ' to confirm it when they check your documents.') : null);
    const later = h('button', { class: 'btn alt small', type: 'button' }, fromApply ? 'Confirm later and continue' : 'Back');
    later.addEventListener('click', () => { if (fromApply) { S.phoneLater = true; try { localStorage.setItem('iqp_phone_later', '1'); } catch (_) {} } S.showPhone = false; S.phone = null; render(); });
    if (ph.texts === false) { card.append(later); return card; }
    if (!P.sent) {
      const num = h('input', { id: 'pnum', type: 'tel', autocomplete: 'tel', placeholder: 'e.g. 0803 123 4567', value: P.num || '' });
      const b = h('button', { class: 'btn' }, 'Text me a code');
      b.addEventListener('click', busy(b, $err, async () => { P.num = num.value; const d = await auth('phone_change', { phone: num.value, country: 'NG' }); P.sent = d.message; render(); }));
      card.append(h('label', { for: 'pnum' }, 'Your phone number (Nigeria)'), num, $err, b);
    } else {
      const code = h('input', { id: 'pcode', class: 'code', inputmode: 'numeric', maxlength: '6', autocomplete: 'one-time-code' });
      const b = h('button', { class: 'btn' }, 'Confirm');
      b.addEventListener('click', busy(b, $err, async () => { await auth('phone_verify', { code: code.value }); S.phone = null; S.showPhone = false; toast('Phone number confirmed.'); await load(); }));
      const again = h('button', { class: 'btn alt small' }, 'Use another number');
      again.addEventListener('click', () => { S.phone = { num: P.num }; render(); });
      card.append(h('p', { class: 'muted' }, P.sent), h('label', { for: 'pcode' }, 'Code'), code, $err, b, h('p'), again,
        h('p', { class: 'hint' }, 'No text? You can carry on and confirm later; IQP staff can also confirm your number by calling you.'));
    }
    card.append(h('p'), later);
    return card;
  }

  async function signOut() {
    stopOnline(); S.active = []; stopOnline();
    try { if (S.me && S.me.rider && S.me.rider.online) await act('online', { online: '0' }); } catch (_) {}
    try { await auth('logout', {}); } catch (_) {}
    S.me = null; S.login = {}; location.replace('/');
  }

  /** While the phone is not confirmed: what it blocks and how to fix it (texted code, or staff call). */
  function phoneNote() {
    const ph = (S.me && S.me.phone) || {};
    if (!S.me || S.me.user.phone_ok) return null;
    const b = h('button', { class: 'btn small', type: 'button' }, ph.texts === false ? 'How to confirm it' : 'Confirm my phone');
    b.addEventListener('click', () => { S.showPhone = true; render(); window.scrollTo(0, 0); });
    return h('div', { class: 'card', 'data-rider': 'phone-note', style: 'border:2px solid var(--sun-2)' }, h('span', { class: 'pill wait' }, 'PHONE NOT CONFIRMED'),
      h('h2', { style: 'margin:8px 0 4px' }, 'Confirm your phone to start deliveries'),
      h('p', { class: 'muted' }, ph.texts === false ? 'Text messages are not working on IQP yet. IQP staff will call ' + (ph.masked || 'your number') + ' to confirm it; then you can go online.' : 'You can look around now. Going online and taking deliveries opens once your number is confirmed.'), b);
  }

  function waiting(r) {
    return h('div', { class: 'card' }, h('span', { class: 'pill wait' }, 'BEING CHECKED'), h('h1', null, 'Thanks — we are checking your documents'),
      h('p', null, 'The IQP team checks your NIN, ID and selfie, usually within 2 working days. You will get a notification when you can start.'),
      h('p', { class: 'muted' }, 'Vehicle: ' + r.vehicle_label + (r.plate ? ' · ' + r.plate : '') + ' · ' + r.state + (r.lga ? ', ' + r.lga : '')));
  }
  /** v15.4: take the selfie live with the front camera (getUserMedia). Only if the phone has no usable camera in the
   *  browser does it fall back to the phone's own camera app (file input with capture="user"). */
  function selfieTaker() {
    let blob = null, stream = null;
    const out = h('div', { class: 'selfie' });
    const preview = h('img', { alt: 'Your selfie', style: 'display:none;width:100%;max-width:320px;border-radius:14px;margin:6px 0' });
    const video = h('video', { autoplay: true, playsinline: true, muted: true, style: 'display:none;width:100%;max-width:320px;border-radius:14px;transform:scaleX(-1);background:#000' });
    const start = h('button', { id: 'selbtn', class: 'btn alt', type: 'button' }, '📷 Take my selfie');
    const snap = h('button', { class: 'btn', type: 'button', style: 'display:none' }, 'Take the photo');
    const fallback = h('input', { id: 'sel', type: 'file', accept: 'image/*', capture: 'user', style: 'display:none' });
    const note = h('p', { class: 'hint', style: 'display:none' });
    const stop = () => { if (stream) stream.getTracks().forEach((t) => t.stop()); stream = null; video.srcObject = null; video.style.display = 'none'; snap.style.display = 'none'; };
    const useFile = (why) => { stop(); note.textContent = why; note.style.display = 'block'; fallback.style.display = 'block'; start.style.display = 'none'; };
    start.addEventListener('click', async () => {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return useFile('This browser cannot open the camera here. Use the button below to take the selfie with your phone camera.');
      try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 960 }, height: { ideal: 960 } }, audio: false });
        video.srcObject = stream; video.style.display = 'block'; snap.style.display = 'flex'; start.style.display = 'none'; preview.style.display = 'none';
      } catch (e) {
        useFile(e && e.name === 'NotAllowedError' ? 'Camera access was refused. Allow the camera for rider.iqpbox.com, or take the selfie with your phone camera below.' : 'The camera could not start. Take the selfie with your phone camera below.');
      }
    });
    snap.addEventListener('click', () => {
      const w = video.videoWidth || 640, hh = video.videoHeight || 640, c = document.createElement('canvas');
      c.width = w; c.height = hh; const x = c.getContext('2d'); x.translate(w, 0); x.scale(-1, 1); x.drawImage(video, 0, 0, w, hh);
      c.toBlob((b) => { blob = b; preview.src = URL.createObjectURL(b); preview.style.display = 'block'; stop(); start.textContent = '🔄 Take it again'; start.style.display = 'flex'; }, 'image/jpeg', 0.88);
    });
    fallback.addEventListener('change', () => { blob = fallback.files[0] || null; if (blob) { preview.src = URL.createObjectURL(blob); preview.style.display = 'block'; } });
    out.append(video, preview, start, snap, note, fallback);
    window.addEventListener('pagehide', stop);
    return { el: out, file: () => blob ? (blob instanceof File ? blob : new File([blob], 'selfie.jpg', { type: 'image/jpeg' })) : null, focusEl: () => (fallback.style.display === 'block' ? fallback : start) };
  }

  function applyForm(r) {
    const me = S.me, $err = h('p', { class: 'err', role: 'alert', tabindex: '-1' });
    if (!me.user.phone_ok && !S.phoneLater) return phoneCard(true);
    // v15.11: the rider chooses which ID they show (same list and rules as app/Support/IdTypes.php)
    const IDS = [['nin', 'NIN (National Identity Number)', '11 digits', /^\d{11}$/], ['passport', 'International passport', 'For example A12345678', /^[A-Z0-9]{6,9}$/],
      ['drivers_licence', "Driver's licence", 'For example ABC12345AA67', /^[A-Z0-9]{8,15}$/], ['voters_card', "Voter's card (PVC)", 'The VIN printed on the card', /^[A-Z0-9]{16,24}$/],
      ['national_id', 'National ID card from another country', 'The number on the card', /^[A-Z0-9]{5,20}$/]];
    const idt = h('select', { id: 'idt', required: true }, IDS.map(([k, l]) => h('option', { value: k }, l)));
    const nin = h('input', { id: 'nin', autocomplete: 'off', maxlength: '30', required: true, inputmode: 'numeric', 'aria-describedby': 'ninhint' });
    const ninLab = h('label', { for: 'nin' }, 'NIN number'), ninHint = h('p', { class: 'hint', id: 'ninhint' }, '11 digits');
    const cur = () => IDS.find((x) => x[0] === idt.value) || IDS[0];
    idt.addEventListener('change', () => { const c = cur(); ninLab.textContent = (c[0] === 'nin' ? 'NIN' : c[1]) + ' number'; ninHint.textContent = c[2]; nin.inputMode = /^\d/.test(c[2]) ? 'numeric' : 'text'; nin.value = ''; });
    const clean = () => nin.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    const veh = h('select', { id: 'veh', required: true }, h('option', { value: '' }, 'Choose…'), Object.entries(me.vehicles).map(([k, v]) => h('option', { value: k }, v)));
    const plate = h('input', { id: 'plate', autocomplete: 'off', maxlength: '16', placeholder: 'e.g. ABC-123XY' });
    const st = h('select', { id: 'st', required: true }, h('option', { value: '' }, 'Choose…'), STATES.map((s) => h('option', { value: s }, s)));
    const lga = h('input', { id: 'lga', maxlength: '64', placeholder: 'e.g. Ibadan North' });
    const idp = h('input', { id: 'idp', type: 'file', accept: 'image/*', capture: 'environment', required: true });
    const selfie = selfieTaker();   // v15.4: a live selfie with the front camera, not a photo from the gallery
    const ok = h('input', { id: 'ok', type: 'checkbox', required: true });
    const btn = h('button', { class: 'btn', type: 'submit' }, 'Send my application');
    const form = h('form', { class: 'card', novalidate: true },
      r && r.status === 'rejected' ? h('p', { class: 'err', style: 'display:block' }, 'Your last application needs a fix: ' + (r.reason || '') + '. Please apply again.') : null,
      h('h1', null, 'Become an IQP Rider'),
      h('p', { class: 'muted' }, 'Hi ' + (me.user.name || '').split(' ')[0] + '. This takes about 3 minutes.'),
      h('label', { for: 'idt' }, 'ID you will show'), idt,
      ninLab, nin, ninHint,
      h('label', { for: 'veh' }, 'Your vehicle'), veh,
      h('label', { for: 'plate' }, 'Plate number (if it has one)'), plate,
      h('label', { for: 'st' }, 'State you ride in'), st,
      h('label', { for: 'lga' }, 'Local government area'), lga,
      h('label', { for: 'idp' }, 'Photo of your ID'), idp, h('p', { class: 'hint' }, 'A photo of the same ID you chose above (for a passport, the page with your photo). All four corners in the picture.'),
      h('label', { for: 'selbtn' }, 'Selfie'), selfie.el, h('p', { class: 'hint' }, 'Taken now with your front camera: your face only, in good light, no cap or sunglasses.'),
      h('label', { class: 'check', for: 'ok' }, ok, h('span', null, 'I agree that IQP checks my ID and selfie to keep buyers and sellers safe. Only IQP staff can see them. I have read the ',
        h('a', { href: '/terms', target: '_blank', rel: 'noopener' }, 'Terms'), ' and ', h('a', { href: '/privacy', target: '_blank', rel: 'noopener' }, 'Privacy Policy'), '.')),
      $err, btn);
    form.addEventListener('submit', busy(btn, $err, async () => {
      const miss = [[!cur()[3].test(clean()), nin, 'Check your ' + (cur()[0] === 'nin' ? 'NIN' : cur()[1]) + ' number (' + cur()[2] + ').'], [!veh.value, veh, 'Choose your vehicle.'], [!st.value, st, 'Choose your state.'],
        [!idp.files[0], idp, 'Add a photo of your ID.'], [!selfie.file(), selfie.focusEl(), 'Take your selfie.'], [!ok.checked, ok, 'Tick the box to agree.']].find((m) => m[0]);
      if (miss) { miss[1].focus(); throw new Error(miss[2]); }
      const d = await post('/api/rider.php', { action: 'apply', id_type: idt.value, id_number: clean(), vehicle: veh.value, plate: plate.value, state: st.value, lga: lga.value, id_photo: idp.files[0], selfie: selfie.file() });
      toast(d.message); await load();
    }));
    return form;
  }

  const chips = (j) => h('div', { class: 'chips' },
    j.trip_km != null ? h('span', { class: 'chip' }, '🛣️ ' + j.trip_km + ' km trip') : null,
    j.to_pickup_km != null ? h('span', { class: 'chip' }, '📍 ' + j.to_pickup_km + ' km away') : null,
    j.kg ? h('span', { class: 'chip' }, '⚖️ ' + j.kg + ' kg') : null,
    j.fits ? h('span', { class: 'chip hot' }, '➕ Fits your trip') : null);

  function jobsView() {
    const r = S.me.rider, wrap = h('div');
    wrap.append(todayStrip());
    const mapEl = h('div', { class: 'map', role: 'img', 'aria-label': 'Map with your position' }), rc = h('button', { class: 'recenter', 'aria-label': 'Show where I am', type: 'button' }, '◎');
    wrap.append(h('div', { class: 'mapwrap' }, mapEl, h('div', { class: 'mapnote' }, r.online ? (S.jobs.length ? S.jobs.length + ' deliver' + (S.jobs.length === 1 ? 'y' : 'ies') + ' near you' : 'Looking for deliveries…') : 'You are offline'), rc));
    const heatBtn = h('button', { class: 'heat-btn' + (S.heatOn ? ' on' : ''), type: 'button', 'aria-pressed': S.heatOn ? 'true' : 'false' }, '🔥 Busy areas');
    heatBtn.addEventListener('click', () => { S.heatOn = !S.heatOn; try { localStorage.setItem('iqp_heat', S.heatOn ? '1' : '0'); } catch (_) {} render(); });
    mapEl.parentNode.append(heatBtn);
    const stops = S.active.map((j, i) => j.status === 'accepted' ? { lat: j.pickup_lat, lng: j.pickup_lng, kind: 'pick', n: i + 1 } : { lat: j.drop_lat, lng: j.drop_lng, kind: 'drop', n: i + 1 });
    if (S.heatOn && r.status === 'approved') get('heat').then((d) => { S.heat = d.cells; if (mapEl.isConnected) drawMap(mapEl, stops, { recenter: rc, heat: S.heat }); }).catch(() => {});
    drawMap(mapEl, stops, { recenter: rc, heat: S.heat });
    const ex = S.me.extras;
    if (ex && ex.rush_now && ex.bonus && ex.bonus.rush_pct > 0) wrap.append(h('div', { class: 'rush', role: 'status' }, '⚡ Rush hour: IQP adds ' + ex.bonus.rush_pct + '% to every delivery you finish now.'));
    const sheet = h('div', { class: 'sheet' }); wrap.append(sheet);
    if (r.status === 'applied') { sheet.append(waiting(r)); const n = phoneNote(); if (n) sheet.append(n); return wrap; }
    if (!r.online && !S.me.user.phone_ok) { sheet.append(phoneNote()); return wrap; }
    if (!r.online) {
      const go = h('button', { class: 'go-btn', type: 'button', 'aria-label': 'Go online' }, 'GO');
      go.addEventListener('click', busy(go, null, () => setOnline(true)));
      sheet.append(h('div', { class: 'go' }, go, h('h2', { style: 'margin:4px 0 0' }, 'Go online to get deliveries'),
        h('p', { class: 'muted', style: 'margin:0' }, 'IQP reads your location only while this app is open.')));
      return wrap;
    }
    sheet.append(h('div', { class: 'sheet-h' }, h('h1', null, 'Deliveries near you'), h('span', { class: 'muted' }, S.pos ? 'nearest first' : 'allow location')));
    if (!S.jobs.length) sheet.append(h('div', { class: 'card empty' }, h('span', { class: 'i', 'aria-hidden': 'true' }, '📭'), h('p', null, 'No deliveries near you right now. Keep the app open; new ones appear here.')));
    for (const j of S.jobs) {
      if (j.offer) { sheet.append(offerCard(j)); continue; }
      const $err = h('p', { class: 'err', role: 'alert' }), b = h('button', { class: 'btn' }, 'Accept delivery');
      b.addEventListener('click', busy(b, $err, async () => { const d = await act('accept', { job: j.id }); S.active = d.jobs; toast(d.message); go('active'); refresh(); }));
      sheet.append(h('article', { class: 'card order' },
        h('div', { class: 'head' }, h('div', { class: 'fee' }, naira(+j.fee + (+j.rush_bonus || 0)), h('small', null, 'you earn' + (j.rush_bonus > 0 ? ' (incl. ' + naira(j.rush_bonus) + ' rush bonus)' : ''))), h('span', { class: 'pill' }, 'NEW')),
        h('div', { class: 'body' }, chips(j),
          h('ul', { class: 'route' }, h('li', null, h('b', null, j.seller), h('span', null, 'Pickup · exact place shown after you accept')), h('li', { class: 'drop' }, h('b', null, 'Buyer'), h('span', null, 'Drop-off · shown after you collect'))),
          h('ul', { class: 'items' }, j.items.map((t) => h('li', null, t))), $err, b)));
    }
    return wrap;
  }

  function track(step) {   // 1 accepted, 2 collected, 3 delivered
    const s = (n, l) => h('div', { class: 's' + (step > n ? ' on' : step === n ? ' now' : '') }, h('i', null, step > n ? '✓' : String(n)), l);
    return h('div', { class: 'track', role: 'img', 'aria-label': 'Step ' + step + ' of 3' }, s(1, 'Go to pickup'), h('div', { class: 'bar' + (step > 1 ? ' on' : '') }), s(2, 'Deliver'), h('div', { class: 'bar' + (step > 2 ? ' on' : '') }), s(3, 'Paid'));
  }

  function activeView() {
    const wrap = h('div', { class: 'pad' }, h('h1', null, 'My orders'));
    if (S.active.length) {
      const mapEl = h('div', { class: 'map small', role: 'img', 'aria-label': 'Map of your stops' });
      wrap.append(mapEl);
      drawMap(mapEl, S.active.map((j, i) => j.status === 'accepted' ? { lat: j.pickup_lat, lng: j.pickup_lng, kind: 'pick', n: i + 1 } : { lat: j.drop_lat, lng: j.drop_lng, kind: 'drop', n: i + 1 }));
    }
    if (S.trip && S.trip.stops.length > 1) {
      wrap.append(h('div', { class: 'card', 'data-trip': '1' }, h('h2', { style: 'margin-top:0' }, '🗺️ Your trip: ' + S.trip.stops.length + ' stops'),
        h('ul', { class: 'route' }, S.trip.stops.map((st) => h('li', { class: st.kind === 'pickup' ? '' : 'drop' }, h('b', null, st.label), h('span', null, st.ref + (st.km_from_last != null ? ' · ' + st.km_from_last + ' km' : ''))))),
        h('a', { class: 'btn dark', href: S.trip.directions, target: '_blank', rel: 'noopener' }, '🧭 Directions for the whole trip'),
        h('p', { class: 'hint' }, 'Nearest allowed stop first; a delivery is added once you collect it.')));
    }
    if (!S.active.length) wrap.append(h('div', { class: 'card empty' }, h('span', { class: 'i', 'aria-hidden': 'true' }, '🛵'), h('p', null, 'No orders yet. Accept one from Home.')));
    for (const j of S.active) wrap.append(j.status === 'accepted' ? collectCard(j) : deliverCard(j));
    return wrap;
  }

  function collectCard(j) {
    const $err = h('p', { class: 'err', role: 'alert', tabindex: '-1' }), code = h('input', { id: 'pc' + j.id, class: 'code', inputmode: 'numeric', maxlength: '4', autocomplete: 'off' });
    const b = h('button', { class: 'btn' }, 'I collected the goods');
    b.addEventListener('click', busy(b, $err, async () => {
      if (!/^\d{4}$/.test(code.value)) { code.focus(); throw new Error('Enter the seller\'s 4-digit pickup code.'); }
      const d = await act('pickup', { job: j.id, code: code.value }); S.active = d.jobs; toast(d.message); render();
      const p = await here(); if (p) { S.pos = p; S.lastSent = Date.now(); act('ping', { lat: p.lat, lng: p.lng, accuracy: p.acc }).catch(() => {}); }   // the buyer's map starts now
    }));
    const give = h('button', { class: 'btn alt small' }, S.confirm[j.id] ? 'Tap again to give it back' : 'Give back');
    give.addEventListener('click', busy(give, $err, async () => {
      if (!S.confirm[j.id]) { S.confirm[j.id] = 1; give.textContent = 'Tap again to give it back'; setTimeout(() => { S.confirm[j.id] = 0; }, 5000); return; }
      const d = await act('release', { job: j.id }); S.confirm[j.id] = 0; toast(d.message); await refresh();
    }));
    return h('article', { class: 'card order' }, h('div', { class: 'head' }, h('div', { class: 'fee' }, naira(j.fee)), h('span', { class: 'pill wait' }, 'GO TO PICKUP')),
      h('div', { class: 'body' }, track(1),
        h('ul', { class: 'route' }, h('li', null, h('b', null, j.seller), h('span', null, j.pickup_address)), h('li', { class: 'drop' }, h('b', null, 'Buyer'), h('span', null, 'Shown after you collect'))),
        h('ul', { class: 'items' }, j.items.map((t) => h('li', null, t))),
        h('div', { class: 'actions' }, h('a', { class: 'btn dark small', href: dirLink(j.pickup_lat, j.pickup_lng), target: '_blank', rel: 'noopener' }, '🧭 Directions'),
          j.seller_phone ? h('a', { class: 'btn alt small', href: 'tel:' + j.seller_phone }, '📞 Call seller') : h('span')),
        h('label', { for: 'pc' + j.id }, 'Seller\'s pickup code'), code, h('p', { class: 'hint' }, 'The seller reads it from their order page when they hand you the goods. Check the items first.'),
        $err, b, h('p'), give));
  }

  function deliverCard(j) {
    const $err = h('p', { class: 'err', role: 'alert', tabindex: '-1' }), code = h('input', { id: 'dc' + j.id, class: 'code', inputmode: 'numeric', maxlength: '6', autocomplete: 'off' });
    const photo = h('input', { id: 'ph' + j.id, type: 'file', accept: 'image/jpeg,image/png,image/webp', capture: 'environment' });
    const finish = async (withCode) => {
      if (withCode && !/^\d{6}$/.test(code.value)) { code.focus(); throw new Error('Enter the buyer\'s 6-digit code.'); }
      if (!withCode && !photo.files[0]) { photo.focus(); throw new Error('Take a photo of the goods where you left them.'); }
      const p = await here();
      const d = await act('deliver', { job: j.id, code: withCode ? code.value : '', photo: photo.files[0] || null, lat: p ? p.lat : '', lng: p ? p.lng : '', accuracy: p ? p.acc : '' });
      toast(d.message); loadEarn(); await refresh(); go('earn');
    };
    const b = h('button', { class: 'btn' }, 'Delivered'), drop = h('button', { class: 'btn alt small' }, 'Buyer not there? Leave with a photo');
    b.addEventListener('click', busy(b, $err, () => finish(true)));
    drop.addEventListener('click', busy(drop, $err, () => finish(false)));
    return h('article', { class: 'card order' }, h('div', { class: 'head' }, h('div', { class: 'fee' }, naira(j.fee)), h('span', { class: 'pill' }, 'DELIVER')),
      h('div', { class: 'body' }, track(2),
        h('ul', { class: 'route' }, h('li', null, h('b', null, j.seller), h('span', null, 'Collected')), h('li', { class: 'drop' }, h('b', null, j.buyer || 'Buyer'), h('span', null, j.drop_address || ''))),
        h('ul', { class: 'items' }, j.items.map((t) => h('li', null, t))),
        h('div', { class: 'actions' }, j.drop_lat != null ? h('a', { class: 'btn dark small', href: dirLink(j.drop_lat, j.drop_lng), target: '_blank', rel: 'noopener' }, '🧭 Directions') : h('span'),
          j.buyer_phone ? h('a', { class: 'btn alt small', href: 'tel:' + j.buyer_phone }, '📞 Call buyer') : h('span')),
        h('label', { for: 'dc' + j.id }, 'Buyer\'s 6-digit code'), code, h('p', { class: 'hint' }, 'Ask for it only when the goods are in the buyer\'s hands. That confirms the delivery and pays you.'),
        h('label', { for: 'ph' + j.id }, 'Photo (optional with the code)'), photo,
        $err, b, h('p'), drop, h('p', { class: 'hint' }, 'With a photo only, you are paid when the buyer confirms delivery.')));
  }

  // v15.8: a delivery offered to this rider alone, with a countdown
  function offerCard(j) {
    const $err = h('p', { class: 'err', role: 'alert' }), ok = h('button', { class: 'btn' }, 'Accept'), no = h('button', { class: 'btn alt' }, 'Decline');
    const left = h('b', { class: 'count', 'aria-live': 'off' }, String(j.offer_left)), until = Date.now() + j.offer_left * 1000;
    const bar = h('div', { class: 'offer-bar' }, h('i', { style: 'animation-duration:' + j.offer_left + 's' }));
    const t = setInterval(() => { const s = Math.max(0, Math.round((until - Date.now()) / 1000)); if (!left.isConnected) return clearInterval(t); left.textContent = String(s); if (!s) { clearInterval(t); refresh(); } }, 500);
    ok.addEventListener('click', busy(ok, $err, async () => { const d = await act('accept', { job: j.id }); S.active = d.jobs; toast(d.message); go('active'); refresh(); }));
    no.addEventListener('click', busy(no, $err, async () => { const d = await act('decline', { job: j.id }); toast(d.message); S.jobs = S.jobs.filter((x) => x.id !== j.id); render(); }));
    return h('article', { class: 'card order offer', 'aria-label': 'Delivery offered to you' },
      h('div', { class: 'head' }, h('div', { class: 'fee' }, naira(+j.fee + (+j.rush_bonus || 0)), h('small', null, 'you earn' + (j.boost > 0 ? ' (incl. ' + naira(j.boost) + ' IQP boost)' : '') + (j.rush_bonus > 0 ? ' (incl. ' + naira(j.rush_bonus) + ' rush bonus)' : ''))),
        h('span', { class: 'pill hot' }, 'FOR YOU · ', left, ' s')),
      bar, h('div', { class: 'body' }, chips(j),
        h('ul', { class: 'route' }, h('li', null, h('b', null, j.seller), h('span', null, 'Pickup · packed and waiting')), h('li', { class: 'drop' }, h('b', null, 'Buyer'), h('span', null, 'Drop-off · shown after you collect'))),
        h('ul', { class: 'items' }, j.items.map((x) => h('li', null, x))), $err, h('div', { class: 'two' }, no, ok)));
  }

  function weekBars(jobs) {
    const days = [], by = {};
    for (const j of jobs || []) { const d = String(j.delivered_at || '').slice(0, 10); if (d) by[d] = (by[d] || 0) + +j.fee; }
    for (let i = 6; i >= 0; i--) { const d = new Date(Date.now() - i * 864e5); days.push([dayKey(d), d.toLocaleDateString('en-NG', { weekday: 'short' }).slice(0, 2)]); }
    const max = Math.max(1, ...days.map(([k]) => by[k] || 0));
    return h('div', { role: 'img', 'aria-label': 'Earnings for the last 7 days: ' + days.map(([k, l]) => l + ' ' + naira(by[k] || 0)).join(', ') },
      h('div', { class: 'bars' }, days.map(([k]) => h('div', { class: by[k] ? '' : 'zero', style: 'height:' + Math.max(3, Math.round((by[k] || 0) / max * 100)) + '%' }))),
      h('div', { class: 'bars-l' }, days.map(([, l]) => h('span', null, l))));
  }

  function earnView() {
    const wrap = h('div', { class: 'pad' }, h('h1', null, 'Earnings'), h('p', { class: 'loading' }, 'Loading…'));
    (async () => {
      try {
        const [e, p] = await Promise.all([get('earnings'), fetch('/api/payouts.php?action=summary', { credentials: 'same-origin' }).then((r) => r.json()).catch(() => ({}))]);
        S.earn = e; const x = sums();
        wrap.textContent = '';
        const $err = h('p', { class: 'err', role: 'alert', tabindex: '-1' });
        wrap.append(h('h1', null, 'Earnings'), h('div', { class: 'card wallet' }, h('p', { class: 'muted', style: 'margin:0' }, 'You can withdraw'), h('div', { class: 'big' }, naira(e.balance)),
          h('p', { class: 'muted', style: 'margin:4px 0 0' }, 'Today ' + naira(x.today) + ' · last 7 days ' + naira(x.week) + ' · ' + e.deliveries + ' deliveries in total')));
        wrap.append(h('div', { class: 'card' }, h('b', null, 'Last 7 days'), weekBars(e.jobs)));
        if (p && p.success) {
          if (!p.account) wrap.append(bankForm(p, $err));
          else {
            const b = h('button', { class: 'btn sun' }, 'Withdraw ' + naira(e.balance) + ' to ' + p.account.bank_name + ' •••' + p.account.last4);
            if (e.balance < p.minimum) { b.disabled = true; b.textContent = 'Withdraw from ' + naira(p.minimum); }
            b.addEventListener('click', busy(b, $err, async () => { const d = await post('/api/payouts.php', { action: 'request', amount: e.balance }); toast(d.message || 'Payout requested.'); render(); }));
            wrap.append($err, b);
          }
        }
        wrap.append(h('h2', null, 'Deliveries'), e.jobs.length ? h('ul', { class: 'list card' }, e.jobs.map((j) => h('li', null,
          h('span', null, j.order_ref, h('br'), h('span', { class: 'muted' }, String(j.delivered_at || '').slice(0, 16) + (j.earned_at ? '' : ' · waiting for buyer'))),
          h('b', null, naira(+j.fee + (+j.bonus || 0) + (+j.tip || 0)), (+j.bonus || +j.tip) ? h('small', { class: 'muted', style: 'display:block;font-weight:400' }, [+j.bonus ? '+' + naira(j.bonus) + ' bonus' + (j.bonus_note ? ' (' + j.bonus_note + ')' : '') : '', +j.tip ? '+' + naira(j.tip) + ' tip 🎉' : ''].filter(Boolean).join(' · ')) : null)))) : h('p', { class: 'muted' }, 'Your deliveries appear here.'));
      } catch (err) { wrap.textContent = ''; wrap.append(h('p', { class: 'err' }, err.message)); }
    })();
    return wrap;
  }

  function profileView() {
    const r = S.me.rider, name = S.me.user.name || '';
    const wrap = h('div', { class: 'pad' }, h('h1', null, 'Profile'),
      h('div', { class: 'card prof' }, h('div', { class: 'avatar', 'aria-hidden': 'true' }, (name.trim()[0] || 'R').toUpperCase()),
        h('div', null, h('b', { style: 'font-size:19px' }, name), h('div', { class: 'muted' }, r.vehicle_label + (r.plate ? ' · ' + r.plate : '')), h('div', { class: 'muted' }, r.state + (r.lga ? ', ' + r.lga : '')))));
    const note = phoneNote(); if (note) wrap.append(note);
    else if (S.me.phone && S.me.phone.masked) wrap.append(h('p', { class: 'muted' }, '📞 ' + S.me.phone.masked + ' · confirmed'));
    const rateCard = h('div', { class: 'card' }, h('h2', { style: 'margin-top:0' }, 'Your rating'), h('p', { class: 'muted' }, 'Loading…'));
    const drawRating = (rt) => {
      rateCard.textContent = ''; rateCard.append(h('h2', { style: 'margin-top:0' }, 'Your rating'));
      rateCard.append(rt && rt.count ? h('div', null, h('span', { class: 'big', 'aria-label': rt.average + ' out of 5' }, rt.average + ' ★'), h('span', { class: 'muted' }, '  from ' + rt.count + ' buyer' + (rt.count === 1 ? '' : 's')),
        h('ul', { class: 'list' }, (rt.recent || []).filter((x) => x.comment).map((x) => h('li', null, h('span', null, '“' + x.comment + '”'), h('b', null, '★'.repeat(x.stars))))))
        : h('p', { class: 'muted' }, 'Buyers rate you after each delivery. Your average shows here.'));
    };
    get('earnings').then((e) => { S.earn = e; drawRating(e.rating); }).catch(() => drawRating(S.me.rating));
    wrap.append(rateCard);
    const ex = S.me.extras;
    if (ex && r.status === 'approved') wrap.append(levelCard(ex), autoCard(ex));
    if (ex) wrap.append(licenceCard(ex), helpCard());
    wrap.append(accountCard(), h('p', { class: 'muted' }, 'Sign-in security (email code or authenticator app) is in your account on ', h('a', { href: (SITE || '') + '/dashboard#account', target: '_blank', rel: 'noopener' }, SITE ? SITE.replace(/^https?:\/\//, '') : 'iqpbox.com'), '.'));
    return wrap;
  }

  // ── v15.7: level, automatic accept, licence, help chat, shifts ──────
  function levelCard(ex) {
    const l = ex.level, medal = { bronze: '🥉', silver: '🥈', gold: '🥇' }[l.level];
    return h('div', { class: 'card level ' + l.level }, h('h2', { style: 'margin-top:0' }, medal + ' ' + l.label + ' rider'),
      h('p', null, l.level === 'gold' ? 'You see new deliveries the moment they are posted.' : 'When higher-level riders are online, they see a new delivery up to ' + l.early_seconds + ' seconds before you. ' + (l.on_shift ? 'You are on a booked shift now, which counts one level up.' : 'Booking a shift moves you up one level while it lasts.')),
      l.next ? h('p', { class: 'muted' }, 'Next: ' + l.next.level + ' — ' + (l.next.deliveries ? l.next.deliveries + ' more deliveries' : 'deliveries done') + ' and a rating of ' + l.next.rating + '★ or more' + (l.rating ? ' (yours: ' + l.rating + '★)' : '') + '.') : null);
  }
  function autoCard(ex) {
    const $err = h('p', { class: 'err', role: 'alert' });
    const cb = h('input', { type: 'checkbox', id: 'auto', checked: ex.auto_accept ? true : null });
    cb.addEventListener('change', async () => { $err.textContent = ''; try { const d = await act('auto', { on: cb.checked ? '1' : '0' }); ex.auto_accept = cb.checked; toast(d.message); } catch (e) { cb.checked = !cb.checked; $err.textContent = e.message; } });
    return h('div', { class: 'card' }, h('label', { for: 'auto', class: 'switch-row' }, cb, h('span', null, h('b', null, 'Automatic accept'), h('br'), h('span', { class: 'muted' }, 'While you are online, a new delivery within 5 km that fits your vehicle is taken for you. You get a notification and it appears in Orders.'))), $err);
  }
  function licenceCard(ex) {
    const $err = h('p', { class: 'err', role: 'alert' }), inp = h('input', { type: 'date', id: 'lic', value: ex.licence_expires || '' });
    const b = h('button', { class: 'btn alt small', type: 'button' }, 'Save date');
    b.addEventListener('click', busy(b, $err, async () => { const d = await act('licence', { expires: inp.value }); ex.licence_expires = inp.value || null; toast(d.message); }));
    const days = ex.licence_expires ? Math.round((new Date(ex.licence_expires + 'T00:00:00') - new Date(new Date().toDateString())) / 864e5) : null;
    return h('div', { class: 'card' }, h('h2', { style: 'margin-top:0' }, '🪪 Driving licence'),
      days !== null ? h('p', { class: days < 0 ? 'err' : days <= 30 ? 'warn' : 'muted' }, days < 0 ? 'Expired. Renew it and save the new date to go online again.' : 'Expires in ' + days + ' day' + (days === 1 ? '' : 's') + '. IQP reminds you 30 and 7 days before.') : h('p', { class: 'muted' }, 'Add the expiry date on your licence; IQP reminds you before it runs out.'),
      h('label', { for: 'lic' }, 'Expiry date'), inp, b, $err);
  }
  function helpCard() {
    const box = h('div', { class: 'chat', role: 'log', 'aria-live': 'polite' }), $err = h('p', { class: 'err', role: 'alert' });
    const ta = h('textarea', { id: 'helpmsg', rows: 2, maxlength: 1000, placeholder: 'e.g. The seller is not at the pickup point' });
    const send = h('button', { class: 'btn small', type: 'button' }, 'Send to IQP');
    const draw = (msgs) => { box.textContent = ''; if (!msgs.length) box.append(h('p', { class: 'muted' }, 'Ask the IQP team anything about a delivery, a payout or your account. Staff answer here.'));
      for (const m of msgs.slice().reverse()) box.append(h('div', { class: 'msg' + (m.mine ? ' mine' : '') }, h('span', null, m.body), h('small', null, (m.mine ? 'You' : 'IQP') + ' · ' + String(m.at).slice(5, 16)))); box.scrollTop = 1e6; };
    const card = h('div', { class: 'card', id: 'help' }, h('h2', { style: 'margin-top:0' }, '💬 Help from IQP'), box, h('label', { for: 'helpmsg' }, 'Your message'), ta, send, $err);
    const job = S.active[0] ? S.active[0].id : '';
    send.addEventListener('click', busy(send, $err, async () => { const d = await act('help_send', { body: ta.value, job }); ta.value = ''; draw(d.messages); }));
    get('help').then((d) => { draw(d.messages); if (S.me.extras) S.me.extras.help_unread = 0; renderTabs(); if (S.helpOpen) { S.helpOpen = false; card.scrollIntoView(); } }).catch((e) => { $err.textContent = e.message; });
    return card;
  }
  function shiftsView() {
    const wrap = h('div', { class: 'pad' }, h('h1', null, 'Shifts'), h('p', { class: 'muted' }, 'Book 2-hour slots for the next 7 days. While a booked shift is on, you see new deliveries sooner (one level up). Cancel at least 1 hour before.'), h('p', { class: 'loading' }, 'Loading…'));
    const $err = h('p', { class: 'err', role: 'alert' });
    const draw = (d) => {
      wrap.querySelectorAll('.day,.loading,.err').forEach((n) => n.remove());
      if (d.on_shift) wrap.append(h('p', { class: 'rush day' }, '✅ You are on shift now.'));
      wrap.append($err);
      for (const day of d.days) {
        const row = h('div', { class: 'slots' });
        for (const sl of day.slots) {
          const b = h('button', { type: 'button', class: 'slot' + (sl.mine ? ' mine' : '') + (sl.full ? ' full' : ''), disabled: sl.full ? true : null, 'aria-pressed': sl.mine ? 'true' : 'false',
            'aria-label': day.label + ' ' + sl.label + (sl.mine ? ', booked by you' : sl.full ? ', full' : ', ' + sl.booked + ' riders booked') }, sl.label, h('small', null, sl.mine ? 'Booked ✓' : sl.full ? 'Full' : sl.booked + (d.cap ? '/' + d.cap : '') + ' riders'));
          b.addEventListener('click', busy(b, $err, async () => { const x = await act(sl.mine ? 'unbook' : 'book', { start: sl.start }); toast(x.message); draw(x); }));
          row.append(b);
        }
        wrap.append(h('div', { class: 'day' }, h('h2', null, day.label), row));
      }
    };
    get('slots').then(draw).catch((e) => { wrap.querySelector('.loading').textContent = e.message; });
    return wrap;
  }

  // ── push notifications (v15.1) ──────────────────────────────────────
  const keyBytes = (b64) => { const x = atob((b64 + '==='.slice((b64.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(x, (c) => c.charCodeAt(0)); };
  async function pushState() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return /iPhone|iPad|iPod/.test(navigator.userAgent) ? 'ios-install' : 'none';
    if (Notification.permission === 'denied') return 'denied';
    try { const reg = await navigator.serviceWorker.ready; return (await reg.pushManager.getSubscription()) ? 'on' : 'off'; } catch (_) { return 'off'; }
  }
  function accountCard() {
    const box = h('div', { class: 'card', 'data-push': '' }, h('h2', { style: 'margin-top:0' }, 'Account'));
    const line = h('p', { class: 'muted' }), $err = h('p', { class: 'err', role: 'alert' }), btns = h('div', { class: 'row' });
    const out = h('button', { class: 'btn alt small' }, 'Sign out'); out.addEventListener('click', busy(out, $err, signOut));
    box.append(h('p', null, (S.me.user.name || '') + ' · ' + (S.me.rider ? S.me.rider.vehicle_label : '')), h('b', null, '📲 Notifications'), line, btns, $err, h('p'), out);
    const draw = async () => {
      const st = await pushState(); box.dataset.push = st; btns.textContent = '';
      line.textContent = { on: 'On: new deliveries near you, pickups and payments arrive even when the app is closed.',
        off: 'Get new deliveries near you and payment alerts even when the app is closed.', denied: 'Blocked for this app. Allow notifications in your phone\'s settings for this site, then come back.',
        'ios-install': 'On iPhone: tap Share → Add to Home Screen, open IQP Rider from there, then turn notifications on.', none: 'This browser cannot show notifications.' }[st];
      if (st === 'off') { const b = h('button', { class: 'btn small' }, 'Turn on'); b.addEventListener('click', busy(b, $err, async () => {
        if (await Notification.requestPermission() !== 'granted') { await draw(); return; }
        const k = await fetch('/api/push.php?action=key', { credentials: 'same-origin' }).then((r) => r.json());
        const reg = await navigator.serviceWorker.ready;
        const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(k.key) });
        const d = await post('/api/push.php', { action: 'subscribe', app: 'rider', subscription: JSON.stringify(sub) }); toast(d.message); await draw(); })); btns.append(b); }
      if (st === 'on') {
        const t = h('button', { class: 'btn alt small' }, 'Send a test'); t.addEventListener('click', busy(t, $err, async () => toast((await post('/api/push.php', { action: 'test', app: 'rider' })).message)));
        const o = h('button', { class: 'btn alt small' }, 'Turn off'); o.addEventListener('click', busy(o, $err, async () => {
          const reg = await navigator.serviceWorker.ready, sub = await reg.pushManager.getSubscription();
          if (sub) { await post('/api/push.php', { action: 'unsubscribe', endpoint: sub.endpoint }); await sub.unsubscribe(); } await draw(); }));
        btns.append(t, o);
      }
    };
    draw();
    return box;
  }

  function bankForm(p, $err) {
    const bank = h('select', { id: 'bank' }, h('option', { value: '' }, 'Choose your bank…'), Object.entries(p.banks || {}).map(([code, name]) => h('option', { value: code }, name)));
    const acct = h('input', { id: 'acct', inputmode: 'numeric', maxlength: '10', autocomplete: 'off' });
    const name = h('input', { id: 'acname', autocomplete: 'name' });
    const b = h('button', { class: 'btn' }, 'Save bank account');
    b.addEventListener('click', busy(b, $err, async () => {
      if (!bank.value) { bank.focus(); throw new Error('Choose your bank.'); }
      if (!/^\d{10}$/.test(acct.value)) { acct.focus(); throw new Error('Enter your 10-digit account number.'); }
      const d = await post('/api/payouts.php', { action: 'account', bank_code: bank.value, account_number: acct.value, account_name: name.value });
      toast(d.message); render();
    }));
    return h('div', { class: 'card' }, h('h2', null, 'Where should we pay you?'), h('p', { class: 'muted' }, 'The account must be in your own name.'),
      h('label', { for: 'bank' }, 'Bank'), bank, h('label', { for: 'acct' }, 'Account number'), acct, h('label', { for: 'acname' }, 'Account name'), name, $err, b);
  }

  document.addEventListener('visibilitychange', () => { if (!document.hidden && S.me && S.me.rider && S.me.rider.status === 'approved') refresh(); });
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
  load();
})();
