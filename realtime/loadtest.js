/* Load test: N simulated visitors in R city rooms, moving at 5 Hz, measuring round-trip time of ping messages.
   Usage: RT_SECRET=... node loadtest.js ws://127.0.0.1:8090 1000 10 30   (url, clients, rooms, seconds) */
'use strict';
const WebSocket = require('ws'), crypto = require('crypto');
const [url = 'ws://127.0.0.1:8090', N = 1000, R = 10, SEC = 30] = process.argv.slice(2), SECRET = process.env.RT_SECRET;
const b64 = (b) => Buffer.from(b).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const tok = (i) => { const b = b64(JSON.stringify({ k: 'lt' + i, u: 0, n: 'Load ' + i, a: [i % 6, i % 8, i % 4], exp: Math.floor(Date.now() / 1000) + 3600 })); return b + '.' + b64(crypto.createHmac('sha256', SECRET).update(b).digest()); };
const rtt = [], socks = []; let open = 0, msgs = 0, bytes = 0;
for (let i = 0; i < +N; i++) { const ws = new WebSocket(url + '/?t=' + tok(i)); socks.push(ws);
  ws.on('open', () => { open++; ws.send(JSON.stringify({ t: 'join', c: 1 + (i % +R) })); let x = Math.random() * 100 - 50, z = Math.random() * 100 - 50;
    ws.mv = setInterval(() => { x += Math.random() - 0.5; z += Math.random() - 0.5; ws.send(JSON.stringify({ t: 'p', x, z, ry: 0, mv: 1 })); }, 200);
    ws.pg = setInterval(() => ws.send(JSON.stringify({ t: 'ping', ts: Date.now() })), 1000); });
  ws.on('message', (d) => { msgs++; bytes += d.length; const j = JSON.parse(d); if (j.t === 'pong') rtt.push(Date.now() - j.ts); });
  ws.on('error', () => {}); }
setTimeout(() => { rtt.sort((a, b) => a - b); const p = (q) => rtt[Math.min(rtt.length - 1, Math.floor(rtt.length * q))];
  console.log(JSON.stringify({ clients: +N, rooms: +R, connected: open, seconds: +SEC, pings: rtt.length, p50_ms: p(0.5), p95_ms: p(0.95), p99_ms: p(0.99), msgs_per_client_s: +(msgs / +N / +SEC).toFixed(1), kb_per_client_s: +(bytes / 1024 / +N / +SEC).toFixed(2) }));
  for (const s of socks) { clearInterval(s.mv); clearInterval(s.pg); s.terminate(); } process.exit(0); }, +SEC * 1000);
