// "Make a resume": what's on it, how it looks, and the PDF. The choices are kept on the server. The name on it, the phone number,
// the address and the email aren't: they're read from their fields here, drawn, and written into the PDF. They're never part
// of `chosen`, the only thing this page sends.
import { draw, resume } from './paper/compose.js';
import { paint } from './paper/canvas.js';
import { bring } from './paper/font.js';
import { toPdf } from './paper/pdf.js';
import * as plain from './paper/plain.js';
import { send } from './send.js';

const box = document.getElementById('fw-rs');
const $ = (selector, from = box) => from.querySelector(selector);
const $$ = (selector, from = box) => [...from.querySelectorAll(selector)];
const { profile, chosen, paper, designs, color, more, person, me, save, t } = JSON.parse($('[data-page]').textContent);
const say = (words, put) => Object.entries(put).reduce((out, [name, value]) => out.replace(`:${name}`, () => value), words);
const about = $('[data-about]');
const fields = $$('[data-reach]');
const reach = () => Object.fromEntries(fields.map((f) => [f.dataset.reach, f.value.trim()]));

/* ---- the designs: Plain is here, others come with their own script (Profiles\ResumeDesigns) */
const drawers = new Map([['plain', plain]]);
const picked = () => (drawers.has(chosen.design) ? chosen.design : 'plain');
const look = () => ({ paper: chosen.paper ?? paper, onePage: chosen.one_page, color: chosen.color ?? color });
const others = Promise.all([...new Set(designs.map((d) => d.script))].map(async (script) => {
    try {
        const { designs: some, fonts } = await import(/* @vite-ignore */ script);
        bring(fonts ?? {});
        for (const { id } of designs.filter((d) => d.script === script)) if (some[id]) drawers.set(id, some[id]);
    } catch { /* Plain is always there, and the others stay out of the list */ }
}));

/* ---- the preview and the PDF: always the same drawing */
let turn = 0;
let shown = null;
let ready = null; // the PDF of what's shown

async function show() {
    const mine = ++turn;
    ready = null;
    const who = reach();
    try {
        const content = resume(profile, chosen, who, t);
        const { sheet, tooMuch, skills, missing } = await draw(drawers.get(picked()), content, look());
        if (mine !== turn) return;
        shown = sheet;
        repaint();
        note('much', tooMuch && t.too_much);
        note('skills', skills !== null && say(t.skills_fit, { count: skills }));
        note('missing', missing.length && say(t.missing, { letters: missing.slice(0, 40).join(' ') }));
        note('failed', '');
        const pages = sheet.pages.length === 1 ? t.page : say(t.pages, { count: sheet.pages.length });
        const bytes = await toPdf(sheet, { title: content.name, author: content.name, language: t.locale });
        if (mine !== turn) return;
        ready = { bytes, name: `${content.name.replace(/[\p{Cc}\p{Cf}\\/:*?"<>|]/gu, ' ').trim().slice(0, 80)} - ${t.file}.pdf` };
        $('[data-size]').textContent = say(t.size, { pages, size: Math.ceil(bytes.length / 1024) });
        clearTimeout(small);
        small = setTimeout(thumbs, 150, content);
    } catch {
        if (mine === turn) note('failed', t.failed);
    }
}

/** The designs to pick from, each with this resume in it. */
let small;
async function thumbs(content) {
    const mine = turn;
    for (const button of $$('[data-design]')) {
        if (!drawers.has(button.dataset.design)) continue;
        try {
            const { sheet } = await draw(drawers.get(button.dataset.design), content, look());
            if (mine !== turn) return;
            paint($('canvas', button), sheet, 0, 200 / (sheet.width * sheet.scale));
        } catch { /* its name still says which it is */ }
    }
}

function note(kind, words) {
    const line = $(`[data-note="${kind}"]`);
    line.hidden = !words;
    if (line.textContent !== (words || '')) line.textContent = words || '';
}

function repaint() {
    if (!shown) return;
    const pages = $('[data-pages]');
    const count = shown.pages.length;
    while (pages.children.length > count) pages.lastChild.remove();
    while (pages.children.length < count) pages.append(document.createElement('canvas'));
    const sharp = count > 6 ? 1 : Math.min(2, devicePixelRatio || 1); // a phone has only so much room for pictures
    [...pages.children].forEach((canvas, i) => {
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', say(t.page_of, { page: i + 1, count }));
        paint(canvas, shown, i, (pages.clientWidth * sharp) / (shown.width * shown.scale));
    });
}

