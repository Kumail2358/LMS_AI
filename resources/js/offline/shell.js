// Runs on every page: tells people when they look at a saved copy, sends waiting work and keeps the device ready.

import { allEntries, forget, get } from './store.js';
import { canSend, root, sync, Trouble, user } from './sync.js';
import { dayIn, daysBetween } from './fees.js';

const savedAt = document.documentElement.dataset.savedAt;
const isOfflinePage = location.href.split(/[?#]/)[0] === `${root}offline`;
let lastTouch = Date.now();

function bar(text, link, href) {
    let box = document.getElementById('offline-bar');
    if (!text) return box?.remove();
    if (!box) {
        box = document.createElement('div');
        box.id = 'offline-bar';
        box.setAttribute('role', 'status');
        box.className = 'fixed bottom-4 inset-x-4 mx-auto max-w-xl z-50 flex items-center gap-4 bg-slate-900 text-white rounded-xl px-4 py-3 text-sm shadow-lg print:hidden';
        document.body.append(box);
    }
    const words = document.createElement('span'), anchor = document.createElement('a');
    words.className = 'flex-1';
    words.textContent = text;
    anchor.className = 'font-bold underline whitespace-nowrap';
    anchor.textContent = link;
    anchor.href = href;
    box.replaceChildren(words, anchor);
}

async function show(state) {
    // The offline page shows all of this itself.
    if (isOfflinePage) return;
    const waiting = (await allEntries()).filter(entry => !entry.sent);
    const work = `${waiting.length} ${waiting.length === 1 ? 'entry' : 'entries'}`;
    const held = waiting.filter(entry => !canSend(entry) && entry.user_id === user).length;

    if (savedAt && state === 'back') {
        bar('The internet is back. This page is still the saved copy.', 'Reload', location.href);
    } else if (savedAt) {
        bar(`No internet. This copy was saved on ${new Date(savedAt).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}.`, 'Work offline', `${root}offline`);
    } else if (!user && waiting.length) {
        bar(`${work} on this device not sent yet. Sign in to send.`, 'Sign in', `${root}login`);
    } else if (held) {
        bar(`${held} of the entries you made offline need your answer.`, 'Open', `${root}offline#waiting`);
    } else if (waiting.length) {
        bar(`${work} on this device not sent yet.`, 'See', `${root}offline#waiting`);
    } else {
        bar();
    }
}

let running;
export function run(options) {
    running ??= (async () => {
        let state = 'back';
        try {
            await sync(options);
        } catch (error) {
            if (!(error instanceof Trouble)) throw error;
            state = error.message;
        } finally {
            running = null;
        }
        await show(state);
        dispatchEvent(new CustomEvent('offline-synced', { detail: state }));
        return state;
    })();
    return running;
}

/** A copy that is too old is removed, because what it says about fees and classes is no longer true. */
async function dropOldCopy() {
    const pack = await get('pack');
    if (pack && daysBetween(pack.today, dayIn(pack.timezone)) >= pack.days) await forget();
}

async function start() {
    if (!window.indexedDB || !window.caches || !window.isSecureContext) return;
    await dropOldCopy();
    await show();
    const isReady = await get('ready');
    if (!isReady && !(await allEntries()).length) return;

    if (user) await run();
    addEventListener('online', () => run());
    ['pointerdown', 'keydown'].forEach(event => addEventListener(event, () => { lastTouch = Date.now(); }, { passive: true }));
    setInterval(async () => {
        const waiting = (await allEntries()).some(entry => entry.user_id === user && canSend(entry));
        // An unused page must not keep its session open forever.
        if (user && (waiting || Date.now() - lastTouch < 60 * 60 * 1000)) run();
    }, 60 * 1000);
}

document.addEventListener('submit', async event => {
    const form = event.target;
    // Not form.method: a form can have a field with that name.
    if (form.getAttribute('method')?.toLowerCase() !== 'post') return;

    if (savedAt || !navigator.onLine) {
        event.preventDefault();
        event.stopImmediatePropagation();
        alert('There is no internet, so nothing was sent. Keep this page open and try again later, or use "Offline Work" in the menu.');
    } else if (form.getAttribute('action') === `${root}logout`) {
        event.preventDefault();
        const waiting = (await allEntries()).filter(entry => !entry.sent).length;
        const ready = await get('ready');
        const words = [waiting && `${waiting} entries were not sent yet. They stay on this device until you sign in here again.`,
            ready && 'This device will not work offline until someone signs in again.'].filter(Boolean);
        if (words.length && !confirm(`${words.join('\n\n')}\n\nSign out?`)) return;
        if (ready) await forget();
        form.submit();
    }
}, true);

start().catch(error => console.error('Offline work is not available:', error));
