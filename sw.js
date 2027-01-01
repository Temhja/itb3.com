// اطبع.com service worker — makes the site installable and keeps it usable on a weak connection.
//   pages            network first, cached copy if offline, then /offline.html
//   css/js (?v=hash) cache first: the hash changes whenever the file changes
//   images, fonts    cached copy first, refreshed in the background
//   /api/, /data/    never cached: prices, orders and accounts always come from the server
const VERSION = 'itb3-v1';
const SHELL = ['/offline.html', '/assets/images/logo/logo.svg', '/assets/images/icons/icon-192.png'];

self.addEventListener('install', e => e.waitUntil(caches.open(VERSION).then(c => c.addAll(SHELL)).then(() => self.skipWaiting())));
self.addEventListener('activate', e => e.waitUntil(
  caches.keys().then(ks => Promise.all(ks.filter(k => k !== VERSION).map(k => caches.delete(k)))).then(() => self.clients.claim())));

const put = (req, res) => { if (res && res.ok && res.type !== 'opaque') { const copy = res.clone(); caches.open(VERSION).then(c => c.put(req, copy)); } return res; };

self.addEventListener('fetch', e => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin) return;
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/data/') || url.pathname.startsWith('/admin/')) return;

  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).then(r => put(req, r)).catch(() => caches.match(req, { ignoreSearch: true }).then(r => r || caches.match('/offline.html'))));
    return;
  }
  if (/\.(css|js)$/.test(url.pathname)) {
    e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(r => put(req, r))));
    return;
  }
  if (/\.(webp|png|jpe?g|svg|woff2?|pdf)$/.test(url.pathname)) {
    e.respondWith(caches.match(req).then(hit => { const net = fetch(req).then(r => put(req, r)).catch(() => hit); return hit || net; }));
  }
});
