// The menu builder (Admin → Appearance → Menu). The list is arranged here: by dragging, with buttons and with the arrow keys,
// each of them can do all of it. After every change the server keeps the draft and says what it means (Admin\Pages\MenuAdmin).
const root = document.querySelector('[data-fwm]');
const start = JSON.parse(root.dataset.start);
const wire = () => window.Livewire.find(root.dataset.id);

const PATHS = {
    ...start.icons,
    grip: 'M9 5h.01M15 5h.01M9 12h.01M15 12h.01M9 19h.01M15 19h.01', head: 'M6 5v14M18 5v14M6 12h12', line: 'M4 12h16', in: 'M4 5v7a3 3 0 0 0 3 3h12M15 11l4 4-4 4', out: 'M20 12H6M10 7l-5 5 5 5',
    dock: 'M3 5h18v14H3zM3 10h18', undo: 'M8 5L3.5 9.5 8 14M4 9.5h10a6 6 0 0 1 0 12h-3', redo: 'M16 5l4.5 4.5L16 14M20 9.5H10a6 6 0 0 0 0 12h3', trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13', sun: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5L19 19M5 19l1.5-1.5M17.5 6.5L19 5', press: 'M8 5l11 7-11 7z',
};
const ic = (name, size = 18, w = 2.1) => `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${PATHS[name] ?? PATHS.page}"/></svg>`;
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const KIND = { place: ['Your site', '#2b59c3'], page: ['Page', '#7a3ff2'], tag: ['Tag', '#0b7a99'], group: ['Group', '#c0357f'], course: ['Course', '#b8620a'], section: ['Knowledge base', '#b8620a'], ext: ['Extension', '#138a60'], url: ['Address', '#56637a'], heading: ['Heading', '#1c2330'], line: ['Line', '#66708a'] };
const SECTIONS = { place: 'Your site', page: 'Pages you built', tag: 'Tags', group: 'Groups', course: 'Courses', section: 'Knowledge base', ext: 'From extensions' };
const RULED = { tag: 'at the tag', group: 'in the group', page: 'on the page', course: 'in the course', section: 'at the section', ext: 'by the extension' };

// ---- what's being arranged -----------------------------------------------------------------------------------------------
let number = 1;
const SIDES = ['header', 'footer'];
const both = (how) => Object.fromEntries(SIDES.map((w) => [w, how(w)]));
let side = location.hash === '#footer' ? 'footer' : 'header'; // the one that's open
const isFoot = () => side === 'footer';
const S = { header: null, footer: null, sel: null, past: [], future: [], typing: null, shut: new Set(), cards: {}, seen: null, turn: 0 };
for (const k of ['own', 'list', 'out']) Object.defineProperty(S, k, { get: () => S[side][k], set: (v) => { S[side][k] = v; } }); // of the open one
let live = null; // the menus everybody sees
let tab = null; // the picture: who sees it, how wide, light or dark
const numbered = (menus) => both((w) => ({ own: menus[w].own, out: [...menus[w].out], list: menus[w].list.map((e) => ({ ...e, id: number++, kids: (e.kids ?? []).map((k) => ({ ...k, id: number++, kids: [] })) })) }));
const copy = () => JSON.stringify({ header: S.header, footer: S.footer });
const rows = (list) => list.flatMap((it) => [{ it }, ...it.kids.map((k) => ({ it: k, up: it }))]);
const find = (id, list = S.list) => {
    for (const [i, it] of list.entries()) {
        if (it.id === id) return { it, list, i, up: null };
        const k = it.kids.findIndex((x) => x.id === id);
        if (k >= 0) return { it: it.kids[k], list: it.kids, i: k, up: it };
    }
    return null;
};
// A menu from somewhere else gets the numbers of the entries it shares with the live one: then only real differences count.
const key = (e) => [e.to, e.url, e.to === 'heading' ? e.name : ''].join('|');
function adopt(menus) {
    for (const w of SIDES) {
        const pool = live ? rows(live[w].list).map((r) => r.it) : [], used = new Set();
        const take = (it, same) => { if (same) { used.add(same.id); it.id = same.id; } return !same; };
        const left = rows(menus[w].list).filter(({ it }) => take(it, pool.find((x) => !used.has(x.id) && key(x) === key(it))));
        // A heading with another name, or a link with another address, is still the same one: the one with the same links under it, else the first that's left.
        for (const { it } of left) {
            const same = pool.filter((x) => !used.has(x.id) && x.to === it.to);
            take(it, same.find((x) => x.kids.some((k) => it.kids.some((j) => key(j) === key(k)))) ?? same[0]);
        }
    }
    return menus;
}
/** Others take their place. If only the one that isn't open is different now, it opens: nobody undoes something they don't see. */
function bringIn(menus) {
    const was = both((w) => S[w]);
    Object.assign(S, menus);
    const other = SIDES.filter((w) => differ(was[w], S[w]));
    if (other.length && !other.includes(side)) side = other[0];
    S.typing = null;
    if (!find(S.sel)) S.sel = null;
}
const load = (json) => bringIn(adopt(JSON.parse(json))); // it may be from before something went live
function open(answer) {
    const tops = () => SIDES.flatMap((w) => S[w].list.map((e) => [e, w + key(e)]));
    const folded = S.header && tops().filter(([e]) => S.shut.has(e.id)).map(([, k]) => k); // by what they are: the numbers are new
    live = numbered(answer.live);
    Object.assign(S, adopt(numbered(answer.menus)));
    S.shut = new Set(tops().filter(([e, k]) => (folded ? folded.includes(k) : e.kids.length > 4)).map(([e]) => e.id));
    take(answer);
    S.turn = answer.turn;
    S.sel = null;
}
function take(answer) {
    S.cards = { ...S.cards, ...answer.cards };
    Object.assign(start.who, answer.whom);
    S.seen = answer;
}
/** How many entries differ from what's live. A new order among the others is one more. */
function differ(x, y) {
    const flat = (menu) => {
        const out = {};
        for (const { it, up } of rows(menu.list)) { const { kids, id, new: fresh, ...rest } = it; out[id] = JSON.stringify([Object.entries(rest).filter(([, v]) => v !== '' && v !== false).sort(), up?.id ?? 0]); }
        return out;
    };
    const a = flat(x), b = flat(y);
    const n = new Set([...Object.keys(a), ...Object.keys(b)].filter((k) => a[k] !== b[k])).size;
    const order = (menu) => rows(menu.list).map((r) => r.it.id).filter((id) => a[id] === b[id]).join();
    return n + (order(x) !== order(y) ? 1 : 0) || (x.own !== y.own ? 1 : 0);
}
const changes = () => differ(live.header, S.header) + differ(live.footer, S.footer);

// ---- what an entry is called ---------------------------------------------------------------------------------------------
const kindOf = (e) => (['line', 'heading', 'url'].includes(e.to) ? e.to : e.to.split(':')[0]);
const cardOf = (e) => S.cards[e.to] ?? null;
const bare = (url) => String(url ?? '').replace(/^(https?:\/\/|mailto:|tel:)/i, '').replace(/\/$/, '');
const nameOf = (e) => e.to === 'line' ? 'A thin line' : (e.name || cardOf(e)?.name || (e.to === 'url' ? bare(e.url) : '') || 'Heading');
const iconOf = (e) => e.icon || cardOf(e)?.icon || { heading: 'list', line: 'line', url: 'link' }[e.to] || 'page';
const hasPage = (e) => e.to !== 'heading' && e.to !== 'line';
const firstOf = (e) => e.first || (!e.name && cardOf(e)?.first) || nameOf(e);
const linksIn = (e) => e.kids.filter((k) => hasPage(k)).length;
const small = () => innerWidth < 1024;

