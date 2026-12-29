// "Read my resume": picking a file, looking at what was found in it, and adding what's wanted. What a file says only ever
// gets on the page as text (textContent and values).
import { open } from './open.js';
import { send } from './send.js';

const box = document.getElementById('fw-rs');
const $ = (selector, from = box) => from.querySelector(selector);
const $$ = (selector, from = box) => [...from.querySelectorAll(selector)];
const page = JSON.parse($('[data-page]').textContent);
const { t } = page;
const say = (words, put) => Object.entries(put).reduce((out, [name, value]) => out.replace(`:${name}`, () => value), words);
const clone = (selector) => $(selector).content.cloneNode(true);
const file = $('[data-file]');
const form = $('[data-view="check"]');

/** Every line of the check: {kind, row, there, data}, and the skills: {name, button}. */
let items = [];
let skills = [];
let reading = null;

function show(view) {
    for (const v of $$('[data-view]')) v.hidden = v.dataset.view !== view;
    const heading = $(`[data-view="${view}"] h1`);
    scrollTo({ top: 0 });
    if (heading && !heading.closest('[hidden]')) heading.focus({ preventScroll: true });
}

/* ---- picking and reading */
async function start(what, name) {
    reading?.stop();
    for (const n of $$('[data-name]')) n.textContent = name;
    $('[data-reading]').textContent = say(t.reading, { file: name });
    show('reading');
    const mine = (reading = open(what));
    const found = await mine.found;
    if (reading !== mine) return; // another file, or cancelled
    reading = null;
    box.dispatchEvent(new CustomEvent('fw-resume-read', { detail: found })); // for whoever can do more with it (Pro: ai.js)
    try {
        if (!found.why) return void check(found);
    } catch {
        found.why = 'broken';
    }
    const [title, text] = t.why[found.why] ?? t.why.broken;
    $('[data-why-title]').textContent = title;
    $('[data-why-text]').textContent = text;
    $('[data-why]').hidden = false;
    show('ways');
}
// What somebody else made of it comes back the same way, and nothing of it is ticked.
box.addEventListener('fw-resume-found', ({ detail }) => check(detail));
box.addEventListener('fw-resume-show', ({ detail }) => show(detail));
// A name can hold signs that turn it around: "gnp.exe" would read "exe.png".
const plain = (name) => name.replace(/[\p{Cc}\p{Cf}]/gu, '').slice(0, 120);
const take = (f) => f && start(f, plain(f.name));

file.addEventListener('change', () => {
    take(file.files[0]);
    file.value = '';
});
$('[data-paste]').addEventListener('submit', (e) => {
    e.preventDefault();
    const text = $('textarea', e.target).value;
    if (text.trim()) start(text, t.pasted);
});
// A file that misses the box would open in this tab instead.
for (const type of ['dragover', 'drop']) addEventListener(type, (e) => { if (e.dataTransfer?.types.includes('Files')) e.preventDefault(); });
const drop = $('[data-drop]');
drop.addEventListener('dragover', () => drop.classList.add('is-over'));
drop.addEventListener('dragleave', (e) => { if (!drop.contains(e.relatedTarget)) drop.classList.remove('is-over'); });
drop.addEventListener('drop', (e) => {
    drop.classList.remove('is-over');
    take(e.dataTransfer.files[0]);
});
box.addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.choose !== undefined) file.click();
    if (b.dataset.show) {
        $('[data-why]').hidden = true;
        show(b.dataset.show);
        $('[data-paste] textarea').focus();
    }
    if (b.dataset.cancel !== undefined) {
        reading?.stop();
        reading = null;
        show('pick');
    }
});

/* ---- what was found */
const same = (a, b) => a.toLocaleLowerCase() === b.toLocaleLowerCase();
const within = (a, b) => !a || !b || a.toLocaleLowerCase().includes(b.toLocaleLowerCase()) || b.toLocaleLowerCase().includes(a.toLocaleLowerCase());
const isThere = (kind, d) => page.has.some((h) => h.kind === kind && same(h.title, d.title) && (kind === 'language' || (within(h.org, d.org ?? '') && (!h.from || !d.starts_year || h.from.slice(0, 4) === d.starts_year))));
const month = new Intl.DateTimeFormat(t.locale, { month: 'short', year: 'numeric', timeZone: 'UTC' });
const date = (year, m) => (year && m ? month.format(new Date(Date.UTC(Number(year), Number(m) - 1, 1))) : year);

function when(kind, d) {
    const from = date(d.starts_year, d.starts_month);
    const to = d.current ? (from ? t.present : '') : date(d.ends_year, d.ends_month);
    if (kind === 'certificate') return from;
    if (!from) return to && kind === 'work' ? say(t.until, { date: to }) : to;
    return from === to || !to ? from : `${from} – ${to}`;
}

