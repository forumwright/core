// The knowledge base, for readers. Everything here also works, plainer, without it.
const $ = (s, el = document) => el.querySelector(s);
const make = (tag, className, text) => Object.assign(document.createElement(tag), { className, textContent: text ?? '' });

// The box at the top offers articles while someone types.
const search = $('[data-fw-kb-search]');
if (search) {
    const input = $('input', search);
    const list = $('[data-fw-kb-hits]', search);
    let timer = null;
    let asked = '';
    const show = (hits) => {
        list.replaceChildren(...(hits.length ? hits.map((h) => {
            const a = make('a', 'flex min-h-14 items-center gap-3 rounded-xl px-3 py-2 text-fw-text no-underline hover:bg-fw-bg');
            a.href = h.url;
            const dot = make('span', 'size-2.5 shrink-0 rounded-full');
            dot.style.background = h.color;
            const words = make('span', 'min-w-0');
            words.append(make('b', 'block leading-snug', h.title), make('span', 'text-[13.5px] text-fw-muted', h.section));
            a.append(dot, words);
            return a;
        }) : [make('b', 'block px-3 pt-2 text-fw-text', search.dataset.none), make('p', 'px-3 pb-2 text-[13.5px] text-fw-muted', search.dataset.noneHelp)]));
        list.hidden = false;
    };
    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        asked = q;
        if (q.length < 2) { list.hidden = true; return; }
        timer = setTimeout(async () => {
            try {
                const res = await fetch(`${search.dataset.fwKbSearch}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
                if (res.ok && asked === q) show(await res.json());
            } catch { list.hidden = true; } // offline: the Search button still says so
        }, 200);
    });
    search.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { list.hidden = true; input.focus(); }
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
        const stops = [input, ...list.querySelectorAll('a')];
        if (list.hidden || stops.length < 2) return;
        e.preventDefault();
        stops[(stops.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : stops.length - 1)) % stops.length].focus();
    });
    document.addEventListener('pointerdown', (e) => { if (!search.contains(e.target)) list.hidden = true; });
    search.addEventListener('focusout', (e) => { if (e.relatedTarget && !search.contains(e.relatedTarget)) list.hidden = true; });
}

// The starting path: which ones someone did stays in this browser.
const KEY = 'fw-kb-done';
const done = () => { try { return new Set(JSON.parse(localStorage.getItem(KEY) || '[]')); } catch { return new Set(); } };
const path = $('[data-fw-kb-path]');
const paintPath = () => {
    if (!path) return;
    const mine = done();
    const steps = [...path.querySelectorAll('[data-fw-kb-step]')];
    let n = 0;
    steps.forEach((a) => {
        const on = mine.has(Number(a.dataset.fwKbStep));
        n += on;
        a.toggleAttribute('data-on', on);
        $('[data-done]', a).hidden = !on;
    });
    $('[data-bar]', path).style.inlineSize = `${(n / steps.length) * 100}%`;
    if (n) $('[data-said]', path).textContent = path.dataset.some.replace(':done', n).replace(':count', steps.length);
};
paintPath();
addEventListener('pageshow', paintPath);
const tick = $('[data-fw-kb-tick]');
if (tick) {
    const id = Number(tick.dataset.fwKbTick);
    const button = $('button', tick);
    const after = $('[data-after]', tick);
    const paint = () => {
        const on = done().has(id);
        $('span', button).textContent = on ? tick.dataset.undo : tick.dataset.mark;
        $('[data-text]', tick).textContent = on ? tick.dataset.said : tick.dataset.ask;
        if (after) after.hidden = !on;
    };
    button.hidden = false;
    button.addEventListener('click', () => {
        const mine = done();
        if (!mine.delete(id)) mine.add(id);
        try { localStorage.setItem(KEY, JSON.stringify([...mine])); } catch { return; }
        paint();
    });
    paint();
}

// "Was this helpful?": No counts at once, and what was missing can follow.
const helpful = $('[data-fw-kb-helpful]');
if (helpful) {
    const ask = $('[data-ask]', helpful);
    const why = $('[data-why]', helpful);
    const thanks = $('[data-thanks]', helpful);
    const show = (one) => [ask, why, thanks].forEach((el) => { el.hidden = el !== one; });
    const send = async (form, extra = {}) => {
        const body = new FormData(form);
        Object.entries(extra).forEach(([k, v]) => body.set(k, v));
        const res = await fetch(form.action, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(String(res.status));
        $('[data-said]', helpful).textContent = (await res.json()).said;
    };
    ask.addEventListener('submit', async (e) => {
        const value = e.submitter?.value;
        if (value === undefined) return;
        e.preventDefault();
        try {
            await send(ask, { helpful: value });
            show(value === '1' ? thanks : why);
            if (value === '0') $('textarea', why).focus();
        } catch {
            const h = make('input', ''); // the plain way: the page comes back with the answer, or says what's wrong
            Object.assign(h, { type: 'hidden', name: 'helpful', value });
            ask.append(h);
            HTMLFormElement.prototype.submit.call(ask);
        }
    });
    why.addEventListener('submit', async (e) => {
        e.preventDefault();
        try { await send(why); show(thanks); } catch { HTMLFormElement.prototype.submit.call(why); }
    });
    $('[data-skip]', why).addEventListener('click', () => show(thanks));
    $('[data-again]', thanks).addEventListener('click', () => show(ask));
}

// Code gets a Copy button, and "On this page" follows along.
const text = $('[data-fw-kb-text]');
if (text && navigator.clipboard) {
    text.querySelectorAll('pre').forEach((pre) => {
        const box = make('div', 'fw-copy');
        const button = make('button', '', text.dataset.copy);
        button.type = 'button';
        pre.replaceWith(box);
        box.append(pre, button);
        button.addEventListener('click', async () => {
            await navigator.clipboard.writeText(pre.innerText);
            button.textContent = text.dataset.copied;
            setTimeout(() => { button.textContent = text.dataset.copy; }, 2000);
        });
    });
}
// The section's list beside an article opens at the article you're on, and shows where there's more of it.
const list = $('[data-fw-kb-list]');
if (list) {
    const edges = () => {
        list.toggleAttribute('data-up', list.scrollTop > 1);
        list.toggleAttribute('data-down', list.scrollHeight - list.clientHeight - list.scrollTop > 1);
    };
    const now = $('[aria-current]', list);
    if (now) {
        const from = list.getBoundingClientRect().top;
        const top = now.getBoundingClientRect().top - from;
        const seen = Math.min(list.clientHeight, innerHeight - from); // at the top of the page the list goes on below the window
        if (top + now.offsetHeight > seen - 44) list.scrollTop = top - (seen - now.offsetHeight) / 2;
    }

    list.addEventListener('scroll', edges, { passive: true });
    new ResizeObserver(edges).observe(list); // also the first time
}
const toc = $('[data-fw-kb-toc]');
if (toc) {
    const links = [...toc.querySelectorAll('a')];
    const heads = links.map((a) => document.getElementById(decodeURIComponent(a.hash.slice(1)))).filter(Boolean);
    const mark = () => {
        const at = heads.findLastIndex((h) => h.getBoundingClientRect().top < 140);
        links.forEach((a, i) => (i === Math.max(0, at) ? a.setAttribute('aria-current', 'true') : a.removeAttribute('aria-current')));
    };

    addEventListener('scroll', mark, { passive: true });
    mark();
}
