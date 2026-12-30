/* IQP Farm World v2 — core: shared state, helpers, API client.
   No gameplay anywhere: presence, chat, commerce, maps. Server text is only ever inserted with textContent. */
(() => {
'use strict';
const BASE = new URL('../', location.href).pathname;           // site root (works for /world and /world/)
const FW = (window.FW = {
  BASE, API: BASE + 'api/world.php', MKT: BASE + 'api/marketplace.php', AUTH: BASE + 'api/auth.php', PRICES: BASE + 'api/market.php',
  S: {
    csrf: '', user: null, avatar: { skin: 0, outfit: 0, hat: 0 }, city: null, cities: [], since: 0, sinceSale: 0, market: null,
    me: { x: 0, z: 14, ry: Math.PI, mv: 0 }, keys: {}, peers: new Map(), joy: { x: 0, y: 0 }, solids: [], pickables: [], markets: [],
    hourBase: 12, hourAt: 0, busy: false, pause: false, cart: 0, goto: null, emote: 0, quality: 'auto', sound: false, bubbles: new Map(),
  },
  hooks: {},
});
const $ = (id) => document.getElementById(id);
FW.$ = $;

/** Tiny DOM builder. Strings become text nodes (never HTML). */
FW.h = function h(tag, attrs, ...kids) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (k === 'class') e.className = v;
    else if (k === 'style' && typeof v === 'object') Object.assign(e.style, v);
    else if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
    else if (v !== false && v != null) e.setAttribute(k, v);
  }
  for (const c of kids.flat()) if (c != null && c !== false) e.append(c.nodeType ? c : document.createTextNode(String(c)));
  return e;
};
FW.toast = function toast(msg, ms = 2800) {
  const t = $('toast'); t.textContent = msg; t.classList.add('on');
  clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('on'), ms);
};
FW.money = (n) => '₦' + Number(n).toLocaleString('en-NG', { maximumFractionDigits: 2 });
FW.rng = (seed) => { let a = seed >>> 0; return () => ((a = (a * 1664525 + 1013904223) >>> 0) / 4294967296); };
FW.clamp = (v, a, b) => Math.max(a, Math.min(b, v));
FW.lerp = (a, b, t) => a + (b - a) * t;
FW.hash = (str) => { let h = 2166136261; for (let i = 0; i < str.length; i++) { h ^= str.charCodeAt(i); h = Math.imul(h, 16777619); } return h >>> 0; };

/** API call. data => POST (csrf added; File/Blob values sent as multipart). */
FW.api = async function api(url, data) {
  const opt = { credentials: 'same-origin' };
  if (data) {
    const fd = new FormData();
    for (const [k, v] of Object.entries(data)) if (v !== undefined && v !== null) fd.append(k, v);
    fd.append('csrf_token', FW.S.csrf); opt.method = 'POST'; opt.body = fd;
  }
  const r = await fetch(url, opt); let j = {};
  try { j = await r.json(); } catch (_) {}
  if (j.csrf_token) FW.S.csrf = j.csrf_token;
  if (!r.ok || j.success === false) {
    const e = new Error(j.message || (j.error && j.error.message) || j.error || ('Request failed (' + r.status + ')'));
    e.status = r.status; throw e;
  }
  return j;
};
FW.siteImg = (p) => (p ? FW.BASE + String(p).replace(/^\/+/, '').replace(/[^\w\-./]/g, '') : '');
FW.isSeller = () => !!(FW.S.user && ['farmer', 'wholesaler', 'seller', 'admin', 'superadmin'].includes(FW.S.user.role));
FW.isAdmin = () => !!(FW.S.user && ['admin', 'superadmin'].includes(FW.S.user.role));

/* ───────────── side panel + modal ───────────── */
FW.closeSide = () => { $('side').classList.remove('on'); };
FW.openSide = function (...kids) {
  if (FW.ui) FW.ui.dmOpen = null;   // v14.9: another panel replaces the chat, so a new message must not take the panel back
  const s = $('side'); s.textContent = '';
  s.append(FW.h('button', { class: 'x', onclick: FW.closeSide, 'aria-label': 'Close panel' }, '✕'), ...kids.filter((k) => k != null && k !== false));   // an empty part (no tagline) shows nothing, not "null"
  s.classList.add('on'); s.scrollTop = 0;
};
FW.modal = function (...kids) { const b = $('box'); b.textContent = ''; b.append(...kids); $('modal').classList.add('on'); };
FW.closeModal = () => $('modal').classList.remove('on');
$('modal').addEventListener('pointerdown', (e) => { if (e.target === $('modal')) FW.closeModal(); });
})();
