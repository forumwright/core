// The page where the menu and the footer are arranged (Admin → Appearance → Menu). The list is arranged here: by dragging, with
// buttons and with the arrow keys. After every change the server keeps the draft and says what it means (Admin\Pages\MenuAdmin).
const root = document.querySelector('[data-fwm]');
const start = JSON.parse(root.dataset.start);
const wire = () => window.Livewire.find(root.dataset.id);

const PATHS = {
    ...start.icons,
    grip: 'M9 5h.01M15 5h.01M9 12h.01M15 12h.01M9 19h.01M15 19h.01', head: 'M6 5v14M18 5v14M6 12h12', line: 'M4 12h16',
    dock: 'M3 5h18v14H3zM3 10h18', undo: 'M8 5L3.5 9.5 8 14M4 9.5h10a6 6 0 0 1 0 12h-3', redo: 'M16 5l4.5 4.5L16 14M20 9.5H10a6 6 0 0 0 0 12h3', trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13', sun: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5L19 19M5 19l1.5-1.5M17.5 6.5L19 5', press: 'M8 5l11 7-11 7z',
};
const ic = (name, size = 18, w = 2.1) => `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${PATHS[name] ?? PATHS.page}"/></svg>`;
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
/** The page's texts (lang/…/menu.php), and the same ready for HTML. */
const t = (key, also = {}) => String(start.words[key] ?? key).replace(/:([a-z]+)/g, (all, k) => also[k] ?? all);
const te = (key, also) => esc(t(key, also));
const COLOR = { place: '#2b59c3', page: '#7a3ff2', tag: '#0b7a99', group: '#c0357f', course: '#b8620a', section: '#b8620a', article: '#b8620a', ext: '#138a60', url: '#56637a', website: '#0f7f7a', heading: '#3b465c', line: '#66708a' };

let number = 1;
const SIDES = ['header', 'footer'];
const both = (how) => Object.fromEntries(SIDES.map((w) => [w, how(w)]));
let side = location.hash === '#footer' ? 'footer' : 'header'; // the one that's open
const isFoot = () => side === 'footer';
const S = { header: null, footer: null, sel: null, past: [], future: [], typing: null, shut: new Set(), cards: {}, seen: null, turn: 0 };
for (const k of ['own', 'list', 'out']) Object.defineProperty(S, k, { get: () => S[side][k], set: (v) => { S[side][k] = v; } }); // of the open one
let live = null; // the menus everybody sees
const NOTHING = { logo: false, words: '', last: '' };
const numbered = (menus) => both((w) => ({ own: menus[w].own, beside: { ...NOTHING, ...menus[w].beside }, out: [...menus[w].out], list: menus[w].list.map((e) => ({ ...e, id: number++, kids: (e.kids ?? []).map((k) => ({ ...k, id: number++, kids: [] })) })) }));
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
    const beside = Object.keys(NOTHING).filter((k) => x.beside[k] !== y.beside[k]).length;
    return n + beside + (order(x) !== order(y) ? 1 : 0) || (x.own !== y.own ? 1 : 0);
}
const changes = () => differ(live.header, S.header) + differ(live.footer, S.footer);

