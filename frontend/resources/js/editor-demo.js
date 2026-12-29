// A little editor that plays by itself: words are typed, turn into what they say, get selected, the bar comes up, the "/"
// menu opens. For looking at only (hidden from screen readers): whoever shows it says the same in words beside it.
//   const demo = play(el, { words, icon, touch, highlight, steps, ended }); demo.stop();  (demo.fit() after making it smaller)
// words: lang/first-look.php. icon(name): the editor's own icons (editor.js). steps: any of the ones below, in order.
// It takes the width of its place, from 240 px; small: its height too, so the page never moves. It starts once it's in
// sight and says "fw-demo-done" on el at the end. Someone who asks for less motion gets the steps as still pictures (still: always).
import '../css/editor-demo.css';

export const calm = matchMedia('(prefers-reduced-motion: reduce)');
const make = (tag, cls, ...inside) => {
    const el = document.createElement(tag);
    if (cls) el.className = cls;
    el.append(...inside);
    return el;
};
const drawn = (cls, svg) => { const el = make('span', cls); el.innerHTML = svg; return el; };
const DESK = ['heading', 'select', 'list', 'slash', 'draft'];
const TOUCH = ['list', 'select', 'slash', 'draft'];
const SPARKS = ['#2b59c3', '#e5484d', '#f5a524', '#30a46c', '#8e4ec6'];

