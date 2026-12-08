/* IQP Farm World realtime server (optional).
   - Browsers connect with a short-lived ticket signed by PHP (api/world.php?action=rt_token), so this server needs no DB.
   - One room per city. Each visitor receives only people within VIEW metres (nearest MAX_PEERS), 5 times a second,
     and only what changed since the last update (positions are sent as small arrays).
   - PHP pushes chat and private-message events to POST /publish, signed with the same RT_SECRET.
   Env: PORT (default 8090), RT_SECRET (required), PUBLISH_BIND (default 127.0.0.1: /publish only from this machine
   unless set to 0.0.0.0), ALLOWED_ORIGINS (comma list, e.g. https://iqpbox.com; empty = any). */
'use strict';
const http = require('http'), crypto = require('crypto'), { WebSocketServer } = require('ws');
const PORT = +process.env.PORT || 8090, SECRET = process.env.RT_SECRET || '', ORIGINS = (process.env.ALLOWED_ORIGINS || '').split(',').map((s) => s.trim()).filter(Boolean);
const VIEW = 70, MAX_PEERS = 40, TICK_MS = 200, MAX_MSG_PER_SEC = 30;
if (!SECRET) { console.error('RT_SECRET is required (same value as in the site .env)'); process.exit(1); }

const b64 = (s) => Buffer.from(s.replace(/-/g, '+').replace(/_/g, '/'), 'base64');
function verify(tok) {
  const [b, sig] = String(tok || '').split('.'); if (!b || !sig) return null;
  const want = crypto.createHmac('sha256', SECRET).update(b).digest();
  const got = b64(sig); if (got.length !== want.length || !crypto.timingSafeEqual(got, want)) return null;
  try { const p = JSON.parse(b64(b).toString('utf8')); return p.exp > Date.now() / 1000 ? p : null; } catch (_) { return null; }
}
const rooms = new Map(); // room -> Set(ws)
const stats = { conns: 0, msgsIn: 0, msgsOut: 0, started: Date.now() };
function leave(ws) { if (ws.room && rooms.has(ws.room)) { rooms.get(ws.room).delete(ws); for (const o of rooms.get(ws.room)) o.known && o.known.delete(ws.m.k); if (!rooms.get(ws.room).size) rooms.delete(ws.room); } ws.room = null; }
function send(ws, obj) { if (ws.readyState === 1) { ws.send(typeof obj === 'string' ? obj : JSON.stringify(obj)); stats.msgsOut++; } }

