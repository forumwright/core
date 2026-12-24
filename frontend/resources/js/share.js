// The Share menu (app.js loads it on the first click): copy the link, or open one of the networks the admin picked with
// the link filled in. Plain links in a new tab: no script, picture or cookie from any of them on our pages.
/*! Network icons: Font Awesome Free 6 (https://fontawesome.com), CC BY 4.0. */
const ICONS = {
    fediverse: ['#6364ff', '0 0 448 512', 'M433 179.1c0-97.2-63.7-125.7-63.7-125.7-62.5-28.7-228.6-28.4-290.5 0 0 0-63.7 28.5-63.7 125.7 0 115.7-6.6 259.4 105.6 289.1 40.5 10.7 75.3 13 103.3 11.4 50.8-2.8 79.3-18.1 79.3-18.1l-1.7-36.9s-36.3 11.4-77.1 10.1c-40.4-1.4-83-4.4-89.6-54-.6-4.6-.9-9.3-.9-13.9 85.6 20.9 158.7 9.1 178.7 6.7 56.1-6.7 105-41.3 111.2-72.9 9.8-49.8 9-121.5 9-121.5zM357.9 304.3l-46.6 0 0-114.2c0-49.7-64-51.6-64 6.9l0 62.5-46.3 0 0-62.5c0-58.5-64-56.6-64-6.9l0 114.2-46.7 0c0-122.1-5.2-147.9 18.4-175 25.9-28.9 79.8-30.8 103.8 6.1l11.6 19.5 11.6-19.5c24.1-37.1 78.1-34.8 103.8-6.1 23.7 27.3 18.4 53 18.4 175l0 0z'],
    bluesky: ['#0a6fe8', '0 0 576 512', 'M407.8 294.7c-3.3-.4-6.7-.8-10-1.3 3.4 .4 6.7 .9 10 1.3zM288 227.1C261.9 176.4 190.9 81.9 124.9 35.3 61.6-9.4 37.5-1.7 21.6 5.5 3.3 13.8 0 41.9 0 58.4S9.1 194 15 213.9c19.5 65.7 89.1 87.9 153.2 80.7 3.3-.5 6.6-.9 10-1.4-3.3 .5-6.6 1-10 1.4-93.9 14-177.3 48.2-67.9 169.9 120.3 124.6 164.8-26.7 187.7-103.4 22.9 76.7 49.2 222.5 185.6 103.4 102.4-103.4 28.1-156-65.8-169.9-3.3-.4-6.7-.8-10-1.3 3.4 .4 6.7 .9 10 1.3 64.1 7.1 133.6-15.1 153.2-80.7 5.9-19.9 15-138.9 15-155.5s-3.3-44.7-21.6-52.9c-15.8-7.1-40-14.9-103.2 29.8-66.1 46.6-137.1 141.1-163.2 191.8z'],
    threads: ['#101010', '0 0 448 512', 'M340.8 238c-.6-69.6-38.3-111.5-102-111.5-42.5 0-78.3 19.2-97.1 49.9l41.2 28.7c10.7-16.8 25.4-30.8 52.4-30.8 30.5 0 46.3 17 50.8 48.5-14.7-2.3-29.5-3.5-44.6-3.5-82.4 0-121.1 37.3-121.1 86.6s38.8 79.7 95.9 79.7c62.7 0 100.1-42.2 115.4-94.5 15.9 7.2 26.9 24 26.9 49.3 0 67.6-78 104.5-144.1 104.5-97.5 0-161.3-64-161.3-168.2 0-127.6 84.3-209.4 197.6-209.4 76 0 113.6 33.4 139.2 78.1L432 115.9c-27.8-58-89.9-99.5-183.1-99.5-148.5 0-249.5 105.4-249.5 258.2 0 139.8 98.9 220.9 216.7 220.9 97.4 0 195.8-56.8 195.8-154 0-50.8-29.2-84.5-71.2-103.5zM214.4 334.9c-21.5 0-40.4-10.2-40.4-29 0-29.6 36.4-38.6 72-38.6 13.5 0 26.8 .9 38.5 3.5-8.4 38.5-33.4 64.2-70 64.2l0 0z'],
    x: ['#101010', '0 0 448 512', 'M357.2 48L427.8 48 273.6 224.2 455 464 313 464 201.7 318.6 74.5 464 3.8 464 168.7 275.5-5.2 48 140.4 48 240.9 180.9 357.2 48zM332.4 421.8l39.1 0-252.4-333.8-42 0 255.3 333.8z'],
    facebook: ['#1877f2', '0 0 320 512', 'M80 299.3l0 212.7 116 0 0-212.7 86.5 0 18-97.8-104.5 0 0-34.6c0-51.7 20.3-71.5 72.7-71.5 16.3 0 29.4 .4 37 1.2l0-88.7C291.4 4 256.4 0 236.2 0 129.3 0 80 50.5 80 159.4l0 42.1-66 0 0 97.8 66 0z'],
    reddit: ['#d93a00', '0 0 512 512', 'M373 138.6c-25.2 0-46.3-17.5-51.9-41-30.6 4.3-54.2 30.7-54.2 62.4l0 .2c47.4 1.8 90.6 15.1 124.9 36.3 12.6-9.7 28.4-15.5 45.5-15.5 41.3 0 74.7 33.4 74.7 74.7 0 29.8-17.4 55.5-42.7 67.5-2.4 86.8-97 156.6-213.2 156.6S45.5 410.1 43 323.4c-25.4-11.9-43-37.7-43-67.7 0-41.3 33.4-74.7 74.7-74.7 17.2 0 33 5.8 45.7 15.6 34-21.1 76.8-34.4 123.7-36.4l0-.3c0-44.3 33.7-80.9 76.8-85.5 4.9-24.2 26.3-42.4 52.1-42.4 29.4 0 53.3 23.9 53.3 53.3s-23.9 53.3-53.3 53.3zM157.5 255.3c-20.9 0-38.9 20.8-40.2 47.9s17.1 38.1 38 38.1 36.6-9.8 37.8-36.9-14.7-49.1-35.7-49.1l.1 0zM395 303.1c-1.2-27.1-19.2-47.9-40.2-47.9s-36.9 22-35.7 49.1 16.9 36.9 37.8 36.9 39.3-11 38-38.1l.1 0zm-60.1 70.8c1.5-3.6-1-7.7-4.9-8.1-23-2.3-47.9-3.6-73.8-3.6s-50.8 1.3-73.8 3.6c-3.9 .4-6.4 4.5-4.9 8.1 12.9 30.8 43.3 52.4 78.7 52.4s65.8-21.6 78.7-52.4z'],
    whatsapp: ['#0b7a3e', '0 0 448 512', 'M380.9 97.1c-41.9-42-97.7-65.1-157-65.1-122.4 0-222 99.6-222 222 0 39.1 10.2 77.3 29.6 111L0 480 117.7 449.1c32.4 17.7 68.9 27 106.1 27l.1 0c122.3 0 224.1-99.6 224.1-222 0-59.3-25.2-115-67.1-157zm-157 341.6c-33.2 0-65.7-8.9-94-25.7l-6.7-4-69.8 18.3 18.6-68.1-4.4-7c-18.5-29.4-28.2-63.3-28.2-98.2 0-101.7 82.8-184.5 184.6-184.5 49.3 0 95.6 19.2 130.4 54.1s56.2 81.2 56.1 130.5c0 101.8-84.9 184.6-186.6 184.6zM325.1 300.5c-5.5-2.8-32.8-16.2-37.9-18-5.1-1.9-8.8-2.8-12.5 2.8s-14.3 18-17.6 21.8c-3.2 3.7-6.5 4.2-12 1.4-32.6-16.3-54-29.1-75.5-66-5.7-9.8 5.7-9.1 16.3-30.3 1.8-3.7 .9-6.9-.5-9.7s-12.5-30.1-17.1-41.2c-4.5-10.8-9.1-9.3-12.5-9.5-3.2-.2-6.9-.2-10.6-.2s-9.7 1.4-14.8 6.9c-5.1 5.6-19.4 19-19.4 46.3s19.9 53.7 22.6 57.4c2.8 3.7 39.1 59.7 94.8 83.8 35.2 15.2 49 16.5 66.6 13.9 10.7-1.6 32.8-13.4 37.4-26.4s4.6-24.1 3.2-26.4c-1.3-2.5-5-3.9-10.5-6.6z'],
    linkedin: ['#0a66c2', '0 0 448 512', 'M100.3 448l-92.9 0 0-299.1 92.9 0 0 299.1zM53.8 108.1C24.1 108.1 0 83.5 0 53.8 0 39.5 5.7 25.9 15.8 15.8s23.8-15.8 38-15.8 27.9 5.7 38 15.8 15.8 23.8 15.8 38c0 29.7-24.1 54.3-53.8 54.3zM447.9 448l-92.7 0 0-145.6c0-34.7-.7-79.2-48.3-79.2-48.3 0-55.7 37.7-55.7 76.7l0 148.1-92.8 0 0-299.1 89.1 0 0 40.8 1.3 0c12.4-23.5 42.7-48.3 87.9-48.3 94 0 111.3 61.9 111.3 142.3l0 164.3-.1 0z'],
};
const line = (d, w = 2) => `<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
const LINK = line('<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>');
const CHECK = line('<path d="m5 12.5 4.5 4.5L19 7.5"/>', 2.6);
const MAIL = line('<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7 8 6 8-6"/>');
const LOCK = line('<rect x="5" y="11" width="14" height="9" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>');
const BACK = line('<path d="m15 5-7 7 7 7"/>', 2.4);
const NAMES = { bluesky: 'Bluesky', threads: 'Threads', x: 'X', facebook: 'Facebook', reddit: 'Reddit', whatsapp: 'WhatsApp', linkedin: 'LinkedIn' };
const SERVERS = ['mastodon.social', 'fosstodon.org', 'hachyderm.io'];
const KEY = 'fw-fedi-server';

const q = encodeURIComponent;
const address = {
    fediverse: (s, server) => `https://${server}/share?text=${q(`${s.title}\n\n${s.url}`)}`,
    bluesky: (s) => `https://bsky.app/intent/compose?text=${q(`${s.title}\n\n${s.url}`)}`,
    threads: (s) => `https://www.threads.com/intent/post?text=${q(s.title)}&url=${q(s.url)}`,
    x: (s) => `https://x.com/intent/post?text=${q(s.title)}&url=${q(s.url)}`,
    facebook: (s) => `https://www.facebook.com/sharer/sharer.php?u=${q(s.url)}`,
    reddit: (s) => `https://www.reddit.com/submit?url=${q(s.url)}&title=${q(s.title)}`,
    whatsapp: (s) => `https://wa.me/?text=${q(`${s.title}\n${s.url}`)}`,
    linkedin: (s) => `https://www.linkedin.com/sharing/share-offsite/?url=${q(s.url)}`,
    email: (s) => `mailto:?subject=${q(s.title)}&body=${q(`${s.text}\n\n${s.url}`)}`,
};