// ---- the frame of the screen ---------------------------------------------------------------------------------------------
root.innerHTML = `
<section class="fwm-pic" id="fwm-pic"><div class="fwm-pt"><div class="fwm-sg" role="group" aria-label="See it as" id="fwm-as"></div>
    <div class="fwm-sg fwm-ww" role="group" aria-label="Width">${[...start.widths.map((w, i) => [w, i ? 'Small computer' : 'Computer', 'desktop', i ? 15 : 18]), [390, 'Phone', 'phone', 18]].map(([w, t, i, s]) => `<button type="button" data-w="${w}" aria-label="${t}, ${w}">${ic(i, s)}<span>${w}</span></button>`).join('')}</div>
    <button type="button" class="fwm-ib" id="fwm-dark"></button></div><div class="fwm-box" id="fwm-box"></div></section>
<div class="fwm-cols"><section class="fwm-card fwm-lc"><header><div><h2 id="fwm-h"></h2><p id="fwm-hp"></p></div><button type="button" class="fwm-b is-main" id="fwm-add-open">${ic('plus', 18, 2.6)}Add</button></header>
    <div class="fwm-lw"><ol id="fwm-list" role="list"></ol><div id="fwm-drop" class="fwm-drop" hidden><span></span></div></div>
    <footer><button type="button" class="fwm-b" id="fwm-reset">${ic('undo', 17)}Back to the beginning</button><button type="button" class="fwm-b" id="fwm-old">${ic('history', 17)}Earlier menus</button></footer></section>
<aside class="fwm-card fwm-sc" id="fwm-aside" aria-label="The picked link"><div id="fwm-set"></div></aside></div>
<div id="fwm-bar" role="region" aria-label="Your changes" hidden><span id="fwm-n"></span><span class="fwm-bb"><button type="button" class="fwm-ib" id="fwm-undo" aria-label="Undo">${ic('undo', 19)}</button><button type="button" class="fwm-ib" id="fwm-redo" aria-label="Do it again">${ic('redo', 19)}</button><button type="button" class="fwm-b" id="fwm-throw">Throw away</button><button type="button" class="fwm-b is-go" id="fwm-live">Put it live</button></span></div>
<p class="sr-only" role="status" id="fwm-say"></p><div id="fwm-toast"></div>
<dialog id="fwm-add" aria-labelledby="fwm-add-h"><div class="fwm-dh"><h2 id="fwm-add-h" tabindex="-1">Add a link</h2><button type="button" class="fwm-x" data-shut aria-label="Close">${ic('close', 20)}</button><label class="fwm-qs">${ic('search', 19)}<input id="fwm-q" type="text" placeholder="Search, or paste an address" aria-label="Search, or paste an address" autocomplete="off" autocapitalize="off" spellcheck="false"></label></div>
    <div id="fwm-found" tabindex="-1"></div><div class="fwm-df"><label for="fwm-to">Goes to</label><select id="fwm-to"></select><button type="button" class="fwm-b is-main" data-shut>Done</button></div></dialog>
<dialog id="fwm-ask" aria-labelledby="fwm-ask-h"><div class="fwm-kb"><h2 id="fwm-ask-h"></h2><p id="fwm-ask-p"></p><div id="fwm-ask-x"></div><div class="fwm-kf"><button type="button" class="fwm-b" id="fwm-ask-no"></button><button type="button" class="fwm-b is-main" id="fwm-ask-ok"></button></div></div></dialog>`;
const $ = (id) => document.getElementById(`fwm-${id}`);
$('sides').innerHTML = [['header', 'Header'], ['footer', 'Footer']].map(([w, t]) => `<button type="button" data-side="${w}">${ic('dock', 17)}${t}<i hidden><span class="sr-only">, changed</span></i></button>`).join('');
let saying;
/** For screen readers. After the name of the button that gets the focus back, or VoiceOver speaks only that one. */
const say = (words) => { clearTimeout(saying); $('say').textContent = ''; saying = setTimeout(() => { $('say').textContent = words; }, 900); };
let toasting;
function toast(words, good) {
    const el = $('toast');
    el.innerHTML = `${ic(good ? 'check' : 'info', 18, 2.6)}<span>${esc(words)}</span>`;
    el.className = good ? 'is-ok is-on' : 'is-on';
    ($('add').open ? $('add') : root).append(el);
    clearTimeout(toasting);
    toasting = setTimeout(() => { el.className = ''; }, 3600);
}
let onYes = null, onNo = null;
function ask({ title, words, yes = '', no = 'Leave it', then = null, otherwise = null, more = '' }) {
    $('ask-h').textContent = title; $('ask-p').textContent = words; $('ask-x').innerHTML = more;
    $('ask-ok').textContent = yes; $('ask-ok').hidden = !yes; $('ask-no').textContent = yes ? no : 'Close';
    onYes = then; onNo = otherwise;
    $('ask').showModal();
}

// ---- keeping it -----------------------------------------------------------------------------------------------------------
let waiting = null, sending = false, again = false, wrong = '';
const sent = () => both((w) => S[w].own ? { list: S[w].list.map(({ id, new: fresh, kids, ...e }) => ({ ...e, kids: kids.map(({ id: i, kids: none, new: f, ...k }) => k) })), out: S[w].out } : null);
function keep(soon = 200) { clearTimeout(waiting); waiting = setTimeout(send, soon); }
async function send() {
    if (sending) { again = true; return; }
    const at = SIDES.flatMap((w) => rows(S[w].list)).find(({ it }) => (it.to === 'heading' && !it.name?.trim()) || (it.to === 'url' && !it.url?.trim()));
    if (at) return; // it's still being written
    sending = true;
    try {
        const nothing = changes() === 0;
        if (nothing && S.turn === 0) { drawPicture(); return; }
        const answer = nothing ? await wire().throwAway(S.turn) : await wire().keepDraft(sent(), S.turn);
        if (answer.moved) { moved(answer.moved); return; }
        wrong = answer.wrong ?? '';
        if (wrong) { toast(wrong); drawBar(); return; }
        S.turn = answer.turn;
        take(answer);
        if (!drag) drawList(); // the end of the drag draws it
        drawAs();
        drawPicture();
    } catch {
        toast('That didn’t reach the server. It’s tried again with your next change.');
    } finally {
        sending = false;
        if (again) { again = false; keep(0); }
    }
}
/** Somebody else changed the draft meanwhile. Nothing is overwritten without a word, and theirs can be undone back to yours. */
function moved({ by }) {
    const mine = copy();
    ask({
        title: `${by} changed the menu, too`, words: 'While you were at it, the draft moved on. Look at theirs, or go on with yours, which replaces it. Either way, Undo brings the other one back.', yes: 'Look at theirs', no: 'Go on with mine',
        then: async () => { const answer = await wire().openAgain(); open(answer); S.past.push(mine); S.future = []; all(); },
        otherwise: async () => { const answer = await wire().openAgain(); S.past.push(JSON.stringify(numbered(answer.menus))); S.future = []; S.cards = { ...answer.cards, ...S.cards }; S.turn = answer.turn; keep(0); drawBar(); },
    });
}
function change(how, typing = null) {
    if (!typing || S.typing !== typing) { S.past.push(copy()); if (S.past.length > 80) S.past.shift(); S.future = []; }
    S.typing = typing;
    how();
    S.own = true;
    keep(typing ? 500 : 200);
}
function step(from, to, words) {
    if (!from.length) return;
    to.push(copy());
    load(from.pop());
    keep(0);
    all();
    say(words);
}
const undo = () => step(S.past, S.future, 'Undone');
const redo = () => step(S.future, S.past, 'Done again');