// ---- what an entry is called ---------------------------------------------------------------------------------------------
const cardOf = (e) => S.cards[e.to] ?? null;
const bare = (url) => String(url ?? '').replace(/^(https?:\/\/|mailto:|tel:)/i, '').replace(/\/$/, '');
const hostOf = (url) => (/^https?:\/\//i.test(url) ? bare(url).split(/[/?#]/)[0].replace(/^www\./i, '').toLowerCase() : '');
const onWebsite = (url) => start.sites.includes(hostOf(url));
const isOurs = (url) => /^\/(?!\/)/.test(url) || [start.host, location.host].includes(hostOf(url));
const kindOf = (e) => (e.to === 'url' ? (onWebsite(e.url) ? 'website' : 'url') : ['line', 'heading'].includes(e.to) ? e.to : cardOf(e)?.website ? 'website' : e.to.split(':')[0]);
const nameOf = (e) => (e.to === 'line' ? t('line') : e.name || cardOf(e)?.name || (e.to === 'url' ? bare(e.url) : '') || t('heading'));
const iconOf = (e) => e.icon || cardOf(e)?.icon || { heading: 'list', line: 'line' }[e.to] || (e.to === 'url' ? (isOurs(e.url) ? 'link' : 'globe') : 'page');
const hasPage = (e) => e.to !== 'heading' && e.to !== 'line';
const firstOf = (e) => e.first || (!e.name && cardOf(e)?.first) || nameOf(e);
const linksIn = (e) => e.kids.filter((k) => hasPage(k)).length;
const isGroup = (e) => e.to === 'heading' || e.kids.length > 0;
const small = () => innerWidth < 1024;

// ---- the frame of the screen ---------------------------------------------------------------------------------------------
root.innerHTML = `
<section class="fwm-state" id="fwm-state" aria-label="${te('changes')}"><p id="fwm-n"></p><div><button type="button" class="fwm-b" id="fwm-undo" aria-label="${te('undo')}">${ic('undo', 18)}<span>${te('undo')}</span></button><button type="button" class="fwm-ib" id="fwm-redo" aria-label="${te('redo')}" title="${te('redo')}">${ic('redo', 18)}</button><button type="button" class="fwm-b is-main" id="fwm-live">${te('put_live')}</button></div></section>
<section class="fwm-pic" id="fwm-pic"><div class="fwm-pt"><div class="fwm-sg" role="group" aria-label="${te('as')}" id="fwm-as"></div>
    <div class="fwm-sg fwm-ww" role="group" aria-label="${te('width')}">${[...start.widths.map((w, i) => [w, t(i ? 'small_computer' : 'computer'), 'desktop', i ? 15 : 18]), [390, t('phone'), 'phone', 18]].map(([w, name, i, s]) => `<button type="button" data-w="${w}" aria-label="${esc(name)}, ${w}">${ic(i, s)}<span>${w}</span></button>`).join('')}</div>
    <button type="button" class="fwm-ib" id="fwm-dark"></button></div><div class="fwm-box" id="fwm-box"></div></section>
<div class="fwm-cols"><section class="fwm-card fwm-lc"><header><div><h2 id="fwm-h"></h2><p id="fwm-hp"></p></div><button type="button" class="fwm-b is-main" id="fwm-add-open">${ic('plus', 18, 2.6)}${te('add')}</button></header>
    <div class="fwm-lw"><ol id="fwm-list" role="list"></ol><div id="fwm-drop" class="fwm-drop" hidden><span></span></div><button type="button" class="fwm-b is-main fwm-jump" id="fwm-live-2">${te('put_live')}</button><div class="fwm-qb" id="fwm-quick"></div></div>
    <footer><button type="button" class="fwm-b" id="fwm-old">${ic('history', 17)}${te('earlier')}</button><button type="button" class="fwm-b" id="fwm-reset">${ic('undo', 17)}${te('reset')}</button><button type="button" class="fwm-b is-bad" id="fwm-throw">${ic('trash', 17)}${te('throw')}</button></footer></section>
<div class="fwm-side"><aside class="fwm-card" id="fwm-aside" aria-label="${te('picked')}"><div id="fwm-set"></div></aside>
    <section class="fwm-card fwm-be" id="fwm-beside" aria-labelledby="fwm-be-h"><header><h2 id="fwm-be-h">${te('beside')}</h2><p>${te('beside_line')}</p></header>
    <button type="button" role="switch" class="fwm-sw" id="fwm-be-logo"><span><b>${te('logo')}</b><small>${te(start.logo ? 'logo_line' : 'logo_none')}</small></span><i></i></button>
    <div class="fwm-fd"><label for="fwm-be-words">${te('words')}</label><textarea id="fwm-be-words" rows="3" maxlength="${start.most[0]}"></textarea><small>${te('words_line')}</small></div>
    <div class="fwm-fd"><label for="fwm-be-last">${te('last')}</label><input id="fwm-be-last" type="text" autocomplete="off" maxlength="${start.most[1]}"><small>${te('last_line')}</small></div>
    ${start.same.length ? `<p class="fwm-nt is-plain">${ic('globe', 18)}<span>${te('same_footer', { sites: new Intl.ListFormat(document.documentElement.lang || 'en').format(start.same) })}</span></p>` : ''}</section></div></div>
<p class="sr-only" role="status" id="fwm-say"></p><div id="fwm-toast"></div>
<dialog id="fwm-add" aria-labelledby="fwm-add-h"><div class="fwm-dh"><h2 id="fwm-add-h" tabindex="-1"></h2><button type="button" class="fwm-x" data-shut aria-label="${te('close')}">${ic('close', 20)}</button></div><div id="fwm-way"></div></dialog>
<dialog id="fwm-ask" aria-labelledby="fwm-ask-h"><div class="fwm-kb"><h2 id="fwm-ask-h"></h2><p id="fwm-ask-p"></p><div id="fwm-ask-x"></div><div class="fwm-kf"><button type="button" class="fwm-b" id="fwm-ask-no"></button><button type="button" class="fwm-b is-main" id="fwm-ask-ok"></button></div></div></dialog>`;
const $ = (id) => document.getElementById(`fwm-${id}`);
$('sides').innerHTML = [['header', 'menu'], ['footer', 'footer']].map(([w, word]) => `<button type="button" data-side="${w}">${ic('dock', 17)}${te(word)}<i hidden><span class="sr-only">, ${te('changed')}</span></i></button>`).join('');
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
function ask({ title, words, yes = '', no = t('leave'), then = null, otherwise = null, more = '' }) {
    $('ask-h').textContent = title; $('ask-p').textContent = words; $('ask-x').innerHTML = more;
    $('ask-ok').textContent = yes; $('ask-ok').hidden = !yes; $('ask-no').textContent = yes ? no : t('close');
    onYes = then; onNo = otherwise;
    $('ask').showModal();
}

// ---- keeping it -----------------------------------------------------------------------------------------------------------
let waiting = null, sending = false, again = false, wrong = '';
const sent = () => both((w) => (S[w].own ? { list: S[w].list.map(({ id, new: fresh, kids, ...e }) => ({ ...e, kids: kids.map(({ id: i, kids: none, new: f, ...k }) => k) })), out: S[w].out, beside: S[w].beside } : null));
/** One that's still being written: a heading without a name, or a web address without the address. */
const unfinished = () => SIDES.flatMap((w) => rows(S[w].list).map((r) => [w, r.it])).find(([, it]) => (it.to === 'heading' && !it.name?.trim()) || (it.to === 'url' && !it.url?.trim()));
function keep(soon = 200) { clearTimeout(waiting); waiting = setTimeout(send, soon); }
async function send() {
    if (sending) { again = true; return; }
    if (unfinished()) return;
    sending = true;
    try {
        const nothing = changes() === 0;
        if (nothing && S.turn === 0) { drawPicture(); return; }
        const answer = nothing ? await wire().throwAway(S.turn) : await wire().keepDraft(sent(), S.turn);
        if (answer.moved) { moved(answer.moved); return; }
        wrong = answer.wrong ?? '';
        if (wrong) { toast(wrong); drawState(); return; }
        S.turn = answer.turn;
        take(answer);
        if (!drag) drawList(); // the end of the drag draws it
        drawAs();
        drawPicture();
    } catch {
        toast(t('no_answer'));
    } finally {
        sending = false;
        if (again) { again = false; keep(0); }
    }
}
/** Somebody else changed the draft meanwhile. Nothing is overwritten without a word, and theirs can be undone back to yours. */
function moved({ by }) {
    const mine = copy();
    ask({
        title: t('moved_title', { by }), words: t('moved_words'), yes: t('moved_theirs'), no: t('moved_mine'),
        then: async () => { const answer = await wire().openAgain(); open(answer); S.past.push(mine); S.future = []; all(); },
        otherwise: async () => { const answer = await wire().openAgain(); S.past.push(JSON.stringify(numbered(answer.menus))); S.future = []; S.cards = { ...answer.cards, ...S.cards }; S.turn = answer.turn; keep(0); drawState(); },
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
const undo = () => step(S.past, S.future, t('undone'));
const redo = () => step(S.future, S.past, t('redone'));

// ---- the line at the top ----------------------------------------------------------------------------------------------------
let going = false, wasLive = false;
const fresh = (w) => { const old = new Set(rows(live[w].list).map((r) => r.it.id)); return rows(S[w].list).map((r) => r.it).filter((e) => hasPage(e) && !old.has(e.id)); };
function drawState() {
    const n = changes(), news = SIDES.flatMap(fresh).length, now = document.activeElement;
    for (const b of $('sides').children) b.querySelector('i').hidden = !differ(live[b.dataset.side], S[b.dataset.side]);
    $('state').className = `fwm-state${wrong ? ' is-wrong' : n ? ' is-not' : ''}`;
    $('n').innerHTML = wrong ? `<b>${te('not_kept')}</b><small>${esc(wrong)}</small>`
        : n ? `<b>${te('not_live')}</b><small>${news === n ? te(n === 1 ? 'new_one' : 'new_many', { n }) : te(n === 1 ? 'change_one' : 'change_many', { n })}<span> ${te('only_you')}</span></small>`
            : `<b>${te(wasLive ? 'live_now' : 'live')}</b><small>${te('live_line')}</small>`;
    $('undo').hidden = !S.past.length; $('redo').hidden = !S.future.length;
    $('live').hidden = $('live-2').hidden = !n; $('live').disabled = !!wrong;
    $('throw').hidden = !n;
    if (now?.hidden) $('add-open').focus({ preventScroll: now.id !== 'fwm-live-2' }); // the button that was pressed has done its work
}
async function goLive() {
    if (going) return;
    going = true;
    try { await publish(); } catch { toast(t('not_put')); } finally { going = false; drawState(); }
}
async function publish() {
    const left = unfinished();
    if (left) {
        [side, S.sel] = [left[0], left[1].id];
        all();
        $(left[1].to === 'heading' ? 'f-name' : 'f-url').focus();
        toast(t(left[1].to === 'heading' ? 'needs_name' : 'needs_address'));
        return;
    }
    clearTimeout(waiting);
    while (sending) await new Promise((r) => setTimeout(r, 60));
    await send(); // what was changed a moment ago goes along
    if (wrong || changes() === 0 || $('ask').open) return;
    const answer = await wire().putLive(S.turn);
    if (answer.moved) { moved(answer.moved); return; }
    const past = S.past;
    open(answer);
    S.past = past; S.future = [];
    wasLive = true;
    all();
    drawPicture();
    toast(t('is_live'), true);
    say(t('is_live'));
}

// ---- the list -------------------------------------------------------------------------------------------------------------
const shut = (e) => e.kids.length > 0 && S.shut.has(e.id);
const many = (n) => (n === 1 ? t('link_one') : t('link_many', { n }));
function aboutRow(it, up) {
    const card = cardOf(it), kind = kindOf(it);
    if (it.to === 'line') return t('line_line');
    if (it.to === 'heading') return t(up ? 'heading' : isFoot() ? 'column' : 'group');
    if (it.to === 'url') return bare(it.url);
    const word = kind === 'ext' ? t('from', { by: card?.by ?? '' }) : start.words.kinds[kind];
    return it.name && card ? t('renamed', { kind: word, name: card.name }) : word;
}
function rowHtml(it, up, i, last) {
    const card = cardOf(it), picked = S.sel === it.id, chips = [], name = nameOf(it);
    if (it.new) chips.push(['new', t('is_new'), 'sparkle']);
    if (card?.state) chips.push([card.state[0], card.state[1], card.state[0] === 'bad' ? 'trash' : 'clock']);
    if (it.hidden) chips.push(['off', t('is_hidden'), 'eye-off']);
    if (it.who) chips.push(['who', start.who[it.who] ?? t('some_roles'), it.who === 'guests' ? 'eye' : 'users']);
    if (card?.only) chips.push(['who', card.only, 'lock']);
    if (it.button) chips.push(['ok', t('is_button'), 'press']);
    if (!up && it.panel === 'wide' && it.kids.length) chips.push(['plain', t('is_wide'), 'dock']);
    if (it.to === 'heading' && !up && !it.kids.length) chips.push(['wait', t('is_empty'), 'clock']);
    const go = (way, icon, off) => `<button type="button" class="fwm-ey" data-go="${way}" data-of="${it.id}" aria-label="${te(way, { name })}"${off ? ' aria-disabled="true"' : ''}>${ic(icon, 18, 2.3)}</button>`;
    return `<li class="fwm-r${up ? ' is-in' : ''}${picked ? ' is-picked' : ''}${it.hidden || card?.state ? ' is-dim' : ''}" data-row="${it.id}"><div class="fwm-rw">
        <button type="button" class="fwm-hn" data-h="${it.id}" aria-label="${te('handle', { name })}">${ic('grip', 20, 3)}</button>
        <button type="button" class="fwm-rm" data-sel="${it.id}" aria-expanded="${picked}"><span class="fwm-ti" style="--k:${COLOR[kindOf(it)]}">${ic(it.to === 'heading' && up ? 'head' : iconOf(it), 18)}</span><span class="fwm-tx"><b class="fwm-nm">${esc(name)}</b><small>${esc(aboutRow(it, up))}${shut(it) ? ` · ${esc(many(linksIn(it)))}` : ''}</small></span></button>
        <span class="fwm-cs">${chips.map(([c, words, icon]) => `<span class="fwm-cp is-${c}">${ic(icon, 13, 2.4)}${esc(words)}</span>`).join('')}</span>
        <span class="fwm-gs">${it.kids.length ? `<button type="button" class="fwm-ey fwm-fo" data-fold="${it.id}" aria-expanded="${!shut(it)}" aria-label="${te('fold', { name })}">${ic('chevron-down', 18, 2.4)}</button>` : ''}${go('up', 'arrow-up', i === 0)}${go('down', 'arrow-down', i === last)}</span></div>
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
    const had = now?.closest('#fwm-list') && !set.contains(now) ? Object.entries(now.dataset).map(([k, v]) => `[data-${k}="${v}"]`).join('') : null;
    const html = S.list.map((it, n) => {
        const fold = end[n] ? `<li class="fwm-fold">${ic('chevron-down', 14, 2.6)}<span>${te('fold_line', { at: end[n].join(t('fold_and')) })}</span></li>` : '';
        const own = hasPage(it) && it.kids.length && !shut(it) ? `<li class="fwm-r is-in is-own" data-own="${it.id}"><div class="fwm-rw"><span class="fwm-hn is-off">${ic('pin', 16)}</span><button type="button" class="fwm-rm" data-sel="${it.id}"><span class="fwm-tx"><b class="fwm-first">${esc(firstOf(it))}</b><small>${te('own_page')}</small></span></button></div></li>` : '';
        return fold + rowHtml(it, null, n, S.list.length - 1) + own + (shut(it) ? '' : it.kids.map((k, i) => rowHtml(k, it, i, it.kids.length - 1)).join(''));
    }).join('') || `<li class="fwm-none">${ic('list', 26)}<b>${te('none')}</b><span>${te('none_line')}</span></li>`;
    if (html === drawn) { drawState(); return; } // the same rows: a finger that's on one right now isn't pulled off it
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
    drawBeside();
    const to = was === undefined || top() === undefined ? y : scrollY + top() - was;
    if (Math.abs(scrollY - to) > 1) scrollTo(0, to);
    if (had) box.querySelector(had)?.focus({ preventScroll: true });
    drawState();
}
/** Things that belong in one place and aren't links: a new group or column, and inside a group a heading or a line. */
function drawQuick() {
    const at = find(S.sel), up = at && !isFoot() ? at.up ?? (isGroup(at.it) ? at.it : null) : null, inside = { in: up && nameOf(up) };
    $('quick').innerHTML = `<button type="button" data-new="top">${ic('plus', 16, 2.6)}${te(isFoot() ? 'add_column' : 'add_group')}</button>${up ? `<button type="button" data-new="heading">${ic('head', 16, 2.4)}${te('add_heading', inside)}</button><button type="button" data-new="line">${ic('line', 16, 2.4)}${te('add_line', inside)}</button>` : ''}`;
}
function addWord(what) {
    const at = find(S.sel), up = at?.up ?? at?.it, it = { to: what === 'line' ? 'line' : 'heading', ...(what === 'line' ? {} : { name: t(what === 'heading' ? 'new_heading' : isFoot() ? 'new_column' : 'new_group') }), id: number++, kids: [] };
    change(() => { what === 'top' ? putIn(side, it) : up.kids.splice(at.up ? at.i + 1 : up.kids.length, 0, it); });
    if (what !== 'top') S.shut.delete(up.id);
    S.sel = it.id;
    all();
    const field = $('f-name');
    field ? (field.focus(), field.select()) : $('list').querySelector(`[data-sel="${it.id}"]`)?.focus();
    $('list').querySelector(`[data-row="${it.id}"]`)?.scrollIntoView({ block: 'nearest' });
}
/** At the end, but before a button that stands last, and a column behind the other columns. */
function putIn(w, it, up = null) {
    const list = up ? up.kids : S[w].list;
    if (w === 'footer' && !up && isGroup(it)) list.splice(list.findLastIndex(isGroup) + 1, 0, it);
    else if (!up && list.at(-1)?.button) list.splice(-1, 0, it);
    else list.push(it);
    S[w].out = S[w].out.filter((l) => l !== it.to);
    S[w].own = true;
}

// ---- the picked one -------------------------------------------------------------------------------------------------------
const toggle = (id, on, title, words) => `<button type="button" role="switch" class="fwm-sw" id="fwm-${id}" aria-checked="${!!on}"><span><b>${te(title)}</b><small>${te(words)}</small></span><i></i></button>`;
const choice = (name, options, value, label) => `<div class="fwm-fd"><span class="fwm-lb" id="fwm-${name}-l">${te(label)}</span><div class="fwm-sg" role="group" aria-labelledby="fwm-${name}-l">${options.map(([v, words, i]) => `<button type="button" data-seg="${name}" data-v="${v}" aria-pressed="${(value || '') === v}">${i ? ic(i, 16) : ''}${te(words)}</button>`).join('')}</div></div>`;
const note = (kind, icon, html) => `<p class="fwm-nt is-${kind}">${ic(icon, 18)}<span>${html}</span></p>`;
const nameHint = (it) => {
    const card = cardOf(it);
    if (!card) return te('name_same');
    if (it.name) return te('name_yours', { name: card.name });
    return te({ place: 'name_ours', ext: 'name_ext' }[card.kind] ?? 'name_own');
};
/** Where a link can stand, as the options of a select: on its own, in a group that's there, or in a new one. */
const places = (w, chosen, without = null) => `<option value="">${te(w === 'footer' ? 'alone_footer' : 'alone_menu')}</option>${S[w].list.filter((e) => e !== without && isGroup(e)).map((e) => `<option value="${e.id}"${String(e.id) === String(chosen) ? ' selected' : ''}>${te('under_group', { name: nameOf(e) })}</option>`).join('')}<option value="new"${chosen === 'new' ? ' selected' : ''}>${te(w === 'footer' ? 'new_column_to' : 'new_group_to')}</option>`;
let openMore = false;
function drawSet() {
    const at = find(S.sel), box = $('set');
    drawQuick();
    drawBeside();
    if (!at) {
        box.innerHTML = `<div class="fwm-pick">${ic('edit', 26)}<b>${te('pick')}</b><p>${te('pick_line')}</p></div>`;
        return;
    }
    const { it, up } = at, card = cardOf(it), kind = it.to.split(':')[0], group = !up && it.kids.length > 0, name = nameOf(it), foot = isFoot();
    const field = (id, label, value, placeholder, hint, most = 40) => `<div class="fwm-fd"><label for="fwm-f-${id}">${te(label)}</label><input id="fwm-f-${id}" data-f="${id}" type="text" autocomplete="off" maxlength="${most}" value="${esc(value)}" placeholder="${esc(placeholder)}"${id === 'url' ? ' inputmode="url" autocapitalize="off" spellcheck="false"' : ''}><small>${hint}</small></div>`;
    const more = [
        !up && !foot && !it.button && it.to !== 'line' ? choice('room', [['first', 'room_first'], ['', 'room_place'], ['last', 'room_last']], it.room, 'room') : '',
        it.to === 'url' ? toggle('s-tab', it.tab, 'tab', 'tab_line') : '',
        !up && !foot && !it.kids.length && hasPage(it) ? toggle('s-button', it.button, 'button', 'button_line') : '',
        foot || it.to === 'line' || (it.to === 'heading' && up) ? '' : `<div class="fwm-fd"><span class="fwm-lb">${te('icon')}</span><div class="fwm-ig" role="group" aria-label="${te('icon')}">${[...new Set([card?.icon, ...start.offered].filter((n) => PATHS[n]))].map((n) => `<button type="button" data-icon="${esc(n)}" aria-pressed="${iconOf(it) === n}" aria-label="${esc(n.replace('-', ' '))}">${ic(n, 18)}</button>`).join('')}</div></div>`,
    ].join('');
    box.innerHTML = `<div class="fwm-sh"><span class="fwm-ti" style="--k:${COLOR[kindOf(it)]}">${ic(iconOf(it), 20)}</span><div><h3>${esc(name)}</h3><p>${esc({ line: t('line_about'), heading: t('heading_about'), url: bare(it.url) }[it.to] ?? [start.words.kinds[kindOf(it)], card?.at].filter(Boolean).join(' · '))}</p></div><button type="button" class="fwm-x" data-do="close" aria-label="${te('close')}">${ic('close', 20)}</button></div>
    ${it.new ? note('new', 'sparkle', `<b>${te('new_from', { by: card?.by ?? '' })}</b> ${te('new_from_line')}`) : ''}
    ${card?.state ? note(card.state[0], card.state[0] === 'bad' ? 'trash' : 'clock', esc(card.state[2])) : ''}
    ${it.to === 'line' ? '' : field('name', 'name', it.name, card?.name ?? (it.to === 'url' ? bare(it.url) : t('name')), nameHint(it))}
    ${it.to === 'url' ? field('url', 'address', it.url, 'https://', te('address_line'), 500) : ''}
    ${group && hasPage(it) ? field('first', foot ? 'first_column' : 'first_group', it.first, card?.first ?? name, te(foot ? 'first_column_line' : 'first_group_line', { name })) : ''}
    ${hasPage(it) && (up ?? it).panel === 'wide' ? field('about', 'about', it.about, card?.line || t('about_hint'), te(card?.line ? 'about_own' : 'about_line'), 80) : ''}
    ${it.to === 'line' || (it.to === 'heading' && (foot || up)) || it.button ? '' : `<div class="fwm-fd"><label for="fwm-f-where">${te('where')}</label>${it.kids.length ? `<p class="fwm-no-w">${te('two_levels')}</p>` : `<select id="fwm-f-where">${places(side, up?.id ?? '', it)}</select>`}</div>`}
    ${group && !foot ? choice('panel', [['', 'panel_list', 'list'], ['wide', 'panel_wide', 'dock']], it.panel, 'panel') + (it.panel === 'wide' ? `<small class="fwm-up">${te('panel_columns')}</small>` : linksIn(it) > 6 ? `<small class="fwm-up">${te('panel_many')}</small>` : '') : ''}
    ${it.to === 'line' ? '' : `<div class="fwm-fd"><label for="fwm-f-who">${te('who')}</label><select id="fwm-f-who">${Object.entries({ ...start.who, ...(it.who && !start.who[it.who] ? { [it.who]: t('some_roles') } : {}) }).map(([v, words]) => `<option value="${esc(v)}"${(it.who || '') === v ? ' selected' : ''}>${esc(words)}</option>`).join('')}${start.more ? `<option value="find">${te('who_other')}</option>` : ''}</select>
        ${card?.only ? note('who', 'lock', `<b>${esc(card.only)}</b> ${te('who_only')}`) : note('plain', 'info', `<b>${te('who_link')}</b> ${esc(start.words.ruled[kind] ?? '')}`)}</div>`}
    ${more ? `<details class="fwm-mo"${openMore ? ' open' : ''}><summary>${te(foot ? 'more_foot' : 'more')}${ic('chevron-down', 18, 2.4)}</summary><div>${more}</div></details>` : ''}
    <div class="fwm-sf">${it.to === 'line' ? '' : `<button type="button" class="fwm-b" data-do="hide">${ic(it.hidden ? 'eye' : 'eye-off', 17)}${te(it.hidden ? 'show' : 'hide')}</button>`}<button type="button" class="fwm-b is-bad" data-do="cut">${ic('trash', 17)}${te('out')}</button></div>`;
}
/** Beside the footer's links. On a wide screen the picked link takes its place. */
function drawBeside() {
    const { logo, words, last } = S.footer.beside;
    $('aside').hidden = small() || (isFoot() && !S.sel);
    $('beside').hidden = !isFoot() || (!small() && !!S.sel);
    $('be-logo').setAttribute('aria-checked', logo);
    for (const [id, value] of [['be-words', words], ['be-last', last]]) if ($(id).value !== value) $(id).value = value;
}

// ---- moving ---------------------------------------------------------------------------------------------------------------
const placed = (id) => { const n = find(id); return t(n.up ? 'placed_in' : 'placed', { name: nameOf(n.it), n: n.i + 1, of: n.list.length, in: n.up && nameOf(n.up) }); };
function move(id, way) {
    const at = find(id);
    if (!at) return;
    const { it, list, i, up } = at, above = S.list[i - 1];
    const may = { up: i > 0, down: i < list.length - 1, in: !up && joins(it, above), out: !!up && it.to !== 'line' }[way];
    if (!may) { say(t(way === 'in' && it.kids.length ? 'has_links' : 'as_far')); return; }
    change(() => {
        list.splice(i, 1);
        if (way === 'up') list.splice(i - 1, 0, it);
        else if (way === 'down') list.splice(i + 1, 0, it);
        else if (way === 'in') above.kids.push(it);
        else S.list.splice(S.list.indexOf(up) + 1, 0, it);
        settle(it);
    });
    arrived(id);
}
/** It stands somewhere else now: the list, the picture and the voice say where. */
function arrived(id) {
    const now = find(id);
    if (now.up) { S.shut.delete(now.up.id); peek(now.up); }
    all();
    say(placed(id));
}
/** "Where it stands": on its own, in a group, or in a new one. */
function stand(id, to) {
    const { it, list, i } = find(id);
    if (to === '' && !find(id).up) return;
    let group = to === '' ? null : S.list.find((e) => String(e.id) === to);
    change(() => {
        list.splice(i, 1);
        if (to === 'new') { group = { to: 'heading', name: t(isFoot() ? 'new_column' : 'new_group'), id: number++, kids: [] }; putIn(side, group); }
        putIn(side, it, group);
        settle(it);
    });
    if (to === 'new') S.sel = group.id;
    arrived(id);
    if (to === 'new') { $('f-name').focus(); $('f-name').select(); } else $('f-where')?.focus();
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
        mark.firstElementChild.textContent = to.up ? t('under', { name: nameOf(to.up) }) : '';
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

// ---- "Add a link" -----------------------------------------------------------------------------------------------------------
// Two ways, side by side: something that's here (or on the website that belongs to it), or a web address. Then its name and where it stands.
let A = null, looking = null, website = null; // website: the pages of the site beside this one, once they're here
const looksLikeAddress = (s) => /^(https?:\/\/|mailto:|tel:)\S+$/i.test(s) || /^\/(?!\/)\S*$/.test(s) || /^[\w.+-]+@[\w-]+(\.[\w-]+)*\.\p{L}{2,}$/iu.test(s) || /^[\p{L}\p{N}-]+(\.[\p{L}\p{N}-]+)*\.\p{L}{2,}(:\d+)?([/?#]\S*)?$/iu.test(s);
/** As it's kept: "example.com/page" is https://example.com/page, a mailbox is mailto:, and an address of this site begins with "/". */
function wholeAddress(s) {
    const v = s.trim();
    if (!looksLikeAddress(v)) return '';
    if (/^(mailto:|tel:|\/)/i.test(v)) return v;
    if (!/^https?:/i.test(v) && /^[^/?#]+@/.test(v)) return `mailto:${v}`;
    const url = /^https?:\/\//i.test(v) ? v : `https://${v}`;
    return isOurs(url) ? `/${url.replace(/^https?:\/\/[^/?#]*\/?/i, '')}` : url;
}
/** "example.com/docs/first-steps" is called "First steps" until somebody writes a better name. */
function guess(url) {
    if (/^(mailto:|tel:)/i.test(url)) return bare(url);
    const path = url.replace(/^https?:\/\/[^/?#]*/i, '').split(/[?#]/)[0].split('/').filter(Boolean);
    let word = path.at(-1)?.replace(/\.[a-z]{2,5}$/i, '') ?? hostOf(url).split('.').at(-2) ?? '';
    try { word = decodeURIComponent(word); } catch { /* it stays as it was typed */ }
    word = word.replace(/[-_\s]+/g, ' ').trim();
    return (word.charAt(0).toLocaleUpperCase() + word.slice(1)).slice(0, 40);
}
const isIn = (w, entry) => rows(S[w].list).find(({ it }) => (entry.to === 'url' ? it.to === 'url' && bare(it.url) === bare(entry.url) : it.to === entry.to));
function openAdd(whom = false) {
    const at = find(S.sel), up = at ? at.up ?? (isGroup(at.it) ? at.it : null) : null;
    A = { whom, way: 'in', q: '', url: '', name: '', own: false, got: null, thing: null, found: null, to: both((w) => ({ on: w === side, under: w === side ? up?.id ?? '' : '', name: '' })) };
    $('add-h').textContent = t(whom ? 'who_find' : 'add');
    drawAdd();
    lookFor('');
    $('add').showModal();
    small() ? $('add-h').focus() : $('q').focus();
    if (website === null && start.sites.length && !whom) {
        website = [];
        fetch(start.website, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : [])).then((pages) => { website = pages; if (A && $('found')) drawFound(); }).catch(() => { website = null; });
    }
}
const chooser = (attrs, kind, icon, name, line, also = '') => `<button type="button" class="fwm-ar" ${attrs}><span class="fwm-ti" style="--k:${COLOR[kind]}">${ic(icon, 18)}</span><span class="fwm-tx"><b>${esc(name)}</b><small>${esc(line)}</small></span>${also}</button>`;
function drawFound() {
    const q = A.q.trim(), low = q.toLocaleLowerCase(), yours = [], site = [];
    let more = false;
    for (const { kind, more: some, links } of A.found?.kinds ?? []) {
        more ||= some;
        for (const [link, card] of Object.entries(links)) {
            const word = card.website ? start.words.kinds.website : kind === 'ext' ? t('from', { by: card.by }) : start.words.kinds[kind], here = A.whom ? null : isIn(side, card.url ? { to: 'url', url: card.url } : { to: link });
            (card.website ? site : yours).push([card.name.toLocaleLowerCase().startsWith(low), chooser(`data-got="${esc(link)}"`, card.website ? 'website' : kind, card.icon, card.name, [card.state?.[1] ?? card.only ?? word, card.at].filter(Boolean).join(' · '), here ? `<span class="fwm-cp is-ok">${ic('check', 13, 2.8)}${te(isFoot() ? 'in_footer' : 'in_menu')}</span>` : '')]);
        }
    }
    if (!A.whom) for (const [i, p] of (website ?? []).entries()) if (!q || p.name.toLocaleLowerCase().includes(low) || bare(p.url).toLocaleLowerCase().includes(low)) site.push([p.name.toLocaleLowerCase().startsWith(low), chooser(`data-page="${i}"`, 'website', 'globe', p.name, `${start.words.kinds.website} · ${bare(p.url)}`)]);
    const part = (title, some) => (some.length ? `<h3>${te(title)}</h3>${some.sort((a, b) => b[0] - a[0]).map(([, html]) => html).join('')}` : ''); // what begins with the words comes first
    const parts = [part('website', site), part('yours', yours)];
    const typed = looksLikeAddress(q) && !A.whom ? chooser('data-web', 'url', 'globe', t('use_address', { address: q }), t('web')) : '';
    $('found').innerHTML = typed + ((q ? parts : parts.reverse()).join('') || (A.found === null ? `<p class="fwm-no">${te('wait')}</p>` : typed ? '' : `<p class="fwm-no">${ic('search', 24)}<b>${te('nothing', { q })}</b></p>`)) + (more ? `<p class="fwm-more">${te('more_there')}</p>` : '');
}
async function lookFor(q) {
    const mine = (looking = {});
    try {
        const answer = await wire().findLinks(q, A.whom);
        if (looking !== mine || !A) return; // a newer question is on its way
        for (const k of answer.kinds) Object.assign(S.cards, k.links);
        A.found = answer;
        if (A.way === 'web') { A.thing = answer.own ? Object.entries(answer.kinds[0]?.links ?? {})[0] ?? null : null; drawFollows(); drawGo(); } else if ($('found')) drawFound();
    } catch { toast(t('no_search')); }
}
/** What this link is, as an entry. An address of something on this site is the thing itself. */
const entryOf = () => (A.got ? A.got.entry : A.thing ? { to: A.thing[0] } : { to: 'url', url: wholeAddress(A.url) });
function whereHtml() {
    return `<div class="fwm-wh" role="group" aria-labelledby="fwm-wh"><p class="fwm-lb" id="fwm-wh">${te('where_to')}</p>${SIDES.map((w) => {
        const to = A.to[w], foot = w === 'footer';
        return `<div class="fwm-wo${to.on ? ' is-on' : ''}"><label><input type="checkbox" data-on="${w}"${to.on ? ' checked' : ''}>${te(foot ? 'in_footer' : 'in_menu')}</label><select data-under="${w}" aria-label="${te(foot ? 'where_footer' : 'where_menu')}"${to.on ? '' : ' disabled'}>${places(w, to.under)}</select>
            ${to.on && to.under === 'new' ? `<input type="text" data-group="${w}" maxlength="40" autocomplete="off" value="${esc(to.name)}" placeholder="${te(foot ? 'column_name' : 'group_name')}" aria-label="${te(foot ? 'column_name' : 'group_name')}">` : ''}<small data-there="${w}" hidden></small></div>`;
    }).join('')}</div>`;
}
const endHtml = () => `${nameField()}${whereHtml()}<div class="fwm-kf"><button type="button" class="fwm-b" data-shut>${te('cancel')}</button><button type="button" class="fwm-b is-main" id="fwm-go"></button></div>`;
const nameField = () => `<div class="fwm-fd"><label for="fwm-a-name">${te('name')}</label><input id="fwm-a-name" type="text" autocomplete="off" maxlength="40" value="${esc(A.name)}" placeholder="${te('name_hint')}"></div>`;
function drawAdd() {
    const way = (which, icon, line) => `<button type="button" data-way="${which}" aria-pressed="${A.way === which}">${ic(icon, 22)}<b>${te(which)}</b><small>${te(line)}</small></button>`;
    const search = `<label class="fwm-lb" for="fwm-q">${te(A.whom ? 'who_find_hint' : 'look_for')}</label><div class="fwm-qs">${ic('search', 19)}<input id="fwm-q" type="text" enterkeyhint="search" value="${esc(A.q)}" placeholder="${A.whom ? '' : te('look_hint')}" autocomplete="off" autocapitalize="off" spellcheck="false"></div><div id="fwm-found" tabindex="-1"></div>`;
    $('way').innerHTML = A.whom ? search
        : A.got ? `<div class="fwm-got"><span class="fwm-ti" style="--k:${COLOR[A.got.kind]}">${ic(A.got.icon, 18)}</span><span class="fwm-tx"><b>${esc(A.got.name)}</b><small>${esc(A.got.line)}</small></span><button type="button" class="fwm-b" data-other>${te('other_one')}</button></div>${endHtml()}`
            : `<div class="fwm-ways" role="group" aria-label="${te('kind')}">${way('in', 'chat', start.sites.length ? 'in_line_website' : 'in_line')}${way('web', 'globe', 'web_line')}</div>${A.way === 'in' ? `${search}<button type="button" class="fwm-b fwm-el" data-web>${ic('globe', 18)}${te('not_in')}</button>`
                : `<div class="fwm-fd"><label for="fwm-a-url">${te('address')}</label><input id="fwm-a-url" type="text" inputmode="url" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="500" value="${esc(A.url)}" placeholder="${te('address_hint')}"><small id="fwm-a-follows" hidden></small></div>${endHtml()}`}`;
    if ($('found')) drawFound();
    drawFollows();
    drawGo();
}
function drawFollows() {
    const el = $('a-follows');
    if (!el) return;
    el.hidden = !A.thing;
    el.textContent = A.thing ? t('follows', { name: A.thing[1].name }) : '';
    if (A.thing && !A.own) { A.name = A.thing[1].name; $('a-name').value = A.name; }
}
function drawGo() {
    const go = $('go'), { header, footer } = A.to;
    if (!go) return;
    const entry = entryOf();
    for (const el of root.querySelectorAll('[data-there]')) {
        const there = entry.to !== 'url' || entry.url ? isIn(el.dataset.there, entry) : null;
        el.hidden = !there;
        el.textContent = !there ? '' : there.up ? t('there_in', { name: nameOf(there.up) }) : t('there');
    }
    go.disabled = !(A.name.trim() && (A.got || wholeAddress(A.url)) && (header.on || footer.on) && SIDES.every((w) => !A.to[w].on || A.to[w].under !== 'new' || A.to[w].name.trim()));
    go.innerHTML = ic('plus', 18, 2.6) + te(header.on && footer.on ? 'go_both' : 'go');
}
function pick(link) {
    const card = S.cards[link], kind = card.website ? 'website' : link.split(':')[0];
    A.got = { entry: card.url ? { to: 'url', url: card.url } : { to: link }, name: card.name, icon: card.icon, kind, line: [kind === 'ext' ? t('from', { by: card.by }) : start.words.kinds[kind], card.at].filter(Boolean).join(' · ') };
    chosen();
}
function chosen() {
    A.name = A.got.entry.to === 'url' ? A.got.name.slice(0, 40).trim() : A.got.name; // an address has only the name it gets here
    drawAdd();
    $('go').focus();
    $('go').scrollIntoView({ block: 'nearest' });
}
function toWeb(url = '') {
    A.way = 'web'; A.url = url; A.thing = null;
    if (!A.own) A.name = wholeAddress(url) ? guess(wholeAddress(url)) : '';
    drawAdd();
    const field = $('a-url');
    field.focus();
    field.setSelectionRange(field.value.length, field.value.length);
    askWhose();
}
/** An address of this site: whatever is there is linked itself, so the link follows it. */
let typed;
function askWhose() {
    clearTimeout(typed);
    looking = null;
    const url = wholeAddress(A.url);
    A.thing = null;
    drawFollows();
    if (url.startsWith('/')) typed = setTimeout(() => lookFor(url), 250);
}
function put() {
    const entry = entryOf(), name = A.name.trim(), known = cardOf(entry)?.name, on = SIDES.filter((w) => A.to[w].on), ids = {};
    const it = { ...entry, ...(name === known ? {} : { name }), ...(entry.to === 'url' && /^https?:/i.test(entry.url) && !onWebsite(entry.url) ? { tab: true } : {}) };
    change(() => {
        for (const w of on) {
            const to = A.to[w], one = { ...it, id: number++, kids: [] };
            let up = S[w].list.find((e) => String(e.id) === String(to.under)) ?? null;
            if (to.under === 'new') { up = { to: 'heading', name: to.name.trim(), id: number++, kids: [] }; putIn(w, up); }
            if (up) S.shut.delete(up.id);
            putIn(w, one, up);
            ids[w] = one.id;
        }
    });
    if (!ids[side]) side = on[0];
    S.sel = small() ? null : ids[side];
    $('add').close();
    all();
    const row = $('list').querySelector(`[data-row="${ids[side]}"]`);
    if (row.getBoundingClientRect().bottom > innerHeight - 110 || row.getBoundingClientRect().top < 160) row.scrollIntoView({ block: 'center' }); // clear of the line at the top and of what's said at the bottom
    row.querySelector('[data-sel]').focus({ preventScroll: true });
    row.classList.add('is-just');
    peek(find(ids[side]).up);
    toast(t(on.length > 1 ? 'added_both' : on[0] === 'footer' ? 'added_footer' : 'added_menu', { name }));
    say(t(on.length > 1 ? 'added_both' : on[0] === 'footer' ? 'added_footer' : 'added_menu', { name }));
}
/** In many countries "Privacy" has to be easy to find, so before the footer's last one goes, it asks. */
function sure(it, title, yes, then) {
    const seen = isFoot() ? rows(S.list).filter((r) => r.it.to === 'place:privacy' && !r.it.hidden && !r.up?.hidden).map((r) => r.it) : [];
    if (seen.length && seen.every((e) => e === it || it.kids.includes(e))) ask({ title: t(title, { name: nameOf(seen[0]) }), words: t('privacy_words'), yes, then });
    else then();
}
const hide = (it, then) => (it.hidden ? then() : sure(it, 'privacy_hide', t('hide'), then));
function cut() {
    const { it, list, i } = find(S.sel), name = nameOf(it);
    change(() => {
        list.splice(i, 1);
        S.out = [...new Set([...S.out, ...[it, ...it.kids].map((e) => e.to).filter((l) => l.startsWith('ext:'))])]; // or it would come back at the end by itself
    });
    S.sel = null;
    all();
    toast(t('is_out', { name }));
    say(t('is_out', { name }));
    $('undo').focus({ preventScroll: true });
}

// ---- the picture: the real header, in a frame -------------------------------------------------------------------------------
const P = { as: 'guest', w: innerWidth < 700 ? 390 : start.widths[0], dark: null, open: null, menu: false, over: false }; // over: it opened by itself for a moment, and lies over the list
const isDark = () => P.dark ?? document.documentElement.classList.contains('dark');
let frame = null, next = null, peeking = null;
function drawAs() {
    const as = S.seen?.as ?? {};
    if (!as[P.as]) P.as = Object.keys(as)[0] ?? 'guest'; // a closed community shows visitors no menu
    $('as').innerHTML = Object.entries(as).map(([v, words]) => `<button type="button" data-as="${esc(v)}" aria-pressed="${P.as === v}">${esc(words)}</button>`).join('');
    root.querySelectorAll('[data-w]').forEach((b) => b.setAttribute('aria-pressed', +b.dataset.w === P.w));
    $('dark').innerHTML = ic(isDark() ? 'sun' : 'moon', 19);
    $('dark').setAttribute('aria-label', t(isDark() ? 'see_light' : 'see_dark'));
}
/** The next picture loads behind the one that's there and takes its place when it's ready, so nothing flickers. */
function drawPicture() {
    const f = document.createElement('iframe');
    P.side = side;
    f.title = t(isFoot() ? 'picture_footer' : 'picture_menu');
    f.src = `${start.picture}?which=${side}&as=${encodeURIComponent(P.as)}&dark=${isDark() ? 'dark' : 'light'}&v=${S.turn}`;
    f.className = 'is-next';
    next?.remove();
    next = f;
    f.addEventListener('load', () => {
        if (next !== f) return;
        const page = f.contentDocument;
        page.addEventListener('click', (e) => { if (e.target.closest('a, button[type=submit]')) e.preventDefault(); }, true);
        page.addEventListener('submit', (e) => e.preventDefault(), true);
        page.addEventListener('toggle', ({ target }) => {
            if (frame !== f) return;
            if (target.matches('nav details')) P.open = target.open ? target.firstElementChild.textContent.trim() : P.open === target.firstElementChild.textContent.trim() ? null : P.open;
            else if (target.querySelector(':scope > .fw-phone')) P.menu = target.open;
            size();
        }, true);
        page.fonts.ready.then(() => { if (next !== f) return; frame?.remove(); f.className = ''; frame = f; next = null; markNew(); openIt(); size(); });
    });
    $('box').append(f);
    size();
}
/** What isn't live yet is marked in the picture, and the group it's in. */
function markNew() {
    const page = frame.contentDocument, news = fresh(side).map((e) => (e.to === 'url' ? bare(new URL(e.url, location.origin).href) : cardOf(e)?.at));
    for (const a of page.querySelectorAll('nav a[href], .fw-phone a[href]')) if (news.includes(bare(a.href))) { a.classList.add('fwm-fresh'); a.closest('details:not(:has(> .fw-phone))')?.firstElementChild.classList.add('fwm-fresh'); }
}
function openIt() {
    const page = frame?.contentDocument;
    if (!page) return;
    const phone = page.querySelector('header details:has(> .fw-phone)');
    if (phone && P.w < 640) phone.open = P.menu;
    for (const s of page.querySelectorAll(P.w < 640 ? '.fw-phone details > summary' : 'header nav details > summary')) if (s.textContent.trim() === P.open) s.parentElement.open = true;
}
function size() {
    const box = $('box'), pic = $('pic'), scale = Math.min(1, box.clientWidth / P.w);
    for (const f of [frame, next]) if (f) { f.style.width = `${P.w}px`; f.style.transform = `scale(${scale})`; f.style.marginInlineStart = `${Math.max(0, (box.clientWidth - P.w) / 2)}px`; }
    const page = frame?.contentDocument;
    if (!page?.body) return;
    const panels = [...page.querySelectorAll('header details[open] > .fw-card')].map((p) => p.getBoundingClientRect().bottom), closed = page.querySelector('footer')?.offsetHeight ?? (P.w < 640 ? 112 : 170), tall = Math.max(closed, ...panels.map((b) => b + 28));
    for (const f of [frame, next]) if (f) f.style.height = `${tall}px`;
    box.style.height = `${tall * scale}px`;
    pic.classList.toggle('is-over', P.over && tall > closed);
    pic.style.marginBottom = P.over && tall > closed ? `${(closed - tall) * scale}px` : '';
}
function shutPicture() {
    clearTimeout(peeking);
    Object.assign(P, { open: null, menu: false, over: false });
    frame?.contentDocument.querySelectorAll('header details[open]').forEach((d) => { d.open = false; });
    size();
}
/** After something went into a group: if the picture is in sight, it shows for a moment where it is. */
function peek(up) {
    if (isFoot() || (!up && P.w >= 640) || $('pic').getBoundingClientRect().bottom < 180) return;
    Object.assign(P, { open: up && nameOf(up), menu: P.w < 640, over: true });
    clearTimeout(peeking);
    peeking = setTimeout(shutPicture, 3600);
}

function drawSide() {
    $('h').textContent = t(isFoot() ? 'your_footer' : 'your_menu');
    $('hp').textContent = t(isFoot() ? 'footer_line' : 'menu_line');
    for (const b of $('sides').children) b.setAttribute('aria-pressed', b.dataset.side === side);
    if (location.hash !== (isFoot() ? '#footer' : '')) history.replaceState(history.state, '', isFoot() ? '#footer' : location.pathname + location.search);
    if (P.side !== side) { Object.assign(P, { open: null, menu: false, over: false }); drawPicture(); }
}
function all() { drawAs(); drawSide(); drawList(); drawSet(); size(); }

// ---- what people do -------------------------------------------------------------------------------------------------------
// VoiceOver counts a button under the line at the top as seen. With the distances in the stylesheet it comes out from there.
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
    if (d.as !== undefined) { P.as = d.as; shutPicture(); drawAs(); drawPicture(); }
    else if (d.w) { shutPicture(); P.w = +d.w; drawAs(); size(); }
    else if (b.id === 'fwm-dark') { P.dark = !isDark(); drawAs(); drawPicture(); }
    else if (d.sel) {
        if (Date.now() - dropped < 250) return;
        const id = +d.sel;
        S.sel = S.sel === id ? null : id;
        S.typing = null;
        drawList(); drawSet();
        $('aside').scrollTop = 0;
    } else if (d.fold) { const id = +d.fold; S.shut.has(id) ? S.shut.delete(id) : S.shut.add(id); drawList(); }
    else if (d.go) { const id = +d.of; move(id, d.go); $('list').querySelector(`[data-go="${d.go}"][data-of="${id}"]`)?.focus(); }
    else if (d.seg) { change(() => { at.it[d.seg] = d.v; }); if (d.seg === 'panel') peek(at.it); all(); root.querySelector(`[data-seg="${d.seg}"][data-v="${d.v}"]`)?.focus(); }
    else if (d.icon) { change(() => { if (d.icon === cardOf(at.it)?.icon) delete at.it.icon; else at.it.icon = d.icon; }); all(); root.querySelector(`[data-icon="${d.icon}"]`)?.focus(); }
    else if (b.id === 'fwm-s-tab') { change(() => { at.it.tab = !at.it.tab; }); all(); $('s-tab').focus(); }
    else if (b.id === 'fwm-s-button') { change(() => { const on = !at.it.button; for (const x of S.list) delete x.button; if (on) { at.it.button = true; delete at.it.room; } }); all(); $('s-button').focus(); }
    else if (b.id === 'fwm-be-logo') { change(() => { S.footer.beside.logo = !S.footer.beside.logo; }); drawBeside(); drawState(); }
    else if (d.do === 'close') { const id = S.sel; S.sel = null; drawList(); drawSet(); $('list').querySelector(`[data-sel="${id}"]`)?.focus(); }
    else if (d.do === 'hide') hide(at.it, () => { change(() => { at.it.hidden = !at.it.hidden; }); all(); root.querySelector('[data-do=hide]')?.focus(); say(t(at.it.hidden ? 'said_hidden' : 'said_shown')); });
    else if (d.do === 'cut') sure(at.it, 'privacy_out', t('out'), cut);
    else if (d.new) addWord(d.new);
    else if (b.id === 'fwm-add-open') openAdd();
    else if (d.shut !== undefined) $('add').close();
    else if (d.way) { if (d.way === 'web') toWeb(looksLikeAddress(A.q.trim()) ? A.q.trim() : A.url); else { A.way = 'in'; drawAdd(); lookFor(A.q.trim()); $('q').focus(); } }
    else if (d.web !== undefined) toWeb(looksLikeAddress(A.q.trim()) ? A.q.trim() : '');
    else if (d.other !== undefined) { A.got = null; A.name = ''; A.own = false; drawAdd(); $('q')?.focus(); }
    else if (d.got && A.whom) { start.who[d.got] = t('who_group', { name: S.cards[d.got].name }); change(() => { at.it.who = d.got; }); $('add').close(); all(); $('f-who').focus(); }
    else if (d.got) pick(d.got);
    else if (d.page) { const page = website[+d.page]; A.got = { entry: { to: 'url', url: page.url }, name: page.name, icon: 'globe', kind: 'website', line: `${start.words.kinds.website} · ${bare(page.url)}` }; chosen(); }
    else if (b.id === 'fwm-go') put();
    else if (b.id === 'fwm-ask-ok') { const f = onYes; onYes = onNo = null; $('ask').close(); f?.(); }
    else if (b.id === 'fwm-ask-no') { const f = onNo; onYes = onNo = null; $('ask').close(); f?.(); }
    else if (b.id === 'fwm-undo') undo();
    else if (b.id === 'fwm-redo') redo();
    else if (b.id === 'fwm-throw') ask({ title: t('throw_title'), words: t('throw_words'), yes: t('throw_yes'), then: () => { S.past.push(copy()); S.future = []; load(JSON.stringify(live)); wrong = ''; keep(0); all(); toast(t('thrown')); } });
    else if (b.id === 'fwm-live' || b.id === 'fwm-live-2') goLive();
    else if (b.id === 'fwm-reset') ask({ title: t(isFoot() ? 'reset_footer' : 'reset_menu'), words: t(isFoot() ? 'reset_footer_words' : 'reset_menu_words'), yes: t('reset_yes'), then: () => beginning([side]) });
    else if (b.id === 'fwm-old') earlier();
    else if (d.old !== undefined) {
        $('ask').close();
        if (d.old === '') { beginning(); return; }
        const answer = await wire().earlierMenu(+d.old);
        if (answer) bring(answer, t('earlier_done'));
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
async function beginning(sides) { bring(await wire().earlierMenu(0), t('reset_done'), sides); }
async function earlier() {
    const some = await wire().earlierMenus(), ours = SIDES.some((w) => live[w].own);
    const rowsOf = [...some.map((v, n) => [v.id, v.when, `${v.by} · ${many(v.links)}`, n === 0 && S.turn >= 0 && ours]), ['', t('earlier_first'), t('earlier_ours'), !ours]];
    ask({ title: t('earlier'), words: t('earlier_words'), more: `<ul class="fwm-old" role="list">${rowsOf.map(([id, when, line, now]) => `<li><span><b>${esc(when)}</b><small>${esc(line)}</small></span>${now ? `<span class="fwm-cp is-ok">${ic('check', 13, 2.8)}${te('earlier_live')}</span>` : `<button type="button" class="fwm-b" data-old="${id}">${te('earlier_look')}</button>`}</li>`).join('')}</ul>` });
}
$('ask').addEventListener('close', () => { onYes = onNo = null; }); // Escape decides nothing
$('add').addEventListener('close', () => { A = null; looking = null; clearTimeout(typed); });
$('set').addEventListener('toggle', ({ target }) => { if (target.matches('.fwm-mo')) openMore = target.open; }, true);
root.addEventListener('input', (e) => {
    const { id, value, dataset } = e.target;
    if (id === 'fwm-q') {
        A.q = value;
        if (!A.whom && looksLikeAddress(value.trim()) && (/^(https?:\/\/|\/)./i.test(value.trim()) || e.inputType === 'insertFromPaste')) { toWeb(value.trim()); return; }
        drawFound(); clearTimeout(typed); typed = setTimeout(() => lookFor(value.trim()), 250);
    } else if (id === 'fwm-a-url') {
        A.url = value;
        if (!A.own) { A.name = wholeAddress(value) ? guess(wholeAddress(value)) : ''; $('a-name').value = A.name; }
        askWhose(); drawGo();
    } else if (id === 'fwm-a-name') { A.name = value; A.own = value !== ''; drawGo(); }
    else if (dataset.group) { A.to[dataset.group].name = value; drawGo(); }
    else if (id === 'fwm-be-words' || id === 'fwm-be-last') { change(() => { S.footer.beside[id.slice(7)] = value; }, id); drawState(); }
    if (!dataset.f) return;
    const at = dataset.f, it = find(S.sel)?.it;
    if (!it) return;
    change(() => { if (value.trim()) it[at] = value; else if ((it.to === 'heading' && at === 'name') || at === 'url') it[at] = ''; else delete it[at]; }, at + it.id);
    const row = $('list').querySelector(`[data-row="${it.id}"]`), own = $('list').querySelector(`[data-own="${it.id}"] .fwm-first`);
    row.querySelector('.fwm-nm').textContent = nameOf(it);
    drawn = '';
    if (own) own.textContent = firstOf(it);
    if (at === 'name') { $('set').querySelector('h3').textContent = nameOf(it); e.target.nextElementSibling.innerHTML = nameHint(it); }
    drawState();
});
root.addEventListener('change', ({ target }) => {
    const { id, value, dataset } = target;
    if (id === 'fwm-f-who' && value === 'find') { target.value = find(S.sel).it.who || ''; openAdd(true); }
    else if (id === 'fwm-f-who') { const { it } = find(S.sel); change(() => { it.who = value; }); all(); $('f-who').focus(); }
    else if (id === 'fwm-f-where') stand(S.sel, value);
    else if (dataset.on || dataset.under) {
        const w = dataset.on ?? dataset.under;
        if (dataset.on) A.to[w].on = target.checked; else A.to[w].under = value;
        root.querySelector('.fwm-wh').outerHTML = whereHtml();
        drawGo();
        root.querySelector(value === 'new' ? `[data-group="${w}"]` : dataset.on ? `[data-on="${w}"]` : `[data-under="${w}"]`)?.focus();
    }
    if (dataset.f || id.startsWith('fwm-be-')) S.typing = null;
});
root.addEventListener('pointerdown', (e) => { const h = e.target.closest('[data-h]'); if (h && e.button === 0) { h.setPointerCapture(e.pointerId); dragStart(e, +h.dataset.h); } });
root.addEventListener('pointermove', dragMove);
root.addEventListener('pointerup', () => dragEnd(true));
root.addEventListener('pointercancel', () => dragEnd(false));
root.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && drag) { dragEnd(false); return; }
    if (e.key === 'Enter' && !e.isComposing && e.target.id === 'fwm-q') { e.preventDefault(); $('found').querySelector('button')?.click(); return; }
    if (e.key === 'Enter' && !e.isComposing && e.target.matches('#fwm-way input[type=text]')) { e.preventDefault(); if (!$('go').disabled) put(); return; }
    const h = e.target.closest('[data-h]'), rtl = getComputedStyle(root).direction === 'rtl';
    const way = h && { ArrowUp: 'up', ArrowDown: 'down', [rtl ? 'ArrowLeft' : 'ArrowRight']: 'in', [rtl ? 'ArrowRight' : 'ArrowLeft']: 'out' }[e.key];
    if (way) { e.preventDefault(); move(+h.dataset.h, way); $('list').querySelector(`[data-h="${h.dataset.h}"]`)?.focus(); return; }
    if (h && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); S.sel = +h.dataset.h; drawList(); drawSet(); return; }
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'z' && !e.target.matches('input, select, textarea')) { e.preventDefault(); e.shiftKey ? redo() : undo(); }
});
let wide = innerWidth;
addEventListener('resize', () => { if (innerWidth !== wide) { wide = innerWidth; drawn = ''; drawList(); drawBeside(); } size(); });
addEventListener('beforeunload', (e) => { if (sending || wrong) e.preventDefault(); });

open(start);
all();
if (start.by && S.turn > 0) toast(t('draft_of', { by: start.by }));