let wide = 0;
new ResizeObserver(([{ contentRect: { width } }]) => {
    if (Math.abs(width - wide) < 1) return;
    wide = width;
    repaint();
}).observe($('[data-pages]'));

let soon;
const later = () => {
    cancelAnimationFrame(soon);
    soon = requestAnimationFrame(show);
};

$('[data-download]').addEventListener('click', async () => {
    if (!ready) await show();
    if (!ready) return;
    const link = document.createElement('a');
    // Safari on a phone would open a PDF in place of this page, and without its name. What it doesn't know, it saves.
    const type = navigator.vendor?.startsWith('Apple') ? 'application/octet-stream' : 'application/pdf';
    link.href = URL.createObjectURL(new Blob([ready.bytes], { type }));
    link.download = ready.name;
    link.click();
    fix();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
});

/** Whoever has this resume can check the certificates on it: from now on the names on those stay as they are. */
const open = () => (chosen.off.includes('certificates') ? [] : profile.earned.filter((c) => c.lock && !chosen.without_earned.includes(c.no)));
function fix() {
    const these = open(); // the ones on this PDF, whatever is ticked by the time it's asked again
    const tell = () => {
        for (const c of these.filter((one) => one.lock)) {
            send(c.lock, {}, { keepalive: true }).then((answer) => {
                if (answer.ok) c.lock = null;
                names();
            }, () => {});
        }
    };
    tell(); // one that doesn't get through stays open, is still spoken of, and goes again with the next download
    setTimeout(tell, 3000); // when a download starts, Safari never hands over the answer: what's open is asked once more
}
function names() {
    const box = $('[data-names]');
    const some = open();
    box.hidden = !some.length;
    $('[data-names-text]').textContent = some.length > 1 ? t.names_fixed : t.name_fixed;
    $('[data-names-fix]').replaceChildren(...some.map((c) => {
        const row = $('[data-name-row]').content.firstElementChild.cloneNode(true);
        $('[data-says]', row).textContent = say(t.name_look, { name: c.name, title: c.title });
        $('a', row).href = c.fix;
        $('button', row).addEventListener('click', () => {
            $(`[data-no="${c.no}"] input`).click();
            $('[data-download]').focus();
        });
        return row;
    }));
    // And right where it's put on.
    for (const row of $$('[data-no]')) $('[data-fixes]', row).textContent = some.some((c) => c.no === row.dataset.no) ? t.name_here : '';
}

/* ---- keeping the choices */
let waiting = null;
let last = Promise.resolve();

function changed() {
    later();
    clearTimeout(waiting);
    waiting = setTimeout(keep, 800);
}

function keep(more) {
    if (waiting === null) return;
    clearTimeout(waiting);
    waiting = null;
    // (No longer than that for one: an answer that Safari drops would hold up every one after it.)
    last = last.then(() => Promise.race([send(save, chosen, more), new Promise((r) => { setTimeout(r, 8000); })])).then((answer) => {
        if (answer) note('kept', answer.ok ? '' : ({ 401: t.signed_out, 419: t.signed_out }[answer.status] ?? t.not_kept));
    }, () => note('kept', t.not_kept));
}
addEventListener('pagehide', () => {
    if (waiting === null) return;
    clearTimeout(waiting);
    waiting = null;
    send(save, chosen, { keepalive: true }).catch(() => {}); // not behind an earlier one: there's no later any more
});

for (const b of $$('[data-paper]')) {
    b.addEventListener('click', () => {
        chosen.paper = b.dataset.paper;
        for (const other of $$('[data-paper]')) other.setAttribute('aria-pressed', String(other === b));
        changed();
    });
}
for (const b of $$('[data-design], [data-color]')) {
    b.addEventListener('click', () => {
        if (b.dataset.design) chosen.design = b.dataset.design;
        else chosen.color = b.dataset.color;
        looks();
        changed();
    });
}
function looks() {
    for (const b of $$('[data-design]')) b.setAttribute('aria-pressed', String(b.dataset.design === picked()));
    for (const b of $$('[data-color]')) b.setAttribute('aria-pressed', String(b.dataset.color === look().color));
    const colors = $('[data-colors]');
    if (colors) colors.hidden = picked() === 'plain'; // it has none
}
$('[data-one]').addEventListener('change', (e) => {
    chosen.one_page = e.target.checked;
    changed();
});
about.addEventListener('input', () => {
    chosen.about = about.value.trim();
    counts();
    changed();
});

