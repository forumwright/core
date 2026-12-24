// The reaction picker: the characters stand up when you reach for React, watch your pointer, and jump into the post.
// Hold one for a big one, press and slide on a phone, or select words to react to just those. Everything that shows
// where something is uses the screen's own coordinates; the layer it's drawn in covers the screen and lets clicks through.
import '../css/react.css';

const files = import.meta.glob('../reactions/*.svg', { query: '?raw', import: 'default', eager: true });
const GRADIENT = /<(radial|linear)Gradient[\s\S]*?<\/\1Gradient>/g;
const DRAWN = {};
let defs = '';
for (const [path, svg] of Object.entries(files)) {
    defs += (svg.match(GRADIENT) || []).join('');
    DRAWN[path.match(/(\w+)\.svg$/)[1]] = svg.replace(GRADIENT, '').replace('<svg ', '<svg aria-hidden="true" ');
}
const cfg = JSON.parse(document.querySelector('[data-fw-react-set]')?.textContent || '{"set":[],"t":{},"names":{},"colors":{}}');
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const say = (text, with_ = {}) => String(text || '').replace(/\{(\w+)\}/g, (m, k) => with_[k] ?? m);
const num = (n) => Number(n).toLocaleString(document.documentElement.lang || undefined);
const rtl = () => getComputedStyle(document.documentElement).direction === 'rtl';
const art = (kind, size) => `<span class="fw-rx-art k-${kind}"${size ? ` style="inline-size:${size}px;block-size:${size}px"` : ''}>${DRAWN[kind] || ''}</span>`;
const color = (kind) => cfg.colors[kind] || '#8a9bff';
const make = (tag, className, html = '') => { const el = document.createElement(tag); el.className = className; el.innerHTML = html; return el; };
const mid = (el) => { const r = el.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; };

// --- the layer, once per page ---
const RING = '<svg class="fw-rx-ring" viewBox="0 0 36 36" aria-hidden="true"><circle cx="18" cy="18" r="15.9" fill="none" stroke="var(--k)" stroke-width="2.6" stroke-linecap="round" stroke-dasharray="100" stroke-dashoffset="100" pathLength="100"/></svg>';
const layer = make('div', 'fw-rx-layer', `<svg width="0" height="0" aria-hidden="true" style="position:absolute"><defs>${defs}</defs></svg><div class="fw-rx-tray" role="menu"></div><span class="fw-rx-label" aria-hidden="true"></span><div class="fw-rx-who"></div><div class="fw-rx-fx" aria-hidden="true"></div><p class="fw-rx-note" role="status"></p>`);
document.body.append(layer);
const [tray, label, who, fx, note] = ['tray', 'label', 'who', 'fx', 'note'].map((n) => layer.querySelector(`.fw-rx-${n}`));
tray.setAttribute('aria-label', cfg.t.pick || '');
const items = cfg.set.map((kind, i) => {
    const b = make('button', 'fw-rx-pick', RING + art(kind));
    b.type = 'button';
    b.tabIndex = -1;
    b.dataset.k = kind;
    b.setAttribute('role', 'menuitemradio');
    b.setAttribute('aria-label', cfg.names[kind]);
    b.style.cssText = `--i:${i};--k:${color(kind)}`;
    tray.append(b);
    return b;
});

// --- one post or reply: what it shows, and what it's told ---
const states = new WeakMap();
const stateOf = (form) => {
    if (!states.has(form)) states.set(form, { ...JSON.parse(form.dataset.fwReact), asked: 0 });
    return states.get(form);
};
const wordsOf = (form) => document.querySelector(`[data-fw-words="${form.id.slice(3)}"]`);
const chip = (form, kind) => form.querySelector(`.fw-rx-chip[value="${kind}"]`);
const opener = (form) => form.querySelector('.fw-rx-btn');

function draw(form, landing) {
    const s = stateOf(form);
    const had = form.contains(document.activeElement) ? document.activeElement : null;
    const back = had && (had.classList.contains('fw-rx-chip') ? had.value : 'btn');
    form.querySelectorAll('.fw-rx-chip').forEach((c) => c.remove());
    Object.keys(s.n).filter((k) => s.n[k] > 0).sort((a, b) => s.n[b] - s.n[a]).forEach((k) => {
        const c = make('button', `fw-rx-chip${s.b[k] > 0 ? ' is-big' : ''}${k === landing ? ' is-landing' : ''}`, `${art(k)}<span>${num(s.n[k])}</span>`);
        c.name = 'kind';
        c.value = k;
        c.style.setProperty('--k', color(k));
        c.setAttribute('aria-pressed', String(k === s.mine));
        c.setAttribute('aria-label', say(cfg.t.count, { name: cfg.names[k], count: num(s.n[k]) }));
        form.append(c);
    });
    const btn = opener(form);
    btn._plain ??= btn.querySelector(':scope > svg')?.outerHTML;
    btn._plain ??= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="13" r="8"/><path d="M8 15.2c1.6 2 4.4 2 6 0M8.4 10.8v.1M13.6 10.8v.1M19.5 2.5v5M17 5h5"/></svg>';
    btn.innerHTML = s.mine ? `${art(s.mine)}<span>${cfg.names[s.mine]}</span>` : `${btn._plain}<span>${cfg.t.react}</span>`;
    btn.value = s.mine || cfg.usual;
    btn.setAttribute('aria-label', s.mine ? say(cfg.t.change, { name: cfg.names[s.mine] }) : cfg.t.react);
    if (back) (back === 'btn' ? btn : chip(form, back) || btn).focus({ preventScroll: true });
}

