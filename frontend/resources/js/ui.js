// The styled dialog and select list (see ui-boot.js). Colours come from the forum's theme (--fw-*) or the admin's
// (--fwa-*), so both look like themselves in light and dark.
const css = `
.fwui-dialog{--b:var(--fw-surface,var(--fwa-card,#fff));--t:var(--fw-text,var(--fwa-text,#1c2330));--m:var(--fw-muted,var(--fwa-muted,#5a6474));--l:var(--fw-line,var(--fwa-line,#dde2ea));--a:var(--fw-accent,var(--fwa-accent,#2b59c3));--oa:var(--fw-on-accent,#fff);--d:var(--fw-danger,#b42318);
 position:fixed;inset:0;margin:auto;block-size:fit-content;max-block-size:calc(100vh - 2rem);overflow:auto;inline-size:min(26rem,calc(100vw - 2rem));border:1px solid var(--l);border-radius:18px;padding:1.35rem 1.35rem 1.1rem;background:var(--b);color:var(--t);box-shadow:0 24px 60px -12px rgb(0 0 0/.45);font:inherit}
.fwui-dialog::backdrop{background:rgb(10 14 22/.55);backdrop-filter:blur(2px)}
.fwui-dialog[open]{animation:fwui-in .14s ease-out}
.fwui-dialog p{margin:0;font-size:1.02rem;line-height:1.5;font-weight:600;overflow-wrap:anywhere}
.fwui-dialog input{display:block;inline-size:100%;box-sizing:border-box;margin-block-start:.85rem;font:inherit;color:var(--t);background:var(--b);border:1.5px solid var(--l);border-radius:10px;padding:.6rem .8rem}
.fwui-dialog input:focus{outline:none;border-color:var(--a);box-shadow:0 0 0 3px color-mix(in srgb,var(--a) 22%,transparent)}
.fwui-row{display:flex;justify-content:flex-end;gap:.5rem;margin-block-start:1.2rem;flex-wrap:wrap}
.fwui-btn{min-block-size:2.5rem;padding:0 1.1rem;border-radius:999px;border:1.5px solid transparent;font:inherit;font-weight:700;cursor:pointer}
.fwui-btn:focus-visible{outline:3px solid color-mix(in srgb,var(--a) 45%,transparent);outline-offset:2px}
.fwui-cancel{background:transparent;color:var(--m);border-color:var(--l)}.fwui-cancel:hover{color:var(--t)}
.fwui-ok{background:var(--a);color:var(--oa)}.fwui-ok.is-danger{background:var(--d);color:var(--fw-surface,#fff)}
.fwui-list{--b:var(--fw-surface,var(--fwa-card,#fff));--t:var(--fw-text,var(--fwa-text,#1c2330));--m:var(--fw-muted,var(--fwa-muted,#5a6474));--l:var(--fw-line,var(--fwa-line,#dde2ea));--h:var(--fw-bg,var(--fwa-bg,#f3f5f8));--a:var(--fw-accent,var(--fwa-accent,#2b59c3));
 position:fixed;z-index:2147483000;box-sizing:border-box;max-block-size:min(20rem,calc(100vh - 1rem));overflow:auto;overscroll-behavior:contain;margin:0;padding:.35rem;list-style:none;background:var(--b);color:var(--t);border:1px solid var(--l);border-radius:14px;box-shadow:0 18px 44px -10px rgb(0 0 0/.35);font:inherit;font-size:.95rem;outline:none;animation:fwui-in .1s ease-out}
.fwui-list [role=option]{display:flex;align-items:center;gap:.55rem;padding:.5rem .65rem;border-radius:9px;cursor:pointer;line-height:1.35;overflow-wrap:anywhere}
.fwui-list [role=option]::before{content:"";flex:none;inline-size:1rem;block-size:1rem;background:currentColor;mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 6 9 17l-5-5'/%3E%3C/svg%3E") center/contain no-repeat;opacity:0}
.fwui-list [aria-selected=true]{font-weight:700;color:var(--a)}.fwui-list [aria-selected=true]::before{opacity:1}
.fwui-list .is-active{background:var(--h)}
.fwui-list [aria-disabled=true]{opacity:.45;cursor:default}
.fwui-list .fwui-group{padding:.55rem .65rem .25rem;font-size:.72rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--m)}
@keyframes fwui-in{from{opacity:0;transform:translateY(-4px) scale(.98)}}
@media (prefers-reduced-motion:reduce){.fwui-dialog[open],.fwui-list{animation:none}}`;
let styled = false;
const style = () => {
    if (styled) return;
    styled = true;
    const s = document.createElement('style');
    s.textContent = css;
    document.head.append(s);
};
const word = (key, fallback) => document.documentElement.dataset[key] || fallback;