/* ---- what's on it, and in which order */
const list = $('[data-parts]');
const has = { about: () => (chosen.about ? 1 : 0), ...Object.fromEntries(['work', 'certificates', 'education', 'skills', 'languages', 'links'].map((k) => [k, () => profile[k].length + (k === 'certificates' ? profile.earned.length : 0)])) };

function part(kind) {
    const row = $('[data-part-row]').content.firstElementChild.cloneNode(true);
    const name = t.parts[kind];
    row.dataset.kind = kind;
    $('[data-name]', row).textContent = name;
    const on = $('[data-on]', row);
    on.setAttribute('aria-label', name);
    on.checked = !chosen.off.includes(kind);
    on.addEventListener('change', () => {
        chosen.off = on.checked ? chosen.off.filter((k) => k !== kind) : [...chosen.off, kind];
        names();
        changed();
    });
    const count = $('[data-count]', row);
    const lines = $('[data-lines]', row);
    const picks = ['work', 'certificates', 'education', 'links'].includes(kind);
    count.disabled = !picks;
    if (picks) {
        if (kind === 'certificates') lines.append(...profile.earned.map(earned));
        if (kind === 'certificates' && more) {
            const only = document.createElement('li');
            only.className = 'fw-rs-more';
            only.textContent = say(t.earned_newest, { count: profile.earned.length });
            lines.append(only);
        }
        lines.append(...profile[kind].map((entry) => line(entry)));
        lines.hidden = !(kind === 'certificates' && profile.earned.length); // the ones earned here are shown off
        count.setAttribute('aria-expanded', String(!lines.hidden));
        count.addEventListener('click', () => {
            lines.hidden = !lines.hidden;
            count.setAttribute('aria-expanded', String(!lines.hidden));
        });
    }
    const grip = $('[data-grip]', row);
    grip.setAttribute('aria-label', say(t.move, { part: name }));
    grip.addEventListener('pointerdown', (e) => drag(e, row));
    grip.addEventListener('click', () => {
        if (row.dataset.dragged) return void delete row.dataset.dragged;
        const moves = $('[data-moves]', row);
        moves.hidden = !moves.hidden;
        grip.setAttribute('aria-expanded', String(!moves.hidden));
    });
    grip.addEventListener('keydown', (e) => {
        if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
        e.preventDefault();
        move(row, e.key === 'ArrowUp' ? -1 : 1);
    });
    for (const b of $$('[data-move]', row)) b.addEventListener('click', () => move(row, Number(b.dataset.move)));
    return row;
}

function line({ id, title, org, when, url }) {
    const row = $('[data-line-row]').content.firstElementChild.cloneNode(true);
    const on = $('input', row);
    on.checked = !chosen.without.includes(id);
    on.addEventListener('change', () => {
        chosen.without = on.checked ? chosen.without.filter((n) => n !== id) : [...chosen.without, id];
        counts();
        changed();
    });
    $('b', row).textContent = title;
    $('small', row).textContent = org || when ? [org, when].filter(Boolean).join(' · ') : (url ?? '');
    return row;
}

/** One earned here: with its seal. */
function earned({ no, title, url }) {
    const row = $('[data-earned-row]').content.firstElementChild.cloneNode(true);
    row.dataset.no = no;
    const on = $('input', row);
    on.checked = !chosen.without_earned.includes(no);
    on.addEventListener('change', () => {
        chosen.without_earned = on.checked ? chosen.without_earned.filter((n) => n !== no) : [...chosen.without_earned, no];
        counts();
        names();
        changed();
    });
    $('b', row).textContent = title;
    $('small', row).textContent = url ? t.earned_check : t.earned;
    return row;
}

function counts() {
    for (const row of list.children) {
        const { kind } = row.dataset;
        const all = has[kind]();
        row.hidden = !all && kind !== 'about';
        const some = $('[data-lines]', row).children.length ? profile[kind].filter((e) => !chosen.without.includes(e.id)).length + (kind === 'certificates' ? profile.earned.filter((c) => !chosen.without_earned.includes(c.no)).length : 0) : null;
        const count = $('[data-count]', row);
        $('span', count).textContent = kind === 'about' ? (all ? t.few_words : t.nothing_yet) : some === null ? String(all) : say(t.some_of, { some, all });
        count.setAttribute('aria-label', `${t.parts[kind]}: ${count.textContent.trim()}`);
    }
}

