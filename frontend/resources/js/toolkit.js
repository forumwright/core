// What the toolkit's tabs, menus and dialogs need beyond HTML (packages/core/resources/views/toolkit). app.js loads it
// the first time a page has one of them. It listens on the document, so parts Livewire adds later work too.
const at = (e, what) => (e.target instanceof Element ? e.target.closest(what) : null);
const step = (list, now, key, rtl) => {
    const [next, back] = rtl ? ['ArrowLeft', 'ArrowRight'] : ['ArrowRight', 'ArrowLeft'];
    const i = list.indexOf(now);
    if (key === 'Home') return list[0];
    if (key === 'End') return list.at(-1);
    if (key === next || key === 'ArrowDown') return list[(i + 1) % list.length];
    if (key === back || key === 'ArrowUp') return list.at(i <= 0 ? -1 : i - 1);
    return null;
};

function pick(tab) {
    tab.parentElement.querySelectorAll('[role=tab]').forEach((t) => {
        const on = t === tab;
        t.setAttribute('aria-selected', String(on));
        t.tabIndex = on ? 0 : -1;
        document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
    });
    tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}

let open = null; // the menu that's open: its button, and where that stood
let pressed = null; // the button of a menu that was open when it was pressed: the browser has closed it by the time of the click

function openMenu(button, last = false) {
    const menu = button.nextElementSibling;
    menu.showPopover();
    const b = button.getBoundingClientRect();
    open = { menu, button, top: b.top };
    const [w, h] = [menu.offsetWidth, menu.offsetHeight];
    const below = b.bottom + 6 + h <= innerHeight - 8 || b.top - 6 - h < 8;
    const start = getComputedStyle(button).direction === 'rtl' ? b.right - w : b.left;
    menu.style.left = `${Math.max(8, Math.min(start, document.documentElement.clientWidth - w - 8))}px`;
    menu.style.top = `${Math.max(8, Math.min(below ? b.bottom + 6 : b.top - 6 - h, innerHeight - h - 8))}px`;
    button.setAttribute('aria-expanded', 'true');
    menu.addEventListener('toggle', function done(e) {
        if (e.newState !== 'closed') return;
        menu.removeEventListener('toggle', done);
        if (open?.menu === menu) open = null;
        button.setAttribute('aria-expanded', 'false');
    });
    const items = menu.querySelectorAll('[role=menuitem]');
    items[last ? items.length - 1 : 0]?.focus({ preventScroll: true });
}

// With its keyboard up, an iPhone moves the page behind a sheet that has nothing to scroll itself.
const still = (e) => {
    if (e.touches.length > 1 || at(e, '[type=range]')) return;
    for (let el = e.target; el instanceof Element; el = el === e.currentTarget ? null : el.parentElement) {
        if ((el.scrollHeight > el.clientHeight || el.scrollWidth > el.clientWidth) && /auto|scroll/.test(getComputedStyle(el).overflow)) return;
    }
    e.preventDefault();
};
// It starts on its title, so a screen reader says what opened, unless a field in it asks for that (autofocus).
const dialog = (id) => document.querySelector(`dialog#${CSS.escape(id)}`);
const show = (id) => {
    const d = dialog(id);
    if (!d || d.open) return;
    d.showModal();
    d.addEventListener('touchmove', still, { passive: false });
    (d.querySelector('[autofocus]') ?? d.querySelector('h2')).focus();
};
const shut = (id) => dialog(id)?.close();

document.addEventListener('click', (e) => {
    const tab = at(e, '[data-fwk=tabs] [role=tab]');
    if (tab) pick(tab);
    const button = at(e, '[data-fwk=menu] > [aria-haspopup]');
    if (button && button !== pressed) openMenu(button);
    pressed = null;
    const item = at(e, '.fwk-menu [role=menuitem]');
    if (item) {
        item.parentElement.previousElementSibling.focus();
        item.parentElement.hidePopover();
    }
    const opens = at(e, '[data-fw-open]');
    if (opens) show(opens.dataset.fwOpen);
    if (at(e, '[data-fw-dismiss]')) at(e, 'dialog')?.close();
});
document.addEventListener('pointerdown', () => { pressed = open?.button ?? null; }, true);
// Beside the dialog: only a press that also began there (not a text selection that ends outside).
document.addEventListener('pointerdown', (e) => {
    const d = e.target;
    if (!(d instanceof HTMLDialogElement) || d.dataset.fwk !== 'dialog') return;
    const r = d.getBoundingClientRect();
    if (e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom) return;
    d.addEventListener('click', (up) => { if (up.target === d) d.close(); }, { once: true });
});
document.addEventListener('keydown', (e) => {
    const now = at(e, '[role=tab], [role=menuitem], [data-fwk=menu] > [aria-haspopup]');
    if (!now) return;
    const rtl = getComputedStyle(now).direction === 'rtl';
    if (now.role === 'tab') {
        if (!now.closest('[data-fwk=tabs]') || e.key === 'ArrowDown' || e.key === 'ArrowUp') return;
        const to = step([...now.parentElement.children], now, e.key, rtl);
        if (!to) return;
        pick(to);
        to.focus();
    } else if (now.role === 'menuitem') {
        if (e.key === 'Tab') return now.parentElement.hidePopover();
        const to = step([...now.parentElement.children], now, e.key, rtl);
        if (!to) return;
        to.focus();
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        openMenu(now, e.key === 'ArrowUp');
    } else return;
    e.preventDefault();
});
addEventListener('scroll', () => { if (open && Math.abs(open.button.getBoundingClientRect().top - open.top) > 1) open.menu.hidePopover(); }, true);
addEventListener('resize', () => open?.menu.hidePopover());

// The keyboard covers the foot of a phone's page: a sheet stands on top of it. Safari may also have moved the page up by
// itself to show the field, so what counts is where the visible part ends.
const view = window.visualViewport;
const fit = () => {
    if (view.scale > 1.01) return; // zoomed in by hand
    const css = document.documentElement.style;
    css.setProperty('--fwk-keys', `${Math.max(0, innerHeight - view.height - view.offsetTop)}px`);
    css.setProperty('--fwk-room', `${view.height}px`);
};
view?.addEventListener('resize', fit);
view?.addEventListener('scroll', fit);

let note = null;
export function toast(title, text = '') {
    note?.remove();
    const mine = note = document.createElement('div');
    mine.className = 'fw-toast';
    mine.setAttribute('role', 'status');
    mine.popover = 'manual'; // on top of everything
    // While a dialog is open the rest of the page can't be read out or pressed, so it goes inside; the page takes it over when that closes.
    const over = [...document.querySelectorAll('dialog:modal')].pop();
    const put = (into) => { into.append(mine); mine.showPopover(); };
    put(over ?? document.body);
    over?.addEventListener('close', () => { if (mine.isConnected) put(document.body); }, { once: true });
    for (const [tag, words] of [['strong', title], ['span', text]]) if (words) mine.append(Object.assign(document.createElement(tag), { textContent: words }));
    setTimeout(() => mine.classList.add('is-going'), 5600);
    setTimeout(() => mine.remove(), 6000);
}
export { show, shut };

export const start = () => document.querySelectorAll('dialog[data-fwk-show]').forEach((d) => { d.removeAttribute('data-fwk-show'); show(d.id); });
