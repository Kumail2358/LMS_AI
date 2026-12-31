// Lets the site open without internet. Only a device that someone set up on the "Offline Work" page keeps
// school pages, because phones and computers are often shared. resources/js/offline/sync.js saves them:
// "pages" has the copies, "assets" their styles, scripts and fonts. Signing out deletes both.
const CACHE = 'offline-2'; // raise the number after changing offline.html
const SLOW  = 8000;

self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE).then(cache => cache.add(new Request('offline.html', { cache: 'reload' }))));
    self.skipWaiting();
});

self.addEventListener('activate', event => {
    event.waitUntil(caches.keys()
        .then(names => Promise.all(names.filter(name => ![CACHE, 'pages', 'assets'].includes(name)).map(name => caches.delete(name))))
        .then(() => self.clients.claim()));
});

const saved = async (request, options) => await caches.has('pages') ? (await caches.open('pages')).match(request, options) : undefined;

/** The saved page with the time it was saved, which shell.js tells the reader. */
async function copy(response) {
    const html = await response.text();
    return new Response(html.replace('<html', `<html data-saved-at="${response.headers.get('X-Saved-At')}"`), { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

async function openPage(event) {
    const known = await saved(event.request);
    const online = fetch(event.request);
    // A page with a copy does not wait long: a router without internet can keep a request hanging for minutes.
    const late = known && new Promise((resolve, reject) => setTimeout(reject, SLOW));

    try {
        const response = await (known ? Promise.race([online, late]) : online);
        if (known && response.ok && !response.redirected) event.waitUntil(renew(event.request, response.clone()));
        return response;
    } catch {
        online.catch(() => {});
        if (known) return copy(known);

        const work = `${self.registration.scope}offline`;
        if (await saved(work)) {
            // Its address may have "?" after it.
            return event.request.url.split('?')[0] === work ? copy(await saved(work)) : Response.redirect(`${work}?missing=1`);
        }
        return caches.match('offline.html');
    }
}

async function renew(request, response) {
    const html = await response.text();
    // Not if the person signed out in the meantime.
    if (await saved(request)) await (await caches.open('pages')).put(request.url, new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8', 'X-Saved-At': new Date().toISOString() } }));
}

self.addEventListener('fetch', event => {
    // Forms are left to the browser, so "Try again" never sends one twice.
    if (event.request.method !== 'GET') return;

    if (event.request.mode === 'navigate') {
        event.respondWith(openPage(event));
    } else if (event.request.url.startsWith(`${self.registration.scope}build/`) || /^https:\/\/fonts\.(googleapis|gstatic)\.com\//.test(event.request.url)) {
        event.respondWith(caches.match(event.request, { ignoreVary: true }).then(known => known ?? fetch(event.request)));
    }
});
