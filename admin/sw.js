// Service worker for the admin app only (scope /admin/): shows new-order alerts. It caches nothing.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('push', e => {
  let d = {}; try { d = e.data.json(); } catch {}
  e.waitUntil(self.registration.showNotification(d.title || 'طلب جديد', {
    body: d.body || '', tag: d.tag || 'order', renotify: true, requireInteraction: true, lang: 'ar', dir: 'rtl',
    icon: '/assets/images/icons/icon-192.png', data: { url: d.url || '/admin/#notify' },
  }).then(() => self.clients.matchAll({ type: 'window' })).then(ws => ws.forEach(w => w.postMessage('order'))));
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const url = e.notification.data.url;
  e.waitUntil(self.clients.matchAll({ type: 'window' }).then(ws => {
    const w = ws.find(x => new URL(x.url).pathname.startsWith('/admin/'));
    if (w) { w.postMessage('open'); return w.focus(); }
    return self.clients.openWindow(url);
  }));
});
