// IQP Rider offline shell (v15.0). Pages and API calls always go to the network first; only the app shell is cached,
// so the app opens on a bad connection and says it is offline instead of showing a browser error.
const VERSION = 'iqp-rider-1';
const SHELL = ['/rider/', '/rider/rider.css?v=1', '/rider/rider.js?v=1', '/rider/manifest.webmanifest', '/assets/images/icon-192.png'];
self.addEventListener('install', (e) => { e.waitUntil(caches.open(VERSION).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k.startsWith('iqp-rider-') && k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) return;
  if (!SHELL.includes(url.pathname + url.search) && req.mode !== 'navigate') return;
  e.respondWith(fetch(req).then((res) => { if (res.ok) { const c = res.clone(); caches.open(VERSION).then((k) => k.put(req.mode === 'navigate' ? '/rider/' : req, c)); } return res; })
    .catch(() => caches.match(req.mode === 'navigate' ? '/rider/' : req)));
});