/** The page changes at once; the server's answer settles it, and a refusal puts it back. */
async function tell(form, change, optimistic) {
    const s = stateOf(form);
    const before = structuredClone({ n: s.n, b: s.b, w: s.w, mine: s.mine, big: s.big });
    optimistic?.(s);
    const asked = ++s.asked;
    known.clear();
    const data = new FormData();
    data.set('_token', form.querySelector('[name="_token"]').value);
    Object.entries(change).forEach(([k, v]) => data.set(k, v));
    let bad = null;
    try {
        const res = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const answer = await res.json().catch(() => ({}));
        if (res.status === 401) { location.href = answer.login; return; }
        if (asked !== s.asked) return; // they've changed their mind since: the later answer counts
        if (res.ok) {
            const { message, ...now } = answer;
            const differs = ['n', 'b', 'mine'].some((k) => JSON.stringify(now[k]) !== JSON.stringify(s[k]));
            Object.assign(s, now);
            s.n = { ...now.n }; // PHP sends an empty list where there are none
            s.b = { ...now.b };
            if (differs) draw(form);
            mark(form);
            if (message) tellThem(message);
            return;
        }
        bad = (res.status === 403 || res.status === 422) && answer.message ? answer.message : cfg.t.failed;
    } catch {
        bad = cfg.t.failed;
    }
    if (asked !== s.asked) return;
    Object.assign(s, before);
    draw(form);
    mark(form);
    tellThem(bad);
}
let noteTimer = 0;
function tellThem(text) {
    note.textContent = text;
    note.classList.add('is-on');
    clearTimeout(noteTimer);
    noteTimer = setTimeout(() => note.classList.remove('is-on'), 4500);
}

const less = (of, k) => { if (k && of[k]) { of[k]--; if (of[k] < 1) delete of[k]; } };
const more = (of, k) => { of[k] = (of[k] || 0) + 1; };
const take = (s) => { less(s.n, s.mine); if (s.big) less(s.b, s.mine); s.mine = null; s.big = false; };

// --- the tray ---
let form = null; // whose it is while it's open
let range = null; // the selected words it's about: { words, nth, spot, rect }
let hot = -1;
let full = false;
let press = null; // { x, y, open, was }: a finger or button held down
let used = false; // the pointer has been in the tray, so leaving it closes it
let bigLeft = null; // today's big one: asked once, when someone starts holding
let shut = 0;
let held = 0;
let last = 0;
let touch = matchMedia('(hover: none)').matches;
let openedAt = 0;
let size = 54;
const isOpen = () => tray.classList.contains('is-open');
const centre = (i) => tray.offsetLeft + items[i].offsetLeft + items[i].offsetWidth / 2;

function open(next, words = null) {
    clearTimeout(shut);
    hideWho();
    if (form && form !== next) opener(form).setAttribute('aria-expanded', 'false');
    form = next;
    range = words;
    used = false;
    lively(form);
    const wide = document.documentElement.clientWidth;
    const small = wide < 640;
    size = Math.min(small ? 42 : 54, Math.floor((wide - 40 - 2 * (items.length - 1)) / items.length));
    tray.style.setProperty('--rx', `${size}px`);
    tray.classList.toggle('is-tight', small);
    const s = stateOf(form);
    const mine = words ? s.w.find((w) => w.spot === words.spot)?.mine : s.mine;
    items.forEach((b) => { const on = b.dataset.k === mine; b.classList.toggle('is-mine', on); b.setAttribute('aria-checked', String(on)); });
    const from = words ? words.rect : opener(form).getBoundingClientRect();
    const w = tray.offsetWidth;
    const h = tray.offsetHeight;
    const start = words ? from.left + from.width / 2 - w / 2 : rtl() ? from.right - w + 16 : from.left - 16;
    const left = small ? (wide - w) / 2 : Math.max(12, Math.min(start, wide - w - 12));
    // Above it, unless the grown character and its name wouldn't fit there; under selected words on a phone, whose own menu is above.
    const below = (words && touch) || from.top - h - 14 - size * 1.3 < 0;
    tray.style.left = `${left}px`;
    tray.style.top = `${below ? from.bottom + (words && touch ? 46 : 12) + (words ? 0 : size * .9) : from.top - h - 12}px`;
    tray.style.setProperty('--ox', `${Math.max(20, Math.min(w - 20, from.left + Math.min(from.width / 2, 40) - left))}px`);
    tray.classList.add('is-open');
    if (!words) opener(form).setAttribute('aria-expanded', 'true');
    openedAt = scrollY;
}
function close() {
    clearTimeout(shut);
    tray.classList.remove('is-open');
    heat(-1);
    settle();
    if (form) opener(form)?.setAttribute('aria-expanded', 'false');
    range = null;
    used = false;
    drop();
}
const later = (ms = 420) => { clearTimeout(shut); shut = setTimeout(close, ms); };
const settle = () => items.forEach((b) => { b.style.transform = ''; });

