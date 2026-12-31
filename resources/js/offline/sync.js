// Talks to the site: sends what was written without internet, then brings the device's copy up to date.

import { allEntries, answer, forget, get, set, step } from './store.js';

const meta = document.querySelector('meta[name="offline"]');
export const root = meta.dataset.root;
/** The person this page was opened by. Empty on the sign-in page. */
export const user = Number(meta.dataset.user) || null;

const PACK_AGE  = 10 * 60 * 1000;
const PAGES_AGE = 3 * 60 * 60 * 1000;

/** No answer from the site, or "signed-out". Everything stays on the device and is tried again later. */
export class Trouble extends Error {}
/** The site read it and said no. Trying again by itself would not help. */
export class Refused extends Error {}

let token;

export async function call(path, body) {
    let response;
    try {
        response = await fetch(root + path, {
            method: body ? 'POST' : 'GET',
            headers: { Accept: 'application/json', ...(body && { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }) },
            body: body && JSON.stringify(body),
            cache: 'no-store',
            signal: AbortSignal.timeout(30000),
        });
    } catch {
        throw new Trouble('away');
    }
    if ([401, 419].includes(response.status)) throw new Trouble('signed-out');
    if (response.status === 404) throw new Refused('This no longer exists on the site.');
    const json = await response.json().catch(() => null);
    if ([403, 422].includes(response.status) && json) throw new Refused(json.message);
    // A Wi-Fi sign-in page also answers, but not like this.
    if (!response.ok || !json) throw new Trouble('away');
    return json;
}

const addresses = {
    register: entry => `offline/registers/${entry.section_id}`,
    diary:    entry => `offline/diary/${entry.course_id}`,
    marks:    entry => `offline/marks/${entry.paper_id}/${entry.section_id}`,
    payment:  () => 'offline/payments',
};

/** Work that can be sent now. The rest waits for an answer from the person who wrote it. */
export const canSend = entry => !entry.sent && !entry.conflict && !entry.problem;

/** One page at a time, also when several are open. */
const alone = work => navigator.locks ? navigator.locks.request('omniedu-offline', work) : work();

/** Changes an entry unless it was edited since we read it. */
const update = (entry, changes) => step(async (keep, entries) => {
    const now = await answer(entries.get(entry.uuid));
    if (now?.version === entry.version) entries.put({ ...now, ...changes });
});

async function send(userId) {
    for (const entry of await allEntries()) {
        if (entry.user_id !== userId || !canSend(entry)) continue;
        // From here on the site may have it, so it can no longer be cancelled here.
        await update(entry, { tried: true });
        try {
            const result = await call(addresses[entry.type](entry), { ...entry.data, uuid: entry.uuid });
            await update(entry, result.saved ? { sent: true } : { conflict: result.conflict });
        } catch (error) {
            if (!(error instanceof Refused)) throw error;
            await update(entry, { problem: error.message });
        }
    }
}

/** Sends everything, and renews the copy when it is old or something was sent. Throws Trouble when that is not possible now. */
export const sync = ({ renew = false } = {}) => alone(async () => {
    const status = await call('offline/status');
    token = status.token;
    await send(status.user_id);

    if (!await get('ready')) return;
    const [owner, pack, pagesAt] = await Promise.all([get('owner'), get('pack'), get('pagesAt')]);
    const other = owner?.id !== status.user_id;
    if (other) await forget();

    const sent = (await allEntries()).filter(entry => entry.sent);
    if (renew || other || !pack || sent.length || Date.now() - Date.parse(pack.made_at) > PACK_AGE) {
        const fresh = await call(`offline/pack?device=${await get('device')}`);
        // Together, so a payment is never counted twice or not at all in what a family owes.
        await step((keep, entries) => {
            keep.put(fresh, 'pack');
            keep.put(fresh.user, 'owner');
            sent.forEach(entry => entries.delete(entry.uuid));
        });
        if (renew || other || !pagesAt || Date.now() - pagesAt > PAGES_AGE) {
            await savePages([{ url: `${root}offline` }, ...fresh.pages]);
            await set('pagesAt', Date.now());
        }
    }
});

/** Makes this device ready, or renews it. */
export async function setUp() {
    await step(async keep => {
        if (!await answer(keep.get('device'))) keep.put(crypto.randomUUID(), 'device');
        keep.put(true, 'ready');
    });
    await sync({ renew: true });
}

async function savePages(pages) {
    // Asks the browser not to clear this when the disk is full. It may agree only after the app was installed.
    await navigator.storage?.persist?.();
    const cache = await caches.open('pages');
    const wanted = new Set(pages.map(page => page.url)), assets = new Set();

    for (const { url } of pages) {
        let response;
        try {
            response = await fetch(url, { headers: { Accept: 'text/html' }, signal: AbortSignal.timeout(30000) });
        } catch {
            throw new Trouble('away');
        }
        // A redirect means the page is not for this person, or that they were signed out meanwhile.
        if (!response.ok || response.redirected) { wanted.delete(url); continue; }
        const html = await response.text();
        new DOMParser().parseFromString(html, 'text/html')
            .querySelectorAll('link[rel="stylesheet"], link[rel="modulepreload"], script[src]').forEach(part => assets.add(part.href || part.src));
        await cache.put(url, new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8', 'X-Saved-At': new Date().toISOString() } }));
    }
    for (const request of await cache.keys()) {
        if (!wanted.has(request.url)) await cache.delete(request);
    }
    await saveAssets(assets);
}

/** Styles, scripts and fonts. A missing font only changes how a page looks, so it does not stop the rest. */
async function saveAssets(urls) {
    const cache = await caches.open('assets');
    const keep = new Set(urls);
    const add = async url => {
        // The names of built files change with their contents.
        const known = url.startsWith(root) && await cache.match(url);
        const response = known || await fetch(url);
        if (!known && response.ok) await cache.put(url, response.clone());
        return response;
    };
    for (const url of urls) {
        try {
            const response = await add(url);
            if (new URL(url).host !== 'fonts.googleapis.com') continue;
            for (const [, font] of (await response.text()).matchAll(/url\((https:[^)]+)\)/g)) {
                keep.add(font);
                if (!await cache.match(font)) await add(font);
            }
        } catch (error) {
            console.warn('Not saved for offline use:', url, error);
            (await cache.keys()).forEach(request => { if (!request.url.startsWith(root)) keep.add(request.url); });
        }
    }
    for (const request of await cache.keys()) {
        if (!keep.has(request.url)) await cache.delete(request);
    }
}