const split = (name, said) => ({ [`${name}_year`]: said?.slice(0, 4) ?? '', [`${name}_month`]: said?.slice(5, 7) ?? '' });

/** "VOLUNTEERING" is how the file sets its headings, not how people write. */
const written = (part) => (part === part.toLocaleUpperCase(t.locale) ? part.charAt(0) + part.slice(1).toLocaleLowerCase(t.locale) : part);

function check(found) {
    const ai = found.from === 'ai';
    $('[data-error]').hidden = true;
    $('[data-found]').textContent = ai ? t.found_ai : t.found_help;
    for (const line of $$('[data-room]')) line.hidden = true;
    $('[data-skills-help]').textContent = ai ? t.skills_ai : t.skills_help;
    const dated = (e) => ({ title: e.title, org: e.org, location: e.place, ...split('starts', e.from), ...split('ends', e.to), current: e.to === null && !!e.from, description: e.text });
    items = [
        ...found.work.map((e) => ({ kind: 'work', look: !!e.check || !e.title, data: dated(e) })),
        ...found.education.map((e) => ({ kind: 'education', look: !!e.check || !e.title, data: dated(e) })),
        ...found.languages.map((l) => ({ kind: 'language', look: !l.level || !!l.guess, said: l.guess, data: { title: l.title, cefr: l.level ?? '' } })),
        ...found.certs.map((c) => ({ kind: 'certificate', data: { title: c.title, org: c.org, ...split('starts', c.from), url: c.url } })),
    ];
    for (const list of $$('[data-items]')) list.replaceChildren();
    for (const item of items) {
        if (ai) item.look = true;
        row(item);
        if (ai) $('input', item.row).checked = false;
    }
    skills = found.skills.filter((name) => page.listed === null || page.listed.some((l) => same(l, name)) || page.skills.some((s) => same(s, name))).map(skill);
    const unlisted = found.skills.filter((name) => !skills.some((s) => s.name === name));
    $('[data-unlisted]').hidden = !unlisted.length;
    $('[data-unlisted]').textContent = say(t.not_listed, { skills: unlisted.join(', ') });

    const [jobs, schools, tongues, papers] = ['work', 'education', 'language', 'certificate'].map((k) => items.filter((i) => i.kind === k).length);
    const ring = (n, one, many) => {
        const li = document.createElement('li');
        const b = document.createElement('b');
        b.textContent = n;
        li.append(b, n === 1 ? one : many);
        return li;
    };
    $('[data-rings]').replaceChildren(ring(jobs, t.job, t.jobs), ring(schools, t.school, t.schools), ring(found.skills.length, t.skill, t.skills), ring(tongues, t.language, t.languages), ring(papers, t.certificate, t.certificates));

    const left = [...found.left.map((part) => [written(part), /volunt|ehrenamt|bénévol/i.test(part) ? t.left_volunteer : t.left_part]), ...(found.more ? [[t.left_pages, t.left_pages_text]] : []), ...(found.cut ? [[t.left_more, t.left_more_text]] : []), [t.left_reach, t.left_reach_text, 'lock']];
    $('[data-left]').replaceChildren(...left.map(([what, why, sign = 'info']) => {
        const li = document.createElement('li');
        const b = document.createElement('strong');
        b.textContent = what;
        b.dir = 'auto';
        const words = document.createElement('span');
        words.append(b, `. ${why}`);
        li.append(clone(`[data-sign="${sign}"]`), words);
        return li;
    }));
    if (ai) for (const s of skills) s.button.setAttribute('aria-pressed', 'false');
    // What doesn't fit on their profile isn't picked from the start. The first ones are: that's the newest job, and the skill they named first.
    for (const kind of Object.keys(NAMES)) {
        const over = on(kind).slice(room(kind));
        for (const one of over) one.off();
        if (over.length) full(kind);
    }
    count();
    show('check');
}

function row(item) {
    const li = clone('[data-row]').firstElementChild;
    item.row = li;
    item.there = isThere(item.kind, item.data);
    $('.fw-rs-ic', li).append(clone(`[data-ic="${item.kind}"]`));
    $('.fw-rs-ic', li).classList.add(`is-${item.kind}`);
    const tick = $('input', li);
    tick.checked = !item.there;
    tick.addEventListener('change', () => {
        fits(item.kind, () => { tick.checked = false; });
        count();
    });
    for (const b of $$('[data-correct], [data-look]', li)) b.addEventListener('click', () => edit(item));
    draw(item);
    $(`[data-section="${item.kind}"] [data-items]`).append(li);
}

