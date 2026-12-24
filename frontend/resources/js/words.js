// The menu on selected words: Quote (Ask in a lesson) and React, and what Pro adds to it (its colors and notes: see
// start()). Downloaded when someone selects words. It stands by the words on a computer; on a phone it's a bar at the
// bottom, so the phone's own handles and Copy menu keep the space around the words.
import '../css/words.css';
import { chosen, textOf, timesBefore } from './words-text.js';

const cfg = JSON.parse(document.querySelector('[data-fw-words-menu]').textContent);
const MOST_REACTED = 300; // Reactions::MAX_WORDS
const MOST_QUOTED = 4000;
const phone = matchMedia('(max-width: 639px), (pointer: coarse)');

export const icon = (d) => `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
const QUOTE = icon('M10 7H5v6h5zM10 13c0 2.4-1.3 3.9-3.6 4.4M19 7h-5v6h5zM19 13c0 2.4-1.3 3.9-3.6 4.4');
const ASK = icon('M4 5h16v11H11l-5 4v-4H4zM9.7 8.8a2.3 2.3 0 1 1 3 2.2c-.5.2-.7.5-.7 1M12 13.8h.01');
const REACT = icon('M3 13a8 8 0 1 0 16 0a8 8 0 1 0-16 0M8 15.2c1.6 2 4.4 2 6 0M8.4 10.8v.1M13.6 10.8v.1M19.5 2.5v5M17 5h5');
export const make = (tag, className, html = '') => { const el = document.createElement(tag); el.className = className; el.innerHTML = html; return el; };
/** A button of the menu: a drawing with a word, or with only a label for screen readers. */
export const button = (className, html, { text = '', label = '' }, go) => {
    const b = make('button', className, html);
    b.type = 'button';
    if (text) b.append(Object.assign(document.createElement('span'), { textContent: text }));
    if (label) { b.setAttribute('aria-label', label); b.title = label; }
    b.addEventListener('click', go);
    return b;
};

// --- the menu, once per page ---
const menu = make('div', 'fw-sel-menu');
menu.hidden = true;
menu.setAttribute('role', 'group');
menu.setAttribute('aria-label', cfg.t.menu);
const row = make('div', 'fw-sel-row');
const quoteButton = button('fw-sel-do', '<i></i>', { text: cfg.t.quote }, () => quote());
const reactButton = button('fw-sel-do', REACT, { text: cfg.t.react }, (e) => react(e.detail === 0));
row.append(quoteButton, reactButton);
menu.append(row);
const said = make('p', 'fw-sel-said');
said.setAttribute('role', 'status');
document.body.append(menu, said);

/** What the menu is for: { key: "post-12", words, nth, picked, copy, rect, range } for a selection. Pro's own marks: { key, mark }. */
let now = null;
let pro = null; // what start() was given: { select, dress, copy, anchor, sight, keep, shut, first }
let touch = matchMedia('(pointer: coarse)').matches;
let openedBy = null; // where the keyboard goes back to
let reacted = null; // the selection React was pressed for: the picker has it until something else is selected
let saidTimer = 0;
const same = (a, b) => a && b && a.key === b.key && a.picked === b.picked && a.start === b.start;
const inMenu = (el) => menu.contains(el);
export function say(text) {
    said.textContent = text;
    said.classList.add('is-on');
    clearTimeout(saidTimer);
    saidTimer = setTimeout(() => said.classList.remove('is-on'), 4500);
}

// --- what the menu does ---
/** The question box of a lesson, or the reply box of a thread, if the page has one. */
const replyBox = (key) => (key.startsWith('lesson-') && document.getElementById('ask-body')) || document.getElementById('reply-body');
function quote() {
    const area = replyBox(now.key);
    const copy = now.mark ? pro.copy(now) : now.copy;
    shut();
    getSelection().removeAllRanges();
    const form = area.closest('form');
    form.querySelector('.fw-quoted')?.remove();
    const q = make('div', 'fw-quoted', `<span></span><button type="button">${icon('M6 6l12 12M18 6L6 18')}</button><input type="hidden" name="quote">`);
    q.firstChild.textContent = `“${copy}”`;
    q.querySelector('button').setAttribute('aria-label', cfg.t.unquote);
    q.querySelector('input').value = copy;
    (area.closest('.fw-ed') || area).before(q);
    form.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    area.focus({ preventScroll: true });
}
const picker = () => import('./react.js');
async function react(keyboard) {
    const { range } = now;
    reacted = now;
    shut();
    try {
        (await picker()).pickFor(range, { finger: touch, bar: phone.matches, keyboard });
    } catch {
        reacted = null;
        say(cfg.t.failed);
    }
}

// --- where it is and what it shows ---
/** Only what applies here. False when that's nothing. */
export function dress() {
    if (!now) return false;
    const lesson = now.key.startsWith('lesson-') && document.getElementById('ask-body');
    quoteButton.hidden = !replyBox(now.key) || (!now.mark && now.copy.length > MOST_QUOTED);
    quoteButton.firstChild.innerHTML = lesson ? ASK : QUOTE;
    quoteButton.lastChild.textContent = lesson ? cfg.t.ask : cfg.t.quote;
    reactButton.hidden = !cfg.react || !!now.mark || now.picked.length > MOST_REACTED || !document.getElementById(`rx-${now.key}`);
    pro?.dress(now);
    return [...row.querySelectorAll('button')].some((b) => !b.hidden);
}
export function place() {
    menu.classList.toggle('is-bar', phone.matches);
    if (phone.matches) {
        menu.style.cssText = '';
        above();
        return;
    }
    const wide = document.documentElement.clientWidth;
    const open = now.mark && pro.anchor(now); // an open mark keeps the menu under it, so its words stay readable
    const r = open || now.rect;
    const top = !open && r.top - menu.offsetHeight - 10 > 8 ? r.top - menu.offsetHeight - 10 : r.bottom + 10;
    menu.style.left = `${scrollX + Math.max(8, Math.min(r.left + r.width / 2 - menu.offsetWidth / 2, wide - menu.offsetWidth - 8))}px`;
    menu.style.top = `${scrollY + top}px`;
}
/** On a phone the bar sits on the keyboard, not behind it. */
function above() {
    const v = window.visualViewport;
    if (menu.hidden || !v || !phone.matches) return;
    const under = Math.max(0, document.documentElement.clientHeight - v.height - v.offsetTop);
    menu.style.transform = under > 1 ? `translateY(-${under}px)` : '';
    menu.classList.toggle('is-up', under > 80);
}
/** The words an open mark is about stay in sight above the bar, also when the keyboard has pushed it up. */
export function inSight() {
    const m = now?.mark && !menu.hidden && phone.matches && pro.sight(now);
    const low = m ? m.getClientRects()[0].bottom + 14 - menu.getBoundingClientRect().top : 0;
    if (low > 0) scrollBy({ top: low });
}
export function show(what, from = null) {
    if (from) openedBy = from;
    now = what;
    menu.hidden = false;
    if (!dress()) { shut(); return; }
    place();
    inSight();
}
export function shut() {
    now = null;
    menu.hidden = true;
    pro?.shut();
}
export function close(back = false) {
    if (now) pro?.keep(now);
    shut();
    if (back) openedBy?.focus({ preventScroll: true });
    openedBy = null;
}

/** The words as they read, a line for each paragraph: for the quote. */
export function copyOf(at, a, b) {
    let out = '';
    let block = null;
    for (let i = a; i <= b; i++) {
        const [n, o] = at[i];
        const its = n.parentElement.closest('p, li, h2, h3, h4, blockquote, pre');
        if (i > a) out += its !== block ? '\n' : at[i - 1][0] === n && at[i - 1][1] === o - 1 ? '' : between(at[i - 1], at[i]);
        block = its;
        out += n.data[o];
    }
    return out;
}
/** Two letters next to each other in the text may have a space between them, or a tag, or both. */
function between([n, o], [m, p]) {
    const r = document.createRange();
    r.setStart(n, o + 1);
    r.setEnd(m, p);
    return r.toString() === '' ? '' : ' ';
}
/** What's selected, if it's words in one post or lesson. */
function selected() {
    const sel = getSelection();
    if (!sel || !sel.rangeCount || sel.isCollapsed) return null;
    const range = sel.getRangeAt(0).cloneRange();
    const prose = (range.startContainer.nodeType === 1 ? range.startContainer : range.startContainer.parentElement)?.closest('[data-fw-words]');
    if (!prose) return null;
    if (!prose.contains(range.endContainer)) { // a triple click ends in whatever comes next
        const rest = range.cloneRange();
        rest.setStartAfter(prose);
        if (rest.toString().trim() !== '') return null;
        range.setEnd(prose, prose.childNodes.length);
    }
    const all = textOf(prose);
    const found = chosen(all, range);
    if (!found) return null;
    const [a, b] = found;
    const picked = all.text.slice(a, b + 1);
    const rect = [...range.getClientRects()].some((x) => x.width > 0) ? range.getBoundingClientRect() : prose.getBoundingClientRect();
    const s = { key: prose.dataset.fwWords, start: a, picked, words: picked, nth: timesBefore(all.text, picked, a), rect, range, copy: copyOf(all.at, a, b) };
    return pro ? pro.select(s, all, a, b) : s;
}
function look() {
    const s = selected();
    if (reacted) {
        if (same(s, reacted)) return;
        reacted = null;
        picker().then((m) => m.leave()).catch(() => {});
    }
    if (!s) { if (now && !now.mark) shut(); return; }
    if (now && !now.mark && same(now, s)) { now.rect = s.rect; place(); return; }
    if (now?.mark && now.mark === s.mark) return;
    if (now) pro?.keep(now);
    show(s);
}

// --- hands ---
const first = () => [...menu.querySelectorAll('button')].find((b) => !b.hidden);
export const enter = () => first()?.focus();
export const current = () => now;
const field = (el) => el instanceof Element && el.matches('textarea, input');
let picking = 0;
['pointerdown', 'mousedown'].forEach((t) => menu.addEventListener(t, (e) => { if (!field(e.target)) e.preventDefault(); })); // the words stay selected
document.addEventListener('pointerdown', (e) => {
    touch = e.pointerType === 'touch';
    if (now && !inMenu(e.target) && !(touch && !now.mark)) close(); // a finger on a phone's own handles isn't leaving
});
addEventListener('pointerup', (e) => { if (e.pointerType !== 'touch' && !inMenu(e.target)) setTimeout(look, 0); });
document.addEventListener('selectionchange', () => { clearTimeout(picking); picking = setTimeout(() => { if (touch && !inMenu(document.activeElement)) look(); }, 350); });
document.addEventListener('keyup', (e) => { if ((e.key === 'Shift' || e.shiftKey) && !inMenu(e.target) && !field(e.target)) look(); });
document.addEventListener('click', (e) => { if (e.target instanceof Element) e.target.closest('.fw-quoted button')?.parentElement.remove(); });
document.addEventListener('keydown', (e) => {
    if (!now) return;
    if (e.key === 'Escape') {
        const back = inMenu(document.activeElement) && openedBy?.isConnected ? openedBy : null;
        shut();
        openedBy = null;
        back?.focus({ preventScroll: true });
        return;
    }
    if (e.key === 'Tab' && !e.shiftKey && !inMenu(document.activeElement)) { e.preventDefault(); enter(); }
});
addEventListener('resize', () => { if (now) place(); });
window.visualViewport?.addEventListener('resize', () => { above(); inSight(); });
window.visualViewport?.addEventListener('scroll', above);

/** Everything is here: with what Pro adds to the menu, if it does. */
export function start(add) {
    pro = add?.({ menu, row, icon, make, button, say, dress, place, inSight, show, shut, close, copyOf, enter, current }) ?? null;
    look();
}