/** The nearest one wakes up: it plays its move, and its name shows over it. */
function heat(i) {
    if (i === hot) return;
    drop();
    items.forEach((b, j) => b.classList.toggle('is-hot', j === i));
    hot = i;
    tray.classList.toggle('is-wide', i >= 0);
    label.classList.toggle('is-on', i >= 0);
    if (i >= 0) name(cfg.names[items[i].dataset.k]);
}
function name(text) {
    label.textContent = text;
    const half = label.offsetWidth / 2 + 8;
    label.style.left = `${Math.max(half, Math.min(document.documentElement.clientWidth - half, centre(hot)))}px`;
    label.style.top = `${tray.offsetTop - size * .62}px`;
}
/** Only the one under the pointer grows; the others step aside for it. */
function swell(x) {
    items.forEach((b, i) => {
        const d = x - centre(i);
        const near = Math.max(0, 1 - Math.abs(d) / (size * 1.15));
        const s = 1 + .72 * near * near * (3 - 2 * near);
        const aside = -Math.max(-1, Math.min(1, d / size)) * size * .36;
        b.style.transform = `translate(${aside.toFixed(1)}px,${(-(s - 1) * size * .22).toFixed(1)}px) scale(${(i === hot && full ? s * 1.18 : s).toFixed(3)})`;
    });
}
let looking = 0;
function eyes(X, Y) {
    if (calm.matches) return;
    cancelAnimationFrame(looking);
    looking = requestAnimationFrame(() => {
        [...tray.querySelectorAll('.ey'), ...(form ? form.querySelectorAll('.ey') : [])].map((e) => [e, e.ownerSVGElement.getBoundingClientRect()]).forEach(([e, r]) => {
            if (!r.width) return;
            const a = X - r.left - r.width / 2;
            const b = Y - r.top - r.height / 2;
            const d = Math.hypot(a, b) || 1;
            const m = Math.min(3.2, d / 18);
            e.style.transform = `translate(${(a / d * m).toFixed(2)}px,${(b / d * m * .8).toFixed(2)}px)`;
        });
    });
}
function near(x, y, slack) {
    const [t, l, w] = [tray.offsetTop, tray.offsetLeft, tray.offsetWidth];
    if (y < t - slack || y > t + tray.offsetHeight + (touch ? slack : 6) || x < l - 16 || x > l + w + 16) return -1;
    let n = 0;
    items.forEach((b, i) => { if (Math.abs(x - centre(i)) < Math.abs(x - centre(n))) n = i; });
    return n;
}
/** Held down: a ring closes around it, and then letting go gives a big one. One a day, and never for a few words. */
function charge(i) {
    drop();
    if (!cfg.big || range) return;
    const b = items[i];
    held = setTimeout(() => {
        if (bigLeft === null) {
            bigLeft = true; // until the answer's here; the server has the last word
            fetch(cfg.bigUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => r.json()).then((d) => { bigLeft = d.left || !cfg.member; }).catch(() => { bigLeft = null; });
        }
        b.classList.add('is-charging');
        held = setTimeout(() => {
            if (bigLeft === false && !stateOf(form).big) { b.classList.remove('is-charging'); name(cfg.t.bigGone); return; }
            full = true;
            b.classList.add('is-full');
            name(say(cfg.t.letGo, { name: rtl() ? cfg.names[b.dataset.k] : cfg.names[b.dataset.k].toLocaleLowerCase() }));
            navigator.vibrate?.(18);
            swell(centre(i));
        }, 750);
    }, 180);
}
function drop() {
    clearTimeout(held);
    full = false;
    items.forEach((b) => b.classList.remove('is-charging', 'is-full'));
}