// ---- the list -------------------------------------------------------------------------------------------------------------
const shut = (e) => e.kids.length > 0 && S.shut.has(e.id);
function rowHtml(it, up) {
    const kind = kindOf(it), [word, color] = KIND[kind], card = cardOf(it), picked = S.sel === it.id, chips = [], name = nameOf(it);
    if (it.new) chips.push(['new', 'New', 'sparkle']);
    if (card?.state) chips.push([card.state[0], card.state[1], card.state[0] === 'bad' ? 'trash' : 'clock']);
    if (it.hidden) chips.push(['off', 'Hidden', 'eye-off']);
    if (it.who) chips.push(['who', start.who[it.who] ?? 'Some roles', it.who === 'guests' ? 'eye' : 'users']);
    if (card?.only) chips.push(['who', card.only, 'lock']);
    if (it.button) chips.push(['ok', 'Looks like a button', 'press']);
    if (!up && it.panel === 'wide' && it.kids.length) chips.push(['plain', 'Wide panel', 'dock']);
    if (it.to === 'heading' && !up && !it.kids.length) chips.push(['wait', 'Empty, so nobody sees it', 'clock']);
    const line = { line: 'Between two links', heading: up ? 'Heading' : isFoot() ? 'A column' : 'A heading that opens a group', url: bare(it.url) }[it.to] ?? (it.name && card ? `${word}: ${card.name}` : kind === 'ext' ? `From “${card?.by ?? ''}”` : word);
    return `<li class="fwm-r${up ? ' is-in' : ''}${picked ? ' is-picked' : ''}${it.hidden || card?.state ? ' is-dim' : ''}" data-row="${it.id}"><div class="fwm-rw">
        <button type="button" class="fwm-hn" data-h="${it.id}" aria-label="Move ${esc(name)}. The arrow keys move it: right puts it under the one above, left takes it out.">${ic('grip', 20, 3)}</button>
        <button type="button" class="fwm-rm" data-sel="${it.id}" aria-expanded="${picked}"><span class="fwm-ti" style="--k:${color}">${ic(it.to === 'heading' && up ? 'head' : iconOf(it), 18)}</span><span class="fwm-tx"><b class="fwm-nm">${esc(name)}</b><small>${esc(line)}</small></span></button>
        <span class="fwm-cs">${shut(it) ? `<span class="fwm-cp is-off">${ic('list', 13, 2.4)}${linksIn(it) === 1 ? '1 link' : `${linksIn(it)} links`}</span>` : ''}${chips.map(([c, t, i]) => `<span class="fwm-cp is-${c}">${ic(i, 13, 2.4)}${esc(t)}</span>`).join('')}</span>
        ${it.kids.length ? `<button type="button" class="fwm-ey fwm-fo" data-fold="${it.id}" aria-expanded="${!shut(it)}" aria-label="The links under ${esc(name)}">${ic('chevron-down', 18, 2.4)}</button>` : ''}
        ${it.to === 'line' ? '' : `<button type="button" class="fwm-ey" data-eye="${it.id}" aria-pressed="${!!it.hidden}" aria-label="Hide ${esc(name)}" title="${it.hidden ? 'Show' : 'Hide'}">${ic(it.hidden ? 'eye-off' : 'eye', 19)}</button>`}</div>
        ${picked && small() ? '<div class="fwm-slot"></div>' : ''}</li>`;
}
/** Where the room ends: the first entry of the ones at the end that go under "More", for each width. */
function ends() {
    const first = {};
    for (const w of isFoot() ? [] : start.widths) {
        const over = S.seen?.over?.[w] ?? [];
        let at = null;
        for (let i = S.list.length - 1; i >= 0 && (over.includes(i) || S.list[i].button || S.list[i].hidden); i--) if (over.includes(i)) at = i;
        if (at !== null) (first[at] ??= []).push(w);
    }
    return first;
}
let drawn = '';
function drawList() {
    const box = $('list'), set = $('set'), end = ends(), now = document.activeElement;
    const had = now?.closest('#fwm-list') && !set.contains(now) ? Object.entries(now.dataset)[0] : null;
    const html = S.list.map((it, n) => {
        const fold = end[n] ? `<li class="fwm-fold">${ic('chevron-down', 14, 2.6)}<span>At ${end[n].join(' and ')} pixels, the rest goes under “More”</span></li>` : '';
        const own = hasPage(it) && it.kids.length && !shut(it) ? `<li class="fwm-r is-in is-own" data-own="${it.id}"><div class="fwm-rw"><span class="fwm-hn is-off">${ic('pin', 16)}</span><button type="button" class="fwm-rm" data-sel="${it.id}"><span class="fwm-tx"><b class="fwm-first">${esc(firstOf(it))}</b><small>Its own page, always first</small></span></button></div></li>` : '';
        return fold + rowHtml(it) + own + (shut(it) ? '' : it.kids.map((k) => rowHtml(k, it)).join(''));
    }).join('') || `<li class="fwm-none">${ic('list', 26)}<b>Nothing in here yet</b><span>Add the first link.</span></li>`;
    if (html === drawn) { drawBar(); return; } // the same rows: a finger that's on one right now isn't pulled off it
    drawn = html;
    const next = document.createElement('ol');
    next.innerHTML = html;
    const slot = next.querySelector('.fwm-slot'), row = slot?.parentElement, home = set.closest('[data-row]');
    // Safari doesn't hold a page still when its rows change. On a phone the picked row stays where it is on the screen, otherwise the page does.
    const y = scrollY, top = () => (small() && Date.now() - dropped > 250 ? box.querySelector(`[data-row="${S.sel}"]`)?.getBoundingClientRect().top : undefined), was = top();
    if (row && home?.dataset.row === row.dataset.row) {
        // The settings stay where they are and everything around them is new: a phone would close its keyboard otherwise.
        const every = [...next.children], at = every.indexOf(row);
        home.className = row.className;
        home.querySelector('.fwm-rw').replaceWith(row.querySelector('.fwm-rw'));
        for (const li of [...box.children]) if (li !== home) li.remove();
        home.before(...every.slice(0, at));
        home.after(...every.slice(at + 1));
    } else {
        if (slot || set.parentElement !== $('aside')) set.remove();
        box.replaceChildren(...next.children);
        if (!set.isConnected) (slot ?? $('aside')).append(set);
    }
    $('aside').hidden = small();
    const to = was === undefined || top() === undefined ? y : scrollY + top() - was;
    if (Math.abs(scrollY - to) > 1) scrollTo(0, to);
    if (had) box.querySelector(`[data-${had[0]}="${had[1]}"]`)?.focus({ preventScroll: true });
    drawBar();
}

