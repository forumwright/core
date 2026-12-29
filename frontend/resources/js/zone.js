// Where a member is. Loaded only when their saved zone isn't this browser's (app.js): the first one is saved without a
// question, a different clock is asked about, and a no holds in this browser until they're somewhere else again.
import '../css/zone.css';

const NO = 'fw-zone-no';
const token = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const save = (url, zone, moved) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token(), Accept: 'application/json' }, body: new URLSearchParams({ zone, ...(moved ? { moved: '1' } : {}) }) });

const FIELD = 'textarea, [contenteditable="true"], input:not([type="hidden"], [type="checkbox"], [type="radio"], [type="button"], [type="submit"], [type="file"])';

// Is somebody writing, or would the question lie over a box to write in, its buttons included?
function inTheWay(box) {
    if (document.documentElement.classList.contains('fw-sheet-open')) return true; // the chat fills a phone's screen
    const at = document.activeElement;
    if (box.contains(at)) return false;
    if (at?.matches(FIELD) || at?.closest('form')?.querySelector(FIELD)) return true;
    const q = box.getBoundingClientRect();
    return [...document.querySelectorAll(FIELD)].some((el) => {
        if (!el.offsetParent) return false; // closed, or the plain box behind an editor
        const r = (el.closest('form') ?? el).getBoundingClientRect();
        return r.left < q.right && r.right > q.left && r.top < q.bottom && r.bottom > q.top;
    });
}

// It steps aside at once and comes back a moment later: the tap that leaves the box, on Send say, still reaches what it was for.
function stepsAside(box) {
    let back = 0;
    let soon = 0;
    const look = () => {
        soon = 0;
        if (!box.isConnected) return stop.abort();
        if (inTheWay(box)) {
            clearTimeout(back);
            back = 0;
            box.dataset.away = '';
        } else if (box.dataset.away !== undefined && !back) {
            back = setTimeout(() => {
                back = 0;
                if (!inTheWay(box)) delete box.dataset.away;
            }, 700);
        }
    };
    const later = () => { soon ||= requestAnimationFrame(look); };
    const stop = new AbortController();
    const { signal } = stop;
    document.addEventListener('focusin', look, { signal });
    document.addEventListener('focusout', later, { signal });
    addEventListener('scroll', later, { signal, passive: true, capture: true });
    addEventListener('resize', later, { signal });
    // A chat or a reply box that opens, and the chat on a phone.
    const seen = new MutationObserver(later);
    seen.observe(document.documentElement, { childList: true, subtree: true, attributeFilter: ['class', 'style', 'hidden'] });
    signal.addEventListener('abort', () => seen.disconnect());
    look();
}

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
    if (box) stepsAside(box);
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