// --- jumping in ---
const spark = (html, css = '') => { const s = make('span', '', html); s.style.cssText = css; fx.append(s); return s; };
function burst(x, y, kind, huge, target) {
    if (calm.matches) return;
    const c = color(kind);
    const wave = spark('', `width:20px;height:20px;border-radius:50%;box-shadow:0 0 0 3px ${c}`);
    wave.animate([{ transform: `translate(${x - 10}px,${y - 10}px) scale(.4)`, opacity: .9 }, { transform: `translate(${x - 10}px,${y - 10}px) scale(${huge ? 26 : 6})`, opacity: 0 }], { duration: huge ? 760 : 460, easing: 'ease-out' }).onfinish = () => wave.remove();
    const n = huge ? 46 : 15;
    for (let i = 0; i < n; i++) {
        const face = i % 3 === 0;
        const s = face ? (huge ? 22 + Math.random() * 34 : 17 + Math.random() * 9) : 5 + Math.random() * (huge ? 9 : 5);
        const a = Math.PI * 2 * i / n + Math.random() * .5;
        const r = (huge ? 150 : 52) * (.5 + Math.random() * (huge ? 1.7 : .9));
        const dx = Math.cos(a) * r;
        const dy = Math.sin(a) * r - (huge ? 70 : 26);
        const turn = dx > 0 ? 1 : -1;
        const p = spark(face ? art(kind, s) : '', face ? '' : `width:${s}px;height:${s}px;border-radius:${i % 2 ? '50%' : '2px'};background:${i % 4 === 1 ? '#ffd43a' : c}`);
        p.animate([
            { transform: `translate(${x - s / 2}px,${y - s / 2}px) scale(.2)`, opacity: 1 },
            { transform: `translate(${x - s / 2 + dx}px,${y - s / 2 + dy}px) scale(1) rotate(${70 * turn}deg)`, opacity: 1, offset: .55, easing: 'ease-in' },
            { transform: `translate(${x - s / 2 + dx * 1.15}px,${y - s / 2 + dy + (huge ? 170 : 58)}px) scale(.5) rotate(${170 * turn}deg)`, opacity: 0 },
        ], { duration: (huge ? 1500 : 850) * (.8 + Math.random() * .4), easing: 'cubic-bezier(.1,.8,.4,1)' }).onfinish = () => p.remove();
    }
    if (huge) target?.closest('article, [id^="r"]:not(form)')?.animate([{ transform: 'none' }, { transform: 'translate(-5px,3px) rotate(-.3deg)' }, { transform: 'translate(5px,-2px) rotate(.3deg)' }, { transform: 'translate(-3px,1px)' }, { transform: 'none' }], { duration: 380 });
}
function fly(kind, [x, y], to, huge, done) {
    if (calm.matches || !to) { done(); return; }
    const s = huge ? 120 : size * 1.5;
    const h = s / 2;
    const [a, b] = mid(to);
    const m = (x + a) / 2;
    const top = Math.max(h * (huge ? 1.9 : 1.12), Math.min(y, b) - (huge ? 150 : 64));
    const f = spark(art(kind, s));
    f.className = 'is-hot';
    f.animate([
        { transform: `translate(${x - h}px,${y - h}px) scale(${huge ? .8 : 1})` },
        { transform: `translate(${m - h}px,${top - h}px) scale(${huge ? 1.9 : 1.12}) rotate(${a < x ? -16 : 16}deg)`, offset: .5, easing: 'ease-in' },
        { transform: `translate(${a - h}px,${b - h}px) scale(${30 / s})` },
    ], { duration: huge ? 880 : 500, easing: 'ease-out' }).onfinish = () => { f.remove(); done(); };
}
function pick(i, huge) {
    const kind = items[i].dataset.k;
    const from = mid(items[i]);
    const to = form;
    if (range) { const r = range; close(); react(to, r, kind, from); return; }
    const s = stateOf(to);
    if (s.mine === kind && !huge) { close(); undo(to); return; }
    close();
    give(to, kind, huge, (c, land) => { c.style.opacity = '.25'; fly(kind, from, c, huge, () => { c.style.opacity = ''; land(); }); });
}
function undo(to) {
    if (stateOf(to).big) bigLeft = null;
    tell(to, { kind: '' }, (s) => { take(s); draw(to); });
}
function give(to, kind, huge, travel) {
    tell(to, { kind, big: huge ? 1 : 0 }, (s) => {
        if (s.big) bigLeft = null;
        take(s);
        s.mine = kind;
        s.big = huge;
        more(s.n, kind);
        if (huge) { more(s.b, kind); bigLeft = false; }
        draw(to);
        travel(chip(to, kind), () => {
            const c = chip(to, kind); // the answer may have drawn it again
            if (!c) return;
            c.style.opacity = '';
            c.classList.add('is-landing');
            burst(...mid(c), kind, huge, c);
        });
    });
}
/** The drawings in a post's own counts come to life (they start as plain pictures). */
function lively(of) {
    if (of.dataset.lively) return;
    of.dataset.lively = '1';
    of.querySelectorAll('.fw-rx-chip .fw-rx-art, .fw-rx-btn .fw-rx-art').forEach((a) => {
        const b = a.closest('button');
        a.classList.add(`k-${b.value}`);
        if (DRAWN[b.value]) a.innerHTML = DRAWN[b.value];
    });
}

