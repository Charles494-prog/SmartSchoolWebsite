const LANG = new URL(self.location).searchParams.get('lang') === 'fil' ? 'fil' : 'en';
const CACHE = 'eskwela-offline-v2-' + LANG;
const OFFLINE = '/offline?lang=' + LANG;
const ASSETS = [OFFLINE, '/images/icon-192.png'];

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(CACHE).then((c) => c.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
    if (e.request.mode === 'navigate') {
        e.respondWith(fetch(e.request).catch(() => caches.match(OFFLINE)));
        return;
    }
    const url = new URL(e.request.url);
    if (url.origin === self.location.origin && url.pathname === '/images/icon-192.png') {
        e.respondWith(fetch(e.request).catch(() => caches.match('/images/icon-192.png')));
    }
});