// ---- the picked one -------------------------------------------------------------------------------------------------------
const toggle = (id, on, title, words) => `<button type="button" role="switch" class="fwm-sw" id="fwm-${id}" aria-checked="${!!on}"><span><b>${title}</b><small>${words}</small></span><i></i></button>`;
const choice = (key, options, value, label) => `<div class="fwm-fd"><span class="fwm-lb" id="fwm-${key}-l">${label}</span><div class="fwm-sg" role="group" aria-labelledby="fwm-${key}-l">${options.map(([v, t, i]) => `<button type="button" data-seg="${key}" data-v="${v}" aria-pressed="${(value || '') === v}">${i ? ic(i, 16) : ''}${t}</button>`).join('')}</div></div>`;
const note = (kind, icon, html) => `<p class="fwm-nt is-${kind}">${ic(icon, 18)}<span>${html}</span></p>`;
const nameHint = (it) => {
    const card = cardOf(it);
    if (!card) return 'The same in every language.';
    if (it.name) return `Your word, the same in every language. Empty the field, and “${esc(card.name)}” is back.`;
    return { place: 'Our word, shown in each reader’s language.', ext: 'The extension’s word, in each reader’s language.' }[card.kind] ?? 'Its own name. Rename it where it lives, and the menu follows.';
};
function drawSet() {
    const at = find(S.sel), box = $('set');
    if (!at) {
        box.innerHTML = `<div class="fwm-pick">${ic('edit', 26)}<b>Pick a link to change it</b><p>Its name, ${isFoot() ? '' : 'its icon, '}who sees it and where it goes. Drag it by the dots, or use the arrow keys on them.</p></div>`;
        return;
    }
    const { it, up, i, list } = at, card = cardOf(it), kind = kindOf(it), group = !up && it.kids.length > 0, above = up ? null : list[i - 1], name = nameOf(it);
    const mayGoIn = !up && joins(it, above);
    const field = (key, label, value, placeholder, hint, most = 40) => `<div class="fwm-fd"><label for="fwm-f-${key}">${label}</label><input id="fwm-f-${key}" data-f="${key}" type="text" autocomplete="off" maxlength="${most}" value="${esc(value)}" placeholder="${esc(placeholder)}" autocomplete="off"${key === 'url' ? ' inputmode="url" autocapitalize="off" spellcheck="false"' : ''}><small>${hint}</small></div>`;
    box.innerHTML = `<div class="fwm-sh"><span class="fwm-ti" style="--k:${KIND[kind][1]}">${ic(iconOf(it), 20)}</span><div><h3>${esc(name)}</h3><p>${esc({ line: 'It parts two sets of links.', heading: 'A word without a page of its own.', url: it.url }[it.to] ?? [KIND[kind][0], card?.at].filter(Boolean).join(' · '))}</p></div><button type="button" class="fwm-x" data-do="close" aria-label="Close">${ic('close', 20)}</button></div>
    ${it.new ? note('new', 'sparkle', `<b>New from the extension “${esc(card?.by)}”.</b> It joined at the end by itself. Move it where you like.`) : ''}
    ${card?.state ? note(card.state[0], card.state[0] === 'bad' ? 'trash' : 'clock', esc(card.state[2])) : ''}
    ${it.to === 'line' ? '' : field('name', 'Name', it.name, card?.name ?? (it.to === 'url' ? bare(it.url) : 'Name'), nameHint(it))}
    ${it.to === 'url' ? field('url', 'Address', it.url, 'https://', 'Starts with https:// or, on your own site, with /.', 500) : ''}
    ${group && hasPage(it) ? field('first', `First line of its ${isFoot() ? 'column' : 'group'}`, it.first, card?.first ?? name, isFoot() ? `It stands under “${esc(name)}” and goes to the page itself.` : `Pressing “${esc(name)}” opens the group. This line goes to the page itself.`) : ''}
    ${hasPage(it) && (up ?? it).panel === 'wide' ? field('about', 'One line about it', it.about, card?.line || 'What’s there?', card?.line ? 'Empty: its own description.' : 'Shown in the wide panel.', 80) : ''}
    <div class="fwm-fd"><span class="fwm-lb">Move</span><div class="fwm-mv"><button type="button" data-mv="up"${i ? '' : ' disabled'}>${ic('arrow-up', 17)}Up</button><button type="button" data-mv="down"${i < list.length - 1 ? '' : ' disabled'}>${ic('arrow-down', 17)}Down</button>
        ${up ? `<button type="button" data-mv="out"${it.to === 'line' ? ' disabled' : ''}>${ic('out', 17)}<span>Out of ${esc(nameOf(up))}</span></button>` : `<button type="button" data-mv="in"${mayGoIn ? '' : ' disabled'}>${ic('in', 17)}<span>${above ? `Under ${esc(nameOf(above))}` : 'Under the one above'}</span></button>`}</div>
        ${!up && it.kids.length && i ? '<small>It has links of its own, so it can’t go under another. Two levels is all there is.</small>' : ''}</div>
    ${group && !isFoot() ? choice('panel', [['', 'A list', 'list'], ['wide', 'A wide panel', 'dock']], it.panel, 'How its group opens') + (it.panel === 'wide' ? '<small class="fwm-up">Each heading starts a column. Four at most.</small>' : linksIn(it) > 6 ? '<small class="fwm-up">More than six links read better in a wide panel.</small>' : '') : ''}
    ${it.to === 'line' ? '' : `<div class="fwm-fd"><label for="fwm-f-who">Who sees it</label><select id="fwm-f-who">${Object.entries({ ...start.who, ...(it.who && !start.who[it.who] ? { [it.who]: 'Some roles' } : {}) }).map(([v, t]) => `<option value="${esc(v)}"${(it.who || '') === v ? ' selected' : ''}>${esc(t)}</option>`).join('')}${start.more ? '<option value="find">Another group …</option>' : ''}</select>
        ${card?.only ? note('who', 'lock', `<b>${esc(card.only)}</b> anyway, because nobody else may open it.`) : note('plain', 'info', `<b>This hides the link, not the page.</b> ${hasPage(it) && it.to !== 'url' ? `Who may open it is set ${RULED[kind] ?? 'under Roles'}.` : ''}`)}</div>`}
    ${!up && !isFoot() && !it.button && it.to !== 'line' ? choice('room', [['first', 'Goes first'], ['', 'By its place'], ['last', 'Stays longest']], it.room, 'When there’s no room') : ''}
    ${it.to === 'url' ? toggle('s-tab', it.tab, 'Open in a new tab', 'Marked with a small arrow, and said to screen readers.') : ''}
    ${!up && !isFoot() && !it.kids.length && hasPage(it) ? toggle('s-button', it.button, 'Looks like a button', 'One link can. It never goes under “More”.') : ''}
    ${isFoot() || it.to === 'line' || (it.to === 'heading' && up) ? '' : `<div class="fwm-fd"><span class="fwm-lb">Icon</span><div class="fwm-ig" role="group" aria-label="Icon">${[...new Set([card?.icon, ...start.offered].filter((n) => PATHS[n]))].map((n) => `<button type="button" data-icon="${esc(n)}" aria-pressed="${iconOf(it) === n}" aria-label="${esc(n.replace('-', ' '))}">${ic(n, 18)}</button>`).join('')}</div></div>`}
    <div class="fwm-sf">${it.to === 'line' ? '' : `<button type="button" class="fwm-b" data-do="hide">${ic(it.hidden ? 'eye' : 'eye-off', 17)}${it.hidden ? 'Show it' : 'Hide it'}</button>`}<button type="button" class="fwm-b is-bad" data-do="cut">${ic('trash', 17)}Take it out</button></div>`;
}