// --- exact words ---
const GAPS = /[\s\p{Z}\u200b\ufeff]/u;
const LETTER = /[\p{L}\p{N}]/u;
/** The text without gaps and the numbers of the AI helper's sources, and where in the page each letter of it is. */
function textOf(prose) {
    const walk = document.createTreeWalker(prose, NodeFilter.SHOW_TEXT, (n) => (n.parentElement.closest('.fw-rx-spot, .fwh-n') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT));
    let text = '';
    const at = [];
    for (let n = walk.nextNode(); n; n = walk.nextNode()) {
        for (let i = 0; i < n.data.length; i++) if (!GAPS.test(n.data[i])) { text += n.data[i]; at.push([n, i]); }
    }
    return { text, at };
}
/** Where the words are the nth time (counted like PHP does: without overlaps), or -1. */
function find(text, words, nth) {
    let i = text.indexOf(words);
    while (i >= 0 && nth-- > 0) i = text.indexOf(words, i + words.length);
    return i;
}
function mark(of) {
    const prose = wordsOf(of);
    if (!prose) return;
    const s = stateOf(of);
    const now = JSON.stringify(s.w);
    if (prose._marked === now || (prose._marked === undefined && !s.w.length)) return;
    prose._marked = now;
    prose.querySelectorAll('.fw-rx-spot').forEach((n) => n.remove());
    prose.querySelectorAll('.fw-rx-words').forEach((w) => w.replaceWith(...w.childNodes));
    prose.normalize();
    s.w.forEach((w) => {
        const { text, at } = textOf(prose);
        const i = find(text, w.words, w.nth);
        if (i < 0) return;
        const pieces = new Map(); // text node => [first letter, last letter]
        at.slice(i, i + w.words.length).forEach(([n, o]) => { const p = pieces.get(n); if (p) p[1] = o; else pieces.set(n, [o, o]); });
        let end = null;
        pieces.forEach(([a, b], n) => {
            const part = a > 0 ? n.splitText(a) : n;
            if (b + 1 - a < part.data.length) part.splitText(b + 1 - a);
            end = make('span', 'fw-rx-words');
            end.style.setProperty('--k', color(w.kind));
            end.dataset.spot = w.spot;
            part.replaceWith(end);
            end.append(part);
        });
        const b = make('button', 'fw-rx-spot', `${art(w.kind)}<span>${num(w.n)}</span>`);
        b.type = 'button';
        b.dataset.spot = w.spot;
        b.style.setProperty('--k', color(w.kind));
        b.setAttribute('aria-pressed', String(w.mine !== null));
        b.setAttribute('aria-label', say(cfg.t.words, { name: cfg.names[w.kind], count: num(w.n) }));
        b.setAttribute('aria-haspopup', 'menu');
        end.append(b);
    });
}
/** What's selected, if it's words in one post: whole words, and the piece someone already reacted to if it touches one. */
function selected() {
    const sel = getSelection();
    if (!cfg.words || !sel || !sel.rangeCount || sel.isCollapsed) return null;
    const r = sel.getRangeAt(0);
    const prose = (r.commonAncestorContainer.nodeType === 1 ? r.commonAncestorContainer : r.commonAncestorContainer.parentElement)?.closest('[data-fw-words]');
    const of = prose && document.getElementById(`rx-${prose.dataset.fwWords}`);
    if (!of) return null;
    const { text, at } = textOf(prose);
    const probe = document.createRange();
    const inside = at.map(([n, o]) => { probe.setStart(n, o); probe.setEnd(n, o + 1); return r.compareBoundaryPoints(Range.END_TO_START, probe) < 0 && r.compareBoundaryPoints(Range.START_TO_END, probe) > 0; });
    let a = inside.indexOf(true);
    let b = inside.lastIndexOf(true);
    if (a < 0) return null;
    const rect = r.getBoundingClientRect();
    const s = stateOf(of);
    const joins = s.w.find((w) => { const i = find(text, w.words, w.nth); return i >= 0 && i <= b && i + w.words.length > a; });
    if (joins) return { form: of, words: joins.words, nth: joins.nth, spot: joins.spot, rect };
    const joined = (i, j) => at[i] && at[j] && at[i][0] === at[j][0] && Math.abs(at[i][1] - at[j][1]) === 1 && LETTER.test(text[i]) && LETTER.test(text[j]);
    while (joined(a, a - 1)) a--;
    while (joined(b, b + 1)) b++;
    const words = text.slice(a, b + 1);
    if (words.length > 300 || !LETTER.test(words)) return null;
    let nth = 0;
    let i = text.indexOf(words);
    while (i >= 0 && i < a) { i = text.indexOf(words, i + words.length); nth++; }
    return i === a ? { form: of, words, nth, spot: null, rect } : null;
}
function offer() {
    const r = selected();
    if (!r) { if (range && !press && !range.pinned) close(); return; }
    if (range && isOpen() && range.words === r.words && range.nth === r.nth) return;
    open(r.form, r);
}
function react(to, r, kind, from) {
    const old = stateOf(to).w.find((w) => w.words === r.words && w.nth === r.nth);
    const off = old?.mine === kind;
    getSelection().removeAllRanges();
    tell(to, { kind: off ? '' : kind, words: r.words, nth: r.nth }, (s) => {
        const w = old || { words: r.words, nth: r.nth, spot: 'new', kind, n: 0, mine: null };
        s.w = s.w.filter((x) => x !== old);
        const n = w.n + (w.mine === null ? 1 : 0) - (off ? 1 : 0);
        if (n > 0) s.w.push({ ...w, kind: w.n > 1 ? w.kind : off ? w.kind : kind, n, mine: off ? null : kind });
        mark(to);
        if (off) return;
        const spot = [...(wordsOf(to)?.querySelectorAll('.fw-rx-spot') || [])].find((b) => b.dataset.spot === w.spot);
        if (spot) fly(kind, from, spot, false, () => burst(...mid(spot.isConnected ? spot : opener(to)), kind, false));
    });
}

