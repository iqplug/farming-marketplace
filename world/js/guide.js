/* Farm World v14: the IQP guide. The same assistant as the marketplace (api/agent.php), opened from the menu.
   It knows which city you are in, finds stalls and marks them for you (beam + dashed line). It never pays or moves money;
   anything it does for you is a card you confirm. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, h = FW.h, UI = FW.ui;
const AG = FW.BASE + 'api/agent.php';
const G = (FW.guide = { msgs: [], conv: null, busy: false });
const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
// tiny, safe text formatting: **bold**, line breaks, bullet lines
const fmt = (t) => esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/^\s*[-*] /gm, '• ').replace(/\n/g, '<br>');

function walkTo(c) {
  if (!S.city || c.city !== S.city.slug) { location.hash = c.city + (c.stall_id ? '/s' + c.stall_id : ''); FW.toast('Going to ' + (c.label || 'that city') + '…'); return; }
  let pos = null;
  for (const mk of S.city.markets || []) {
    if (c.stall_id) { const st = (mk.stalls || []).find((s) => +s.id === +c.stall_id); if (st) { pos = FW.hooks.stallPos(mk, st); break; } }
    else if (+mk.id === +c.market_id) { const P = FW.build.mpos && FW.build.mpos[mk.id]; if (P) pos = { x: P.mx, z: P.mz }; break; }
  }
  if (!pos) return FW.toast('That place is not in this part of the city yet.');
  UI.setGoto({ x: pos.x, z: pos.z, label: c.label || 'Destination', auto: true }); S.goto.auto = true;
}

async function decide(a, box, ok) {
  box.querySelectorAll('button').forEach((b) => { b.disabled = true; });
  try { const r = await FW.api(AG, { action: ok ? 'confirm' : 'cancel', id: a.id }); box.replaceChildren(h('b', null, r.message)); if (ok && /cart/.test(r.link || '')) UI.refreshCart && UI.refreshCart(); }
  catch (e) { box.replaceChildren(h('span', { style: 'color:#b3261e' }, e.message)); }
}

function render() {
  const list = document.getElementById('guideList'); if (!list) return;
  list.textContent = '';
  if (!G.msgs.length) list.append(h('p', { class: 'sub' }, 'Ask me where to find something, what is in season, prices, the weather, export papers or your orders. Try: "Who sells pepper here?"'));
  for (const m of G.msgs) {
    const d = h('div', { class: 'gmsg ' + m.role }); d.innerHTML = m.role === 'assistant' ? fmt(m.content) : esc(m.content); list.append(d);
    if (m.sources && m.sources.length) list.append(h('div', { class: 'sub' }, 'Sources: ', ...m.sources.map((s, i) => h('span', null, i ? ' · ' : '', h('a', { href: s[1], target: '_blank', rel: 'nofollow noopener' }, s[0] || s[1])))));
    for (const a of m.actions || []) { const box = h('div', { class: 'actions' }, h('button', { class: 'pri', onclick: () => decide(a, box, true) }, 'Confirm'), h('button', { onclick: () => decide(a, box, false) }, 'Cancel')); list.append(h('div', { class: 'gcard' }, h('b', null, a.title), h('div', null, a.summary), box)); }
    for (const c of (m.client || []).filter((x) => x.kind === 'walk_to')) list.append(h('div', { class: 'actions' }, h('button', { onclick: () => walkTo(c) }, '🚶 Take me to ' + (c.label || 'it'))));
  }
  if (G.busy) list.append(h('p', { class: 'sub' }, 'Looking that up…'));
  list.scrollTop = list.scrollHeight;
}

async function send(text) {
  text = String(text || '').trim(); if (!text || G.busy) return;
  G.msgs.push({ role: 'user', content: text }); G.busy = true; render();
  try {
    const r = await FW.api(AG, { action: 'chat', text, conversation_id: G.conv, 'context[page]': 'farm-world', 'context[city]': S.city ? S.city.name + ' (' + S.city.slug + ')' : '' });
    G.conv = r.conversation_id;
    G.msgs.push({ role: 'assistant', content: r.reply, sources: r.sources, actions: r.actions, client: r.client });
    // a single place to go: mark it straight away (the person still walks there themselves)
    const w = (r.client || []).filter((x) => x.kind === 'walk_to'); if (w.length === 1 && S.city && w[0].city === S.city.slug) walkTo(w[0]);
  } catch (e) { G.msgs.push({ role: 'assistant', content: e.status === 401 ? 'Sign in to ask more.' : e.message }); }
  G.busy = false; render();
}

G.open = () => {
  const inp = h('input', { id: 'guideIn', type: 'text', maxlength: '2000', placeholder: 'Ask the guide…', 'aria-label': 'Ask the guide', style: 'flex:1;min-width:0' });
  inp.addEventListener('keydown', (e) => { e.stopPropagation(); if (e.key === 'Enter') { send(inp.value); inp.value = ''; } });
  inp.addEventListener('keyup', (e) => e.stopPropagation());
  FW.openSide(h('h3', null, '🤖 IQP guide' + (S.city ? ' · ' + S.city.name : '')),
    h('div', { id: 'guideList', class: 'guidelist', 'aria-live': 'polite' }),
    h('div', { class: 'actions', style: 'display:flex;gap:6px' }, inp, h('button', { class: 'pri', onclick: () => { send(inp.value); inp.value = ''; } }, 'Ask')),
    h('p', { class: 'sub' }, 'AI answers can be wrong; check before you act. Nothing is bought or paid without your Confirm.'));
  render(); setTimeout(() => inp.focus(), 50);
};

const menu = document.getElementById('menu');
if (menu && !document.getElementById('bGuide')) {
  const b = h('button', { id: 'bGuide', role: 'menuitem', onclick: () => { menu.hidden = true; G.open(); } }, '🤖 Ask the guide');
  menu.insertBefore(b, menu.firstChild);
}
const css = document.createElement('style');
css.textContent = '.guidelist{max-height:min(52vh,460px);overflow-y:auto;display:flex;flex-direction:column;gap:8px;margin:8px 0}.gmsg{padding:8px 10px;border-radius:10px;font-size:14px;line-height:1.45;overflow-wrap:anywhere}.gmsg.user{align-self:flex-end;background:#1f7a3f;color:#fff;max-width:85%}.gmsg.assistant{background:rgba(255,255,255,.9);color:#1b1d1a;max-width:95%}.gcard{border:2px solid #1f7a3f;border-radius:10px;padding:8px;background:#fff;color:#1b1d1a;font-size:14px}';
document.head.append(css);
})();