function draw(item) {
    const { row: li, data: d, kind } = item;
    $('h3', li).textContent = d.title || t.no_title;
    const says = kind === 'language' ? (item.said ? say(t.says, { words: item.said }) : t.cefr[d.cefr] ?? '') : [d.org, kind === 'certificate' ? when(kind, d) : d.location].filter(Boolean).join(' · ');
    for (const [name, text] of [['org', says], ['when', kind === 'language' || kind === 'certificate' ? '' : when(kind, d)], ['text', d.description ?? '']]) {
        $(`[data-${name}]`, li).textContent = text;
        $(`[data-${name}]`, li).hidden = !text;
    }
    li.classList.toggle('is-there', item.there);
    $('[data-there]', li).hidden = !item.there;
    $('[data-look]', li).hidden = item.there || !item.look;
    $('[data-look]', li).textContent = kind === 'language' && d.cefr ? say(t.level_right, { level: d.cefr === 'native' ? t.cefr.native : d.cefr }) : t.look;
    $('input', li).setAttribute('aria-label', say(t.take, { title: d.title || t.no_title }));
}

/** The same fields as in the editor, right under the line. */
function edit(item, wrong = '') {
    const area = $('.fw-rs-edit', item.row);
    if (area.hidden) {
        area.replaceChildren(clone(`[data-form="${item.kind}"]`));
        for (const field of $$('[name]', area)) {
            if (field.type === 'checkbox') field.checked = !!item.data[field.name];
            else field.value = item.data[field.name] ?? '';
        }
        const still = $('[name=current]', area);
        const ends = () => $$('[name^=ends_]', area).forEach((f) => { f.disabled = !!still?.checked; });
        still?.addEventListener('change', ends);
        ends();
        $('[data-done]', area).addEventListener('click', () => done(item));
        $('[data-leave]', area).addEventListener('click', () => {
            $('input', item.row).checked = false;
            shut(item);
        });
        area.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return;
            e.preventDefault(); // it would add everything
            done(item);
        });
        area.hidden = false;
        for (const b of $$('.fw-rs-act button', item.row)) b.hidden = true;
    }
    $('[data-wrong]', area).textContent = wrong;
    $('[data-wrong]', area).hidden = !wrong;
    $('[name]', area).focus();
}

function keep(item) {
    const area = $('.fw-rs-edit', item.row);
    if (area.hidden) return;
    for (const field of $$('[name]', area)) item.data[field.name] = field.type === 'checkbox' ? field.checked : field.value.trim();
    item.look = false;
    item.said = '';
    item.there = isThere(item.kind, item.data);
}

function done(item) {
    keep(item);
    $('input', item.row).checked = true;
    fits(item.kind, () => { $('input', item.row).checked = false; });
    shut(item);
}

function shut(item) {
    $('.fw-rs-edit', item.row).hidden = true;
    $('[data-correct]', item.row).hidden = false;
    draw(item);
    count();
    $('[data-correct]', item.row).focus();
}

function skill(name) {
    const li = clone('[data-skill]').firstElementChild;
    const button = $('button', li);
    $('bdi', li).textContent = name;
    if (page.skills.some((s) => same(s, name))) {
        button.disabled = true;
        button.setAttribute('aria-pressed', 'false');
        li.classList.add('is-there');
    }
    button.addEventListener('click', () => {
        button.setAttribute('aria-pressed', String(button.getAttribute('aria-pressed') !== 'true'));
        fits('skills', () => button.setAttribute('aria-pressed', 'false'));
        count();
    });
    $('[data-section="skills"] [data-items]').append(li);
    return { name, button };
}

/* ---- what will happen, said before it does */
const picked = () => items.filter((i) => $('input', i.row).checked);
const pickedSkills = () => skills.filter((s) => s.button.getAttribute('aria-pressed') === 'true');
const list = new Intl.ListFormat(t.locale, { type: 'conjunction' });

/* ---- how much their profile still holds. The server counts again: another window may have added something since */
const NAMES = { work: ['job', 'jobs'], education: ['school', 'schools'], skills: ['skill', 'skills'], language: ['language', 'languages'], certificate: ['certificate', 'certificates'] };
const room = (kind) => Math.max(0, kind === 'skills' ? page.most.skills - page.skills.length : page.most.entries - page.has.filter((h) => h.kind === kind).length);
/** What's picked of a kind, each with the way to leave it out. */
const on = (kind) => (kind === 'skills'
    ? pickedSkills().map(({ button }) => ({ off: () => button.setAttribute('aria-pressed', 'false') }))
    : picked().filter((i) => i.kind === kind).map((i) => ({ off: () => { $('input', i.row).checked = false; } })));

