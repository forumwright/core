// The bell's drop-down (a sheet from the bottom on a phone), and the notifications page: the same list, the same buttons.
// The server draws it; this saves the page load. A press shows at once, and when the server says no the list is asked for again.
import '../css/notifications.css';

const bell = document.querySelector('[data-fw-badge="bell"]');
const token = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const phone = matchMedia('(max-width: 639px)');
const UNDO = 7000;
// Focus follows what was pressed. The ring around it is for people on a keyboard: Safari draws it after a tap as well.
let keys = false;
document.addEventListener('keydown', () => { keys = true; }, true);
document.addEventListener('pointerdown', () => { keys = false; }, true);
const focus = (el) => {
    if (!keys && el === document.activeElement) el.blur(); // a dialog focuses its first button by itself, ring and all
    el?.focus({ preventScroll: true, focusVisible: keys });
};
const part = (name) => (root) => [...root.querySelectorAll(`[data-${name}]`)];
const [ofNew, ofAny] = [part('new'), part('any')];
const make = (tag, className, html = '') => { const el = document.createElement(tag); el.className = className; el.innerHTML = html; return el; };
// On a page of ours at another address the buttons go to one place, as JSON (Here\HereController). Their own addresses say what they do.
const far = bell?.dataset.fwDo;
const order = (url, method) => {
    const [id, verb] = new URL(url, location.href).pathname.split('/notifications')[1].split('/').filter(Boolean);
    const one = Number(id) || 0;
    return { do: one ? (method === 'DELETE' ? 'delete' : verb) : (method === 'DELETE' ? 'delete-all' : 'read-all'), id: one };
};
const get = async (url) => {
    const res = await fetch(url, { headers: { Accept: 'text/html' }, credentials: far ? 'include' : 'same-origin' });
    if (res.status !== 200 || res.redirected) throw new Error(String(res.status));
    return new DOMParser().parseFromString(await res.text(), 'text/html').querySelector('[data-fw-notes]');
};

