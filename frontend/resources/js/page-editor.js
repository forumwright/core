// The page editor. The page in the middle is a frame drawn by the server with the same code visitors get; this keeps
// the list of blocks, asks for the ones that changed again, saves the draft a second after the last change, and draws
// the lists and settings around it from what each block says it has (Pages\Field).
import './ui-boot.js';
import smaller from './smaller.js';

const boot = JSON.parse(document.getElementById('pe-boot').textContent);
const app = document.getElementById('pe');
const { kinds, words: W, icons } = boot;
const root = `${boot.home_url}/pages/${boot.id}`;
const small = matchMedia('(max-width: 800px)');
const SWATCHES = ['#ff6a55', '#ffc445', '#4fe0b0', '#6cb6ff', '#b79bff', '#ff8cc6'];
const t = (key, with_ = {}) => Object.entries(with_).reduce((s, [k, v]) => s.replaceAll(`:${k}`, v), W[key] ?? key);

// --- Little helpers -------------------------------------------------------------------------------------------------
const SVG = 'http://www.w3.org/2000/svg';
function icon(name, size = 20, weight = 2) {
    const s = document.createElementNS(SVG, 'svg');
    for (const [k, v] of Object.entries({ width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': weight, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })) s.setAttribute(k, v);
    const p = document.createElementNS(SVG, 'path');
    p.setAttribute('d', name === '' ? '' : icons[name] || icons.grid);
    s.append(p);
    return s;
}
/** An element: attributes, on* handlers, and its children (words are always text, never HTML). */
function h(tag, attrs = {}, ...children) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
        if (v === undefined || v === null || v === false) continue;
        if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
        else if (k === 'value') el.value = v;
        else el.setAttribute(k, v === true ? '' : v);
    }
    el.append(...children.flat().filter((c) => c !== null && c !== undefined && c !== false));
    return el;
}
const button = (cls, words, onclick, more = {}) => h('button', { type: 'button', class: cls, onclick, ...more }, words);
const iconButton = (name, words, onclick, more = {}) => button('pe-ib', icon(name, more.size || 19), onclick, { 'aria-label': words, title: words, ...more });
const newId = () => Array.from(crypto.getRandomValues(new Uint8Array(8)), (n) => 'abcdefghijklmnopqrstuvwxyz0123456789'[n % 36]).join('');
const copyOf = (v) => JSON.parse(JSON.stringify(v));
const get = (o, path) => path.split('.').reduce((v, k) => v?.[k], o);
function put(o, path, value) {
    const keys = path.split('.');
    const last = keys.pop();
    const at = keys.reduce((v, k) => (v[k] ??= {}), o);
    at[last] = value;
}
const localTime = (utc) => { if (!utc) return ''; const d = new Date(utc); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 16); };
const nice = (utc) => new Date(utc).toLocaleString(document.documentElement.lang, { month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' });

class Refused extends Error { constructor(status, body) { super(`${status}`); this.status = status; this.body = body; } }
async function call(path, method = 'GET', body = undefined, more = {}) {
    const form = body instanceof FormData;
    const r = await fetch(path.startsWith('http') ? path : root + path, { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, ...(body && !form ? { 'Content-Type': 'application/json' } : {}) }, body: body && !form ? JSON.stringify(body) : body, ...more });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw new Refused(r.status, data);
    return data;
}
const errorWords = (e) => (e instanceof Refused && [401, 419].includes(e.status) ? t('signed_out') : (e instanceof Refused && e.status === 422 && Object.values(e.body.errors || {})[0]?.[0]) || t('failed'));

// --- What's being edited --------------------------------------------------------------------------------------------
let blocks = boot.blocks;
let look = Array.isArray(boot.look) ? {} : boot.look;
let selected = blocks[0]?.id ?? null;
let rev = boot.rev;
let live = boot.live;
let same = boot.same; // the draft is what's live
let publishing = boot.publish;
let tab = 'content';
const view = { phone: false, scheme: '', as: 'guest', version: 0 };
let past = [];
let future = [];
let lastKey = '';
const now = () => JSON.stringify({ blocks, look });
const find = (id) => blocks.find((b) => b.id === id);
const kindOf = (b) => kinds[b?.type];
const nameOf = (b) => kindOf(b)?.name ?? t('missing');
const headOf = (b) => (typeof b.c?.heading === 'string' ? b.c.heading.replace(/==([^=\n]{1,20})==/g, '$1').replace(/\s+/g, ' ').trim() : '');
/** The addresses of a part: its own, and the ones it had before. */
const namesOf = (b) => (b.part ? [b.part, ...(b.also ?? [])] : []);
const saidOf = (b) => [nameOf(b), headOf(b)].filter(Boolean).join(': ');

/** Every change goes through here: it can be undone, it's drawn, and it's saved. Same key = the same bit of typing. */
function change(fn, { key = '', draw = true, panel = true } = {}) {
    const before = now();
    fn();
    if (now() === before) return;
    if (!key || key !== lastKey) past = [...past, before].slice(-50);
    lastKey = key;
    future = [];
    same = false;
    after(before, { draw, panel });
}
function after(before, { draw = true, panel = true } = {}) {
    if (!find(selected)) selected = blocks[0]?.id ?? null;
    if (draw) redraw(JSON.parse(before));
    else place();
    drawList();
    drawTop();
    if (panel) drawPanel();
    save();
}
function step(from, to) {
    if (!from.length) return;
    const before = now();
    to.push(before);
    ({ blocks, look } = JSON.parse(from.pop()));
    lastKey = '';
    same = false;
    after(before);
}
const undo = () => step(past, future);
const redo = () => step(future, past);

// --- Saving ---------------------------------------------------------------------------------------------------------
let status = 'ok';
let timer = null;
let sending = null;
let dirty = false;
function save(wait = 1000) {
    dirty = true;
    clearTimeout(timer);
    timer = setTimeout(flush, wait);
    setStatus('saving');
}
/** Saves now, one at a time; resolves when nothing is left to save (false: it couldn't). */
async function flush() {
    clearTimeout(timer);
    if (sending) { await sending; }
    if (!dirty) return status === 'ok';
    dirty = false;
    sending = call('', 'PUT', { key: boot.key, rev, blocks, look }).then((r) => { rev = r.rev; if (!dirty) setStatus('ok'); return true; }, (e) => {
        dirty = true;
        if (e instanceof Refused && e.status === 409) { setStatus('bad'); takenBy(e.body.editor); return false; }
        setStatus('bad');
        if (e instanceof Refused && [401, 419].includes(e.status)) say(t('signed_out'));
        clearTimeout(timer);
        timer = setTimeout(flush, 5000);
        return false;
    });
    const ok = await sending;
    sending = null;
    return ok && dirty ? flush() : ok;
}
addEventListener('beforeunload', (e) => { if (dirty || sending) { flush(); e.preventDefault(); } });
setInterval(() => { if (!document.hidden && !takenOpen) call('/editing', 'POST', { key: boot.key }).catch((e) => { if (e.status === 409) takenBy(e.body.editor); }); }, 20000);

let takenOpen = false;
function takenBy(name) {
    if (takenOpen) return;
    takenOpen = true;
    clearTimeout(timer);
    const d = dialog(name ? t('taken', { name }) : t('taken_someone'), [
        h('p', {}, t('taken_line')),
        h('div', { class: 'pe-row', style: 'margin-top:20px' }, button('pe-main', t('take_over'), async () => {
            const r = await call('/editing', 'POST', { key: boot.key, take: true }).catch((e) => { say(errorWords(e)); });
            if (!r) return;
            ({ rev } = r);
            blocks = r.blocks;
            look = r.look && !Array.isArray(r.look) ? r.look : {};
            past = []; future = []; dirty = false; takenOpen = false;
            setStatus('ok');
            d.close();
            reload();
        }), h('a', { class: 'pe-gh', href: boot.admin?.pages ?? boot.home_url }, t('back'))),
    ], { stay: true });
}

// --- The page in its frame ------------------------------------------------------------------------------------------
const frame = h('iframe', { class: 'pe-frame', title: boot.title });
const mid = h('div', { class: 'pe-mid' }, frame);
let doc = null;
let bar = null;
let plus = null;
const page = () => doc?.querySelector('.pb');
const nodeOf = (id) => page()?.querySelector(`:scope > [data-e="${id}"]`);
let scroll = 0;
function reload() {
    scroll = frame.contentWindow?.scrollY ?? 0;
    doc = null;
    frame.src = `${root}/canvas?as=${view.as}${view.version ? `&version=${view.version}` : ''}`;
    drawAll();
}
frame.addEventListener('load', () => {
    doc = frame.contentDocument;
    if (!page()) { doc = null; return; }
    paint();
    // Nothing on the page works here: a click picks the block, a second one types into its words.
    for (const type of ['click', 'submit', 'auxclick']) doc.addEventListener(type, onPage, true);
    if (view.version) { frame.contentWindow.scrollTo(0, scroll); return; }
    doc.addEventListener('input', onTyped, true);
    doc.addEventListener('keydown', onKey, true);
    doc.addEventListener('focusout', (e) => {
        if (!e.target.dataset?.f) return;
        e.target.removeAttribute('contenteditable');
        if (/\]\(|\*\*/.test(e.target.innerText)) { waiting.add(e.target.closest('.pb-e').dataset.e); setTimeout(askFor); } // its links and bold words again
    });
    new (frame.contentWindow.ResizeObserver)(place).observe(page());
    redraw(null); // what changed while it loaded, and an empty page's invitation
    frame.contentWindow.scrollTo(0, scroll);
});
/** Light or dark, and how much room there is. */
function paint() {
    if (!doc) return;
    if (view.scheme) doc.documentElement.dataset.theme = view.scheme;
    if (page()) pictures(page());
    fit();
}
function fit() {
    const r = mid.getBoundingClientRect();
    const gap = small.matches ? 0 : 22;
    const width = small.matches ? r.width : (view.phone ? 390 : 1280);
    const scale = Math.min(1, (r.width - gap * 2) / width);
    Object.assign(frame.style, { width: `${width}px`, height: `${(r.height - gap) / scale}px`, transform: `scale(${scale})`, left: `${(r.width - width * scale) / 2}px` });
    mid.classList.toggle('is-phone', view.phone);
    page()?.style.setProperty('--z', (1 / scale).toFixed(3));
    place();
}
new ResizeObserver(fit).observe(mid);

/** Where the bar and the "+" of the picked block sit. */
function place() {
    if (!page() || view.version) return;
    for (const n of page().querySelectorAll(':scope > .pb-e')) n.classList.toggle('is-on', n.dataset.e === selected);
    bar?.remove(); plus?.remove();
    const b = find(selected);
    const node = nodeOf(selected);
    if (!b || !node || !node.offsetHeight) return;
    const i = blocks.indexOf(b);
    const tool = (name, words, run, off = false) => iconButton(name, words, (e) => { e.stopPropagation(); run(); }, { disabled: off, class: '' });
    bar = h('div', { class: 'pb-tb', role: 'toolbar', 'aria-label': nameOf(b) }, h('span', {}, nameOf(b)), tool('up', t('up'), () => move(b.id, -1), i === 0), tool('down', t('down'), () => move(b.id, 1), i === blocks.length - 1), tool('copy', t('copy'), () => duplicate(b.id), locked(b)), tool(b.hidden ? 'eye' : 'eyeoff', b.hidden ? t('show') : t('hide'), () => hide(b.id)), tool('trash', t('del'), () => remove(b.id)));
    plus = h('button', { type: 'button', class: 'pb-plus', 'aria-label': t('add_here'), title: t('add_here') }, icon('plus', 22, 2.6));
    page().style.position = 'relative';
    page().append(bar, plus);
    const z = parseFloat(page().style.getPropertyValue('--z')) || 1;
    const rtl = getComputedStyle(page()).direction === 'rtl';
    // zoom scales their own offsets too, so everything is divided by it.
    Object.assign(bar.style, { top: `${(node.offsetTop + (i === 0 ? 12 * z : -26 * z)) / z}px`, [rtl ? 'left' : 'right']: '14px' });
    Object.assign(plus.style, { top: `${(node.offsetTop + node.offsetHeight) / z}px`, left: `${page().clientWidth / 2 / z}px` });
}

let asked = 0;
const lastAsked = {};
let drawTimer = null;
const waiting = new Set();
/** Puts the blocks in order and asks for the ones that look different since (null: only what isn't there). */
function redraw(before) {
    if (!page()) return;
    const was = before ? new Map(before.blocks.map((b, i) => [b.id, [JSON.stringify(b), before.blocks[i + 1]]])) : null;
    const moved = before && before.blocks.map((b) => b.id).join() !== blocks.map((b) => b.id).join();
    const ground = (b) => JSON.stringify([b?.tone, b?.design?.bg, b?.design?.one]);
    blocks.forEach((b, i) => {
        const old = was?.get(b.id);
        if (!nodeOf(b.id) || (before && (!old || old[0] !== JSON.stringify(b) || (b.design?.edge && ground(old[1]) !== ground(blocks[i + 1])) || (moved && kindOf(b)?.opens)))) waiting.add(b.id);
    });
    for (const n of [...page().querySelectorAll(':scope > .pb-e')]) if (!find(n.dataset.e)) n.remove();
    page().querySelector('.pb-none-yet')?.remove();
    if (!blocks.length) page().prepend(h('div', { class: 'pb-none-yet' }, h('p', {}, t('empty'))));
    blocks.forEach((b) => page().append(nodeOf(b.id) ?? h('div', { class: 'pb-e', 'data-e': b.id })));
    place();
    if (before && JSON.stringify(before.look) !== JSON.stringify(look)) waiting.add('');
    clearTimeout(drawTimer);
    if (waiting.size) drawTimer = setTimeout(askFor, lastKey ? 220 : 0);
}
/** The page's light or dark is chosen here and not by the device, so its pictures' dark versions are told. */
function pictures(box) {
    const scheme = doc.documentElement.dataset.theme;
    box.querySelectorAll('source[data-dark]').forEach((s) => {
        s.media = scheme === 'dark' ? s.dataset.dark || 'all' : scheme === 'light' ? 'not all' : [s.dataset.dark, '(prefers-color-scheme: dark)'].filter(Boolean).join(' and ');
    });
}
async function askFor() {
    const ids = [...waiting];
    waiting.clear();
    const n = ++asked;
    ids.forEach((id) => { lastAsked[id] = n; });
    const target = doc;
    const r = await call('/draw', 'POST', { blocks, look, draw: ids, as: view.as }).catch((e) => { say(errorWords(e)); });
    if (!r || target !== doc || !page()) return;
    for (const [id, html] of Object.entries(r.html)) {
        const node = nodeOf(id);
        if (!node || lastAsked[id] !== n || node.contains(doc.activeElement)) continue;
        // Drawn by our server with the same code as the page itself.
        const box = doc.createElement('template');
        box.innerHTML = html;
        const next = box.content.firstElementChild;
        for (const on of node.querySelectorAll('.pb-seg :checked')) { const same = [...next.querySelectorAll('.pb-seg input')].find((r) => r.name === on.name && r.value === on.value); if (same) same.checked = true; } // the picture being looked at stays
        pictures(next);
        node.replaceWith(next);
        if (id === play) { play = null; next.classList.add('pb-shows'); next.dispatchEvent(new CustomEvent('pb-shows', { bubbles: true })); }
    }
    if (n === asked) { // the look, and the blocks' fine tuning
        let css = doc.getElementById('fw-page');
        if (!css) { css = doc.createElement('style'); css.id = 'fw-page'; doc.head.append(css); }
        css.textContent = r.css;
        corrected = r.corrected;
        drawCorrected();
    }
    if (lastAsked[''] === n) {
        if (r.scheme) doc.documentElement.dataset.theme = r.scheme;
        else if (view.scheme) doc.documentElement.dataset.theme = view.scheme;
        else if (document.documentElement.dataset.theme) doc.documentElement.dataset.theme = document.documentElement.dataset.theme;
        else delete doc.documentElement.dataset.theme;
        pictures(page());
        doc.body.classList.toggle('pb-over', !!look.over);
        page().className = `pb is-editing${look.face ? ` pb-face-${look.face}` : ''}`;
    }
    place();
}

function onPage(e) {
    const el = e.target.nodeType === 1 ? e.target : e.target.parentElement;
    if (el?.closest('.pb-tb')) return;
    if (el?.closest('.pb-plus')) { e.preventDefault(); pickBlock(); return; }
    if (el?.isContentEditable) { e.preventDefault(); return; }
    e.preventDefault();
    e.stopImmediatePropagation();
    if (e.type !== 'click' || view.version) return;
    const node = el?.closest('.pb-e');
    if (!node) return;
    const tab = el.closest('.pb-seg label')?.querySelector('input');
    if (tab) requestAnimationFrame(() => { tab.checked = true; }); // the browser puts a stopped click's choice back first
    const again = node.dataset.e === selected;
    const f = el.closest('[data-f]') ?? el.closest('.pb-b')?.querySelector('[data-f]');
    if (!again) select(node.dataset.e, { sheet: !f });
    else if (small.matches && !f) sheet(true);
    if (f && !locked(find(node.dataset.e)) && (again || !small.matches)) typeInto(f);
}
function typeInto(f) {
    if (f.querySelector('a, b, em.pb-gold')) f.innerText = get(find(f.closest('.pb-e').dataset.e).c, f.dataset.f); // [words](address) and **bold** while it's typed into
    f.setAttribute('contenteditable', 'plaintext-only');
    if (f.contentEditable !== 'plaintext-only') f.setAttribute('contenteditable', 'true');
    f.focus();
}
const fieldAt = (b, path) => {
    let list = kindOf(b).fields;
    let field = null;
    for (const k of path.split('.')) { if (/^\d+$/.test(k)) continue; field = list.find((x) => x.name === k) ?? field; list = field?.fields ?? (field?.kind === 'block' ? [{ name: 'c', fields: kinds[get(b.c, path.slice(0, path.indexOf('.block.') + 6)).type].fields }] : []); }
    return field;
};
function onTyped(e) {
    const f = e.target.closest?.('[data-f]');
    const b = f && find(f.closest('.pb-e').dataset.e);
    if (!b) return;
    const path = f.dataset.f;
    const max = path.endsWith('.label') ? 60 : fieldAt(b, path)?.max ?? 400;
    const value = f.innerText.replace(/\n$/, '').replace(/\u00a0/g, ' ').slice(0, max);
    if (!f.innerText.trim()) f.replaceChildren(); // so its hint shows
    change(() => put(b.c, path, value), { key: `${b.id}.${path}`, draw: false, panel: false });
    const input = panel.querySelector(`[data-path="${path}"]`);
    if (input) input.value = value;
}
function onKey(e) {
    const f = e.target.closest?.('[data-f]');
    if (f?.isContentEditable) {
        if (e.key === 'Escape') { f.blur(); return; }
        const b = find(f.closest('.pb-e').dataset.e);
        if (e.key === 'Enter' && (f.dataset.f.endsWith('.label') || fieldAt(b, f.dataset.f)?.kind !== 'lines')) { e.preventDefault(); f.blur(); }
        return;
    }
    shortcuts(e);
}
function shortcuts(e) {
    if (!(e.metaKey || e.ctrlKey) || e.target.closest?.('input, textarea, [contenteditable]') || document.querySelector('dialog[open]')) return;
    const k = e.key.toLowerCase();
    if (k === 'z') { e.preventDefault(); if (e.shiftKey) redo(); else undo(); }
    if (k === 'y') { e.preventDefault(); redo(); }
}
document.addEventListener('keydown', shortcuts);

// --- What you can do to a block -------------------------------------------------------------------------------------
const locked = (b) => !kindOf(b) || kindOf(b).locked;
function select(id, { sheet: open = true, scrollTo = false } = {}) {
    selected = id;
    lastKey = '';
    place();
    drawList();
    drawPanel();
    if (small.matches) sheet(open);
    if (scrollTo) nodeOf(id)?.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
}
function move(id, by, to = null) {
    const i = blocks.findIndex((b) => b.id === id);
    const j = to ?? i + by;
    if (j < 0 || j >= blocks.length || i === j) return;
    selected = id;
    change(() => { blocks = [...blocks]; blocks.splice(j, 0, ...blocks.splice(i, 1)); });
    announce(t('moved', { name: nameOf(find(id)), n: j + 1, all: blocks.length }));
    nodeOf(id)?.scrollIntoView({ block: 'nearest' });
}
function duplicate(id) {
    if (blocks.length >= boot.max) { say(t('full', { n: boot.max })); return; }
    const i = blocks.findIndex((b) => b.id === id);
    const b = { ...copyOf(blocks[i]), id: newId() };
    delete b.part; delete b.also; // its addresses stay with the first one
    selected = b.id;
    change(() => { blocks = blocks.toSpliced(i + 1, 0, b); });
    say(t('copied'));
}
const hide = (id) => change(() => { find(id).hidden = !find(id).hidden; });
function remove(id) {
    const i = blocks.findIndex((b) => b.id === id);
    const name = nameOf(blocks[i]);
    selected = (blocks[i - 1] ?? blocks[i + 1])?.id ?? null;
    change(() => { blocks = blocks.toSpliced(i, 1); });
    if (small.matches) sheet(false);
    say(t('removed', { name }));
}
function add(type) {
    if (blocks.length >= boot.max) { say(t('full', { n: boot.max })); return; }
    const k = kinds[type];
    const b = { id: newId(), type, layout: k.layouts[0]?.[0] ?? '', tone: 'page', hidden: false, c: copyOf(k.starter) };
    if (Object.keys(k.design).length && boot.pro) b.design = copyOf(k.design);
    const i = blocks.findIndex((x) => x.id === selected);
    selected = b.id;
    tab = 'content';
    change(() => { blocks = blocks.toSpliced(i + 1, 0, b); });
    if (small.matches) sheet(true);
    nodeOf(b.id)?.scrollIntoView({ block: 'center' });
    say(t('added', { name: k.name }));
}

// --- Around the page ------------------------------------------------------------------------------------------------
const top = h('header', { class: 'pe-top' });
/** While a date is set: what goes up then is whatever is here, so it says so all the time. */
const setFor = h('p', { class: 'pe-when', hidden: true });
const list = h('nav', { class: 'pe-list', 'aria-label': t('on_page') });
const panel = h('aside', { class: 'pe-panel' });
const spoken = h('p', { class: 'pe-say', role: 'status', 'aria-live': 'polite' });
const saveWords = h('p', { class: 'pe-save' });
const announce = (words) => { spoken.textContent = ''; setTimeout(() => { spoken.textContent = words; }, 50); };
let toastTimer = null;
function say(words) {
    app.querySelector('.pe-toast')?.remove();
    app.append(h('p', { class: 'pe-toast', role: 'status' }, words));
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => app.querySelector('.pe-toast')?.remove(), 3200);
}
function sheet(open) { app.classList.toggle('has-sheet', open); }
function setStatus(s) {
    status = s;
    const clean = s === 'ok' && live && same;
    saveWords.className = `pe-save${clean ? ' is-live' : ''}${s === 'bad' ? ' is-bad' : ''}`;
    saveWords.replaceChildren(h('i'), h('span', {}, s === 'saving' ? t('saving') : s === 'bad' ? t('unsaved') : clean ? t('live') : t('saved')));
}
const seg = (label, options, value, set, off = false) => h('div', { class: 'pe-seg', role: 'group', 'aria-label': label }, options.map(([v, words, pic]) => button('', [pic && icon(pic, 18), words && h('span', {}, words)], () => set(v), { 'aria-pressed': String(v === value), 'aria-label': words || (v === 'dark' ? t('dark') : t('light')), title: pic && !words ? (v === 'dark' ? t('dark') : t('light')) : null, disabled: off })));
const shownScheme = () => doc?.documentElement.dataset.theme || view.scheme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
function drawTop() {
    setStatus(status);
    setFor.hidden = !publishing.publish_at || !!view.version || new Date(publishing.publish_at) <= new Date();
    if (!setFor.hidden) setFor.replaceChildren(icon('cal', 17), h('span', {}, t('pub_line_set', { when: nice(publishing.publish_at) })));
    if (view.version) {
        top.replaceChildren(h('div', {}, h('p', { class: 'pe-name' }, t('version_now'))), h('div', {}, button('pe-gh', t('version_leave'), () => { view.version = 0; reload(); }), button('pe-main', t('version_back'), () => bringBack(view.version))));
        return;
    }
    top.replaceChildren(
        h('div', {}, h('a', { class: 'pe-ib', href: boot.admin?.pages ?? boot.home_url, 'aria-label': t('back'), title: t('back') }, icon('back', 20)), h('h1', { class: 'pe-name' }, publishing.title), !boot.home && h('span', { class: 'pe-pro' }, 'PRO'), saveWords),
        h('div', { class: 'pe-mids' }, seg(t('computer'), [[false, t('computer'), 'desk'], [true, t('phone'), 'phone']], view.phone, (v) => { view.phone = v; fit(); drawTop(); }), seg(t('light'), [['light', '', 'sun'], ['dark', '', 'moon']], shownScheme(), (v) => { view.scheme = v; paint(); drawTop(); }, !!(look.scheme || look.bg)), seg(t('who'), [['guest', t('guest')], ['me', t('me')]], view.as, (v) => { view.as = v; flush().then(reload); })),
        h('div', {}, iconButton('undo', t('undo'), undo, { disabled: !past.length }), iconButton('redo', t('redo'), redo, { disabled: !future.length }), iconButton('more', t('more'), menu, { 'aria-haspopup': 'true', size: 20 }), button('pe-main', t('publish'), publishDialog)),
    );
}
let dragged = null;
function drawList() {
    const focused = list.contains(document.activeElement) ? document.activeElement.dataset.id : null;
    list.replaceChildren(h('h2', {}, t('on_page')), h('ol', {}, blocks.map((b, i) => h('li', {}, h('button', {
        type: 'button', class: `pe-li${b.hidden ? ' is-hidden' : ''}`, 'data-id': b.id, 'aria-current': b.id === selected ? 'true' : null, draggable: 'true', onclick: () => select(b.id, { scrollTo: true }),
        onkeydown: (e) => { if (e.altKey && ['ArrowUp', 'ArrowDown'].includes(e.key)) { e.preventDefault(); move(b.id, e.key === 'ArrowUp' ? -1 : 1); } },
        ondragstart: (e) => { dragged = b.id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', b.id); },
        ondragover: (e) => { if (dragged) { e.preventDefault(); e.currentTarget.classList.add('is-over'); } },
        ondragleave: (e) => { e.currentTarget.classList.remove('is-over'); },
        ondrop: (e) => { e.preventDefault(); if (dragged && dragged !== b.id) { const from = blocks.findIndex((x) => x.id === dragged); move(dragged, 0, from < i ? i - 1 : i); } dragged = null; drawList(); },
        ondragend: () => { dragged = null; },
    }, icon(kindOf(b)?.icon ?? 'help', 19, 1.8), h('span', {}, nameOf(b), headOf(b) && h('small', {}, headOf(b))), b.hidden ? icon('eyeoff', 17) : locked(b) ? icon('lock', 17) : null)))),
    button('pe-gh pe-add', [icon('plus', 18), t('add')], pickBlock), boot.admin ? h('p', { class: 'pe-foot' }, `${t('look_in')} `, h('a', { href: boot.admin.appearance }, t('appearance'))) : '');
    if (focused) list.querySelector(`[data-id="${focused}"]`)?.focus();
}
function menu(e) {
    const from = e.currentTarget;
    if (app.querySelector('.pe-menu')) { app.querySelector('.pe-menu').remove(); return; }
    const close = () => { box.remove(); document.removeEventListener('pointerdown', away, true); };
    const away = (ev) => { if (!box.contains(ev.target) && !from.contains(ev.target)) close(); };
    const item = (pic, words, run) => button('', [icon(pic, 19), words], () => { close(); run(); });
    const box = h('div', { class: 'pe-menu', onkeydown: (ev) => { if (ev.key === 'Escape') { close(); from.focus(); } } },
        live && h('a', { href: boot.url, target: '_blank', rel: 'noopener' }, icon('eye', 19), t('visit')),
        item('copy', t('preview_copy'), async () => { await flush(); await navigator.clipboard?.writeText(boot.preview).then(() => say(t('preview_done')), () => window.prompt(t('preview_copy'), boot.preview)); }),
        item('eyeoff', t('preview_end'), async () => { const r = await call('/end-previews', 'POST').catch((e) => { say(errorWords(e)); }); if (r) { boot.preview = r.preview; say(t('preview_ended')); } }),
        item('history', t('versions'), versionsDialog),
        publishing.publish_at && item('cal', t('pub_cancel'), cancelDate),
        live && item('eyeoff', t('takedown'), takeDown));
    app.append(box);
    box.firstElementChild.focus();
    document.addEventListener('pointerdown', away, true);
}
const drawAll = () => { drawTop(); drawList(); drawPanel(); };

// --- Settings of the picked block -----------------------------------------------------------------------------------
const labelled = (label, control, id = null) => h('div', {}, id ? h('label', { class: 'pe-lb', for: id }, label) : h('p', { class: 'pe-lb' }, label), control);
let uid = 0;
/** Layouts as little drawings: [x, y, width, height, what], on 60 by 44. */
const THUMBS = {
    behind: [[0, 0, 60, 44, 'p'], [8, 12, 26, 7, 'w'], [8, 24, 17, 4, 'w']], beside: [[7, 17, 20, 7, 't'], [34, 7, 19, 30, 'p']], center: [[16, 6, 28, 6, 't'], [9, 17, 42, 20, 'p']], plain: [[8, 13, 32, 7, 't'], [8, 25, 21, 4, 'm']],
    left: [[7, 8, 21, 28, 'p'], [33, 14, 20, 6, 't'], [33, 24, 14, 4, 'm']], right: [[32, 8, 21, 28, 'p'], [7, 14, 20, 6, 't'], [7, 24, 14, 4, 'm']], wide: [[7, 6, 46, 20, 'p'], [7, 31, 28, 6, 't']], 'screens.wide': [[7, 7, 28, 6, 't'], [7, 18, 46, 20, 'p']], 'screens.stage': [[7, 5, 28, 6, 't'], [7, 15, 46, 25, 'd'], [11, 19, 30, 17, 'p'], [39, 21, 9, 17, 'a']], one: [[8, 10, 26, 6, 't'], [8, 21, 44, 4, 'm'], [8, 29, 38, 4, 'm']], two: [[7, 9, 24, 5, 't'], [7, 20, 21, 16, 'm'], [32, 20, 21, 16, 'm']],
    cards: [[6, 12, 14, 20, 'c'], [23, 12, 14, 20, 'c'], [40, 12, 14, 20, 'c']], list: [[7, 8, 22, 28, 'p'], [33, 9, 20, 5, 'm'], [33, 19, 20, 5, 'm'], [33, 29, 20, 5, 'm']], compact: [[8, 8, 44, 5, 'm'], [8, 19, 44, 5, 'm'], [8, 30, 44, 5, 'm']], row: [[5, 14, 50, 16, 'c'], [21, 14, 1, 16, 'm'], [38, 14, 1, 16, 'm']], picture: [[0, 0, 60, 44, 'p'], [15, 10, 30, 7, 'w'], [23, 23, 14, 6, 'w']], accent: [[0, 0, 60, 44, 'a'], [15, 13, 30, 7, 'w'], [23, 25, 14, 6, 'w']], dark: [[0, 0, 60, 44, 'd'], [15, 13, 30, 7, 'w'], [23, 25, 14, 6, 'w']],
    panel: [[4, 9, 34, 26, 'c'], [9, 14, 20, 6, 't'], [9, 24, 14, 4, 'm']], say: [[7, 9, 44, 7, 't'], [7, 19, 40, 7, 't'], [7, 29, 26, 7, 't']], words: [[6, 8, 22, 28, 'p'], [32, 8, 22, 28, 'p'], [10, 27, 12, 4, 't'], [36, 27, 12, 4, 't']],
    sign: [[6, 9, 24, 6, 'c'], [6, 19, 24, 6, 'c'], [6, 29, 24, 6, 'c'], [38, 11, 16, 20, 'a']], object: [[7, 8, 30, 8, 't'], [30, 18, 26, 20, 'p']], screens: [[6, 10, 20, 6, 't'], [6, 21, 14, 4, 'm'], [30, 9, 24, 20, 'p'], [46, 17, 9, 19, 'a']], 'jump.row': [[5, 17, 14, 9, 'c'], [23, 17, 14, 9, 'c'], [41, 17, 14, 9, 'c']], edge: [[0, 0, 60, 22, 'p'], [5, 17, 14, 9, 't'], [23, 17, 14, 9, 't'], [41, 17, 14, 9, 't']], full: [[7, 8, 24, 6, 't'], [7, 20, 46, 4, 'm'], [7, 29, 46, 4, 'm']], tall: [[6, 8, 14, 28, 'p'], [23, 8, 14, 28, 'p'], [40, 8, 14, 28, 'p']], tilted: [[6, 10, 14, 20, 'c'], [23, 14, 14, 20, 'c'], [40, 9, 14, 20, 'c']], straight: [[6, 12, 14, 20, 'c'], [23, 12, 14, 20, 'c'], [40, 12, 14, 20, 'c']], card: [[6, 8, 48, 28, 'c'], [6, 8, 27, 28, 'p']], open: [[6, 8, 27, 28, 'p'], [38, 14, 16, 5, 't'], [38, 23, 12, 4, 'm']],
    side: [[7, 10, 16, 6, 't'], [28, 9, 25, 7, 'c'], [28, 19, 25, 7, 'c'], [28, 29, 25, 7, 'c']], big: [[6, 9, 24, 26, 'p'], [32, 9, 10, 26, 'p'], [44, 9, 10, 26, 'p']], even: [[6, 11, 14, 22, 'p'], [23, 11, 14, 22, 'p'], [40, 11, 14, 22, 'p']], faces: [[8, 14, 12, 12, 'o'], [24, 14, 12, 12, 'o'], [40, 14, 12, 12, 'o']],
};
const EDGES = { '': 'M0 32H60V44H0z', ridge: 'M0 30 9 20 14 27 22 17 28 26 36 18 43 27 50 19 60 28V44H0z', slope: 'M0 40 60 14V44H0z', curve: 'M0 14C16 42 44 42 60 14V44H0z' };
const COLORS = { p: '#6e5b9a', w: '#fff', t: 'var(--ct)', m: 'color-mix(in srgb, var(--cm) 60%, transparent)', c: 'color-mix(in srgb, var(--cm) 32%, transparent)', a: 'var(--ca)', d: '#1b2430', o: '#6e5b9a' };
function drawing(shapes, path = null) {
    const s = document.createElementNS(SVG, 'svg');
    s.setAttribute('viewBox', '0 0 60 44');
    s.setAttribute('preserveAspectRatio', path ? 'none' : 'xMidYMid slice');
    s.setAttribute('aria-hidden', 'true');
    for (const [x, y, w, hgt, k] of shapes) {
        const r = document.createElementNS(SVG, 'rect');
        for (const [a, v] of Object.entries({ x, y, width: w, height: hgt, rx: k === 'o' ? 6 : 'pad'.includes(k) && w === 60 ? 0 : 2 })) r.setAttribute(a, v);
        r.style.fill = COLORS[k];
        s.append(r);
    }
    if (path) { const p = document.createElementNS(SVG, 'path'); p.setAttribute('d', path); p.style.fill = look.accent || 'var(--ca)'; s.append(p); }
    return s;
}
const cards = (options, value, set) => h('div', { class: 'pe-opts' }, options.map(([v, words, pic]) => button('pe-opt', [pic, words], () => set(v), { 'aria-pressed': String(v === value) })));

/**
 * A field's control.
 * @param at   {path, get(), set(value, typing)}
 */
const CONTROLS = {
    text: (f, at) => typing(f, at, 'input'),
    lines: (f, at) => { const el = typing(f, at, 'textarea'); if (['points', 'caption', 'note'].includes(f.name)) el.append(h('p', { class: 'pe-help' }, t('marks'))); return el; },
    html: (f, at) => { const el = typing(f, at, 'textarea', { spellcheck: 'false', rows: 10, style: 'font-family:ui-monospace,monospace;font-size:14px' }); el.append(h('p', { class: 'pe-help' }, t('html_note'))); return el; },
    rich: (f, at) => {
        const area = h('textarea', { class: 'pe-in', 'aria-label': f.label, oninput: (e) => at.set(e.target.value, true) });
        area.value = at.get() ?? '';
        const box = labelled(f.label, area);
        // The posts' own editor, asked for the first time some text needs it.
        import('./editor.js').then(({ mount }) => { if (area.isConnected) mount(area); });
        return box;
    },
    button: (f, at) => {
        const v = at.get() ?? { label: '', to: '' };
        const known = ['', 'join', 'signin', 'discussions', 'groups', 'courses', 'feed', 'search'];
        const inPages = boot.pages.some(([id]) => v.to === `page:${id}`);
        const here = blocks.find((b) => v.to === `#b-${b.id}` || namesOf(b).some((n) => v.to === `#${n}`));
        const gone = !here && v.to.startsWith('#b-');
        const other = v.to !== '' && !known.includes(v.to) && !inPages && !here && !gone;
        const address = h('input', { class: 'pe-in', type: 'text', inputmode: 'url', placeholder: t('to_hint'), 'aria-label': t('to_address'), value: other ? v.to : '', hidden: !other, oninput: (e) => at.set({ ...at.get(), to: e.target.value.trim() }, true) });
        const where = h('select', { class: 'pe-in', 'aria-label': `${f.label}: ${t('button_to')}`, onchange: (e) => { const own = e.target.value === '?'; address.hidden = !own; if (own) address.focus(); at.set({ ...at.get(), to: own ? address.value.trim() : e.target.value }); if (!own) drawPanel(); } },
            known.map((k) => h('option', { value: k }, t(`to_${k || 'none'}`))), h('optgroup', { label: t('to_here') }, blocks.filter((b) => b.id !== selected).map((b) => h('option', { value: `#b-${b.id}` }, saidOf(b)))), boot.pages.length ? h('optgroup', { label: t('to_pages') }, boot.pages.map(([id, title]) => h('option', { value: `page:${id}` }, title))) : null, h('option', { value: '?' }, t('to_address')));
        where.value = other ? '?' : gone ? '' : here ? `#b-${here.id}` : v.to;
        return labelled(f.label, h('div', {}, h('input', { class: 'pe-in', type: 'text', maxlength: 60, placeholder: t('button_words'), 'aria-label': `${f.label}: ${t('button_words')}`, 'data-path': `${at.path}.label`, value: v.label, oninput: (e) => at.set({ ...at.get(), label: e.target.value }, `${at.path}.label`) }), where, address,
            (gone || here?.hidden || here?.who) && h('p', { class: 'pe-help' }, t(gone ? 'to_gone' : here.hidden ? 'to_hidden' : 'to_some'))));
    },
    picture: (f, at) => pictureControl(f, at),
    icon: (f, at) => labelled(f.label, h('div', { class: 'pe-icons' }, iconButton('close', t('icon_none'), () => { at.set('none'); drawPanel(); }, { 'aria-pressed': String(at.get() === 'none') }), boot.iconPick.map((n) => iconButton(n, n, () => { at.set(n); drawPanel(); }, { 'aria-pressed': String(at.get() === n) })))),
    choice: (f, at) => {
        const v = String(at.get() ?? '');
        const set = (x) => { at.set(x); drawPanel(); };
        if (f.name === 'edge') return labelled(f.label, cards(f.options.map(([k, w]) => [k, w, drawing([[0, 0, 60, 44, 'd']], EDGES[k])]), v, set));
        if (f.options.length <= 4 && f.options.map((o) => o[1]).join('').length < 34) return labelled(f.label, seg(f.label, f.options, v, set));
        const id = `f${++uid}`;
        const sel = h('select', { class: 'pe-in', id, onchange: (e) => set(e.target.value) }, f.options.map(([k, w]) => h('option', { value: k }, w)));
        sel.value = v;
        return labelled(f.label, sel, id);
    },
    several: (f, at) => labelled(f.label, h('div', {}, f.options.map(([k, w]) => toggle(w, (at.get() ?? []).includes(k), (on) => at.set(f.options.map((o) => o[0]).filter((x) => (x === k ? on : (at.get() ?? []).includes(x)))))))),
    toggle: (f, at) => toggle(f.label, !!at.get(), (on) => { at.set(on); drawPanel(); }),
    slider: (f, at) => { const id = `f${++uid}`; return labelled(f.label, h('input', { type: 'range', id, min: f.min, max: f.max, value: at.get() ?? f.min, oninput: (e) => at.set(+e.target.value, true) }), id); },
    number: (f, at) => {
        const id = `f${++uid}`;
        return h('div', { class: 'pe-num' }, h('label', { for: id }, f.label), h('span', {}, h('input', { class: 'pe-in', type: 'number', id, inputmode: 'decimal', min: f.min, max: f.max, step: f.step, placeholder: f.now, value: at.get() ?? '', 'aria-describedby': `${id}l`, oninput: (e) => { const { value, validity } = e.target; if (value === '' ? !validity.badInput : !validity.rangeUnderflow && !validity.rangeOverflow) at.set(value === '' ? null : +value, true); } }), f.unit && h('i', {}, f.unit)), h('small', { id: `${id}l` }, t('tune_limits', { min: f.min, max: f.max })));
    },
    color: (f, at) => {
        const v = at.get() ?? null;
        const set = (x) => { at.set(x); drawPanel(); };
        const own = v && !SWATCHES.includes(v);
        return labelled(f.label, h('div', { class: 'pe-colors' }, button('pe-c is-none', h('i'), () => set(null), { 'aria-label': t('color_none'), title: t('color_none'), 'aria-pressed': String(!v) }), SWATCHES.map((c) => button('pe-c', h('i', { style: `background:${c}` }), () => set(c), { 'aria-label': c, 'aria-pressed': String(v === c) })),
            h('span', { class: 'pe-c is-own', 'aria-pressed': String(!!own), title: t('color_own') }, h('i', { style: own ? `background:${v}` : null }), h('input', { type: 'color', value: v ?? '#2b59c3', 'aria-label': t('color_own'), oninput: (e) => { at.set(e.target.value, true); e.target.previousElementSibling.style.background = e.target.value; }, onchange: () => drawPanel() }))));
    },
    moment: (f, at) => { const id = `f${++uid}`; return labelled(f.label, h('input', { class: 'pe-in', type: 'datetime-local', id, value: localTime(at.get()), onchange: (e) => at.set(e.target.value ? `${new Date(e.target.value).toISOString().slice(0, 16)}:00Z` : null) }), id); },
    one: (f, at) => chooser(f, () => (at.get() ? [at.get()] : []), (ids) => at.set(ids.at(-1) ?? null), 1),
    many: (f, at) => chooser(f, () => at.get() ?? [], (ids) => at.set(ids), f.max),
    items: (f, at) => itemsControl(f, at),
    block: (f, at) => blockControl(f, at),
};
function typing(f, at, tag, more = {}) {
    const id = `f${++uid}`;
    const el = h(tag, { class: 'pe-in', id, maxlength: f.max, 'data-path': at.path, ...(tag === 'input' ? { type: 'text' } : { rows: 3 }), ...more, oninput: (e) => at.set(e.target.value, at.path) });
    el.value = at.get() ?? '';
    return labelled(f.label, el, id);
}
const toggle = (words, on, set) => h('button', { type: 'button', class: 'pe-tog', role: 'switch', 'aria-checked': String(on), onclick: (e) => { const el = e.currentTarget; const next = el.getAttribute('aria-checked') !== 'true'; el.setAttribute('aria-checked', String(next)); set(next); } }, h('span', {}, words), h('i', { class: 'pe-sw' }));

const artUrl = (a) => `${new URL(boot.home_url).pathname.replace(/\/$/, '')}/brand/art/${a}-${boot.artSizes[a]}.webp`;
const pictureUrl = (p) => (p?.art ? artUrl(p.art) : p?.pic ? boot.pictures[p.pic] : null);
async function upload(file) {
    const form = new FormData();
    form.append('picture', await smaller(file, 12 * 1024 * 1024).catch(() => file));
    const r = await call('/pictures', 'POST', form).catch((e) => { say(e.status === 413 ? t('picture_bad') : errorWords(e)); });
    if (r) boot.pictures = { ...boot.pictures, [r.id]: r.url };
    return r;
}
const versions = ['dark', 'phone', 'phone_dark'];
const thumbOf = (p, url, now_, pick) => button('pe-pic', h('img', { src: url, alt: '', loading: 'lazy' }), pick, { 'aria-label': t('picture_use'), 'aria-pressed': String((p.art && now_?.art === p.art) || (p.pic && now_?.pic === p.pic) || false) });
function uploadButton(done) {
    const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', hidden: true, onchange: async (e) => {
        const chosen = e.target.files[0];
        if (!chosen) return;
        up.classList.add('is-busy');
        const r = await upload(chosen);
        up.classList.remove('is-busy');
        if (r) done(r.id);
    } });
    const up = button('pe-pic is-up', icon('plus', 20), () => file.click(), { 'aria-label': t('picture_up'), title: t('picture_up') });
    return { file, up };
}
/** The picture, to click the part that should always show, or to move there with the arrow keys. */
function focusPart(url, at, set) {
    let [x, y] = [at?.x ?? 50, at?.y ?? 50];
    const dot = h('i'), said = h('span', { class: 'sr-only', role: 'status' });
    const place = () => { Object.assign(dot.style, { left: `${x}%`, top: `${y}%` }); box.setAttribute('aria-label', `${t('picture_focus')}. ${t('picture_at', { x, y })}`); };
    const go = (...to) => { [x, y] = to.map((n) => Math.round(Math.max(0, Math.min(100, n)))); place(); set(x, y); };
    const box = h('button', { type: 'button', class: 'pe-focus', onclick: (e) => {
        const r = box.querySelector('img').getBoundingClientRect();
        if (e.clientX || e.clientY) go((e.clientX - r.left) / r.width * 100, (e.clientY - r.top) / r.height * 100);
    }, onkeydown: (e) => {
        const by = { ArrowLeft: [-5, 0], ArrowRight: [5, 0], ArrowUp: [0, -5], ArrowDown: [0, 5] }[e.key];
        if (!by || e.altKey || e.ctrlKey || e.metaKey) return;
        e.preventDefault(); // or the panel scrolls away under it
        go(x + by[0], y + by[1]);
        said.textContent = t('picture_at', { x, y });
    } }, h('img', { src: url, alt: '' }), dot);
    place();
    return [box, said, h('p', { class: 'pe-help' }, t('picture_focus_help'))];
}
/** The same picture for dark mode and for phones. The fourth only makes sense beside the third. */
function versionsPart(at) {
    const v = at.get(), key = `${selected}.${at.path}.versions`;
    return h('details', { class: 'pe-item', style: 'margin-top:14px', open: opened.has(key), ontoggle: (e) => { if (e.target.open) opened.add(key); else opened.delete(key); } },
        h('summary', {}, h('span', {}, t('picture_more')), versions.some((k) => v[k]) && h('i', { class: 'pe-dot' })),
        h('div', { class: 'pe-fs' }, h('p', { class: 'pe-help' }, t('picture_more_line')), versions.filter((k) => k !== 'phone_dark' || v.phone || v.phone_dark).map((k) => {
            const pick = (p) => { const next = { ...at.get() }; if (p) next[k] = p; else delete next[k]; at.set(next); drawPanel(); };
            const { file, up } = uploadButton((id) => pick({ pic: id }));
            const mine = Object.entries(boot.pictures ?? {}).filter(([id]) => +id !== v.pic).slice(-4).map(([id, url]) => thumbOf({ pic: +id }, url, v[k], () => pick({ pic: +id })));
            const now_ = v[k] && !mine.some((el) => el.ariaPressed === 'true') && pictureUrl(v[k]) ? thumbOf(v[k], pictureUrl(v[k]), v[k], () => {}) : null;
            return labelled(t(`picture_${k}`), h('div', {}, h('div', { class: 'pe-pics' }, now_, mine, up, v[k] && button('pe-pic is-up', icon('trash', 18), () => pick(null), { 'aria-label': t('picture_none'), title: t('picture_none') })), file, k === 'phone' && v.phone && pictureUrl(v.phone) ? focusPart(pictureUrl(v.phone), { x: v.x, y: v.y, ...v.phone }, (x, y) => at.set({ ...at.get(), phone: { ...at.get().phone, x, y } }, `${at.path}.phone.at`)) : null));
        })));
}
function pictureControl(f, at) {
    const v = at.get();
    const others = Object.fromEntries(versions.map((k) => [k, v?.[k]]).filter(([, p]) => p)); // another picture keeps them
    const pick = (p) => { at.set(p && { ...p, ...others }); drawPanel(); };
    const thumb = (p, url) => thumbOf(p, url, v, () => pick({ alt: '', x: 50, y: 50, ...p }));
    const { file, up } = uploadButton((id) => pick({ pic: id, alt: '', x: 50, y: 50 }));
    const mine = Object.entries(boot.pictures ?? {}).slice(-5).map(([id, url]) => thumb({ pic: +id }, url));
    const altId = `f${++uid}`;
    return labelled(f.label, h('div', {}, h('div', { class: 'pe-pics' }, (v?.art && !boot.art.includes(v.art) ? [v.art, ...boot.art] : boot.art).map((a) => thumb({ art: a }, artUrl(a))), mine, up, v && button('pe-pic is-up', icon('trash', 18), () => pick(null), { 'aria-label': t('picture_none'), title: t('picture_none') })), file, v && pictureUrl(v) ? [
        ...focusPart(pictureUrl(v), v, (x, y) => at.set({ ...at.get(), x, y }, `${at.path}.at`)),
        h('div', { style: 'margin-top:12px' }, h('label', { class: 'pe-lb', for: altId }, t('picture_alt')), h('input', { class: 'pe-in', type: 'text', id: altId, maxlength: 200, value: v.alt ?? '', oninput: (e) => at.set({ ...at.get(), alt: e.target.value }, `${at.path}.alt`) })),
        versionsPart(at),
    ] : null));
}
const names = {}; // 'group:3' => its name
function chooser(f, ids, set, max) {
    const chips = h('div', { class: 'pe-chips' });
    const found = h('div', { class: 'pe-found', hidden: true });
    let wait = null;
    const draw = () => chips.replaceChildren(...ids().map((id) => { const name = names[`${f.of}:${id}`] ?? '…'; return button('pe-chip', [name, icon('close', 15)], () => { set(ids().filter((x) => x !== id)); draw(); }, { 'aria-label': t('remove', { name }) }); }));
    const search = async (q) => {
        const r = await call(`${boot.home_url}/pages/choices/${f.of}?q=${encodeURIComponent(q)}`).catch(() => []);
        r.forEach((c) => { names[`${f.of}:${c.id}`] = c.name; });
        const free = r.filter((c) => !ids().includes(c.id));
        found.hidden = false;
        found.replaceChildren(...(free.length ? free.map((c) => button('', c.name, () => { set([...ids(), c.id].slice(-max)); input.value = ''; found.hidden = true; draw(); })) : [h('p', { class: 'pe-help', style: 'padding:0 14px 10px' }, t('none_found'))]));
    };
    const id = `f${++uid}`;
    const input = h('input', { class: 'pe-in', type: 'search', id, autocomplete: 'off', placeholder: t('find'), onfocus: () => search(input.value.trim()), oninput: () => { clearTimeout(wait); wait = setTimeout(() => search(input.value.trim()), 200); }, onkeydown: (e) => { if (e.key === 'Escape') { found.hidden = true; } } });
    const box = labelled(f.label, h('div', { onfocusout: (e) => { if (!e.currentTarget.contains(e.relatedTarget)) found.hidden = true; } }, chips, input, found), id);
    found.addEventListener('pointerdown', (e) => e.preventDefault()); // keep the focus while picking
    const unknown = ids().filter((x) => !names[`${f.of}:${x}`]);
    draw();
    if (unknown.length) call(`${boot.home_url}/pages/choices/${f.of}?ids=${unknown.join(',')}`).then((r) => { unknown.forEach((x) => { names[`${f.of}:${x}`] = r.find((c) => c.id === x)?.name ?? t('choice_gone'); }); draw(); }).catch(() => {});
    return box;
}
/** A block inside a block: which one, then its own settings. */
function blockControl(f, at) {
    const v = at.get();
    const k = kinds[v.type];
    const id = `f${++uid}`;
    const kind = h('select', { class: 'pe-in', id, onchange: (e) => { const n = kinds[e.target.value]; at.set({ type: e.target.value, layout: n.layouts[0]?.[0] ?? '', c: copyOf(n.starter) }); drawPanel(); } }, f.kinds.map((x) => h('option', { value: x }, kinds[x].name)));
    kind.value = v.type;
    return h('div', { class: 'pe-fs' }, labelled(f.label, kind, id), k.layouts.length > 1 && labelled(t('layout'), cards(k.layouts.map(([x, w]) => [x, w, drawing(THUMBS[`${v.type}.${x}`] ?? THUMBS[x] ?? THUMBS.plain)]), v.layout, (x) => { at.set({ ...at.get(), layout: x }); drawPanel(); })),
        fields(k.fields, { ...v.c, layout: v.layout }, (name) => ({ path: `${at.path}.c.${name}`, get: () => at.get().c[name], set: (x, typed) => at.set({ ...at.get(), c: { ...at.get().c, [name]: x } }, typed) })));
}
const opened = new Set();
function itemsControl(f, at) {
    const rows = at.get() ?? [];
    const set = (next) => { at.set(next); drawPanel(); };
    const first = f.fields.find((x) => ['text', 'lines', 'button'].includes(x.kind));
    const said = (v, i) => (typeof v === 'string' ? v : v?.label) || `${f.one} ${i + 1}`;
    const box = h('div', {}, rows.map((row, i) => {
        const key = `${selected}.${at.path}.${i}`;
        const title = h('span', {}, said(row[first?.name], i));
        return h('details', { class: 'pe-item', open: opened.has(key), ontoggle: (e) => { if (e.target !== e.currentTarget) return; if (!e.target.open) { opened.delete(key); return; } opened.add(key); const tab = at.path === 'items' && nodeOf(selected)?.querySelector(`.pb-seg input[value="${i}"]`); if (tab) tab.checked = true; } }, // the page shows the picture that's being changed
            h('summary', {}, title, ...[['up', t('up'), i > 0, () => set(rows.with(i, rows[i - 1]).with(i - 1, row))], ['down', t('down'), i < rows.length - 1, () => set(rows.with(i, rows[i + 1]).with(i + 1, row))], ['trash', t('del'), rows.length > f.min, () => set(rows.toSpliced(i, 1))]].filter((x) => x[2]).map(([pic, words, , run]) => iconButton(pic, words, (e) => { e.preventDefault(); run(); }, { size: 17 }))),
            h('div', { class: 'pe-fs' }, fields(f.fields, { layout: blocks.find((b) => b.id === selected)?.layout, ...row }, (name) => ({ path: `${at.path}.${i}.${name}`, get: () => at.get()[i]?.[name], set: (v, typed) => { at.set(at.get().with(i, { ...at.get()[i], [name]: v }), typed && (typed === true ? `${at.path}.${i}.${name}` : typed)); if (name === first?.name) title.textContent = said(v, i); } }))));
    }), rows.length < f.max && button('pe-gh pe-add', [icon('plus', 18), t('add_one', { one: f.one })], () => { opened.add(`${selected}.${at.path}.${rows.length}`); set([...rows, copyOf(rows.at(-1) ? blank(f.fields, rows.at(-1)) : blank(f.fields))]); }));
    if (f.name === 'points' && rows.length) box.append(h('p', { class: 'pe-help' }, t('marks')));
    return labelled(f.label, box);
}
const blank = (list, like = {}) => Object.fromEntries(list.map((f) => [f.name, ['choice', 'icon', 'toggle', 'color'].includes(f.kind) ? like[f.name] ?? null : f.kind === 'block' ? { type: 'text', layout: 'one', c: copyOf(kinds.text.starter) } : f.kind === 'button' ? { label: '', to: '' } : f.kind === 'items' || f.kind === 'many' || f.kind === 'several' ? [] : ['text', 'lines', 'rich', 'html'].includes(f.kind) ? '' : null]));
const shown = (f, values) => !f.when || (f.when[1].length ? f.when[1].includes(String(values[f.when[0]] ?? '')) : String(values[f.when[0]] ?? '') !== '');
const fields = (list, values, at) => list.filter((f) => shown(f, values)).map((f) => CONTROLS[f.kind](f, at(f.name)));

