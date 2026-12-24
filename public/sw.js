// Shows a clear page when there is no internet. School pages are never stored,
// because phones and computers are often shared.
const CACHE = 'offline-1'; // raise the number after changing offline.html

self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE).then(cache => cache.add(new Request('offline.html', { cache: 'reload' }))));
    self.skipWaiting();
});

self.addEventListener('activate', event => {
    event.waitUntil(caches.keys()
        .then(names => Promise.all(names.filter(name => name !== CACHE).map(name => caches.delete(name))))
        .then(() => self.clients.claim()));
});

self.addEventListener('fetch', event => {
    // Forms are left to the browser, so "Try again" never sends one twice.
    if (event.request.mode === 'navigate' && event.request.method === 'GET') {
        event.respondWith(fetch(event.request).catch(() => caches.match('offline.html')));
    }
});