// A dialog: resolves true/false (confirm) or the typed text/null (ask).
function dialog({ message, ok, no: keep = null, danger = false, input = null }) {
    style();
    const back = document.activeElement;
    const d = document.createElement('dialog');
    d.className = 'fwui-dialog';
    d.setAttribute('aria-modal', 'true');
    const p = document.createElement('p');
    p.id = `fwui-${Math.random().toString(36).slice(2)}`;
    p.textContent = message;
    d.setAttribute('aria-labelledby', p.id);
    d.append(p);
    let field = null;
    if (input !== null) {
        field = document.createElement('input');
        field.type = input.type || 'text';
        field.value = input.value || '';
        field.setAttribute('aria-labelledby', p.id);
        d.append(field);
    }
    const row = document.createElement('form');
    row.method = 'dialog';
    row.className = 'fwui-row';
    const no = Object.assign(document.createElement('button'), { type: 'button', className: 'fwui-btn fwui-cancel', textContent: keep || word('fwCancel', 'Cancel') });
    const yes = Object.assign(document.createElement('button'), { type: 'submit', className: `fwui-btn fwui-ok${danger ? ' is-danger' : ''}`, textContent: ok || word('fwOk', 'OK') });
    row.append(no, yes);
    d.append(row);
    document.body.append(d);
    return new Promise((resolve) => {
        let answer = input === null ? false : null;
        no.addEventListener('click', () => d.close());
        row.addEventListener('submit', () => { answer = input === null ? true : field.value; });
        field?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); row.requestSubmit(); } });
        d.addEventListener('click', (e) => { if (e.target === d) d.close(); }); // the backdrop
        d.addEventListener('close', () => { d.remove(); back?.focus?.(); resolve(answer); });
        d.showModal();
        (field || (danger ? no : yes)).focus(); // a destructive question starts on Cancel
        field?.select();
    });
}

export const confirmFor = (el) => dialog({
    message: el.getAttribute('data-fw-confirm') || word('fwSure', 'Are you sure?'),
    ok: el.getAttribute('data-fw-confirm-ok'),
    no: el.getAttribute('data-fw-confirm-no'), // where "Cancel" could be read as the action itself
    danger: el.hasAttribute('data-fw-confirm-danger'),
});
export const ask = (message, value = '', ok = null, type = 'text') => dialog({ message, ok, input: { value, type } });

