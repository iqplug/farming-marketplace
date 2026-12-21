// IQP Rider offline shell and push notifications (v15.1, served as /sw.js on rider.iqpbox.com, scope /).
// Pages and API calls always go to the network first; only the app shell is cached, so the app opens on a bad
// connection and says it is offline instead of showing a browser error.
const VERSION = 'iqp-rider-10';
const SHELL = ['/', '/rider.css?v=10', '/rider.js?v=10', '/manifest.webmanifest', '/assets/images/rider-192.png'];
self.addEventListener('install', (e) => { e.waitUntil(caches.open(VERSION).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k.startsWith('iqp-rider-') && k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) return;
  const key = req.mode === 'navigate' ? '/' : url.pathname + url.search;
  if (!SHELL.includes(key)) return;
  e.respondWith(fetch(req).then((res) => { if (res.ok) { const c = res.clone(); caches.open(VERSION).then((k) => k.put(key, c)); } return res; })
    .catch(() => caches.match(key)));
});
// Web Push (v15.1): the server sends {title, body, url, tag}; a tap opens (or focuses) the app at that address.
self.addEventListener('push', (e) => {
  let d = {}; try { d = e.data ? e.data.json() : {}; } catch (_) { d = { title: 'IQP Rider', body: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(d.title || 'IQP Rider', { body: d.body || '', icon: '/assets/images/rider-192.png', badge: '/assets/images/rider-192.png',
    tag: d.tag || undefined, renotify: !!d.tag, data: { url: d.url || '/' } }));
});
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL((e.notification.data && e.notification.data.url) || '/', location.origin).href;
  e.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((ws) => {
    for (const w of ws) if (new URL(w.url).origin === location.origin) { w.focus(); return w.navigate(url).catch(() => {}); }
    return clients.openWindow(url);
  }));
});
