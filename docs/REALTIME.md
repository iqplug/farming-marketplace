# Realtime (optional WebSocket server)

Farm World works without it: every browser polls `api/world.php` (0.7–1.5 s, 5 s when the tab is hidden). That suits a few hundred people at once on shared hosting. The WebSocket server in `realtime/` adds smooth movement (5 updates a second of the people near you) and instant chat for thousands, with **automatic fallback**: if it stops, browsers switch back to polling within about 5 seconds without a reload, and reconnect by themselves when it returns.

## How it fits
- PHP signs a 10-minute ticket (`api/world.php?action=rt_token`, HMAC-SHA256 with `RT_SECRET`); the socket server trusts it without touching the database.
- One room per city. Each visitor receives only people within 70 m (nearest 40), and only what changed.
- Chat, private-message alerts: PHP pushes them to the socket server's private `POST /publish` (signed with the same secret, accepted only from the same machine by default).
- Polling keeps running every 2.5 s while the socket is up (presence for polling visitors, sales feed, private messages), so mixed visitors still see each other.

## Measured
`node realtime/loadtest.js` on the 2-core build machine (server and 1,000 simulated clients on the same box): **1,000 clients in 10 cities, round trip p50 1 ms, p95 95 ms, p99 111 ms, about 49% of one core, 158 MB RAM**, ~6 messages/s and ~8.7 KB/s per client (every simulated person moving all the time; real crowds standing at stalls send far less). Not measured on your host.

## Option A: cPanel "Setup Node.js App" (free if your host allows WebSockets)
Ask your host first: "Does Setup Node.js App (Passenger) support WebSocket connections on a subdomain?"
1. Create subdomain `rt.iqpbox.com`. Upload `realtime/` to e.g. `/home/USER/realtime` (outside public_html).
2. cPanel → Setup Node.js App → Node 18+, application root `realtime`, URL `rt.iqpbox.com`, startup file `server.js`. Environment variables: `RT_SECRET` (long random string), `ALLOWED_ORIGINS=https://iqpbox.com`, `PUBLISH_BIND=0.0.0.0` (Passenger proxies requests, so /publish no longer comes from 127.0.0.1; the HMAC signature still protects it).
3. Click "Run NPM Install", then Start.
4. In the site `.env`: `RT_URL=wss://rt.iqpbox.com`, `RT_SECRET=<same>`, `RT_PUBLISH_URL=https://rt.iqpbox.com/publish`.
5. Check `https://rt.iqpbox.com/health` returns `{"ok":true…}`, open `/world/` in two browsers, then `?debug` and `window.__w.RT.ws` in the console should not be null.

## Option B: small VPS (recommended for big crowds)
Any $5–6/month Ubuntu VPS: install Node 18+, copy `realtime/`, `npm install`, run with systemd or pm2 (`RT_SECRET=… PORT=8090 node server.js`), put Nginx or Caddy in front with TLS for `rt.iqpbox.com` (proxy `Upgrade`/`Connection` headers). Set `RT_URL=wss://rt.iqpbox.com` and `RT_PUBLISH_URL=https://rt.iqpbox.com/publish` with `PUBLISH_BIND=0.0.0.0`.

## Option C: none
Leave `RT_URL` empty. Everything works on polling.
