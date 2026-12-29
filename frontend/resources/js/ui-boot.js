// Styled dialogs, select lists and menus, for the forum and the admin. This part is tiny and runs on every page;
// the dialog and list themselves (ui.js) download the first time someone needs one.
//
// - [data-fw-confirm="Question?"] on a button or a form asks first, in a styled dialog (data-fw-confirm-ok names the
//   button, data-fw-confirm-danger makes it red). It replaces the browser's confirm() and Livewire's wire:confirm.
// - A select opens a styled list on a computer (mouse or keyboard). Phones keep their own picker. The real select
//   stays the control, so forms and wire:model work as before.
// - Menus (a <details> with a floating panel): one open at a time, Esc closes, and one near the bottom opens upward.
const ui = () => import('./ui.js');
let passing = null; // the element whose confirmed action is being replayed

document.addEventListener('click', (e) => {
    const el = e.target instanceof Element ? e.target.closest('button[data-fw-confirm], a[data-fw-confirm]') : null;
    if (!el || el === passing || el.closest('form[data-fw-confirm]')) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    el.closest('details[open]')?.removeAttribute('open');
    ui().then(({ confirmFor }) => confirmFor(el)).then((yes) => {
        if (!yes) return;
        passing = el;
        try { el.click(); } finally { passing = null; }
    });
}, true);

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-fw-confirm') || form === passing) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    const submitter = e.submitter;
    form.closest('details[open]')?.removeAttribute('open');
    ui().then(({ confirmFor }) => confirmFor(form)).then((yes) => {
        if (!yes) return;
        passing = form;
        try { form.requestSubmit(submitter && submitter.form === form ? submitter : undefined); } finally { passing = null; }
    });
}, true);

// Select lists: only where a mouse or trackpad is the main pointer. A select that lists several rows, or allows
// several choices, keeps the browser's own.
const fine = window.matchMedia('(pointer: fine)');
const listable = (el) => el instanceof HTMLSelectElement && !el.multiple && el.size <= 1 && !el.disabled && !el.hasAttribute('data-fw-native') && fine.matches;
document.addEventListener('mousedown', (e) => {
    const sel = e.target;
    if (e.button !== 0 || !listable(sel)) return;
    e.preventDefault();
    sel.focus();
    ui().then(({ openList }) => openList(sel));
}, true);
document.addEventListener('keydown', (e) => {
    const sel = e.target;
    if (!listable(sel)) return;
    const opens = e.key === ' ' || e.key === 'Enter' || e.key === 'F4' || (e.altKey && (e.key === 'ArrowDown' || e.key === 'ArrowUp'));
    if (!opens) return;
    e.preventDefault();
    ui().then(({ openList }) => openList(sel));
}, true);

// Menus.
const panelOf = (d) => [...d.children].find((c) => c.tagName !== 'SUMMARY' && getComputedStyle(c).position === 'absolute');
document.addEventListener('toggle', (e) => {
    const d = e.target;
    if (!(d instanceof HTMLDetailsElement) || !d.open) return;
    const panel = panelOf(d);
    if (!panel) return;
    document.querySelectorAll('details[open]').forEach((o) => { if (o !== d && !o.contains(d) && panelOf(o)) o.removeAttribute('open'); });
    d.classList.remove('fw-menu-up');
    panel.style.removeProperty('--fw-menu-shift');
    const r = panel.getBoundingClientRect();
    const below = window.innerHeight - r.bottom;
    if (below < 8 && d.getBoundingClientRect().top - r.height > 8) d.classList.add('fw-menu-up');
    const room = document.documentElement.clientWidth - 8; // not innerWidth: on Android it grows along with what sticks out
    const overflow = r.left < 8 ? 8 - r.left : Math.min(0, room - r.right);
    if (overflow) panel.style.setProperty('--fw-menu-shift', `${overflow}px`);
}, true);
// The header's own ([data-fw-shuts]) shut on a press beside them. Here and not in Alpine, which a site with strict rules about
// scripts (Content-Security-Policy) keeps from reading its orders out of the page.
document.addEventListener('click', (e) => document.querySelectorAll('details[data-fw-shuts][open]').forEach((d) => { if (!e.composedPath().includes(d)) d.open = false; }));
// VoiceOver on the iPhone keeps the order from before something opened and reads on behind it: a menu, an answer that folds
// out. So on a touch screen the focus goes into what somebody opens there. The box takes it, not its first line, which may be
// a field that brings up the keyboard.
const land = (box) => {
    if (!box || box.contains(document.activeElement) || !window.matchMedia('(pointer: coarse)').matches) return;
    if (!box.hasAttribute('tabindex')) { // one of its own stays: a part that scrolls, an extension's
        box.tabIndex = -1;
        box.addEventListener('blur', () => box.removeAttribute('tabindex'), { once: true });
    }
    box.focus({ preventScroll: true });
};
let pressed = null; // only what was pressed: some are open from the start, or opened by a script
document.addEventListener('click', ({ target }) => {
    pressed = target.closest?.('summary')?.parentElement;
    const button = target.closest?.('[aria-haspopup=menu]'); // a list that Alpine shows beside its button
    if (button) setTimeout(() => button.getAttribute('aria-expanded') === 'true' && button.nextElementSibling?.getAttribute('role') === 'menu' && land(button.nextElementSibling), 50);
}, true);
document.addEventListener('toggle', ({ target: d }) => {
    if (d === pressed && d.open) land([...d.children].find((c) => c.tagName !== 'SUMMARY' && c.getClientRects().length));
}, true);
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || document.querySelector('dialog[open]')) return;
    const open = [...document.querySelectorAll('details[open]')].filter((d) => panelOf(d) || d.matches('[data-fw-shuts]')).pop();
    if (!open) return;
    open.removeAttribute('open');
    open.querySelector('summary')?.focus();
});