/** Words change on the page as they're typed; everything else asks the server for the block again. */
function setContent(b, name) {
    return (value, typed) => {
        const path = typeof typed === 'string' ? typed : null;
        const el = path && nodeOf(b.id)?.querySelector(`[data-f="${path}"]`);
        change(() => { b.c = { ...b.c, [name]: value }; }, { key: typed ? `${b.id}.${path ?? name}` : '', draw: !el, panel: false });
        if (el) { const words = get(b.c, path); if (words) el.innerText = words; else el.replaceChildren(); }
    };
}
const setIn = (o, name, key) => (value, typed) => change(() => { if (value === null || value === '' || value === false) delete o()[name]; else o()[name] = value; }, { key: typed ? `${key}.${name}` : '', panel: false });

function drawPanel() {
    const b = find(selected);
    const top_ = panel.scrollTop;
    const focus = panel.contains(document.activeElement) ? [...panel.querySelectorAll('button, input, select, textarea, summary')].indexOf(document.activeElement) : -1;
    if (view.version) { panel.replaceChildren(h('p', { class: 'pe-info' }, t('version_now'))); return; }
    if (!b) { panel.replaceChildren(h('p', { class: 'pe-info' }, t(blocks.length ? 'pick_one' : 'empty')), boot.pro ? lookPart() : ''); return; }
    const k = kindOf(b);
    const i = blocks.indexOf(b);
    const parts = [h('div', { class: 'pe-ph' }, h('h2', {}, nameOf(b)), iconButton('up', t('up'), () => move(b.id, -1), { disabled: i === 0 }), iconButton('down', t('down'), () => move(b.id, 1), { disabled: i === blocks.length - 1 }), iconButton(b.hidden ? 'eye' : 'eyeoff', b.hidden ? t('show') : t('hide'), () => hide(b.id)), iconButton('trash', t('del'), () => remove(b.id)), iconButton('close', t('close'), () => sheet(false)))];
    if (locked(b)) {
        parts.push(h('div', { class: 'pe-lock' }, icon('lock', 26), h('span', {}, h('b', {}, !k ? t('missing') : k.pro && !boot.pro ? t('locked') : t('locked_html')), k?.pro && !boot.pro ? t('locked_line') : '')));
        if (k?.pro && !boot.pro && boot.admin) parts.push(h('a', { class: 'pe-gh', style: 'margin-top:14px', href: boot.admin.pro }, 'Forumwright Pro'));
    } else {
        if (boot.pro) parts.push(h('div', { style: 'margin-bottom:18px' }, seg(nameOf(b), [['content', t('content')], ['design', t('design')], ['who', t('who')]], tab, (v) => { tab = v; drawPanel(); })));
        parts.push(boot.pro && tab === 'design' ? designTab(b) : boot.pro && tab === 'who' ? whoTab(b) : contentTab(b, k));
        if (!boot.pro) parts.push(h(boot.admin ? 'a' : 'div', { class: 'pe-tease', href: boot.admin?.pro }, h('span', {}, h('b', {}, t('design')), h('small', {}, t('design_line'))), h('span', { class: 'pe-pro' }, 'PRO')));
        if (small.matches) parts.push(button('pe-gh pe-add', [icon('copy', 18), t('copy')], () => duplicate(b.id), { style: 'margin-top:18px' }));
    }
    panel.replaceChildren(...parts);
    drawCorrected();
    panel.scrollTop = top_;
    if (focus >= 0) panel.querySelectorAll('button, input, select, textarea, summary')[focus]?.focus({ preventScroll: true });
}
function contentTab(b, k) {
    const values = { ...b.c, layout: b.layout };
    return h('div', { class: 'pe-fs' },
        k.layouts.length > 1 && labelled(t('layout'), cards(k.layouts.map(([v, w]) => [v, w, drawing(THUMBS[`${b.type}.${v}`] ?? THUMBS[v] ?? THUMBS.plain)]), b.layout, (v) => change(() => { b.layout = v; }))),
        fields(k.fields, values, (name) => ({ path: name, get: () => b.c[name], set: setContent(b, name) })),
        k.fields.some((f) => f.name === 'heading') && typing({ label: t('above'), max: 60 }, { path: 'above', get: () => b.above, set: (v) => change(() => { if (v) b.above = v; else delete b.above; }, { key: `${b.id}.above`, panel: false }) }, 'input'),
        k.tone && labelled(t('tone'), cards([['page', 'var(--fw-bg)'], ['soft', 'var(--fw-accent-soft)'], ['accent', 'var(--fw-accent)'], ['dark', 'var(--pb-dark)']].map(([v, c]) => [v, t(`tone_${v}`), h('i', { style: `background:${c}` })]), b.tone ?? 'page', (v) => change(() => { b.tone = v; }))),
        partControl(b),
        k.live && h('p', { class: 'pe-info' }, t('fills')));
}
/** The address of a part, and behind commas the ones it had before. One that's taken isn't kept, and the field says whose it is. */
function partControl(b) {
    const help = h('p', { class: 'pe-help', role: 'status' }, t('part_line'));
    const field = typing({ label: t('part'), max: 200 }, { path: 'part', get: () => namesOf(b).join(', '), set: (v) => {
        const names = [];
        let no = '';
        for (const word of v.split(',')) {
            const address = word.normalize('NFC').toLowerCase().replace(/[^\p{L}\p{M}\p{N}]+/gu, '-').slice(0, 40).replace(/^-|-$/g, '');
            if (!address || names.includes(address)) continue;
            const whose = blocks.find((x) => x !== find(b.id) && namesOf(x).includes(address));
            const bad = /^(main$|b-|fw-)/.test(address) ? t('part_kept', { address }) : whose ? t('part_taken', { address, name: saidOf(whose) }) : '';
            if (bad) no ||= bad; else names.push(address);
        }
        help.textContent = no || t('part_line');
        change(() => { const mine = find(b.id); delete mine.part; delete mine.also; if (names.length) mine.part = names[0]; if (names.length > 1) mine.also = names.slice(1, 6); }, { key: `${b.id}.part`, draw: false, panel: false });
    } }, 'input', { placeholder: 'about-us', autocapitalize: 'none', spellcheck: 'false', onchange: (e) => { const mine = find(b.id); if (mine?.part) e.target.value = namesOf(mine).join(', '); } });
    return h('div', {}, field, help);
}
function lookPart() {
    return h('div', { class: 'pe-fs' }, h('div', {}, h('b', { style: 'font-size:16.5px' }, t('look')), h('p', { class: 'pe-help', style: 'margin-top:2px!important' }, t('look_line'))), fields(boot.lookFields, look, (name) => ({ path: name, get: () => look[name], set: (v, typed) => { setIn(() => look, name, 'look')(v, typed); drawTop(); } })), tunePart('', () => look));
}
function designTab(b) {
    const design = () => (b.design && !Array.isArray(b.design) ? b.design : (b.design = {}));
    const values = b.design ?? {};
    return h('div', {}, h('div', { class: 'pe-fs' }, fields(boot.design, values, (name) => ({ path: name, get: () => b.design?.[name], set: (v, typed) => { if (name === 'enter') play = b.id; setIn(design, name, `${b.id}.design`)(v, typed); if (b.design && !Object.keys(b.design).length) delete b.design; } })), tunePart(b.id, design)), h('hr'), lookPart());
}
let play = null; // the block whose entrance was just chosen: it shows it once
let corrected = boot.corrected;
/** Exact measures, for a block or (id '') the whole page: closed until somebody wants them, and only what's chosen is kept. */
function tunePart(id, of) {
    const values = of().tune ?? {};
    // What depends on a choice shows and hides by itself: drawing the panel again in the middle of a Tab or a click would lose it.
    const follow = [];
    const when = (el, test) => { const now_ = () => { el.hidden = !test(of().tune ?? {}); }; follow.push(now_); now_(); return el; };
    const at = (name) => ({ path: name, get: () => of().tune?.[name], set: (v, typed) => { change(() => {
        const next = { ...of().tune };
        if (v === null || v === '') delete next[name]; else next[name] = v;
        if (Object.keys(next).length) of().tune = next; else delete of().tune;
    }, { key: typed ? `${id}.tune.${name}` : '', panel: false }); follow.forEach((f) => f()); } });
    const fold = (key, ...inside) => h('details', { class: 'pe-item', open: opened.has(`${id}.tune.${key}`), ontoggle: (e) => { if (e.target !== e.currentTarget) return; if (e.target.open) opened.add(`${id}.tune.${key}`); else opened.delete(`${id}.tune.${key}`); } }, ...inside);
    return fold('', h('summary', {}, h('span', {}, t('tune'))), h('div', { class: 'pe-fs pe-tune' }, h('p', { class: 'pe-help' }, t('tune_line')),
        h('div', { class: 'pe-fixed', 'data-fixed': id, role: 'status' }),
        boot.tune.map(([key, label, list]) => {
            const some = (tune) => list.some((f) => f.name in tune);
            return fold(key, h('summary', {}, h('span', {}, label), when(h('i', { class: 'pe-dot' }), some)), h('div', { class: 'pe-fs' },
                fields(list.map((f) => ({ ...f, when: null })), values, at).map((el, i) => (list[i].when ? when(el, (tune) => shown(list[i], tune)) : el)),
                when(button('pe-gh', t('tune_reset'), () => { change(() => { const next = { ...of().tune }; list.forEach((f) => delete next[f.name]); if (Object.keys(next).length) of().tune = next; else delete of().tune; }); }), some)));
        }),
        id && blocks.length > 1 && when(button('pe-gh', t('tune_copy'), () => {
            change(() => blocks.forEach((b) => { if (b.id !== id && !locked(b)) b.design = { ...(b.design && !Array.isArray(b.design) ? b.design : {}), tune: copyOf(of().tune) }; }));
            say(t('tune_copied'));
        }), (tune) => Object.keys(tune).length > 0)));
}
/** Says which colors were changed so that somebody can read them, and to what. */
function drawCorrected() {
    panel.querySelectorAll('[data-fixed]').forEach((box) => {
        const names = Object.fromEntries(boot.tune.flatMap(([, , list]) => list).map((f) => [f.name, f.label]));
        box.replaceChildren(...(corrected[box.dataset.fixed] ?? []).map(({ field, dark, chosen, drawn }) => h('p', { class: 'pe-info' }, h('i', { style: `background:${drawn}` }), t(dark ? 'tune_fixed_dark' : 'tune_fixed', { what: names[field.replace(/_dark$/, '')], chosen, drawn }))));
    });
}
function whoTab(b) {
    const v = b.who?.startsWith('group:') ? 'group' : b.who ?? '';
    const set = (who) => change(() => { if (who) b.who = who; else delete b.who; });
    return h('div', { class: 'pe-fs' }, h('div', { class: 'pe-fs', style: 'gap:8px' }, [['', t('who_all')], ['guests', t('who_guests'), t('who_guests_line')], ['members', t('who_members')], ['group', t('who_group')]].map(([k, w, line]) => button('pe-opt', h('span', { style: 'padding:6px 12px;text-align:start;font-size:15.5px' }, w, line && h('small', { class: 'pe-help', style: 'display:block' }, line)), () => (k === 'group' ? change(() => { b.who = v === 'group' ? b.who : 'group:0'; }) : set(k)), { 'aria-pressed': String(v === k) }))),
        v === 'group' && chooser({ label: t('who_group'), of: 'group' }, () => { const id = +b.who.slice(6); return id ? [id] : []; }, (ids) => change(() => { b.who = `group:${ids.at(-1) ?? 0}`; }, { panel: false }), 1));
}

