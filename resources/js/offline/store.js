// What this device keeps: "keep" holds one value for each name, "entries" the work that was not sent yet.
// Names in "keep": ready, device, owner, pack, pagesAt, numbers (the last receipt number of each fee computer).

let opening;

function open() {
    opening ??= new Promise((resolve, reject) => {
        const request = indexedDB.open('omniedu-offline', 1);
        request.onupgradeneeded = () => {
            request.result.createObjectStore('keep');
            request.result.createObjectStore('entries', { keyPath: 'uuid' });
        };
        request.onsuccess = () => {
            // Lets a newer version of the site change the database while this page is open.
            request.result.onversionchange = () => { request.result.close(); opening = null; };
            resolve(request.result);
        };
        request.onerror = () => { opening = null; reject(request.error); };
    });
    return opening;
}

const answer = request => new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
});

/** Runs work(keep, entries) as one step: all of it is on the disk when this ends, or none of it. */
export async function step(work) {
    const change = (await open()).transaction(['keep', 'entries'], 'readwrite', { durability: 'strict' });
    const done = new Promise((resolve, reject) => {
        change.oncomplete = resolve;
        change.onabort = change.onerror = () => reject(change.error ?? new Error('The device could not save this.'));
    });
    let result;
    try {
        result = await work(change.objectStore('keep'), change.objectStore('entries'));
    } catch (error) {
        done.catch(() => {});
        try { change.abort(); } catch { /* it has already ended */ }
        throw error;
    }
    await done;
    return result;
}

export const get = async name => answer((await open()).transaction('keep').objectStore('keep').get(name));
export const set = (name, value) => step(keep => { keep.put(value, name); });
export const allEntries = async () => (await answer((await open()).transaction('entries').objectStore('entries').getAll()))
    .sort((a, b) => a.made_at.localeCompare(b.made_at));
export { answer };

/** Everything about the school goes. Work that was not sent stays, and so do the receipt numbers. */
export async function forget() {
    await step(keep => { ['pack', 'owner', 'pagesAt'].forEach(name => keep.delete(name)); });
    await Promise.all(['pages', 'assets'].map(name => caches.delete(name)));
}