/** One too many isn't taken, and it's said right there. */
function fits(kind, undo) {
    if (on(kind).length <= room(kind)) return;
    undo();
    full(kind);
}
function full(kind) {
    const line = $(`[data-section="${kind}"] [data-room]`);
    const count = room(kind);
    const [one, several] = NAMES[kind].map((n) => t[n]);
    line.textContent = '';
    line.hidden = false;
    line.textContent = count ? say(t.room, { count, things: count === 1 ? one : several }) : say(t.no_room, { max: kind === 'skills' ? page.most.skills : page.most.entries, things: several });
    line.getAnimations?.().forEach((a) => a.cancel());
    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) line.animate?.([{ transform: 'scale(1)' }, { transform: 'scale(1.02)' }, { transform: 'scale(1)' }], 260);
}

function count() {
    const [some, able] = [picked(), pickedSkills()];
    for (const section of $$('[data-section]')) {
        const kind = section.dataset.section;
        const all = kind === 'skills' ? skills.map((s) => s.button.disabled) : items.filter((i) => i.kind === kind).map((i) => i.there);
        section.hidden = !all.length && !(kind === 'skills' && !$('[data-unlisted]').hidden);
        const there = all.filter(Boolean).length;
        $('[data-count]', section).textContent = [all.length - there && say(t.new, { count: all.length - there }), there && say(t.there_count, { count: there })].filter(Boolean).join(', ');
    }
    const n = some.length + able.length;
    $('[data-things]').textContent = n === 0 ? t.nothing_picked : n === 1 ? t.thing : say(t.things, { count: n });
    $('[type=submit]', form).disabled = n === 0;
    const parts = ['work', 'education', 'skills', 'language', 'certificate'].filter((k) => (k === 'skills' ? able.length : some.some((i) => i.kind === k)));
    const by = Map.groupBy ? Map.groupBy(parts, seenBy) : parts.reduce((m, k) => m.set(seenBy(k), [...(m.get(seenBy(k)) ?? []), k]), new Map());
    $('[data-will]').textContent = [...by].map(([who, kinds]) => {
        const words = list.format(kinds.map((k) => t.part[k]));
        return say(t.will[who], { parts: words.charAt(0).toLocaleUpperCase(t.locale) + words.slice(1) });
    }).join(' ');
}
const seenBy = (kind) => $(`[data-section="${kind}"] [data-seen]`).value;
for (const select of $$('[data-seen]')) {
    select.addEventListener('change', () => {
        for (const other of $$(`[data-seen="${select.dataset.seen}"]`)) other.value = select.value; // experience and education are one part
        count();
    });
}

/* ---- adding it */
const stop = (words) => {
    $('[data-error]').textContent = words;
    $('[data-error]').hidden = false;
};
form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const button = $('[type=submit]', form);
    if (button.disabled) return;
    items.forEach(keep);
    const some = picked();
    const first = some.find((i) => !i.data.title || (i.kind === 'language' && !i.data.cefr));
    if (first) {
        stop(t.fix);
        return void edit(first);
    }
    const joined = (d, name) => (d[`${name}_year`] || d[`${name}_month`] ? [d[`${name}_year`], d[`${name}_month`]].filter(Boolean).join('-') : null);
    const entries = some.map(({ kind, data: d }) => ({ kind, title: d.title, org: d.org, location: d.location, starts: joined(d, 'starts'), ends: d.current ? null : joined(d, 'ends'), description: d.description, cefr: d.cefr, url: d.url || null }));
    const sections = new Set(some.map((i) => $('[data-seen]', $(`[data-section="${i.kind}"]`)).dataset.seen));
    if (pickedSkills().length) sections.add('skills');
    const visibility = Object.fromEntries([...sections].map((s) => [s, $(`[data-seen="${s}"]`).value]));
    button.disabled = true;
    button.textContent = t.adding;
    $('[data-error]').hidden = true;
    try {
        const answer = await send(page.add, { entries, skills: pickedSkills().map((s) => s.name), visibility });
        const body = await answer.json().catch(() => ({}));
        if (answer.ok) return void location.assign(body.to);
        if (answer.status === 422) wrong(body.errors ?? {}, some);
        else stop({ 401: t.signed_out, 419: t.signed_out, 429: t.too_often }[answer.status] ?? t.failed);
    } catch {
        stop(t.failed);
    }
    button.disabled = false;
    button.textContent = t.add;
});

/** What the server didn't take, at the line it's about. */
function wrong(errors, some) {
    stop(t.fix);
    let first = null;
    for (const [field, [words]] of Object.entries(errors)) {
        const item = some[Number(field.match(/^entries\.(\d+)\./)?.[1] ?? NaN)];
        if (item) first ??= [item, words];
        else stop(words);
    }
    if (first) edit(...first);
}