const server = http.createServer((req, res) => {
  if (req.method === 'GET' && req.url === '/health') { res.writeHead(200, { 'Content-Type': 'application/json' }); return res.end(JSON.stringify({ ok: true, rooms: rooms.size, conns: stats.conns, up_s: Math.round((Date.now() - stats.started) / 1000) })); }
  if (req.method === 'POST' && req.url === '/publish') {
    const bind = process.env.PUBLISH_BIND || '127.0.0.1', ip = req.socket.remoteAddress || '';
    if (bind === '127.0.0.1' && !/^(::ffff:)?127\.0\.0\.1$|^::1$/.test(ip)) { res.writeHead(403); return res.end(); }
    let body = ''; req.on('data', (d) => { body += d; if (body.length > 64e3) req.destroy(); });
    req.on('end', () => { const sig = String(req.headers['x-rt-signature'] || ''), want = crypto.createHmac('sha256', SECRET).update(body).digest('hex');
      if (sig.length !== want.length || !crypto.timingSafeEqual(Buffer.from(sig), Buffer.from(want))) { res.writeHead(401); return res.end(); }
      let j; try { j = JSON.parse(body); } catch (_) { res.writeHead(400); return res.end(); }
      const msg = JSON.stringify(j.event || {}); let n = 0;
      if (j.room && rooms.has(j.room)) for (const ws of rooms.get(j.room)) { send(ws, msg); n++; }
      if (j.user) for (const set of rooms.values()) for (const ws of set) if (ws.m.u === +j.user) { send(ws, msg); n++; }
      res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ delivered: n })); });
    return;
  }
  res.writeHead(404); res.end();
});
const wss = new WebSocketServer({ server, maxPayload: 4096, perMessageDeflate: false });
wss.on('connection', (ws, req) => {
  if (ORIGINS.length && !ORIGINS.includes(req.headers.origin)) return ws.close(4003, 'origin');
  const t = new URL(req.url, 'http://x').searchParams.get('t'), m = verify(t);
  if (!m) return ws.close(4001, 'ticket');
  stats.conns++; ws.m = m; ws.st = { x: 0, z: 0, ry: 0, mv: 0, e: 0, eAt: 0 }; ws.known = new Map(); ws.alive = true; ws.budget = MAX_MSG_PER_SEC;
  ws.on('pong', () => (ws.alive = true));
  ws.on('message', (raw) => { stats.msgsIn++; if (--ws.budget < 0) return; let j; try { j = JSON.parse(raw); } catch (_) { return; }
    if (j.t === 'p') { ws.st.x = Math.max(-1200, Math.min(1200, +j.x || 0)); ws.st.z = Math.max(-1200, Math.min(1200, +j.z || 0)); ws.st.ry = +j.ry || 0; ws.st.mv = j.mv ? 1 : 0; ws.st.veh = ['car', 'danfo', 'keke', 'okada', 'lorry'].includes(j.veh) ? j.veh : ''; ws.st.spd = Math.max(-3, Math.min(12, +j.spd || 0)); }
    else if (j.t === 'join') { leave(ws); ws.room = 'city:' + (+j.c || 0); if (!rooms.has(ws.room)) rooms.set(ws.room, new Set()); rooms.get(ws.room).add(ws); ws.known.clear(); }
    else if (j.t === 'e') { ws.st.e = Math.max(0, Math.min(6, +j.e || 0)); ws.st.eAt = Date.now(); }
    else if (j.t === 'typing' && ws.room && ws.m.u) { for (const o of rooms.get(ws.room) || []) if (o.m.u === +j.to) send(o, { t: 'typing', from: ws.m.u, name: ws.m.n }); }
    else if (j.t === 'ping') send(ws, { t: 'pong', ts: j.ts }); });
  ws.on('close', () => { stats.conns--; leave(ws); });
  send(ws, { t: 'hello', k: m.k });
});
// per-visitor interest management, deltas only
setInterval(() => {
  for (const [room, set] of rooms) {
    const list = [...set];
    for (const ws of list) {
      ws.budget = Math.min(MAX_MSG_PER_SEC, ws.budget + MAX_MSG_PER_SEC * TICK_MS / 1000);
      const near = []; for (const o of list) { if (o === ws) continue; const dx = o.st.x - ws.st.x, dz = o.st.z - ws.st.z, d2 = dx * dx + dz * dz; if (d2 < VIEW * VIEW) near.push([d2, o]); }
      near.sort((a, b) => a[0] - b[0]); if (near.length > MAX_PEERS) near.length = MAX_PEERS;
      const upd = [], seen = new Set();
      for (const [, o] of near) { const e = o.st.e && Date.now() - o.st.eAt < 4000 ? o.st.e : 0, row = [o.m.k, o.m.n, Math.round(o.st.x * 10) / 10, Math.round(o.st.z * 10) / 10, Math.round(o.st.ry * 100) / 100, o.st.mv, o.m.a[0], o.m.a[1], o.m.a[2], e, o.m.u, o.st.veh || '', Math.round((o.st.spd || 0) * 10) / 10], key = row.join(',');
        seen.add(o.m.k); if (ws.known.get(o.m.k) !== key) { ws.known.set(o.m.k, key); upd.push(row); } }
      const gone = []; for (const k of ws.known.keys()) if (!seen.has(k)) { ws.known.delete(k); gone.push(k); }
      if (upd.length || gone.length || !ws.lastO || ws.lastO !== set.size) { ws.lastO = set.size; send(ws, { t: 's', p: upd, g: gone, o: set.size }); }
    }
  }
}, TICK_MS);
setInterval(() => { for (const ws of wss.clients) { if (!ws.alive) { ws.terminate(); continue; } ws.alive = false; ws.ping(); } }, 30000);
server.listen(PORT, () => console.log('Farm World realtime on :' + PORT));
module.exports = { server, stats };