// ---- moving ---------------------------------------------------------------------------------------------------------------
const placed = (id) => { const n = find(id); return `${nameOf(n.it)}, ${n.i + 1} of ${n.list.length}${n.up ? `, under ${nameOf(n.up)}` : ''}`; };
function move(id, way, byKey) {
    const at = find(id);
    if (!at) return;
    const { it, list, i, up } = at, above = S.list[i - 1];
    const may = { up: i > 0, down: i < list.length - 1, in: !up && joins(it, above), out: !!up && it.to !== 'line' }[way];
    if (!may) { say(way === 'in' && it.kids.length ? 'It has links of its own, so it can’t go under another.' : 'That’s as far as it goes.'); return; }
    change(() => {
        list.splice(i, 1);
        if (way === 'up') list.splice(i - 1, 0, it);
        else if (way === 'down') list.splice(i + 1, 0, it);
        else if (way === 'in') above.kids.push(it);
        else S.list.splice(S.list.indexOf(up) + 1, 0, it);
        settle(it);
    });
    const now = find(id);
    if (now.up) { S.shut.delete(now.up.id); peek(now.up); }
    S.sel = id;
    all();
    say(placed(id));
    (byKey ? $('list').querySelector(`[data-h="${id}"]`) : root.querySelector(`#fwm-set [data-mv="${way}"]:not([disabled])`) ?? root.querySelector('#fwm-set [data-mv]:not([disabled])'))?.focus();
}
/** Whether it can go under that one. In the footer a heading is always a column. */
const joins = (it, up) => !!up && up.to !== 'line' && !up.button && !it.kids.length && !it.button && !(isFoot() && it.to === 'heading');
/** What only counts on top doesn't come along into a group. */
function settle(it) {
    delete it.new;
    if (find(it.id)?.up) { delete it.room; delete it.panel; }
}
let drag = null, dropped = 0;
function dragStart(e, id) { drag = { id, it: find(id).it, x: e.clientX, y: e.clientY, on: false }; }
function dragMove(e) {
    if (!drag) return;
    if (!drag.on) {
        if (Math.hypot(e.clientX - drag.x, e.clientY - drag.y) < 5) return;
        drag.on = true;
        if (small() && S.sel) { S.sel = null; drawList(); drawSet(); }
        const row = $('list').querySelector(`[data-row="${drag.id}"] .fwm-rw`), r = row.getBoundingClientRect();
        drag.ghost = row.cloneNode(true);
        drag.ghost.classList.add('fwm-ghost');
        drag.ghost.style.width = `${r.width}px`;
        root.append(drag.ghost);
        drag.dx = drag.x - r.left; drag.dy = drag.y - r.top;
        root.classList.add('is-dragging');
        const mine = [drag.id, ...drag.it.kids.map((k) => k.id)];
        $('list').querySelectorAll('li').forEach((li) => li.classList.toggle('is-lifted', mine.includes(+li.dataset.row) || +li.dataset.own === drag.id));
    }
    drag.ghost.style.transform = `translate(${e.clientX - drag.dx}px,${e.clientY - drag.dy}px) rotate(1.2deg)`;
    const all = [...$('list').querySelectorAll('li[data-row]:not(.is-lifted)')].map((li) => ({ li, r: li.getBoundingClientRect(), at: find(+li.dataset.row) }));
    const box = $('list').getBoundingClientRect(), rtl = getComputedStyle(root).direction === 'rtl';
    let n = all.findIndex((x) => e.clientY < x.r.top + x.r.height / 2);
    if (n < 0) n = all.length;
    const prev = all[n - 1], next = all[n], line = drag.it.to === 'line', over = prev && (prev.at.up ?? prev.at.it);
    const fits = joins(drag.it, over);
    const aside = (rtl ? box.right - e.clientX : e.clientX - box.left) > 84;
    let to = null;
    if (fits && (aside || line || next?.at.up)) {
        const kids = over.kids.filter((k) => k.id !== drag.id), own = prev.li.nextElementSibling?.dataset.own ? prev.li.nextElementSibling : null;
        to = { up: over, i: prev.at.up ? kids.findIndex((k) => k.id === prev.at.it.id) + 1 : shut(over) ? kids.length : 0, under: !prev.at.up && own ? own : prev.li };
    } else if (!line) {
        const tops = S.list.filter((x) => x.id !== drag.id);
        const last = over && [...$('list').querySelectorAll('li:not(.is-lifted):not(.fwm-fold)')].filter((li) => [+li.dataset.row, +li.dataset.own].some((id) => id === over.id || over.kids.some((k) => k.id === id))).pop();
        to = { up: null, i: over ? tops.findIndex((x) => x.id === over.id) + 1 : 0, under: last ?? null };
    }
    drag.to = to;
    const mark = $('drop');
    mark.hidden = !to;
    if (to) {
        mark.style.top = `${to.under ? to.under.getBoundingClientRect().bottom - box.top : 0}px`;
        mark.className = `fwm-drop${to.up ? ' is-in' : ''}`;
        mark.firstElementChild.textContent = to.up ? `Under ${nameOf(to.up)}` : '';
    }
    if (e.clientY < 190) scrollBy(0, -9); else if (e.clientY > innerHeight - 90) scrollBy(0, 9);
}
function dragEnd(ok) {
    if (!drag) return;
    const d = drag;
    drag = null;
    root.classList.remove('is-dragging');
    d.ghost?.remove();
    $('drop').hidden = true;
    if (!d.on) return;
    dropped = Date.now();
    drawn = ''; // the rows are still marked as lifted
    const at = find(d.id);
    if (ok && d.to && !(at.up?.id === d.to.up?.id && at.i === d.to.i)) {
        change(() => { at.list.splice(at.i, 1); (d.to.up ? d.to.up.kids : S.list).splice(d.to.i, 0, at.it); settle(at.it); });
        if (d.to.up) { S.shut.delete(d.to.up.id); peek(d.to.up); }
        if (!small()) S.sel = d.id;
        say(placed(d.id));
    }
    all();
}