const seen = () => [...list.children].filter((r) => !r.hidden);

function ordered() {
    chosen.order = [...list.children].map((r) => r.dataset.kind);
    changed();
}

function move(row, by) {
    const rows = seen();
    const at = rows.indexOf(row);
    const other = rows[at + by];
    if (!other) return;
    if (by < 0) row.after(other); // the others change places around it, so it keeps its cursor
    else row.before(other);
    $('[data-moved]').textContent = say(t.moved, { part: t.parts[row.dataset.kind], place: at + by + 1, count: rows.length });
    ordered();
}

function drag(start, row) {
    if (start.button !== 0) return;
    let moved = false;
    let y = start.clientY;
    delete row.dataset.dragged;
    const over = (e) => {
        if (e.pointerId !== start.pointerId || (!moved && Math.abs(e.clientY - start.clientY) < 5)) return;
        if (!moved) requestAnimationFrame(along);
        moved = true;
        y = e.clientY;
        row.classList.add('is-moving');
        place();
    };
    /** Held near the edge of the window, the page comes along: the list can be longer than it. */
    const along = () => {
        if (!row.classList.contains('is-moving')) return;
        const by = y < 90 ? -9 : y > innerHeight - 70 ? 9 : 0;
        if (by) {
            scrollBy(0, by);
            place();
        }
        requestAnimationFrame(along);
    };
    const place = () => {
        const rows = seen();
        const at = rows.indexOf(row);
        const middle = (r) => { const { top, height } = r.getBoundingClientRect(); return top + height / 2; };
        if (rows[at - 1] && y < middle(rows[at - 1])) row.after(rows[at - 1]);
        else if (rows[at + 1] && y > middle(rows[at + 1])) row.before(rows[at + 1]);
    };
    const end = (e) => {
        if (e.pointerId !== start.pointerId) return;
        removeEventListener('pointermove', over);
        removeEventListener('pointerup', end);
        removeEventListener('pointercancel', end);
        row.classList.remove('is-moving');
        if (!moved) return;
        row.dataset.dragged = '1'; // the click that follows isn't one
        setTimeout(() => delete row.dataset.dragged);
        ordered();
    };
    addEventListener('pointermove', over);
    addEventListener('pointerup', end);
    addEventListener('pointercancel', end);
}

/* ---- how to reach them: here, and on this device only if they say so. app.js forgets it when somebody signs out */
const KEY = `fw-reach:${me}`;
const remember = $('[data-remember]');

function remembered() {
    try {
        for (const k of Object.keys(localStorage)) if (k.startsWith('fw-reach:') && k !== KEY) localStorage.removeItem(k); // somebody else's
        return JSON.parse(localStorage.getItem(KEY));
    } catch {
        return null;
    }
}
function store() {
    try {
        if (remember.checked) localStorage.setItem(KEY, JSON.stringify(reach()));
        else localStorage.removeItem(KEY);
    } catch {
        remember.checked = false; // no room, or a private window
    }
}
function forget() {
    remember.checked = false;
    for (const f of fields) f.value = '';
    ready = shown = null;
    turn++;
    clearTimeout(small);
    $('[data-pages]').replaceChildren();
    for (const canvas of $$('[data-design] canvas')) canvas.width = canvas.width; // empties it
}

const before = remembered();
remember.checked = before !== null;
for (const f of fields) {
    f.value = (before ?? person)[f.dataset.reach] ?? '';
    f.addEventListener('input', () => {
        if (remember.checked) store();
        later();
    });
}
remember.addEventListener('change', store);
// Signed out, here or in another tab: nothing of it stays, not even for the Back button.
addEventListener('storage', (e) => {
    if (e.key === 'fw-signed-out' || e.key === null || (e.key === KEY && e.newValue === null && remember.checked)) forget();
});
document.addEventListener('submit', (e) => { if (e.target instanceof HTMLFormElement && /\/logout$/.test(new URL(e.target.action, location.href).pathname)) forget(); });

about.value = chosen.about;
list.append(...chosen.order.map(part));
counts();
names();
looks();
if (!chosen.design || chosen.design === 'plain') show();
others.then(() => {
    for (const b of $$('[data-design]')) b.hidden = !drawers.has(b.dataset.design);
    looks();
    later();
});