export function play(el, { words, icon, touch = false, highlight = false, steps = touch ? TOUCH : DESK, small = false, still = calm.matches, ended = () => {} }) {
    const own = words[touch ? 'touch' : 'desk'];
    const key = (text) => make('kbd', 'fw-demo-key', text);
    let run = 0;

    el.classList.add('fw-demo');
    el.classList.toggle('is-touch', touch);
    el.classList.toggle('is-small', small);
    const finish = () => { ended(); el.dispatchEvent(new CustomEvent('fw-demo-done', { bubbles: true })); };
    el.setAttribute('aria-hidden', 'true');

    // The bar, with everything the real one has.
    const inline = ['bold', 'italic', 'underline', 'strike', 'code', ...(highlight ? ['marker'] : []), 'link'];
    const blocks = ['bullet', 'ordered', 'checklist', 'quote'];
    const line = () => make('i', 'fw-demo-line');
    const buttons = (names) => names.map((name) => { const b = drawn('fw-demo-button', icon(name)); b.dataset.is = name; return b; });
    const bar = make('div', 'fw-demo-bar', make('b', '', words.text), line(), ...(touch ? [...buttons(blocks), line(), ...buttons(inline.slice(0, 5))] : [...buttons(inline), line(), ...buttons(blocks), line(), ...buttons(['more'])]));

    if (still) {
        const say = words.still;
        const row = (left, right, how) => make('li', '', make('span', 'fw-demo-how', ...left), make('span', '', right, make('small', '', how)));
        const some = make('span', 'fw-demo-bar', ...buttons(['bold', 'italic', 'underline', 'link', 'bullet']));
        some.firstChild.classList.add('is-on');
        const has = (step) => steps.includes(step);
        const list = make('ol', 'fw-demo-stills',
            ...(!has('heading') ? [] : [row([key('#'), key('#'), key(words.keys.space)], make('b', 'fw-demo-big', say.heading), say.heading_how)]),
            ...(has('select') ? [row([make('span', 'fw-demo-marked', say.words)], some, touch ? say.words_how_touch : say.words_how)] : []),
            ...(has('list') ? [row(touch ? [make('span', 'fw-demo-bar', ...buttons(['bullet']))] : [key('-'), key(words.keys.space)], make('span', 'fw-demo-dot', say.list), touch ? say.list_how_touch : say.list_how)] : []),
            ...(has('slash') ? [row([key('/')], make('span', 'fw-demo-row', ...['heading', 'bullet', 'checklist', 'quote'].map((name) => drawn('fw-demo-tile', icon(name)))), say.menu_how)] : []));
        el.replaceChildren(list, ...(has('draft') ? [make('p', 'fw-demo-saved-line', make('b', '', `✓ ${words.saved}`), ` ${say.draft}`)] : []));
        finish();
        return { stop() {}, again() {}, fit() {} };
    }

    const page = make('div', 'fw-demo-page');
    const caret = make('i', 'fw-demo-caret');
    const saved = make('b', 'fw-demo-saved', `✓ ${words.saved}`);
    const menu = make('div', 'fw-demo-menu', ...['heading', 'bullet', 'checklist', 'quote'].map((name) => make('span', '', drawn('fw-demo-tile', icon(name)), words.items[name])));
    const pointer = make('span', 'fw-demo-pointer');
    if (!touch) pointer.innerHTML = '<svg width="24" height="26" viewBox="0 0 24 26"><path d="M4 2l15 12-7 1 4 8-3.6 1.6-3.8-7.8L4 21z" fill="#fff" stroke="#10182a" stroke-width="1.8" stroke-linejoin="round"/></svg>';
    const stage = make('div', 'fw-demo-stage', page, ...(touch || small ? [] : [make('div', 'fw-demo-foot', drawn('', icon('format')), drawn('', icon('emoji')))]), saved, bar, menu, pointer);
    const progress = make('div', 'fw-demo-progress', ...steps.map(() => make('i')));
    const keys = make('span', 'fw-demo-keys');
    const caption = make('span');
    el.replaceChildren(stage, progress, make('div', 'fw-demo-says', keys, caption));

    const wait = (ms, id = run) => new Promise((ok, no) => { setTimeout(() => (id === run && el.isConnected ? ok() : no(run)), ms); });
    const rtl = () => getComputedStyle(el).direction === 'rtl';
    const spot = (what) => {
        const [a, b] = [stage.getBoundingClientRect(), what.getBoundingClientRect()];
        return { x: b.left - a.left - stage.clientLeft, y: b.top - a.top - stage.clientTop, w: b.width, h: b.height };
    };
    const fits = () => { while (page.scrollHeight > page.clientHeight + 2 && page.children.length > 1) page.firstChild.remove(); };
    const say = (text, ...labels) => { caption.textContent = text; keys.replaceChildren(...labels.map(key)); };
    const press = async (n) => {
        const k = keys.children[n];
        k.classList.add('is-down');
        await wait(130);
        k.classList.remove('is-down');
        await wait(70);
    };
    const type = async (into, text) => {
        for (const letter of text) {
            into.append(letter);
            into.after(caret);
            await wait(letter === ' ' ? 30 : 14 + Math.random() * 16);
        }
    };
    const paragraph = () => { const p = make('p'); page.append(p); p.append(caret); fits(); return p; };
    const part = (p, cls = '') => { const s = make('span', cls); p.append(s); return s; };
    const become = async (p, kind) => {
        p.replaceChildren(caret);
        p.className = `${kind} is-new`;
        await wait(200);
    };
    const pointTo = async (x, y, ms = 520) => {
        pointer.style.transform = `translate(${x}px, ${y}px)`;
        pointer.classList.add('is-there');
        await wait(ms);
    };
    const click = async () => {
        pointer.classList.add('is-down');
        await wait(120);
        pointer.classList.remove('is-down');
    };
    const tapButton = async (name) => {
        const b = bar.querySelector(`[data-is=${name}]`);
        const at = spot(b);
        await pointTo(at.x + at.w / 2 - (touch ? 0 : 3), at.y + at.h / 2 - (touch ? 0 : 2));
        await click();
        b.classList.add('is-on');
        return () => b.classList.remove('is-on');
    };

    const scenes = {
        async heading() {
            const p = paragraph();
            say('', '#', '#', words.keys.space);
            await wait(250);
            const sign = part(p, 'fw-demo-sign');
            for (const n of [0, 1]) { await press(n); sign.append('#'); sign.after(caret); }
            await press(2);
            await become(p, 'is-heading');
            say(own.heading_says, '#', '#', words.keys.space);
            await type(part(p), own.heading);
            await wait(280);
        },
        async list() {
            const p = paragraph();
            if (touch) {
                say(own.list_says, words.keys.tap);
                const off = await tapButton('bullet');
                await become(p, 'is-item');
                off();
                pointer.classList.remove('is-there');
            } else {
                say('', '-', words.keys.space);
                await press(0);
                await type(part(p, 'fw-demo-sign'), '-');
                await press(1);
                await become(p, 'is-item');
                say(own.list_says, '-', words.keys.space);
            }
            await type(part(p), own.list);
            await wait(260);
        },
        async select() {
            const p = paragraph();
            say(own.write_says);
            await type(part(p), own.select);
            const some = part(p);
            await type(some, own.select_bold);
            some.after('.');
            await wait(200);
            caret.remove();
            const at = spot(some);
            say(own.select_says, touch ? words.keys.hold : words.keys.drag);
            if (touch) {
                await pointTo(at.x + at.w / 2, at.y + at.h / 2);
                pointer.classList.add('is-down');
                await wait(320);
                pointer.classList.remove('is-down');
                some.classList.add('fw-demo-marked');
                await wait(260);
            } else {
                const [from, to] = rtl() ? [at.x + at.w, at.x] : [at.x, at.x + at.w];
                await pointTo(from, at.y + at.h * .6);
                pointer.classList.add('is-down');
                pointTo(to, at.y + at.h * .6, 0).catch(() => {});
                const mark = make('span', 'fw-demo-marked');
                some.prepend(mark);
                const [first, all] = [some.lastChild, some.textContent];
                for (let n = 2; n < all.length + 2; n += 2) {
                    mark.textContent = all.slice(0, n);
                    first.data = all.slice(n);
                    await wait(48);
                }
                some.textContent = all;
                some.classList.add('fw-demo-marked');
                pointer.classList.remove('is-down');
                const scale = Math.min(1, stage.clientWidth / bar.offsetWidth);
                bar.style.scale = scale;
                bar.style.left = `${Math.max(-4, Math.min(at.x + at.w / 2 - bar.offsetWidth * scale / 2, stage.clientWidth - bar.offsetWidth * scale + 4))}px`;
                const above = at.y - bar.offsetHeight * scale - 7;
                bar.style.top = `${small && above < 0 ? at.y + at.h + 7 : above}px`;
                bar.classList.add('is-up');
            }
            say(own.bar_says, touch ? words.keys.tap : words.keys.click);
            await wait(480);
            const off = await tapButton('bold');
            some.classList.add('is-bold');
            await press(0);
            await wait(360);
            some.classList.remove('fw-demo-marked');
            bar.classList.remove('is-up');
            off();
            pointer.classList.remove('is-there');
            await wait(240);
        },
        async slash() {
            const p = paragraph();
            say(words.menu_says, '/');
            await press(0);
            const sign = part(p, 'fw-demo-sign');
            await type(sign, '/');
            const at = spot(sign);
            const left = rtl() ? at.x + at.w - menu.offsetWidth : at.x;
            menu.style.left = `${Math.max(4, Math.min(left, stage.clientWidth - menu.offsetWidth - 4))}px`;
            menu.style.top = `${touch || small ? Math.min(at.y + at.h + 2, stage.clientHeight - menu.offsetHeight - 2) : at.y + at.h + 5}px`;
            menu.classList.add('is-up');
            for (const [n, ms] of [[0, 380], [1, 190], [2, 360]]) {
                [...menu.children].forEach((item, i) => item.classList.toggle('is-on', i === n));
                await wait(ms);
            }
            menu.classList.remove('is-up');
            await become(p, 'is-check');
            await type(part(p), words.menu);
            await wait(240);
            p.classList.add('is-done');
            const box = spot(p);
            const sparks = make('span', 'fw-demo-sparks', ...Array.from({ length: 10 }, (_, i) => {
                const s = make('i');
                s.style.cssText = `background:${SPARKS[i % 5]};--x:${Math.round(Math.cos(i * .628) * 34)}px;--y:${Math.round(Math.sin(i * .628) * 30)}px`;
                return s;
            }));
            sparks.style.cssText = `left:${rtl() ? box.x + box.w - 10 : box.x + 10}px;top:${box.y + 12}px`;
            stage.append(sparks);
            await wait(620);
            sparks.remove();
        },
        async draft() {
            saved.classList.add('is-up');
            say(words.draft_says, '✓');
            await wait(1150);
        },
    };
    const start = async () => {
        run += 1;
        page.replaceChildren();
        stage.querySelector('.fw-demo-sparks')?.remove();
        [bar, menu, saved].forEach((part) => part.classList.remove('is-up'));
        [...progress.children].forEach((part) => { part.className = ''; });
        say('');
        try {
            await wait(500);
            for (const [n, step] of steps.entries()) {
                progress.children[n].className = 'is-on';
                await scenes[step]();
                progress.children[n].className = 'is-done';
            }
            caret.remove();
            finish();
        } catch (e) {
            if (typeof e !== 'number') throw e; // stopped, or started over
        }
    };
    const eye = new IntersectionObserver((seen) => {
        if (!seen.some((e) => e.isIntersecting)) return;
        eye.disconnect();
        start();
    }, { threshold: .4 });
    eye.observe(stage);
    return { stop() { run += 1; eye.disconnect(); }, again: start, fit: fits };
}