// ---- adding ---------------------------------------------------------------------------------------------------------------
let found = null, looking = null, just = new Set(), whom = false; // whom: it's looking for a group that may see a link
const isIn = (link) => rows(S.list).some((r) => r.it.to === link);
const chooser = (attrs, color, icon, name, line, inside = false) => `<button type="button" class="fwm-ar" ${attrs}><span class="fwm-ti" style="--k:${color}">${ic(icon, 18)}</span><span class="fwm-tx"><b>${esc(name)}</b><small>${esc(line)}</small></span>${inside ? `<span class="fwm-cp is-ok">${ic('check', 13, 2.8)}In the ${isFoot() ? 'footer' : 'menu'}</span>` : `<span class="fwm-pl">${ic('plus', 18, 2.6)}</span>`}</button>`;
function drawFound() {
    const q = $('q').value.trim(), other = /^(https?:\/\/|mailto:|tel:|www\.)|^[a-z0-9-]+(\.[a-z0-9-]+)+([/?#]|$)/i.test(q) && !found?.own && !whom;
    let h = '';
    if (other) h += `<div class="fwm-as"><h3>Another site</h3>${chooser(`data-url="${esc(/^(https?:|mailto:|tel:)/i.test(q) ? q : `https://${q}`)}"`, KIND.url[1], 'globe', bare(q), 'A link to this address')}</div>`;
    if (found?.own && found.kinds.length && !whom) h += note('ok', 'check', '<b>That’s on your own site.</b> Pick the real thing below, and the link follows it when it’s renamed or moved.');
    if (found?.own && !found.kinds.length && !whom) h += `<div class="fwm-as"><h3>On your own site</h3>${chooser(`data-url="${esc(`/${q.replace(/^https?:\/\//i, '').replace(/^[^/]*\/?/, '')}`)}"`, KIND.url[1], 'link', q, 'A link to this address')}</div>`;
    for (const { kind, more, links } of found?.kinds ?? []) {
        h += `<div class="fwm-as"><h3>${SECTIONS[kind]}</h3>${Object.entries(links).map(([link, c]) => chooser(`data-${whom ? 'whom' : 'add'}="${esc(link)}"`, KIND[kind][1], c.icon, c.name, c.state?.[1] ?? c.only ?? (c.line || c.at || ''), !whom && isIn(link))).join('')}${more ? '<p class="fwm-more">There are more. Type part of the name.</p>' : ''}</div>`;
    }
    if (!q && !whom) h += `<div class="fwm-as"><h3>To sort things</h3>${chooser('data-new="heading"', KIND.heading[1], 'head', isFoot() ? 'A column' : 'A heading', isFoot() ? 'A heading with links under it' : 'A word without a page. On top it opens a group.')}${isFoot() ? '' : chooser('data-new="line"', KIND.line[1], 'line', 'A thin line', 'Between two links of a group')}</div>`;
    $('found').innerHTML = found === null && !other ? '<p class="fwm-no">One moment …</p>' : h || `<p class="fwm-no">${ic('search', 24)}<b>Nothing with “${esc(q)}”</b><span>${whom ? 'Try another part of its name.' : 'To link to another site, paste its address.'}</span></p>`;
}
async function lookFor() {
    const q = $('q').value.trim(), mine = (looking = {});
    try {
        const answer = await wire().findLinks(q, whom);
        if (looking !== mine) return; // a newer question is on its way
        found = answer;
        for (const k of answer.kinds) Object.assign(S.cards, k.links);
        drawFound();
    } catch { toast('The search didn’t answer. Try again.'); }
}
/** Where the next one goes. */
function goesTo(id) {
    $('to').innerHTML = `<option value="">the ${isFoot() ? 'line at the bottom' : 'end of the row'}</option>` + S.list.filter((e) => !e.button && e.to !== 'line' && (!isFoot() || e.to === 'heading' || e.kids.length)).map((e) => `<option value="${e.id}"${id === e.id ? ' selected' : ''}>the ${isFoot() ? 'column' : 'group'} “${esc(nameOf(e))}”</option>`).join('');
}
function openAdd(forWhom = false) {
    whom = forWhom;
    $('add-h').textContent = whom ? 'Which group sees it?' : 'Add a link';
    $('q').placeholder = whom ? 'Part of its name' : 'Search, or paste an address';
    $('q').setAttribute('aria-label', $('q').placeholder);
    $('add').classList.toggle('is-whom', whom);
    const done = $('to').nextElementSibling;
    done.textContent = whom ? 'Cancel' : 'Done';
    done.classList.toggle('is-main', !whom);
    const at = find(S.sel), up = at ? at.up ?? (at.it.kids.length ? at.it : null) : null;
    found = null; just = new Set();
    $('q').value = '';
    goesTo(up?.id);
    drawFound(); lookFor();
    $('add').showModal();
    $('found').scrollTop = 0;
    small() ? $('add-h').focus() : $('q').focus();
}
function add(entry) {
    const column = isFoot() && entry.to === 'heading', up = $('to').value && !column ? find(+$('to').value)?.it : null, it = { ...entry, id: number++, kids: [] };
    if (it.to === 'line' && !up) { $('to').focus(); say('A line goes into a group. Pick one at the bottom first.'); toast('A line goes into a group. Pick one at the bottom first.'); return; }
    change(() => {
        const list = up ? up.kids : S.list;
        if (column) list.splice(list.findLastIndex((e) => e.to === 'heading' || e.kids.length) + 1, 0, it);
        else if (!up && list.at(-1)?.button) list.splice(-1, 0, it);
        else list.push(it);
        S.out = S.out.filter((l) => l !== it.to);
    });
    if (up) S.shut.delete(up.id);
    S.sel = it.id;
    all();
    drawFound();
    say(`${nameOf(it)} added`);
    if (it.to === 'heading' && !up) goesTo(it.id);
    toast(`“${nameOf(it)}” is in. ${it.to === 'heading' && !up ? 'What you add now goes under it.' : 'Add more, or press Done.'}`);
}
/** In many countries "Privacy" has to be easy to find, so before the footer's last one goes, it asks. */
function sure(it, title, yes, then) {
    const seen = isFoot() ? rows(S.list).filter((r) => r.it.to === 'place:privacy' && !r.it.hidden && !r.up?.hidden).map((r) => r.it) : [];
    if (seen.length && seen.every((e) => e === it || it.kids.includes(e))) ask({ title: title(`“${nameOf(seen[0])}”`), words: 'In many countries this page has to be easy to find. The page itself stays where it is.', yes, then });
    else then();
}
const hide = (it, then) => (it.hidden ? then() : sure(it, (name) => `Hide ${name} in the footer?`, 'Hide it', then));
function cut() {
    const { it, list, i } = find(S.sel), name = it.to === 'line' ? 'The line' : `“${nameOf(it)}”`;
    change(() => {
        list.splice(i, 1);
        S.out = [...new Set([...S.out, ...[it, ...it.kids].map((e) => e.to).filter((l) => l.startsWith('ext:'))])]; // or it would come back at the end by itself
    });
    S.sel = null;
    all();
    toast(`${name} is out. Undo brings it back.`);
    say(`${name} taken out`);
    $('undo').focus({ preventScroll: true });
}

// ---- the bar --------------------------------------------------------------------------------------------------------------
function drawBar() {
    const n = changes(), bar = $('bar');
    bar.classList.toggle('is-on', n > 0);
    bar.hidden = !n && !S.past.length && !S.future.length;
    for (const b of $('sides').children) b.querySelector('i').hidden = !differ(live[b.dataset.side], S[b.dataset.side]);
    $('n').innerHTML = wrong ? `<b>Not kept yet.</b> ${esc(wrong)}` : n ? `<b>${n === 1 ? 'One change' : `${n} changes`}</b> only you can see` : '<b>Everything is live</b>';
    $('undo').disabled = !S.past.length; $('redo').disabled = !S.future.length;
    $('live').disabled = !n || !!wrong || going; $('throw').disabled = !n;
}
let going = false;
async function goLive() {
    if (going) return;
    going = true;
    try { await publish(); } catch { toast('That didn’t reach the server. Nothing is live yet. Try again.'); } finally { going = false; drawBar(); }
}
async function publish() {
    $('live').disabled = true;
    clearTimeout(waiting);
    while (sending) await new Promise((r) => setTimeout(r, 60));
    await send(); // what was changed a moment ago goes along
    if (wrong || changes() === 0 || $('ask').open) return;
    const answer = await wire().putLive(S.turn);
    if (answer.moved) { moved(answer.moved); return; }
    const past = S.past;
    open(answer);
    S.past = past; S.future = [];
    all();
    drawPicture();
    toast('It’s live. Everybody sees it now.', true);
    say('The menu is live');
}

// ---- the picture: the real header, in a frame -------------------------------------------------------------------------------
const P = { as: 'guest', w: innerWidth < 700 ? 390 : start.widths[0], dark: null, open: null, menu: innerWidth < 700 };
const isDark = () => P.dark ?? document.documentElement.classList.contains('dark');
let frame = null, next = null, peeking = null;
function drawAs() {
    const as = S.seen?.as ?? {};
    if (!as[P.as]) P.as = Object.keys(as)[0] ?? 'guest'; // a closed community shows visitors no menu
    $('as').innerHTML = Object.entries(as).map(([v, t]) => `<button type="button" data-as="${esc(v)}" aria-pressed="${P.as === v}">${esc(t)}</button>`).join('');
    root.querySelectorAll('[data-w]').forEach((b) => b.setAttribute('aria-pressed', +b.dataset.w === P.w));
    $('dark').innerHTML = ic(isDark() ? 'sun' : 'moon', 19);
    $('dark').setAttribute('aria-label', isDark() ? 'See it light' : 'See it dark');
}
/** The next picture loads behind the one that's there and takes its place when it's ready, so nothing flickers. */
function drawPicture() {
    const f = document.createElement('iframe');
    P.side = side;
    f.title = `The ${side} as it will look`;
    f.src = `${start.picture}?which=${side}&as=${encodeURIComponent(P.as)}&dark=${isDark() ? 'dark' : 'light'}&v=${S.turn}`;
    f.className = 'is-next';
    next?.remove();
    next = f;
    f.addEventListener('load', () => {
        if (next !== f) return;
        const page = f.contentDocument;
        page.addEventListener('click', (e) => { if (e.target.closest('a, button[type=submit]')) e.preventDefault(); }, true);
        page.addEventListener('submit', (e) => e.preventDefault(), true);
        page.addEventListener('toggle', ({ target }) => { if (frame !== f) return; if (target.matches('nav details')) P.open = target.open ? target.firstElementChild.textContent.trim() : P.open === target.firstElementChild.textContent.trim() ? null : P.open; else if (target.querySelector(':scope > .fw-phone')) P.menu = target.open; size(); }, true);
        page.fonts.ready.then(() => { if (next !== f) return; frame?.remove(); f.className = ''; frame = f; next = null; openIt(); size(); });
    });
    $('box').append(f);
    size();
}
function openIt() {
    const page = frame?.contentDocument;
    if (!page) return;
    const phone = page.querySelector('header details:has(> .fw-phone)');
    if (phone && P.w < 640) phone.open = P.menu;
    for (const s of page.querySelectorAll(P.w < 640 ? '.fw-phone details > summary' : 'header nav details > summary')) if (s.textContent.trim() === P.open) s.parentElement.open = true;
}
function size() {
    const box = $('box'), scale = Math.min(1, box.clientWidth / P.w);
    for (const f of [frame, next]) if (f) { f.style.width = `${P.w}px`; f.style.transform = `scale(${scale})`; f.style.marginInlineStart = `${Math.max(0, (box.clientWidth - P.w) / 2)}px`; }
    const page = frame?.contentDocument;
    if (!page?.body) return;
    const panels = [...page.querySelectorAll('header details[open] > .fw-card')].map((p) => p.getBoundingClientRect().bottom), closed = page.querySelector('footer')?.offsetHeight ?? (P.w < 640 ? 112 : 200), tall = Math.max(closed, ...panels.map((b) => b + 28));
    for (const f of [frame, next]) if (f) f.style.height = `${tall}px`;
    // One that opens while it's stuck to the top lies over the list. One that opens in its place makes room and scrolls away with the page.
    const pic = $('pic'), more = (tall - closed) * scale, over = pic.classList.contains('is-open') ? pic.classList.contains('is-over') : scrollY > 60 && pic.getBoundingClientRect().top <= stick() + 1;
    box.style.height = `${tall * scale}px`;
    pic.classList.toggle('is-open', more > 0);
    pic.classList.toggle('is-over', more > 0 && over);
    pic.style.marginBottom = more > 0 && over ? `${-more}px` : '';
    P.more = more;
    // A tall footer scrolls away with the page, or there'd be no room for the list.
    const tooTall = isFoot() && tall * scale > innerHeight * .36;
    pic.classList.toggle('is-tall', tooTall);
    isFoot() ? root.style.setProperty('--pic', `${tooTall ? 0 : pic.offsetHeight}px`) : root.style.removeProperty('--pic');
}
const stick = () => parseFloat(getComputedStyle($('pic')).getPropertyValue('--stick'));
/** Closes what's open in the picture. What's below it stays where it is on the screen. */
function shutPicture() {
    const y = $('list').getBoundingClientRect().top;
    clearTimeout(peeking);
    P.open = null; P.menu = false;
    frame?.contentDocument.querySelectorAll('header details[open]').forEach((d) => { d.open = false; });
    size();
    const moved = $('list').getBoundingClientRect().top - y;
    if (Math.abs(moved) > 1) scrollBy(0, moved);
}
// Scrolled past an open one: it closes when its last strip is as tall as the closed one, so nothing jumps.
addEventListener('scroll', () => {
    const pic = $('pic');
    if (!drag && pic.classList.contains('is-open') && !pic.classList.contains('is-over') && pic.getBoundingClientRect().bottom < stick() + pic.offsetHeight - P.more) shutPicture();
}, { passive: true });
/** After a move into a group: the picture shows for a moment where it went. */
function peek(up) {
    if (isFoot()) return;
    P.open = nameOf(up);
    clearTimeout(peeking);
    peeking = setTimeout(shutPicture, 3200);
}

function drawSide() {
    $('h').textContent = isFoot() ? 'Your footer' : 'Your menu';
    $('hp').textContent = isFoot() ? 'A heading is a column. Links on their own stand at the bottom.' : 'Top to bottom is start to end.';
    for (const b of $('sides').children) b.setAttribute('aria-pressed', b.dataset.side === side);
    if (location.hash !== (isFoot() ? '#footer' : '')) history.replaceState(history.state, '', isFoot() ? '#footer' : location.pathname + location.search);
    if (P.side !== side) { P.open = null; drawPicture(); }
}
function all() { drawAs(); drawSide(); drawList(); drawSet(); size(); }

// ---- what people do -------------------------------------------------------------------------------------------------------
// VoiceOver counts a button under the bar or the picture as seen. With the distances in the stylesheet it comes out from there.
root.addEventListener('focusin', ({ target }) => target.matches(':is(#fwm-list, #fwm-set) button:focus-visible') && target.scrollIntoView({ block: 'nearest' }));
$('sides').addEventListener('click', ({ target }) => {
    const b = target.closest('button');
    if (!b || b.dataset.side === side) return;
    side = b.dataset.side; S.sel = null; S.typing = null;
    all();
    b.focus({ preventScroll: true }); // Safari doesn't by itself
});
root.addEventListener('click', async (e) => {
    const b = e.target.closest('button');
    if (!b || b.disabled) return;
    if (document.activeElement !== b) b.focus({ preventScroll: true }); // Safari doesn't by itself, and VoiceOver would lose its place when the rows are drawn anew
    const d = b.dataset, at = find(S.sel);
    if (d.as !== undefined) { P.as = d.as; P.open = null; drawAs(); drawPicture(); }
    else if (d.w) { P.w = +d.w; P.menu = P.w === 390; P.open = null; drawAs(); openIt(); size(); }
    else if (b.id === 'fwm-dark') { P.dark = !isDark(); drawAs(); drawPicture(); }
    else if (d.sel) {
        if (Date.now() - dropped < 250) return;
        const id = +d.sel, was = S.sel === id;
        S.sel = was && small() ? null : id;
        S.typing = null;
        if ($('pic').classList.contains('is-over')) shutPicture();
        drawList(); drawSet();
        $('aside').scrollTop = 0;
    } else if (d.fold) { const id = +d.fold; S.shut.has(id) ? S.shut.delete(id) : S.shut.add(id); drawList(); }
    else if (d.eye) { const { it } = find(+d.eye); hide(it, () => { change(() => { it.hidden = !it.hidden; }); all(); say(it.hidden ? 'Hidden' : 'Shown'); }); }
    else if (d.mv) move(S.sel, d.mv);
    else if (d.seg) { change(() => { at.it[d.seg] = d.v; }); if (d.seg === 'panel') peek(at.it); all(); root.querySelector(`[data-seg="${d.seg}"][data-v="${d.v}"]`)?.focus(); }
    else if (d.icon) { change(() => { if (d.icon === cardOf(at.it)?.icon) delete at.it.icon; else at.it.icon = d.icon; }); all(); root.querySelector(`[data-icon="${d.icon}"]`)?.focus(); }
    else if (b.id === 'fwm-s-tab') { change(() => { at.it.tab = !at.it.tab; }); all(); $('s-tab').focus(); }
    else if (b.id === 'fwm-s-button') { change(() => { const on = !at.it.button; for (const x of S.list) delete x.button; if (on) { at.it.button = true; delete at.it.room; } }); all(); $('s-button').focus(); }
    else if (d.do === 'close') { const id = S.sel; S.sel = null; drawList(); drawSet(); $('list').querySelector(`[data-sel="${id}"]`)?.focus(); }
    else if (d.do === 'hide') hide(at.it, () => { change(() => { at.it.hidden = !at.it.hidden; }); all(); root.querySelector('[data-do=hide]')?.focus(); });
    else if (d.do === 'cut') sure(at.it, (name) => `Take ${name} out of the footer?`, 'Take it out', cut);
    else if (d.shut !== undefined) $('add').close();
    else if (b.id === 'fwm-ask-ok') { const f = onYes; onYes = onNo = null; $('ask').close(); f?.(); }
    else if (b.id === 'fwm-ask-no') { const f = onNo; onYes = onNo = null; $('ask').close(); f?.(); }
    else if (b.id === 'fwm-add-open') openAdd();
    else if (d.add) add({ to: d.add });
    else if (d.whom) { start.who[d.whom] = `Group: ${S.cards[d.whom].name}`; change(() => { at.it.who = d.whom; }); $('add').close(); all(); $('f-who').focus(); }
    else if (d.url) add({ to: 'url', url: d.url, tab: /^https?:/i.test(d.url) });
    else if (d.new) add(d.new === 'heading' ? { to: 'heading', name: 'New heading' } : { to: 'line' });
    else if (b.id === 'fwm-undo') undo();
    else if (b.id === 'fwm-redo') redo();
    else if (b.id === 'fwm-throw') ask({ title: 'Throw your changes away?', words: 'The header and the footer go back to what everybody sees now.', yes: 'Throw away', then: () => { S.past.push(copy()); S.future = []; load(JSON.stringify(live)); wrong = ''; keep(0); all(); toast('Back to what’s live.'); } });
    else if (b.id === 'fwm-live') goLive();
    else if (b.id === 'fwm-reset') ask({ title: isFoot() ? 'Back to one line?' : 'Back to Forumwright’s own menu?', words: `${isFoot() ? 'Your columns and links go, and “Privacy” and “Powered by Forumwright” stay.' : 'Your groups, names and icons go.'} Nobody sees it until you put it live, and “Earlier menus” still has the ones from before.`, yes: 'Go back', then: () => beginning([side]) });
    else if (b.id === 'fwm-old') earlier();
    else if (d.old !== undefined) {
        $('ask').close();
        if (d.old === '') { beginning(); return; }
        const answer = await wire().earlierMenu(+d.old);
        if (answer) bring(answer, 'This is an earlier one. Put it live, or undo.');
    }
});
function bring(answer, words, sides = SIDES) {
    S.cards = { ...S.cards, ...answer.cards };
    Object.assign(start.who, answer.whom);
    S.past.push(copy()); S.future = []; S.sel = null;
    const came = adopt(numbered(answer.menus));
    bringIn(both((w) => (sides.includes(w) ? came : S)[w]));
    keep(0);
    all();
    toast(words);
}
async function beginning(sides) { bring(await wire().earlierMenu(0), 'That’s the one Forumwright came with. Put it live, or undo.', sides); }
async function earlier() {
    const some = await wire().earlierMenus(), ours = SIDES.some((w) => live[w].own);
    const rowsOf = [...some.map((v, n) => [v.id, v.when, `${v.by} · ${v.links === 1 ? '1 link' : `${v.links} links`}`, n === 0 && S.turn >= 0 && ours]), ['', 'Before that', 'Forumwright · the one it came with', !ours]];
    ask({ title: 'Earlier menus', words: 'The last 20 that were live, header and footer together. One comes back as a draft, so you see it first.', more: `<ul class="fwm-old" role="list">${rowsOf.map(([id, t, s, now]) => `<li><span><b>${esc(t)}</b><small>${esc(s)}</small></span>${now ? `<span class="fwm-cp is-ok">${ic('check', 13, 2.8)}Live</span>` : `<button type="button" class="fwm-b" data-old="${id}">Look at it</button>`}</li>`).join('')}</ul>` });
}
$('ask').addEventListener('close', () => { onYes = onNo = null; }); // Escape decides nothing
let typed;
root.addEventListener('input', (e) => {
    if (e.target.id === 'fwm-q') { drawFound(); clearTimeout(typed); typed = setTimeout(lookFor, 250); return; }
    const key = e.target.dataset.f, it = find(S.sel)?.it;
    if (!key || !it) return;
    change(() => { if (e.target.value.trim()) it[key] = e.target.value; else if (['heading', 'url'].includes(it.to) && { heading: 'name', url: 'url' }[it.to] === key) it[key] = ''; else delete it[key]; }, key + it.id);
    const row = $('list').querySelector(`[data-row="${it.id}"]`), own = $('list').querySelector(`[data-own="${it.id}"] .fwm-first`);
    row.querySelector('.fwm-nm').textContent = nameOf(it);
    drawn = '';
    if (own) own.textContent = firstOf(it);
    if (key === 'name') { $('set').querySelector('h3').textContent = nameOf(it); e.target.nextElementSibling.innerHTML = nameHint(it); }
    drawBar();
});
root.addEventListener('change', (e) => {
    if (e.target.id === 'fwm-f-who' && e.target.value === 'find') { e.target.value = find(S.sel).it.who || ''; openAdd(true); return; }
    if (e.target.id === 'fwm-f-who') { const { it } = find(S.sel); change(() => { it.who = e.target.value; }); all(); $('f-who').focus(); }
    if (e.target.dataset.f) S.typing = null;
});
root.addEventListener('pointerdown', (e) => { const h = e.target.closest('[data-h]'); if (h && e.button === 0) { h.setPointerCapture(e.pointerId); dragStart(e, +h.dataset.h); } });
root.addEventListener('pointermove', dragMove);
root.addEventListener('pointerup', () => dragEnd(true));
root.addEventListener('pointercancel', () => dragEnd(false));
root.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && drag) { dragEnd(false); return; }
    const h = e.target.closest('[data-h]'), rtl = getComputedStyle(root).direction === 'rtl';
    const way = h && { ArrowUp: 'up', ArrowDown: 'down', [rtl ? 'ArrowLeft' : 'ArrowRight']: 'in', [rtl ? 'ArrowRight' : 'ArrowLeft']: 'out' }[e.key];
    if (way) { e.preventDefault(); move(+h.dataset.h, way, true); return; }
    if (h && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); S.sel = +h.dataset.h; drawList(); drawSet(); return; }
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'z' && !e.target.matches('input, select')) { e.preventDefault(); e.shiftKey ? redo() : undo(); }
});
let wide = innerWidth;
addEventListener('resize', () => { if (innerWidth !== wide) { wide = innerWidth; drawn = ''; drawList(); } size(); });
addEventListener('beforeunload', (e) => { if (sending || wrong) e.preventDefault(); });

open(start);
all();
if (start.by && S.turn > 0) toast(`You’re looking at a draft. ${start.by} changed it last.`);