// --- Dialogs --------------------------------------------------------------------------------------------------------
function dialog(title, body, { wide = false, stay = false, extra = null } = {}) {
    const back = document.activeElement;
    const d = h('dialog', { class: `pe-d pe${wide ? ' is-wide' : ''}`, 'aria-label': title }, h('div', { class: 'pe-dh' }, h('h2', {}, title), !stay && iconButton('close', t('close'), () => d.close())), extra, h('div', { class: 'pe-db' }, body));
    d.style.display = '';
    d.addEventListener('cancel', (e) => { if (stay) e.preventDefault(); });
    d.addEventListener('click', (e) => { if (e.target === d && !stay) d.close(); });
    d.addEventListener('close', () => { d.remove(); if (back?.isConnected) back.focus?.(); });
    document.body.append(d);
    d.showModal();
    return d;
}

let shelf = null;
let sheetCss = null;
/** The page's own styles, once for every little page in the picker. */
async function styles() {
    if (sheetCss) return sheetCss;
    const links = [...document.querySelectorAll('link[rel=stylesheet]')].map((l) => l.href);
    const text = await Promise.all(links.map((l) => fetch(l).then((r) => r.text())));
    sheetCss = [...text, document.getElementById('fw-theme')?.textContent ?? ''].map((css) => { const s = new CSSStyleSheet(); s.replaceSync(css); return s; });
    return sheetCss;
}
function pickBlock() {
    let filter = 'all';
    const grid = h('div', { class: 'pe-shelf' });
    const bar_ = h('div', { class: 'pe-filter' });
    const d = dialog(t('add'), grid, { wide: true, extra: bar_ });
    const on = new Set(blocks.map((b) => b.type));
    const minis = {};
    const card = ([type, k]) => {
        const off = k.locked;
        minis[type] ??= h('span', { class: 'pe-mini', 'aria-hidden': 'true' });
        return button('pe-new', [minis[type], h('span', {}, k.name, off && k.pro ? h('span', { class: 'pe-pro' }, 'PRO') : null, h('small', {}, off ? (k.pro && !boot.pro ? t('with_pro') : '') : on.has(type) ? t('on_it') : t('add_it')))], () => {
            if (off) { if (k.pro && !boot.pro && boot.admin) window.open(boot.admin.pro, '_blank', 'noopener'); else say(t('locked_html')); return; }
            d.close();
            add(type);
        });
    };
    const draw = () => {
        const shelves = [['words', t('shelf_words')], ['live', t('shelf_live')], ['pro', t('shelf_pro')]].filter(([s]) => Object.values(kinds).some((k) => k.shelf === s));
        bar_.replaceChildren(seg(t('add'), [['all', t('shelf_all')], ...shelves], filter, (v) => { filter = v; draw(); }));
        const tabs = bar_.firstChild;
        const more = () => bar_.classList.toggle('has-more', tabs.scrollWidth - tabs.clientWidth - Math.abs(tabs.scrollLeft) > 6);
        tabs.addEventListener('scroll', more, { passive: true });
        requestAnimationFrame(() => { tabs.querySelector('[aria-pressed=true]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }); more(); });
        grid.replaceChildren(...shelves.filter(([s]) => filter === 'all' || s === filter).flatMap(([s, w]) => [h('h3', {}, w, s === 'pro' && h('span', { class: 'pe-pro' }, 'PRO')), ...Object.entries(kinds).filter(([, k]) => k.shelf === s).map(card)]));
        size();
    };
    const size = () => { for (const m of Object.values(minis)) if (m.firstChild && m.clientWidth) m.firstChild.style.transform = `scale(${m.clientWidth / 1160})`; };
    draw();
    addEventListener('resize', size);
    d.addEventListener('close', () => removeEventListener('resize', size));
    shelf ??= call('/shelf');
    Promise.all([shelf, styles()]).then(([html, css]) => {
        for (const [type, box] of Object.entries(minis)) {
            const host = document.createElement('div');
            const shadow = host.attachShadow({ mode: 'open' });
            shadow.adoptedStyleSheets = css;
            const one = document.createElement('div');
            one.className = 'pb';
            one.inert = true;
            one.innerHTML = html[type] ?? ''; // our own server's drawing of a new block
            shadow.append(one);
            box.append(host);
        }
        size();
    }, () => { shelf = null; });
}

async function publishDialog() {
    if (!(await flush())) return;
    const p = { ...publishing };
    const problem = h('p', { class: 'pe-err', role: 'alert' });
    const card = h('div', { class: 'pe-link' });
    const site = boot.site;
    const cardPicture = () => (p.share_picture ? boot.pictures[p.share_picture] : null) ?? boot.share;
    const drawCard = () => card.replaceChildren(h('img', { src: cardPicture(), alt: '' }), h('span', {}, h('small', {}, site), h('b', {}, p.search_title || p.title), h('small', {}, p.description || '')));
    const text = (label, key, max, tag = 'input', help = null) => { const id = `f${++uid}`; const el = h(tag, { class: 'pe-in', id, maxlength: max, ...(tag === 'input' ? { type: 'text' } : { rows: 2 }), oninput: (e) => { p[key] = e.target.value; drawCard(); } }); el.value = p[key] ?? ''; return h('div', {}, h('label', { class: 'pe-lb', for: id }, label), el, help && h('p', { class: 'pe-help' }, help)); };
    const date = (key, label) => h('input', { class: 'pe-in', type: 'datetime-local', 'aria-label': label, value: localTime(p[key]), onchange: (e) => { p[key] = e.target.value ? new Date(e.target.value).toISOString() : null; } });
    const body = h('div', { class: 'pe-fs' });
    let later = boot.pro && !!p.publish_at;
    const go = button('pe-main is-big', '', async () => {
        problem.textContent = later && !p.publish_at ? t('pub_pick_time') : '';
        if (problem.textContent) return;
        go.disabled = true;
        // Without Pro this window has no dates to choose, so none are sent.
        const r = await call('/publish', 'POST', { rev, with: { ...p, publish_at: later ? p.publish_at : null, unpublish_at: boot.pro ? p.unpublish_at : null } }).catch((e) => { if (e.status === 409) { d.close(); takenBy(e.body.editor); } else problem.textContent = errorWords(e); });
        go.disabled = false;
        if (!r) return;
        live = r.live; same = r.same; publishing = r.publish; boot.url = r.url;
        d.close();
        drawAll();
        say(r.publish.publish_at ? t('pub_later', { when: nice(r.publish.publish_at) }) : t(p.audience === 'everyone' ? 'pub_done' : 'pub_done_some'));
    });
    const draw = () => {
        go.textContent = later ? t('pub_set') : t('pub_go');
        const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', hidden: true, onchange: async (e) => { const r = e.target.files[0] && await upload(e.target.files[0]); if (r) { p.share_picture = r.id; p.share_alt = null; draw(); } } });
        body.replaceChildren(...[
            boot.home && !live && h('p', { class: 'pe-info' }, t('pub_home')),
            publishing.first && h('p', { class: 'pe-info' }, t(`pub_first_${publishing.first}`)),
            !boot.home && text(t('pub_name'), 'title', 120),
            !boot.home && text(t('pub_slug'), 'slug', 80, 'input', `${site}/…`),
            text(t('pub_words'), 'search_title', 120), text(t('pub_line'), 'description', 200, 'textarea'),
            h('div', {}, h('p', { class: 'pe-lb' }, t('pub_card')), card, boot.pro && h('div', { class: 'pe-row', style: 'margin-top:10px' }, button('pe-gh', [icon('pic', 18), t('pub_picture')], () => file.click()), p.share_picture && iconButton('trash', t('picture_none'), () => { p.share_picture = null; draw(); }), file), boot.pro && p.share_picture && h('div', { style: 'margin-top:10px' }, text(t('picture_alt'), 'share_alt', 200))),
            boot.pro && !boot.home && h('div', {}, h('p', { class: 'pe-lb' }, t('pub_who')), seg(t('pub_who'), [['everyone', t('who_all')], ['members', t('who_members')], ['group', t('who_group')]], p.audience, (v) => { p.audience = v; draw(); }), p.audience === 'group' && h('div', { style: 'margin-top:12px' }, chooser({ label: t('who_group'), of: 'group' }, () => (p.group_id ? [p.group_id] : []), (ids) => { p.group_id = ids.at(-1) ?? null; }, 1))),
            boot.pro && h('div', {}, h('p', { class: 'pe-lb' }, t('pub_when')), seg(t('pub_when'), [[false, t('pub_now')], [true, t('pub_date')]], later, (v) => { later = v; draw(); }), later && h('div', { style: 'margin-top:8px' }, date('publish_at', t('pub_date')), h('p', { class: 'pe-help' }, t(live ? 'pub_wait_live' : 'pub_wait'))), publishing.publish_at && button('pe-gh', t('pub_cancel'), () => { d.close(); cancelDate(); }, { style: 'margin-top:10px' })),
            boot.pro && !boot.home && h('div', {}, h('p', { class: 'pe-lb' }, t(later && live ? 'pub_down_new' : 'pub_down')), date('unpublish_at', t(later && live ? 'pub_down_new' : 'pub_down')), later && publishing.live_down && h('p', { class: 'pe-help' }, t('pub_down_now', { when: nice(publishing.live_down) }))),
            h('div', {}, !boot.home && toggle(t('pub_menu'), !!p.menu_name, (on) => { p.menu_name = on ? p.title.slice(0, 40) : null; draw(); }), !boot.home && p.menu_name !== null && text(t('pub_menu_name'), 'menu_name', 40), toggle(t('pub_find'), !p.noindex, (on) => { p.noindex = !on; })),
            problem, go,
        ].filter(Boolean));
        drawCard();
    };
    draw();
    const d = dialog(t('pub_title', { name: publishing.title }), body);
}

async function versionsDialog() {
    const rows = await call('/versions').catch((e) => { say(errorWords(e)); });
    if (!rows) return;
    const d = dialog(t('versions'), rows.length ? h('div', { class: 'pe-vers' }, rows.map((v) => h('div', { class: 'pe-ver' }, h('span', {}, h('b', {}, nice(v.when)), (v.who || v.draft) && h('small', {}, [v.draft && t('version_draft'), v.who].filter(Boolean).join(' · '))), button('pe-gh', t('version_look'), async () => { d.close(); await flush(); view.version = v.id; reload(); }), button('pe-gh', t('version_back'), () => { d.close(); bringBack(v.id); })))) : h('p', { class: 'pe-info' }, t('versions_none')));
}
async function bringBack(id) {
    await flush();
    const r = await call(`/versions/${id}/restore`, 'POST', { key: boot.key, rev }).catch((e) => { if (e.status === 409) takenBy(e.body.editor); else say(errorWords(e)); });
    if (!r) return;
    past = [...past, now()].slice(-50);
    future = [];
    ({ blocks, rev } = r);
    look = Array.isArray(r.look) ? {} : r.look;
    boot.pictures = { ...boot.pictures, ...r.pictures };
    view.version = 0;
    same = false;
    selected = blocks[0]?.id ?? null;
    reload();
    say(t('version_done'));
}
async function cancelDate() {
    const r = await call('/unschedule', 'POST').catch((e) => { say(errorWords(e)); });
    if (!r) return;
    publishing = r.publish;
    drawAll();
    say(t('pub_cancelled'));
}
async function takeDown() {
    const { confirmText } = await import('./ui.js');
    if (!(await confirmText(t('takedown_sure'), t('takedown'), true))) return;
    const r = await call('/unpublish', 'POST').catch((e) => { say(errorWords(e)); });
    if (!r) return;
    live = false; same = false; publishing = r.publish;
    drawAll();
    say(t('takedown_done'));
}

// --- Go -------------------------------------------------------------------------------------------------------------
app.append(top, setFor, list, mid, panel, button('pe-gh pe-open', [icon('text', 18), t('edit_block')], () => sheet(true)), spoken);
if (small.matches) sheet(false);
small.addEventListener('change', () => { fit(); drawPanel(); });
reload();
if (!boot.pro && live && blocks.some((b) => kindOf(b)?.pro)) app.append(h('p', { class: 'pe-toast', role: 'status' }, `${t('lapsed')} ${t('lapsed_line')}`));
if (!boot.mine) takenBy(boot.editor);
if (location.hash === '#add') pickBlock();
if (boot.mine && location.hash === '#publish') publishDialog(); // Admin → Pages: "Give it another address"
