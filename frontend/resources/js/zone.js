// Where a member is. Loaded only when their saved zone isn't this browser's (app.js): the first one is saved without a
// question, a different clock is asked about, and a no holds in this browser until they're somewhere else again.
import '../css/zone.css';

const NO = 'fw-zone-no';
const token = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const save = (url, zone, moved) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token(), Accept: 'application/json' }, body: new URLSearchParams({ zone, ...(moved ? { moved: '1' } : {}) }) });

export async function here(zone, saved, url) {
    const pair = `${zone} ${saved}`;
    if (saved === '') {
        // One the server can't use (a browser that hides where it is) isn't sent again and again.
        if (sessionStorage.getItem(NO) === pair) return;
        sessionStorage.setItem(NO, pair);
        await save(url, zone, false);
        return;
    }
    if (localStorage.getItem(NO) === pair || sessionStorage.getItem(NO) === pair) return;
    const r = await fetch(`${url}?${new URLSearchParams({ zone })}`, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
    if (r.status !== 200 || r.redirected) {
        if (r.status === 204) sessionStorage.setItem(NO, pair); // the same clock under another name
        return;
    }
    document.body.insertAdjacentHTML('beforeend', await r.text());
    const box = document.querySelector('[data-fw-zone-ask]');
    addEventListener('fw-zone', () => box?.remove(), { once: true }); // answered in the settings instead
    box?.addEventListener('click', async (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.no !== undefined) {
            localStorage.setItem(NO, pair);
            box.remove();
            return;
        }
        box.querySelectorAll('button').forEach((x) => { x.disabled = true; });
        const done = await save(url, zone, true).catch(() => null);
        if (done?.ok) location.reload();
        else box.querySelectorAll('button').forEach((x) => { x.disabled = false; });
    });
}