// The select list.
let current = null;
export function openList(sel) {
    if (current) { const was = current.sel; current.close(); if (was === sel) return; }
    style();
    const list = document.createElement('ul');
    list.className = 'fwui-list';
    list.setAttribute('role', 'listbox');
    list.tabIndex = -1;
    const label = sel.labels?.[0]?.textContent?.trim() || sel.getAttribute('aria-label');
    if (label) list.setAttribute('aria-label', label);
    const items = [];
    const add = (opt) => {
        const li = document.createElement('li');
        li.setAttribute('role', 'option');
        li.id = `fwui-o-${items.length}-${Math.random().toString(36).slice(2, 7)}`;
        li.textContent = opt.textContent;
        li.setAttribute('aria-selected', String(opt.selected));
        if (opt.disabled || opt.parentElement?.disabled) li.setAttribute('aria-disabled', 'true');
        items.push({ li, opt });
        list.append(li);
    };
    for (const child of sel.children) {
        if (child instanceof HTMLOptGroupElement) {
            const g = document.createElement('li');
            g.className = 'fwui-group';
            g.setAttribute('role', 'presentation');
            g.textContent = child.label;
            list.append(g);
            [...child.children].forEach(add);
        } else if (child instanceof HTMLOptionElement && !child.hidden) add(child);
    }
    const usable = items.filter((i) => !i.li.hasAttribute('aria-disabled'));
    let active = Math.max(0, usable.findIndex((i) => i.opt.selected));
    const mark = (n) => {
        if (!usable.length) return;
        active = (n + usable.length) % usable.length;
        usable.forEach((i, k) => i.li.classList.toggle('is-active', k === active));
        list.setAttribute('aria-activedescendant', usable[active].li.id);
        usable[active].li.scrollIntoView({ block: 'nearest' });
    };
    document.body.append(list);
    const place = () => {
        const r = sel.getBoundingClientRect();
        list.style.minWidth = `${Math.max(r.width, 160)}px`;
        list.style.maxWidth = `${Math.min(window.innerWidth - 16, Math.max(r.width, 420))}px`;
        const h = list.offsetHeight;
        const down = window.innerHeight - r.bottom - 8;
        const top = down >= h || down >= r.top ? r.bottom + 4 : Math.max(8, r.top - h - 4);
        list.style.top = `${Math.min(top, window.innerHeight - h - 8)}px`;
        const rtl = getComputedStyle(sel).direction === 'rtl';
        const left = rtl ? r.right - list.offsetWidth : r.left;
        list.style.left = `${Math.max(8, Math.min(left, window.innerWidth - list.offsetWidth - 8))}px`;
    };
    place();
    mark(active);
    sel.setAttribute('aria-expanded', 'true');
    let typed = '';
    let typedAt = 0;
    const choose = (i) => {
        if (!i || i.li.hasAttribute('aria-disabled')) return;
        if (!i.opt.selected) {
            i.opt.selected = true;
            sel.dispatchEvent(new Event('input', { bubbles: true }));
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
        close();
    };
    const onKey = (e) => {
        if (e.key === 'ArrowDown') mark(active + 1);
        else if (e.key === 'ArrowUp') mark(active - 1);
        else if (e.key === 'Home' || e.key === 'PageUp') mark(0);
        else if (e.key === 'End' || e.key === 'PageDown') mark(usable.length - 1);
        else if (e.key === 'Enter' || e.key === ' ') choose(usable[active]);
        else if (e.key === 'Escape' || e.key === 'Tab') { if (e.key === 'Tab') { close(); return; } close(); }
        else if (e.key.length === 1 && !e.metaKey && !e.ctrlKey) {
            typed = (Date.now() - typedAt > 700 ? '' : typed) + e.key.toLowerCase();
            typedAt = Date.now();
            const k = usable.findIndex((i) => i.opt.textContent.trim().toLowerCase().startsWith(typed));
            if (k >= 0) mark(k);
        } else return;
        e.preventDefault();
        e.stopPropagation();
    };
    const onDown = (e) => { if (!list.contains(e.target) && e.target !== sel) close(); };
    const onScroll = (e) => { if (!list.contains(e.target)) close(); };
    list.addEventListener('keydown', onKey);
    list.addEventListener('mousemove', (e) => { const k = usable.findIndex((i) => i.li === e.target.closest('[role=option]')); if (k >= 0 && k !== active) mark(k); });
    list.addEventListener('click', (e) => choose(items.find((i) => i.li === e.target.closest('[role=option]'))));
    document.addEventListener('mousedown', onDown, true);
    window.addEventListener('scroll', onScroll, true);
    window.addEventListener('resize', close);
    list.focus({ preventScroll: true });
    function close() {
        if (current?.list !== list) return;
        current = null;
        document.removeEventListener('mousedown', onDown, true);
        window.removeEventListener('scroll', onScroll, true);
        window.removeEventListener('resize', close);
        sel.setAttribute('aria-expanded', 'false');
        list.remove();
        sel.focus({ preventScroll: true });
    }
    current = { sel, list, close };
}

/** A styled yes/no question from code (the image editor's "Discard your changes?"). */
export const confirmText = (message, ok = null, danger = false) => dialog({ message, ok, danger });
