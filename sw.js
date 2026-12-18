// IQP Farms service worker (v12 Later): makes the site installable and gives a clear offline page.
// It never stores API answers, admin pages, payments or Farm World. Hashed app files are cached once; public pages
// are fetched fresh and only fall back to the last copy (or the offline page) when there is no connection.
const VERSION = 'iqp-v15-0';
const PRECACHE = ['/offline.html', '/assets/images/icon-192.png', '/site.webmanifest'];
const PUBLIC_PAGE = /^\/($|shop(\/|$)|prices$|faq$|haulage$|product\/|blog(\/|$))/;
self.addEventListener('install', (e) => { e.waitUntil(caches.open(VERSION).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== VERSION && !k.startsWith('iqp-rider-')).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request; const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin) return;
  if (/^\/(api|admin|world|rider|uploads|actions|realtime)\//.test(url.pathname)) return;   // /rider has its own worker
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).then((res) => {
      if (res.ok && PUBLIC_PAGE.test(url.pathname) && !url.search) { const copy = res.clone(); caches.open(VERSION).then((c) => c.put(req, copy)); }
      return res;
    }).catch(() => caches.match(req).then((hit) => hit || caches.match('/offline.html'))));
    return;
  }
  if (/^\/assets\/(app|vendor|fonts|images|js)\//.test(url.pathname)) {   // js: boot.js, which hands page data to the app
    e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
      if (res.ok) { const copy = res.clone(); caches.open(VERSION).then((c) => c.put(req, copy)); }
      return res;
    })));
  }
});