const el = (tag, className = '', text = null) => {
    const n = document.createElement(tag);
    if (className) n.className = className;
    if (text !== null) n.textContent = text;
    return n;
};
const button = (className, text) => Object.assign(el('button', className, text), { type: 'button' });
const icon = (svg, className) => { const s = el('span', className); s.setAttribute('aria-hidden', 'true'); s.innerHTML = svg; return s; };
const saved = () => { try { return localStorage.getItem(KEY); } catch { return null; } };
// "@me@mastodon.social", "https://mastodon.social/home" and "mastodon.social" all mean mastodon.social.
const server = (typed) => {
    const host = typed.trim().toLowerCase().replace(/^https?:\/\//, '').split(/[/?#]/)[0].split('@').pop();
    return /^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z0-9-]{2,}$/.test(host) ? host : null;
};

let shut = null;

export function open(opener) {
    if (shut) { const same = shut.opener === opener; shut(); if (same) return; }
    const { networks, image, words } = JSON.parse(document.querySelector('[data-fw-share-menu]').textContent);
    const share = { url: opener.dataset.url, title: opener.dataset.title, text: opener.dataset.text };
    const kind = opener.dataset.fwShare;
    const box = el('div', 'fw-share-menu');
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-label', words[kind]);
    box.tabIndex = -1;

    const close = (back = true) => {
        shut = null;
        document.removeEventListener('pointerdown', outside, true);
        document.removeEventListener('keydown', key, true);
        window.removeEventListener('resize', place);
        shade.remove();
        box.remove();
        opener.removeAttribute('aria-expanded');
        if (back) opener.focus({ preventScroll: true });
    };
    const outside = (e) => { if (!box.contains(e.target) && !opener.contains(e.target)) close(false); };
    const key = (e) => {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); return; }
        if (e.key !== 'Tab') return;
        const all = [...box.querySelectorAll('a, button, input')].filter((n) => n.offsetParent !== null);
        const at = all.indexOf(document.activeElement);
        if (e.shiftKey ? at <= 0 : at === all.length - 1) { e.preventDefault(); all[e.shiftKey ? all.length - 1 : 0].focus(); }
    };
    // Under the button, above it when there's no room below, never past the window's edges. A narrow screen docks it (CSS).
    const place = () => {
        box.style.removeProperty('top');
        box.style.removeProperty('left');
        if (window.innerWidth < 640) return;
        const b = opener.getBoundingClientRect();
        const rtl = document.documentElement.dir === 'rtl';
        const [w, h] = [box.offsetWidth, box.offsetHeight];
        const head = document.querySelector('header')?.getBoundingClientRect().bottom ?? 0;
        const up = window.innerHeight - b.bottom < h + 18 && b.top - Math.max(0, head) > h + 18;
        const x = Math.min(Math.max(8, rtl ? b.right - w : b.left), document.documentElement.clientWidth - w - 8);
        box.style.left = `${x + window.scrollX}px`;
        box.style.top = `${(up ? b.top - h - 10 : b.bottom + 10) + window.scrollY}px`;
    };

    const copyRow = () => {
        const row = el('div', 'fw-share-copy');
        const field = Object.assign(el('input'), { type: 'text', readOnly: true, value: share.url.replace(/^https?:\/\//, '') });
        field.setAttribute('aria-label', words.link);
        field.dir = 'ltr';
        const b = button('fw-share-go');
        const label = el('span', '', words.copy);
        label.setAttribute('aria-live', 'polite');
        const pic = icon(LINK, '');
        b.append(pic, label);
        let timer;
        b.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(share.url);
            } catch { // no clipboard here (plain http, an old browser): select the text and copy that
                field.value = share.url;
                field.select();
                if (!document.execCommand('copy')) return;
            }
            clearTimeout(timer);
            b.classList.add('is-done');
            pic.innerHTML = CHECK;
            label.textContent = words.copied;
            timer = setTimeout(() => { b.classList.remove('is-done'); pic.innerHTML = LINK; label.textContent = words.copy; }, 2000);
        });
        row.append(field, b);
        return row;
    };

    const preview = () => {
        const card = el('div', kind === 'reply' ? 'fw-share-card is-row' : 'fw-share-card');
        const img = Object.assign(el('img'), { src: image, alt: '', width: 1200, height: 630 });
        const text = el('div', 'fw-share-about');
        if (kind !== 'reply') text.append(el('span', 'fw-share-host', new URL(share.url).host));
        text.append(el('b', '', opener.dataset.name ?? share.title));
        if (share.text && share.text !== share.title) text.append(el('span', 'fw-share-text', share.text));
        card.append(img, text);
        return card;
    };

    const tile = (n, href) => {
        const a = href ? Object.assign(el('a'), { href, target: '_blank', rel: 'noopener noreferrer' }) : button('');
        const [colour, box_, d] = ICONS[n] ?? ['#5a6474'];
        const dot = icon(d ? `<svg viewBox="${box_}" width="23" height="23" fill="currentColor"><path d="${d}"/></svg>` : MAIL, 'fw-share-dot');
        dot.style.background = colour;
        a.className = 'fw-share-tile';
        a.append(dot, el('span', '', NAMES[n] ?? words[n]));
        if (href) a.addEventListener('click', () => setTimeout(close, 0, false));
        if (n === 'email') a.removeAttribute('target');
        return a;
    };

    const main = () => {
        const top = el('div', 'fw-share-top');
        const x = button('fw-share-x');
        x.setAttribute('aria-label', words.close);
        x.innerHTML = line('<path d="M6 6l12 12M18 6 6 18"/>', 2.2);
        x.addEventListener('click', () => close());
        top.append(el('h2', '', words[kind]), x);
        if (opener.dataset.private !== undefined) {
            const note = el('p', 'fw-share-private');
            const say = el('span');
            say.append(el('b', '', opener.dataset.private), ` ${words.private_help}`);
            note.append(icon(LOCK, ''), say);
            box.replaceChildren(top, note, copyRow());
            return;
        }
        const grid = el('div', 'fw-share-grid');
        const mine = saved();
        networks.forEach((n) => {
            const t = tile(n, n === 'fediverse' && !mine ? null : address[n](share, mine));
            if (n === 'fediverse' && !mine) t.addEventListener('click', () => ask());
            grid.append(t);
        });
        const foot = el('p', 'fw-share-foot', words.no_trackers);
        if (mine && networks.includes('fediverse')) {
            const change = button('fw-share-change', words.fedi_change);
            change.addEventListener('click', () => ask());
            foot.append(el('br'), words.fedi_yours.replace(':server', mine), ' ', change);
        }
        box.replaceChildren(top, preview(), copyRow(), ...(networks.length ? [grid, foot] : []));
    };

    const ask = () => {
        const top = el('div', 'fw-share-top');
        const back = button('fw-share-x');
        back.setAttribute('aria-label', words.back);
        back.innerHTML = BACK;
        back.firstElementChild.classList.add('rtl:-scale-x-100');
        back.addEventListener('click', () => { main(); place(); box.querySelector('.fw-share-tile')?.focus(); });
        const dot = icon(`<svg viewBox="${ICONS.fediverse[1]}" width="18" height="18" fill="currentColor"><path d="${ICONS.fediverse[2]}"/></svg>`, 'fw-share-dot is-small');
        dot.style.background = ICONS.fediverse[0];
        top.append(back, el('h2', '', words.fedi_title), dot);
        const form = el('form', 'fw-share-ask');
        const label = el('label', '', words.fedi_server);
        const field = Object.assign(el('input', 'fw-input'), { type: 'text', value: saved() ?? '', placeholder: SERVERS[0], autocomplete: 'off', spellcheck: false, dir: 'ltr', inputMode: 'url' });
        field.setAttribute('autocapitalize', 'none');
        label.append(field);
        const chips = el('div', 'fw-share-chips');
        const go = el('button', 'fw-share-go is-wide');
        const bad = el('p', 'fw-share-bad');
        bad.setAttribute('role', 'alert');
        const picked = () => server(field.value || SERVERS[0]);
        const say = () => { go.textContent = words.fedi_go.replace(':server', picked() ?? '…'); };
        SERVERS.forEach((s) => { const c = button('', s); c.dir = 'ltr'; c.addEventListener('click', () => { field.value = s; bad.textContent = ''; say(); }); chips.append(c); });
        field.addEventListener('input', () => { bad.textContent = ''; say(); });
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            const to = picked();
            if (!to) { bad.textContent = words.fedi_bad; field.focus(); return; }
            try { localStorage.setItem(KEY, to); } catch { /* private window: asked again next time */ }
            window.open(address.fediverse(share, to), '_blank', 'noopener,noreferrer');
            close();
        });
        say();
        form.append(label, chips, bad, go, el('p', 'fw-share-help', words.fedi_help));
        box.replaceChildren(top, form);
        place();
        field.focus();
    };

    const shade = el('div', 'fw-share-shade');
    main();
    document.body.append(shade, box);
    place();
    opener.setAttribute('aria-expanded', 'true');
    document.addEventListener('pointerdown', outside, true);
    document.addEventListener('keydown', key, true);
    window.addEventListener('resize', place);
    box.focus({ preventScroll: true });
    // A long menu under a button low on the page: bring it into view.
    if (window.innerWidth >= 640) box.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    shut = close;
    shut.opener = opener;
}