// --- who it was ---
const written = (at, options) => new Intl.DateTimeFormat(document.documentElement.lang || undefined, options).format(at);
/** When: "2h", then "Dec 20"; all of it on pointing at it, and for screen readers. */
function when({ at, ago }) {
    const day = new Date(at);
    const full = written(day, { dateStyle: 'long', timeStyle: 'short' });
    const el = make('time', '', '<span aria-hidden="true"></span><span class="fw-hp"></span>');
    el.dateTime = at;
    el.title = full;
    el.firstChild.textContent = ago ?? written(day, { month: 'short', day: 'numeric', ...(day.getFullYear() === new Date().getFullYear() ? {} : { year: 'numeric' }) });
    el.lastChild.textContent = full;
    return el;
}
const known = new Map();
let whoTimer = 0;
let whoFor = null;
function hideWho() {
    clearTimeout(whoTimer);
    who.classList.remove('is-on');
    whoFor?.classList.remove('is-hot');
    whoFor = null;
}
async function showWho(b, all = false) {
    const spot = b.classList.contains('fw-rx-spot') ? b.dataset.spot : '';
    const of = spot ? document.getElementById(`rx-${b.closest('[data-fw-words]').dataset.fwWords}`) : b.form;
    const kind = spot ? '' : b.value;
    const key = `${of.action}?kind=${kind}&spot=${spot}${all ? '&all=1' : ''}`;
    if (whoFor !== b) { hideWho(); whoFor = b; }
    b.classList.add('is-hot');
    try {
        if (!known.has(key)) known.set(key, await fetch(key, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then((r) => { if (!r.ok) throw new Error(String(r.status)); return r.json(); }));
    } catch { return; }
    if (whoFor !== b || !b.isConnected || isOpen()) return;
    const { people, more: rest } = known.get(key);
    if (!people.length) return;
    who.replaceChildren();
    const h = make('h3', '');
    h.textContent = cfg.names[spot ? stateOf(of).w.find((w) => w.spot === spot)?.kind : kind] || '';
    const ul = make('ul', '');
    people.forEach((p) => {
        const li = make('li', '', p.html); // our own avatar partial
        const n = document.createElement(p.url ? 'a' : 'span');
        if (p.url) n.href = p.url;
        n.textContent = p.name;
        n.dir = 'auto'; // a long one is cut at its own end
        li.append(n);
        if (p.big) { const t = make('span', 'fw-rx-bigtag'); t.textContent = cfg.t.big; li.append(t); }
        if (p.at) li.append(when(p));
        ul.append(li);
    });
    who.style.setProperty('--k', color(kind));
    who.append(h, ul);
    if (rest > 0) {
        const m = document.createElement(all ? 'span' : 'button');
        m.textContent = say(rest === 1 ? cfg.t.moreOne : cfg.t.more, { count: num(rest) });
        if (!all) { m.type = 'button'; m.addEventListener('click', () => showWho(b, true)); }
        who.append(m);
    }
    const r = b.getBoundingClientRect();
    const wide = document.documentElement.clientWidth;
    who.style.left = `${Math.max(12, Math.min(rtl() ? r.right - 176 : r.left - 28, wide - 236 - 12))}px`;
    who.style.top = `${r.top - who.offsetHeight - 10 > 8 ? r.top - who.offsetHeight - 10 : r.bottom + 10}px`;
    who.classList.add('is-on');
}
const countOf = (t) => (t instanceof Element ? t.closest('.fw-rx-chip, .fw-rx-spot') : null);
const btnOf = (t) => (t instanceof Element ? t.closest('.fw-rx-btn') : null);
const inTray = (t) => t instanceof Element && tray.contains(t);

// --- hands ---
function over(e) {
    if (e.pointerType === 'touch') return;
    const b = btnOf(e.target);
    if (b && !b.contains(e.relatedTarget) && !press) {
        clearTimeout(shut);
        lively(b.form);
        if (!isOpen() || form !== b.form || range) shut = setTimeout(() => { open(b.form); }, isOpen() ? 200 : 110);
        return;
    }
    const c = countOf(e.target);
    if (c && c !== whoFor && !isOpen()) {
        if (c.form) lively(c.form);
        clearTimeout(whoTimer);
        c.classList.add('is-hot');
        whoTimer = setTimeout(() => showWho(c), 140);
    } else if (who.contains(e.target)) {
        clearTimeout(whoTimer);
    }
}
function out(e) {
    if (e.pointerType === 'touch') return;
    const b = btnOf(e.target);
    if (b && !b.contains(e.relatedTarget)) { clearTimeout(shut); if (isOpen() && !range && !press) later(); }
    const c = countOf(e.target);
    if ((c && !c.contains(e.relatedTarget)) || (who.contains(e.target) && !who.contains(e.relatedTarget))) {
        if (c && c !== whoFor) c.classList.remove('is-hot');
        clearTimeout(whoTimer);
        whoTimer = setTimeout(hideWho, 180);
    }
}
function down(e) {
    touch = e.pointerType === 'touch';
    if (e.button) return;
    const b = btnOf(e.target);
    if (b && touch) {
        press = { x: e.clientX, y: e.clientY, open: false, was: isOpen() && form === b.form && !range, form: b.form };
        press.timer = setTimeout(() => { if (press && !press.open) { press.open = true; open(press.form); } }, 170);
        return;
    }
    if (inTray(e.target)) {
        e.preventDefault(); // the selected words stay selected
        const n = near(e.clientX, e.clientY, 34);
        if (n < 0) return;
        press = { x: e.clientX, y: e.clientY, open: true };
        heat(n);
        swell(e.clientX);
        charge(n);
        return;
    }
    const c = countOf(e.target);
    if (c && touch) {
        clearTimeout(whoTimer);
        press = { x: e.clientX, y: e.clientY, count: c };
        press.timer = setTimeout(() => { if (press?.count === c) { press.shown = true; if (c.form) lively(c.form); if (isOpen()) close(); showWho(c); } }, 350);
        return;
    }
    if (!b && isOpen()) close();
    if (!who.contains(e.target)) hideWho();
}
function move(e) {
    if (isOpen()) eyes(e.clientX, e.clientY);
    if (press && Math.hypot(e.clientX - press.x, e.clientY - press.y) > 8) {
        press.slid = true;
        if (press.count) { clearTimeout(press.timer); if (!press.shown) press = null; return; }
        if (!press.open) { clearTimeout(press.timer); press.open = true; open(press.form); eyes(e.clientX, e.clientY); }
    }
    if (!isOpen() || (e.pointerType === 'touch' && !press)) return;
    const n = near(e.clientX, e.clientY, touch ? 70 : 34);
    if (n >= 0 && !(btnOf(e.target) && !press)) {
        used = true;
        clearTimeout(shut);
        const was = hot;
        heat(n);
        swell(e.clientX);
        if (press && n !== was) charge(n);
    } else if (press) {
        heat(-1);
        settle();
    } else if (!btnOf(e.target) && used) {
        heat(-1);
        settle();
        if (!range) { used = false; later(); }
    }
}
function lift(e) {
    if (!press) return;
    const slid = Math.hypot(e.clientX - press.x, e.clientY - press.y) > 8 || press.slid;
    if (press.open && press.form && !slid) { // a slow tap on React: it's open now, and stays open
        press = null;
        last = Date.now();
        return;
    }
    if (press.open && slid) { // where the finger really left the glass: a slow phone may be a move behind
        const n = near(e.clientX, e.clientY, touch ? 70 : 34);
        if (n !== hot) { heat(n); full = false; }
    }
    const p = press;
    press = null;
    clearTimeout(p.timer);
    if (p.count) { if (p.shown) last = Date.now(); return; }
    last = Date.now();
    if (!p.open) { if (p.was) close(); else open(p.form); return; }
    if (hot >= 0) pick(hot, full); else close();
    drop();
}
function click(e) {
    const item = inTray(e.target) ? e.target.closest('.fw-rx-pick') : null;
    const b = btnOf(e.target);
    const c = countOf(e.target);
    if (!item && !b && !c) return;
    e.preventDefault();
    if (Date.now() - last < 600) return; // the press already did it
    if (item) { pick(items.indexOf(item), false); return; }
    if (b) {
        if (e.detail === 0) { open(b.form); focusOn(Math.max(0, items.findIndex((x) => x.classList.contains('is-mine')))); return; }
        if (touch) { if (isOpen()) close(); else open(b.form); return; }
        const s = stateOf(b.form); // a plain click: your usual, or take back the one you gave
        lively(b.form);
        if (s.mine) { close(); undo(b.form); return; }
        const i = cfg.set.indexOf(cfg.usual);
        if (!isOpen() || form !== b.form) open(b.form);
        pick(i, false);
        return;
    }
    if (c.classList.contains('fw-rx-spot')) {
        if (!cfg.words) return;
        const of = document.getElementById(`rx-${c.closest('[data-fw-words]').dataset.fwWords}`);
        const w = stateOf(of).w.find((x) => x.spot === c.dataset.spot);
        open(of, { ...w, rect: c.getBoundingClientRect(), pinned: true });
        if (e.detail === 0) focusOn(0);
        return;
    }
    hideWho();
    const of = c.form;
    lively(of);
    if (stateOf(of).mine === c.value) undo(of);
    else give(of, c.value, false, (_, land) => land());
}
function focusOn(i) {
    items[i].focus();
    heat(i);
    swell(centre(i));
}
let keyed = -1;
function keys(e) {
    if (e.key === 'Escape' && (isOpen() || whoFor)) {
        const back = isOpen() && inTray(document.activeElement) ? form : null;
        close();
        hideWho();
        if (back) opener(back).focus();
        return;
    }
    if (!inTray(e.target)) return;
    const i = items.indexOf(document.activeElement);
    const step = { ArrowRight: rtl() ? -1 : 1, ArrowLeft: rtl() ? 1 : -1 }[e.key];
    if (step) { keyed = -1; drop(); e.preventDefault(); focusOn((i + step + items.length) % items.length); }
    if (e.key === 'Home' || e.key === 'End') { e.preventDefault(); focusOn(e.key === 'Home' ? 0 : items.length - 1); }
    if (e.key === 'Tab') { const back = form; close(); opener(back).focus(); e.preventDefault(); }
    if ((e.key === 'Enter' || e.key === ' ') && i >= 0 && !e.repeat) {
        e.preventDefault();
        keyed = i; // let go to give it; held, the ring closes and it's a big one
        charge(i);
    }
}
function keyup(e) {
    if ((e.key !== 'Enter' && e.key !== ' ') || keyed < 0) return;
    const i = keyed;
    keyed = -1;
    if (!isOpen() || items[i] !== document.activeElement) { drop(); return; }
    e.preventDefault();
    const back = form;
    last = Date.now();
    pick(i, full);
    drop();
    opener(back).focus();
}
let picking = 0;
document.addEventListener('pointerover', over);
document.addEventListener('pointerout', out);
document.addEventListener('pointerdown', down);
document.addEventListener('pointermove', move, { passive: true });
addEventListener('pointerup', (e) => { lift(e); if (e.pointerType !== 'touch' && !inTray(e.target)) setTimeout(offer, 0); });
addEventListener('pointercancel', () => { if (press) { clearTimeout(press.timer); press = null; close(); } });
document.addEventListener('click', click);
document.addEventListener('keydown', keys);
document.addEventListener('keyup', keyup);
document.addEventListener('focusin', (e) => { const c = countOf(e.target); if (c?.matches(':focus-visible')) showWho(c); else if (!c && whoFor && !who.contains(e.target)) hideWho(); });
document.addEventListener('contextmenu', (e) => { if (touch && (inTray(e.target) || btnOf(e.target) || countOf(e.target))) e.preventDefault(); });
document.addEventListener('selectionchange', () => { clearTimeout(picking); picking = setTimeout(() => { if (touch && !press) offer(); }, 450); });
addEventListener('scroll', () => { if (isOpen() && !press && Math.abs(scrollY - openedAt) > 24) close(); if (whoFor) hideWho(); }, { passive: true });
addEventListener('resize', () => { if (isOpen() && !press) close(); });
window.fwReact = true;

const markAll = () => document.querySelectorAll('.fw-rx').forEach((f) => { if (f.dataset.fwReact.includes('"words"')) mark(f); });
markAll();
new MutationObserver((all) => { if (all.some((m) => [...m.addedNodes].some((n) => n.nodeType === 1 && n.querySelector?.('.fw-rx')))) markAll(); }).observe(document.body, { childList: true, subtree: true });

/** What they did before this file was here: hovered, pressed (and perhaps let go already), or clicked. */
export function wake(e, up) {
    if (e.type === 'pointerover') over(e);
    if (e.type === 'pointerdown' && !up && e.pointerType === 'touch') down(e);
    if (e.type === 'click') { last = 0; click(e); }
}
/** Someone else reacted: the live update says what the counts are now. */
export function follow(of, { n, b }) {
    const s = stateOf(of);
    const same = (x, y) => JSON.stringify(Object.entries(x).sort()) === JSON.stringify(Object.entries(y).sort());
    if (same(s.n, n) && same(s.b, b)) return;
    if (isOpen() && form === of) return; // not under their hands: the next one brings it
    Object.assign(s, { n, b });
    draw(of);
}