/** Looks after one list. host holds it, and stays when the list is asked for again; source is where to ask. */
function mind(host, source) {
    const box = () => host.querySelector('[data-fw-notes]');
    const say = make('p', 'sr-only');
    say.setAttribute('role', 'status');
    host.append(say);
    let busy = 0;
    let toast = null;
    let timer = null;

    const unread = () => Number(box()?.dataset.unread || 0);
    const paint = (n, total) => {
        const b = box();
        const before = unread();
        b.dataset.unread = n;
        b.dataset.total = total;
        ofNew(b).forEach((el) => { el.hidden = n === 0; });
        ofAny(b).forEach((el) => { el.hidden = total === 0; });
        const chip = b.querySelector('.fw-nt-chip');
        const text = chip.dataset.text.replace('{n}', n);
        chip.setAttribute('aria-label', text);
        chip.querySelector('.fw-nt-short').textContent = n;
        chip.querySelector('.fw-nt-long').textContent = text;
        nothingNew(b);
        b.querySelector('[data-done]').hidden = n > 0 || total === 0;
        b.querySelector('[data-none]').hidden = total > 0;
        b.querySelector('.fw-nt-q').textContent = (total === 1 ? b.dataset.askOne : b.dataset.askOther).replace('{n}', total);
        window.fwCounts?.({ bell: n });
        if (n !== before) say.textContent = bell?.getAttribute('aria-label') || '';
    };
    /** The last new one was read: they all belong under "Earlier". The rows you were looking at stay where they are. */
    const nothingNew = (b) => {
        const group = b.querySelector('[data-part="new"]');
        if (!group || group.querySelector('.fw-nt-row.is-new:not(.is-out)')) return;
        const title = group.querySelector('.fw-nt-part');
        title.textContent = title.dataset.earlier;
        const rest = b.querySelector('[data-part="earlier"]');
        if (rest) group.querySelector('ul').append(...rest.querySelectorAll('.fw-nt-row'));
        rest?.remove();
        group.dataset.part = 'earlier';
    };
    const settle = (row) => {
        row.classList.remove('is-new');
        row.querySelector('[data-do="read"]')?.remove();
        row.querySelector('.fw-nt-is-new')?.remove();
    };
    const hideToast = (focus = false) => {
        clearTimeout(timer);
        const had = toast?.contains(document.activeElement);
        toast?.remove();
        toast = null;
        if (had && focus) first();
    };
    const showToast = (text, action = null, run = null) => {
        hideToast();
        toast = make('div', `fw-nt-toast${action ? ' is-timed' : ''}`);
        toast.setAttribute('role', 'status');
        toast.append(Object.assign(document.createElement('span'), { textContent: text }));
        if (action) {
            const b = Object.assign(document.createElement('button'), { type: 'button', textContent: action });
            b.addEventListener('click', run);
            toast.append(b);
            b.dataset.undo = '';
        }
        host.append(toast);
        timer = setTimeout(() => hideToast(true), UNDO);
        focus(toast.querySelector('button'));
    };
    const first = () => focus(box()?.querySelector('.fw-nt-row > a') || box()?.querySelector('.fw-nt-foot a') || box()?.querySelector('.fw-nt-icon:not([hidden])'));

    /** Asks for the list again and keeps your place in it. Rows that weren't there slide in. */
    const again = async () => {
        const fresh = await get(source());
        const old = box();
        if (!fresh || !old || old.querySelector('.fw-nt-ask[open]')) return;
        const had = new Set([...old.querySelectorAll('.fw-nt-row')].map((r) => r.dataset.id));
        fresh.querySelectorAll('.fw-nt-row').forEach((r) => r.classList.toggle('is-come', !had.has(r.dataset.id)));
        const at = document.activeElement;
        const mine = old.contains(at) ? [at.closest('.fw-nt-row')?.dataset.id, at.dataset.do] : null;
        const top = old.querySelector('[data-list]').scrollTop;
        old.replaceWith(fresh);
        fresh.querySelector('[data-list]').scrollTop = top;
        if (mine) {
            const row = mine[0] && fresh.querySelector(`[data-id="${mine[0]}"]`);
            const same = (row || fresh).querySelector(mine[1] ? `[data-do="${mine[1]}"]:not([hidden])` : 'a');
            if (same) focus(same); else first();
        }
        paint(unread(), Number(fresh.dataset.total));
    };
    const post = async (url, method = 'POST') => {
        busy++;
        let n = null;
        try {
            const at = box().querySelector('[name="at"]').value;
            const body = new FormData();
            Object.entries({ _token: token(), _method: method, at }).forEach(([k, v]) => body.set(k, v));
            const res = await (far
                ? fetch(far, { method: 'POST', body: JSON.stringify({ ...order(url, method), at: Number(at) }), headers: { 'Content-Type': 'application/json' }, credentials: 'include', keepalive: true })
                : fetch(url, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin', keepalive: true }));
            if (!res.ok) throw new Error(String(res.status));
            n = (await res.json()).bell;
        } catch {
            if (box()) showToast(box().dataset.failed);
        } finally {
            busy--;
        }
        // Not what we thought (it failed, or something came in meanwhile): show how things are.
        if (busy === 0 && box() && n !== unread()) await again().catch(() => {});
        return n !== null;
    };
    const total = () => Number(box().dataset.total);

    const read = (row) => {
        if (!row.classList.contains('is-new')) return null;
        const url = row.querySelector('[data-do="read"]').formAction;
        settle(row);
        paint(Math.max(0, unread() - 1), total());
        return post(url);
    };
    const remove = (row) => {
        const id = row.dataset.id;
        const url = row.querySelector('[data-do="delete"]').formAction;
        const wasNew = row.classList.contains('is-new');
        row.style.blockSize = `${row.offsetHeight}px`;
        row.classList.add('is-out');
        let sent = null;
        setTimeout(() => {
            const group = row.closest('.fw-nt-group');
            row.remove();
            if (group && !group.querySelector('.fw-nt-row')) group.remove();
            if (box() && total() > 0 && !box().querySelector('.fw-nt-row')) sent.then(again).catch(() => {}); // the next ones
        }, calm.matches ? 0 : 240);
        paint(Math.max(0, unread() - (wasNew ? 1 : 0)), Math.max(0, total() - 1));
        sent = post(url, 'DELETE');
        showToast(box().dataset.gone, box().dataset.undo, async () => {
            hideToast();
            await sent;
            if (!await post(`${url}/undo`)) return;
            await again().catch(() => {});
            focus(box()?.querySelector(`[data-id="${id}"] > a`));
        });
    };
    const ask = () => {
        const d = box().querySelector('.fw-nt-ask');
        hideToast();
        if (d.open) d.close();
        if (host.matches('dialog')) {
            d.show();
            [...box().children].forEach((el) => { if (el !== d) el.inert = true; });
        } else {
            d.showModal();
        }
        focus(d.querySelector('[data-do="keep"]'));
    };
    const unask = () => {
        box().querySelector('.fw-nt-ask').close();
        answered();
    };
    const answered = () => {
        [...box().children].forEach((el) => { el.inert = false; });
        focus(box().querySelector('[data-do="ask"]:not([hidden])'));
    };
    // Closed by the browser: Android's Back, or Escape.
    host.addEventListener('close', (e) => { if (e.target !== host && box()?.querySelector('[inert]')) answered(); }, true);

    host.addEventListener('click', (e) => {
        const target = e.target instanceof Element ? e.target : null;
        const el = target?.closest('[data-do]');
        const row = target?.closest('.fw-nt-row');
        if (!el) {
            const link = target?.closest('.fw-nt-row > a');
            if (!link) return;
            const sent = read(row);
            if (!sent || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            // A moment, so the page it leads to has the new number; never long enough to notice.
            e.preventDefault();
            Promise.race([sent, new Promise((r) => { setTimeout(r, 600); })]).then(() => {
                if (host.matches('dialog[open]')) host.close();
                location.assign(link.href);
            });
            return;
        }
        e.preventDefault();
        const what = el.dataset.do;
        if (what === 'read') {
            read(row);
            focus(row.querySelector('a'));
        } else if (what === 'delete') {
            remove(row);
        } else if (what === 'read-all') {
            box().querySelectorAll('.fw-nt-row.is-new').forEach(settle);
            paint(0, total());
            post(el.formAction);
            first();
        } else if (what === 'ask') {
            ask();
        } else if (what === 'keep') {
            unask();
        } else if (what === 'delete-all') {
            unask();
            box().querySelectorAll('.fw-nt-group').forEach((g) => g.remove());
            paint(0, 0);
            post(el.formAction, 'DELETE');
            first();
        } else if (what === 'close') {
            host.close();
        }
    });
    host.addEventListener('auxclick', (e) => {
        const link = e.button === 1 && e.target instanceof Element ? e.target.closest('.fw-nt-row > a') : null;
        if (link) read(link.closest('.fw-nt-row'));
    });
    // Another tab, or something new: the number in the header changed, so the list does too.
    document.addEventListener('fw:pulse', (e) => {
        if (box() && busy === 0 && e.detail.bell !== undefined && e.detail.bell !== unread()) again().catch(() => {});
    });
    return { unask, asking: () => Boolean(box()?.querySelector('.fw-nt-ask[open]')), first, again, paint: () => paint(unread(), total()), hideToast };
}

// --- the drop-down ---
let panel = null;
let list = null;
let turn = 0;

function build() {
    panel = make('dialog', 'fw-nt-panel');
    panel.tabIndex = -1;
    panel.setAttribute('aria-label', bell.dataset.zero);
    document.querySelector('.fw-header').after(panel);
    list = mind(panel, () => bell.dataset.fwNotes);
    panel.addEventListener('close', () => {
        turn++;
        bell.setAttribute('aria-expanded', 'false');
        list.hideToast();
        fill('');
    });
    panel.addEventListener('cancel', (e) => { if (list.asking()) { e.preventDefault(); list.unask(); } });
    panel.addEventListener('click', (e) => { if (e.target === panel) panel.close(); }); // the dimmed page behind it, on a phone
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape' || !panel.open || panel.matches(':modal')) return;
        e.preventDefault();
        if (list.asking()) list.unask(); else { panel.close(); focus(bell); }
    });
    const outside = (e) => { if (panel.open && e.target instanceof Node && e.target.isConnected && !panel.contains(e.target) && !bell.contains(e.target)) panel.close(); };
    document.addEventListener('click', outside);
    document.addEventListener('focusin', outside);
    phone.addEventListener('change', () => { if (panel.open) panel.close(); });
    addEventListener('pagehide', () => { if (panel.open) panel.close(); });
}

function fill(html) {
    panel.querySelector('[data-fw-notes], .fw-nt-wait')?.remove();
    if (typeof html === 'string') html = html === '' ? null : make('div', 'fw-nt fw-nt-drop fw-nt-wait', html);
    if (html) panel.prepend(html);
}

function place() {
    const at = bell.getBoundingClientRect();
    if (phone.matches) {
        panel.style.cssText = `--fw-nt-top: ${Math.max(56, Math.round(at.bottom + 10))}px`;
        return;
    }
    const row = bell.parentElement.getBoundingClientRect();
    const wide = document.documentElement.clientWidth;
    const end = getComputedStyle(bell).direction === 'rtl' ? row.left : wide - row.right;
    panel.style.cssText = `--fw-nt-top: ${Math.round(at.bottom + scrollY + 10)}px; --fw-nt-end: ${Math.max(8, Math.round(end))}px; --fw-nt-room: ${Math.round(innerHeight - at.bottom - 26)}px`;
}

async function load() {
    const mine = ++turn;
    const t = JSON.parse(bell.dataset.fwNotesText);
    const head = `<div class="fw-nt-head"><h2 class="fw-nt-title"></h2><span class="fw-nt-gap"></span><button type="button" class="fw-nt-icon fw-nt-x" data-do="close"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>`;
    const shell = (inside) => {
        fill(`${head}<div class="fw-nt-list">${inside}</div><div class="fw-nt-foot is-alone"><a class="fw-nt-link" href="${bell.href}"></a></div>`);
        panel.querySelector('.fw-nt-title').textContent = bell.dataset.zero;
        panel.querySelector('.fw-nt-foot a').textContent = t.all;
        panel.querySelector('.fw-nt-x').setAttribute('aria-label', document.body.dataset.fwClose || '');
        focus(panel);
    };
    shell(`<div aria-busy="true">${[80, 62, 90, 70, 84].map((w) => `<div class="fw-nt-bone"><i></i><div><i style="inline-size:${w}%"></i><i style="inline-size:32%"></i></div></div>`).join('')}</div>`);
    try {
        const fresh = await get(bell.dataset.fwNotes);
        if (mine !== turn || !panel.open) return;
        fill(fresh);
        list.paint();
        list.first();
    } catch {
        if (mine !== turn || !panel.open) return;
        shell('<div class="fw-nt-none"><span class="fw-nt-halo"><svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M5 12.5a10 10 0 0 1 5-2.7M19 12.5a10 10 0 0 0-4-2.4M8.500 16a5 5 0 0 1 7 0M2 9a15 15 0 0 1 4.500-2.900M22 9a15 15 0 0 0-11-3.900M12 19.500h.01"/></svg></span><p class="fw-nt-none-title" role="alert"></p><p></p><button type="button" class="fw-nt-btn is-main"></button></div>');
        const [title, help] = panel.querySelectorAll('.fw-nt-none p');
        title.textContent = t.failed;
        help.textContent = t.help;
        const b = panel.querySelector('.fw-nt-none button');
        b.textContent = t.again;
        b.addEventListener('click', load);
    }
}

export function toggle() {
    if (!panel) build();
    if (panel.open) { panel.close(); focus(bell); return; }
    document.querySelectorAll('.fw-header details[open]').forEach((d) => d.removeAttribute('open'));
    place();
    if (phone.matches) panel.showModal(); else panel.show();
    bell.setAttribute('aria-expanded', 'true');
    load();
}

export function page() {
    const host = document.querySelector('[data-fw-notes]').parentElement;
    const minded = mind(host, () => location.pathname + location.search.replace(/([?&])clear=1&?/, '$1'));
    addEventListener('pageshow', (e) => { if (e.persisted) minded.again().catch(() => {}); });
}
