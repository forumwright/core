import keepPlace from './keep-place';
import './ui-boot.js';
import './chat-head.js';
import { scrollHint } from './scroll-hint.js';

// A draft that was sent (editor.js) goes once the server says that it has the text: this page then carries its ticket. After
// signing in again, a lost connection, an error or a mistake in the form, it's still there. Before the boxes look for theirs.
if (document.body.dataset.fwArrived) {
    const here = document.body.dataset.fwArrived.split(' ');
    Object.keys(localStorage).filter((k) => k.endsWith('~sent') && here.includes(localStorage.getItem(k)))
        .forEach((k) => [k, k.slice(0, -5)].forEach((x) => localStorage.removeItem(x)));
}

// Every page: about 2 KB. The editor (TipTap, ~160 KB) downloads only when someone heads for a writing box:
// pointer over it, a tap, or focus (Tab, or the Reply button). Boxes Livewire adds later are picked up too.
const selector = 'textarea[data-fw-editor]:not([data-fw-editor-wired])';
let loading = null;
const load = () => (loading ??= import('./editor.js'));
// An article's box also has steps, notes and tables; a post never downloads them.
const extra = (box) => (box.dataset.fwArticle === undefined ? null : import('./editor-article.js').then(({ article }) => article(box)));

function wire(box) {
    box.dataset.fwEditorWired = '';
    const start = (event) => {
        // A finger: the tap itself has to focus the box, or an iPhone's keyboard stays down. So only fetch until then.
        if (event.pointerType === 'touch') return void load();
        box.removeEventListener('pointerenter', prefetch);
        ['focus', 'pointerdown'].forEach((t) => box.removeEventListener(t, start));
        Promise.all([load(), extra(box)]).then(([{ mount }, more]) => {
            if (box.dataset.fwEditorReady !== undefined) return;
            const editor = mount(box, more);
            if (event.type !== 'pointerenter') editor.commands.focus('end');
        });
    };
    const prefetch = () => load();
    box.addEventListener('pointerenter', prefetch, { once: true });
    ['focus', 'pointerdown'].forEach((t) => box.addEventListener(t, start));
    // A box with a saved draft, or text coming back from a failed post (data-fw-editor-open), opens as the
    // editor straight away. A box that is only pre-filled (a reply's "@name ") waits like any other.
    if (box.dataset.fwEditorOpen !== undefined || (box.id && localStorage.getItem('fw-draft:' + location.pathname + '#' + box.id))) start({ type: 'pointerenter' });
}

const scan = () => document.querySelectorAll(selector).forEach(wire);
scan();
new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });

const tags = document.querySelector('[data-fw-tag-picker]');
if (tags) import('./tag-picker.js').then(({ pick }) => pick(tags));

const scanHints = () => document.querySelectorAll('[data-fw-scroll-hint]:not([data-fw-hint-wired])').forEach(scrollHint);
scanHints();
new MutationObserver(scanHints).observe(document.documentElement, { childList: true, subtree: true });

// The toolkit's tabs, menus and dialogs share one small script, on pages that have them. Its calls are here from the
// start: fw.toast('Saved', 'Your changes are live.'), fw.open('id') and fw.close('id'), or the same as Livewire events.
const kit = () => import('./toolkit.js');
window.fw = { ...window.fw, toast: (...a) => kit().then((k) => k.toast(...a)), open: (id) => kit().then((k) => k.show(id)), close: (id) => kit().then((k) => k.shut(id)) };
addEventListener('fw-toast', (e) => window.fw.toast(e.detail?.title ?? '', e.detail?.text ?? ''));
addEventListener('fw-open', (e) => window.fw.open(e.detail?.dialog));
addEventListener('fw-close', (e) => window.fw.close(e.detail?.dialog));
const scanKit = () => {
    if (document.querySelector('[data-fwk]')) kit().then((k) => k.start());
    if (document.querySelector('.fwk-search:empty')) import('./time-zone.js').then((z) => z.start()); // <x-fw::time-zone>
    if (document.querySelector('[data-fw-menu] details')) import('./menu.js'); // the owner's menu in the header, when it has groups that open
};
scanKit();
new MutationObserver((all) => { if (all.some((m) => m.addedNodes.length)) scanKit(); }).observe(document.documentElement, { childList: true, subtree: true });

// "Message" opens the chat right there: a window in the dock on a desktop, the full-screen chat on a phone. Without
// the chat (signed out, or on Messages itself) it goes to Messages as before.
document.addEventListener('click', (e) => {
    const link = e.target instanceof Element ? e.target.closest('[data-fw-chat-user]') : null;
    if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
    if (!document.querySelector('[data-fw-chat]')) return;
    e.preventDefault();
    window.dispatchEvent(new CustomEvent('fw-chat-open', { detail: { id: Number(link.dataset.fwChatUser) } }));
});

// Share: on a phone or tablet, its own share sheet (it must open within the tap, so it's here, not in the menu's script);
// anywhere else, and for private posts, our menu.
document.addEventListener('click', (e) => {
    const b = e.target instanceof Element ? e.target.closest('[data-fw-share]') : null;
    if (!b) return;
    const menu = () => import('./share.js').then(({ open }) => open(b));
    const { title, url } = b.dataset;
    if (navigator.share && b.dataset.private === undefined && matchMedia('(pointer: coarse)').matches) {
        navigator.share({ title, url }).catch((err) => { if (err.name !== 'AbortError') menu(); });
    } else {
        menu();
    }
});

// What day it is where they are, for forms that keep a date (finishing a course).
const zone = () => { try { return Intl.DateTimeFormat().resolvedOptions().timeZone ?? ''; } catch { return ''; } };
document.addEventListener('submit', (e) => {
    const field = e.target instanceof HTMLFormElement ? e.target.querySelector('[data-fw-zone]') : null;
    if (field) field.value = zone();
});

// Whoever is signed in: their zone is saved once, and asked about when this browser is somewhere else (zone.js).
const { fwTz, fwTzUrl } = document.body.dataset;
const hereNow = fwTz === undefined ? '' : zone();
if (hereNow.includes('/') && hereNow !== fwTz) import('./zone.js').then(({ here }) => here(hereNow, fwTz, fwTzUrl)).catch(() => {});

// The bell opens its list right here; the list and its buttons (notifications.js) download the first time. With a key
// held, without JavaScript or when that fails, it's a link to the page.
document.addEventListener('click', (e) => {
    const bell = e.target instanceof Element ? e.target.closest('a[data-fw-notes]') : null;
    if (!bell || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    import('./notifications.js').then(({ toggle }) => toggle()).catch(() => location.assign(bell.href));
});
if (document.querySelector('meta[name="fw-here"]')) import('./here.js'); // a page of ours on another address: who is signed in?
if (document.querySelector('.fw-nt-page')) import('./notifications.js').then(({ page }) => page()).catch(() => {});

// Signing out clears this browser's drafts and what goes on a resume, so a shared computer keeps nothing of what you wrote.
const forget = (...starts) => Object.keys(localStorage).filter((k) => starts.some((s) => k.startsWith(s))).forEach((k) => localStorage.removeItem(k));
document.addEventListener('submit', (e) => {
    if (!(e.target instanceof HTMLFormElement) || !/\/logout$/.test(new URL(e.target.action, location.href).pathname)) return;
    forget('fw-draft:', 'fw-reach:');
    localStorage.setItem('fw-signed-out', '1'); // only so that this browser's other tabs hear of it (resume/make.js)
    localStorage.removeItem('fw-signed-out');
});
// Signed out some other way (from another device, or it ran out): the phone number and address go now.
if (document.body.dataset.fwIn === undefined) try { forget('fw-reach:'); } catch { /* no storage */ }

// Search from anywhere: "/" or Ctrl/⌘ K opens it, unless you're typing in a field already.
document.addEventListener('keydown', (e) => {
    const typing = e.target instanceof HTMLElement && (e.target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName));
    const shortcut = (e.key === '/' && !typing && !e.metaKey && !e.ctrlKey && !e.altKey) || (e.key.toLowerCase() === 'k' && (e.metaKey || e.ctrlKey));
    if (!shortcut) return;
    const field = document.getElementById('search-q');
    e.preventDefault();
    if (field) { field.focus(); field.select(); return; }
    const link = document.querySelector('a[data-fw-search]');
    if (link) window.location.assign(link.href);
});

// Pictures open full size in place: a picture in a post's text, or a post's photos (viewer.js, on the first one).
// The step in the history, for a phone's Back, has to be made in the tap itself. Without JavaScript a photo still
// opens on its own.
const pictures = '.fw-prose img[src^="/i/"]:not(.fw-embed *)';
const openPicture = (el) => {
    if (!history.state?.fwViewer) {
        history.scrollRestoration = 'manual';
        history.pushState({ fwViewer: true }, '');
    }
    import('./viewer.js').then(({ view }) => view(el), () => location.replace(el.href || el.currentSrc || el.src));
};
document.addEventListener('click', (e) => {
    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) return;
    const el = e.target.closest(`${pictures}, a[data-fw-photo]`);
    if (!el) return;
    e.preventDefault();
    openPicture(el);
});
// A picture in the text is reachable by keyboard too: Enter or Space opens it.
const reachable = (root) => root.querySelectorAll(pictures).forEach((img) => {
    const label = document.body.dataset.fwOpenPicture || '';
    img.tabIndex = 0;
    img.setAttribute('role', 'button');
    if (label) img.setAttribute('aria-label', img.alt ? `${img.alt} (${label})` : label);
});
reachable(document);
document.addEventListener('keydown', (e) => {
    const img = e.target.closest?.(pictures);
    if (img && (e.key === 'Enter' || e.key === ' ')) {
        e.preventDefault();
        openPicture(img);
    }
});

// A post's own pictures, in the edit form and in a composer: their order, taking one off, adding (pictures.js).
if (document.querySelector('[data-fw-pics]')) import('./pictures.js');
document.addEventListener('change', (e) => { if (e.target.matches?.('[data-fw-pics-add]')) import('./pictures.js'); });

// A phone's photo for a profile, a message or a course is made smaller here, before Livewire sends it: the browser has the memory to open
// 48 megapixels, a small host hasn't. data-fw-smaller says how many KB the server takes. When it can't be done, the photo goes as it is.
document.addEventListener('change', async (e) => {
    const field = e.target;
    const room = 1024 * Number(field.dataset?.fwSmaller);
    const file = field.files?.[0];
    if (!room || !file || field.fwReady === file || file.size < Math.min(room, 1024 * 1024)) return;
    e.stopImmediatePropagation();
    field.labels.forEach((l) => l.setAttribute('aria-busy', 'true')); // a second or two for a large one
    const small = await import('./smaller.js').then((m) => m.default(file, room)).catch(() => file);
    field.labels.forEach((l) => l.removeAttribute('aria-busy'));
    if (field.files[0] !== file) return; // another one was picked meanwhile
    if (small !== file) {
        const list = new DataTransfer();
        list.items.add(small);
        field.files = list.files;
    }
    field.fwReady = field.files[0];
    field.dispatchEvent(new Event('change', { bubbles: true }));
}, true);

// Live updates: one small request for everything on the page (the bell and message counts, new replies in this
// thread, new posts in this list). Every 15 seconds while the page is in front (30 for guests), not at all while
// it's hidden, at once when it comes back; slower after errors. A WebSocket push, where the host has one, only
// says "ask now" (window.fwLiveNow).
(() => {
    const body = document.body;
    const url = body.dataset.fwLive;
    if (!url) return;
    const signedIn = body.hasAttribute('data-fw-signed-in');
    const thread = document.querySelector('[data-fw-live-thread]');
    const list = document.querySelector('[data-fw-live-list]');
    const plural = (el, n) => ((n === 1 ? el.dataset.one : el.dataset.other) || '').replace('{n}', n > 99 ? '99+' : n);
    const baseTitle = document.title.replace(/^\(\d+\+?\) /, '');
    let base = signedIn ? 15000 : 30000;
    let wait = base;
    let timer = null;
    let busy = false;
    let has = '';
    let again = 0;

    const badge = (name, n) => {
        const link = document.querySelector(`[data-fw-badge="${name}"]`);
        if (!link || n === undefined) return;
        let el = link.querySelector('[data-fw-count]');
        if (n > 0 && !el) {
            el = document.createElement('span');
            el.dataset.fwCount = '';
            el.className = 'absolute -end-2 -top-2.5 min-w-5 rounded-full px-1.5 text-center text-xs font-bold leading-5 ' + (name === 'mod' ? 'bg-amber-400 text-amber-950' : 'bg-fw-danger text-fw-on-danger');
            el.setAttribute('aria-hidden', 'true');
            (link.querySelector('[data-fw-icon]') || link).append(el);
        }
        if (el && n === 0) el.remove();
        if (n > 0) el.textContent = n > 99 ? '99+' : String(n);
        const label = n === 0 ? link.dataset.zero : plural(link, n);
        if (label) link.setAttribute('aria-label', label);
    };

    // The bell and the messages, wherever their numbers show. Also called with only the bell's (window.fwCounts).
    const shown = () => Object.fromEntries(['bell', 'messages'].map((name) => [name, parseInt(document.querySelector(`[data-fw-badge="${name}"] [data-fw-count]`)?.textContent, 10) || 0]));
    let counts = shown();
    document.addEventListener('fw:header', () => { counts = shown(); }); // another header was put in (here.js)
    const showCounts = ({ bell, messages }) => {
        if (bell === undefined) return;
        if (bell > counts.bell && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.querySelector('[data-fw-badge="bell"] [data-fw-icon] svg')?.animate([0, 16, -14, 9, -5, 0].map((deg) => ({ rotate: `${deg}deg`, transformOrigin: '50% 10%' })), 800);
        }
        counts.bell = bell;
        counts.messages = messages ?? counts.messages;
        badge('bell', bell);
        badge('messages', messages);
        const unread = counts.bell + counts.messages;
        document.title = unread > 0 ? `(${unread > 99 ? '99+' : unread}) ${baseTitle}` : baseTitle;
        // In the installed app, the count also shows on its home-screen icon (iOS 16.4+, Android, desktop).
        if ('setAppBadge' in navigator && (matchMedia('(display-mode: standalone)').matches || navigator.standalone)) {
            (unread > 0 ? navigator.setAppBadge(unread) : navigator.clearAppBadge()).catch(() => {});
        }
    };
    window.fwCounts = showCounts;
    if (!signedIn && !thread && !list) return; // a guest on a page with nothing live

    const pill = (box, n) => {
        const b = box.querySelector('.fw-live-pill');
        b.hidden = !(n > 0);
        if (n > 0) b.textContent = plural(box, n);
    };

    // New replies go where they belong: under their parent when it's on the page, else at the end (sorted by newest: at
    // the start), highlighted. Asked for with the pill, the page goes to them; quietly, it stays where it is.
    const loadReplies = async (quiet = false) => {
        const res = await fetch(`${body.dataset.fwLiveReplies}?post=${thread.dataset.post}&after=${thread.dataset.after}&at=${thread.dataset.at || 0}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) return false;
        const data = await res.json();
        const section = document.querySelector('[data-fw-replies]');
        let first = null;
        let added = 0;
        const nodes = [];
        const put = () => { for (const item of data.items) {
            if (document.getElementById(`r${item.id}`)) continue;
            const tpl = document.createElement('template');
            tpl.innerHTML = item.html.trim();
            const node = tpl.content.firstElementChild;
            node.classList.add('fw-arrived');
            reachable(node);
            const parent = item.parent && document.getElementById(`r${item.parent}`);
            if (parent) {
                let kids = document.querySelector(`[data-fw-children="${item.parent}"]`);
                if (!kids) {
                    kids = document.createElement('div');
                    kids.className = 'mt-2 border-s-[3px] border-fw-line ps-3.5';
                    kids.dataset.fwChildren = item.parent;
                    parent.lastElementChild.append(kids);
                }
                kids.append(node);
            } else {
                section.hidden = false;
                const next = section.querySelector(':scope > [data-fw-next]'); // the row of someone still writing
                if (thread.dataset.next === 'start') next ? next.after(node) : section.prepend(node);
                else section.insertBefore(node, next);
            }
            first ??= node;
            nodes.push(node);
            added++;
        } document.dispatchEvent(new CustomEvent('fw:arrived', { detail: nodes })); };
        quiet ? keepPlace(put) : put();
        thread.dataset.after = String(data.last);
        thread.dataset.at = String(data.at);
        // The counts on the page follow: "2 replies" in the heading and beside the post, the figure in the side panel.
        document.querySelectorAll('[data-fw-reply-count]').forEach((el) => {
            const n = Number(el.dataset.count || 0) + added;
            el.dataset.count = String(n);
            el.textContent = el.dataset.one ? (n === 0 ? el.dataset.zero : plural(el, n).replace('99+', String(n))) : n.toLocaleString();
        });
        if (first && !quiet) {
            first.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
            first.setAttribute('tabindex', '-1');
            first.focus({ preventScroll: true });
        }
        return true;
    };
    thread?.querySelector('.fw-live-pill').addEventListener('click', async (e) => {
        const button = e.currentTarget; // gone from the event once it's awaited
        if (!thread.dataset.next) { location.href = thread.dataset.url; return; }
        button.disabled = true;
        const ok = await loadReplies().catch(() => false);
        button.disabled = false;
        if (!ok) { location.href = thread.dataset.url; return; }
        pill(thread, 0);
    });
    list?.querySelector('.fw-live-pill').addEventListener('click', () => location.reload());

    const tick = async () => {
        clearTimeout(timer);
        if (document.hidden || busy) return;
        busy = true;
        const q = new URLSearchParams();
        if (thread) { q.set('post', thread.dataset.post); q.set('after', thread.dataset.after); }
        q.set('at', (thread || list)?.dataset.at || 0);
        if (list) { q.set('list', list.dataset.fwLiveList); q.set('since', list.dataset.since); }
        if (document.querySelector('[data-fw-badge="mod"]')) q.set('mod', '1');
        if (has) q.set('has', has); // what the last answer was about: "the same" is a much shorter one
        document.dispatchEvent(new CustomEvent('fw:asking', { detail: q })); // extensions and Pro add their parts
        try {
            const res = await fetch(`${url}?${q}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error(String(res.status));
            const data = await res.json();
            showCounts(data);
            if (data.same) { document.dispatchEvent(new CustomEvent('fw:same')); wait = again ? Math.min(base, again * 1000) : base; return; }
            has = data.has || '';
            again = data.again || 0;
            // For moderators: what waits for them, on their picture, in its menu and in the discussion they're reading.
            badge('mod', data.mod);
            const queued = document.querySelector('[data-fw-queued]');
            if (queued && data.mod !== undefined) { queued.hidden = !data.mod; queued.textContent = data.mod; }
            const waits = document.querySelector('[data-fw-waits]');
            if (waits && data.waits !== undefined && waits.dataset.fwWaits !== data.waits) { if (waits.dataset.fwWaits || data.waits !== waits.innerHTML.trim()) waits.innerHTML = data.waits; waits.dataset.fwWaits = data.waits; }
            if (list && data.posts !== undefined) pill(list, data.posts);
            document.dispatchEvent(new CustomEvent('fw:pulse', { detail: data })); // extensions and Pro read their parts
            if (thread && data.replies !== undefined) {
                // Something on the page is waiting for this very reply: it goes in at once, instead of offering it.
                const placed = data.inPlace && data.replies > 0 && thread.dataset.next && await loadReplies(true).catch(() => false);
                pill(thread, placed ? 0 : data.replies);
            }
            wait = again ? Math.min(base, again * 1000) : base;
        } catch {
            wait = Math.min(wait * 2, 300000); // slower while the server or the network is unhappy
        } finally {
            busy = false;
            timer = setTimeout(tick, wait);
        }
    };
    window.fwLiveNow = tick;
    document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); else clearTimeout(timer); });
    timer = setTimeout(tick, wait);

    // Pushes, where the host has a WebSocket server: asked at once on a push, only every two minutes otherwise.
    if (body.dataset.fwWsKey) {
        const channels = [];
        if (thread) channels.push({ name: `fw.post.${thread.dataset.post}`, private: thread.dataset.private === '1' });
        if (list) {
            const l = list.dataset.fwLiveList;
            channels.push({ name: l.startsWith('group:') ? `fw.list.group.${l.slice(6)}` : `fw.list.${l}`, private: list.dataset.private === '1' });
        }
        import('./live-socket').then(({ connect }) => connect({
            key: body.dataset.fwWsKey,
            host: body.dataset.fwWsHost,
            port: Number(body.dataset.fwWsPort),
            tls: body.dataset.fwWsTls === '1',
            user: signedIn ? body.dataset.fwUser : null,
            channels,
            onNudge: () => { if (!document.hidden) tick(); },
            onCall: () => document.dispatchEvent(new CustomEvent('fw:call')),
            onUp: () => { base = 120000; wait = base; },
            onDown: () => {
                const was = base;
                wait = base = signedIn ? 15000 : 30000;
                if (was === base || document.hidden) return; // said again while it tries to come back
                clearTimeout(timer); // the long wait would go on; everyone lost it at once, so not all in the same second
                timer = setTimeout(tick, base * (.2 + Math.random() * .8));
            },
        })).catch(() => {}); // no socket: the page keeps asking every so often
    }
})();

// The installed app. A service worker gives it an offline page; opened from the home screen it gets pull to
// refresh (ported from Friends of Flarum's PWA extension, see pull-to-refresh.js); and "Install the app" shows in
// the menus where the browser can install it (Chrome, Edge, Android), or explains the two taps on iPhone and iPad.
(() => {
    const secure = location.protocol === 'https:' || ['localhost', '127.0.0.1'].includes(location.hostname);
    const appOn = document.body.dataset.fwApp !== 'off';
    if ('serviceWorker' in navigator && secure) {
        addEventListener('load', () => {
            if (appOn) {
                navigator.serviceWorker.register(document.body.dataset.fwSw || '/sw', { scope: '/' }).catch(() => {});
            } else {
                // Switched off in the admin: remove only our own worker (one a plugin registered elsewhere stays).
                navigator.serviceWorker.getRegistrations().then((all) => all
                    .filter((r) => /\/sw(\.js)?$/.test(new URL(r.active?.scriptURL || r.installing?.scriptURL || r.waiting?.scriptURL || location.href).pathname))
                    .forEach((r) => r.unregister()));
            }
        });
    }
    const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (standalone) {
        import('./pull-to-refresh').then(({ default: pullToRefresh }) => pullToRefresh());
        return; // already installed: nothing to offer
    }
    const buttons = () => document.querySelectorAll('[data-fw-install]');
    const ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    let deferred = null;
    addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
        buttons().forEach((b) => { b.hidden = false; });
    });
    addEventListener('appinstalled', () => buttons().forEach((b) => { b.hidden = true; }));
    // Safari on iPhone and iPad can't be asked to install; it can be shown how (Share, then Add to Home Screen).
    const safari = ios && /Safari/.test(navigator.userAgent) && !/CriOS|FxiOS|EdgiOS/.test(navigator.userAgent);
    if (safari) buttons().forEach((b) => { b.hidden = false; });
    const d = document.body.dataset;
    const howTo = (from) => {
        const dialog = document.createElement('dialog');
        dialog.className = 'fw-sheet';
        dialog.setAttribute('aria-labelledby', 'fw-ios-title');
        const share = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M8 7l4-4 4 4M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg>';
        const add = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="M12 8v8M8 12h8"/></svg>';
        const text = (s) => { const span = document.createElement('span'); span.textContent = s; return span.outerHTML; };
        dialog.innerHTML = `<h2 id="fw-ios-title">${text(d.fwIosTitle)}</h2><ol><li><span class="fw-sheet-icon">${share}</span>${text(d.fwIosShare)}</li><li><span class="fw-sheet-icon">${add}</span>${text(d.fwIosAdd)}</li></ol><button type="button" class="fw-btn fw-btn-primary">${text(d.fwIosDone)}</button>`;
        dialog.querySelector('button').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
        dialog.addEventListener('close', () => { dialog.remove(); from?.focus(); });
        document.body.append(dialog);
        dialog.showModal();
    };
    document.addEventListener('click', async (e) => {
        const b = e.target.closest('[data-fw-install]');
        if (!b) return;
        b.closest('details')?.removeAttribute('open');
        if (deferred) {
            deferred.prompt();
            const { outcome } = await deferred.userChoice;
            if (outcome === 'accepted') buttons().forEach((x) => { x.hidden = true; });
            deferred = null;
        } else if (safari) {
            howTo(b);
        }
    });
})();

// Pro · Live topics: who's reading follows each live check. The rest (someone is writing, and saying that you are)
// downloads when it's first needed: someone writes here, or you type in a reply box.
(() => {
    const bar = document.querySelector('[data-pro-readers]');
    if (!bar) return;
    let mod = null;
    const [writing] = Object.values(import.meta.glob('../../packages/pro/resources/js/writing.js')); // not in the free code
    const load = () => (mod ??= writing().catch((e) => { mod = null; throw e; }));
    let html = null;
    document.addEventListener('fw:pulse', ({ detail }) => {
        if (window.fwWriting || typeof detail.pro_readers !== 'string') return; // it listens itself from here on
        if (detail.pro_writing) load().then((m) => m.follow(detail)).catch(() => {});
        else if (html !== detail.pro_readers) keepPlace(() => { bar.innerHTML = html = detail.pro_readers; });
    });
    document.addEventListener('input', (e) => { if (!window.fwWriting && e.isTrusted && e.target.closest?.('[data-fw-reply-box]')) load().then((m) => m.typed(e)).catch(() => {}); });
    const now = document.querySelector('[data-pro-writing]');
    if (now) load().then((m) => m.follow(JSON.parse(now.textContent))).catch(() => {});
})();

// Upvotes: the button flips at once and the count follows; the server's answer settles it, and a refusal puts it
// back. Without JavaScript the same form posts and the page reloads. Guests are sent to sign in.
(() => {
    const paint = (button, voted, score) => {
        button.setAttribute('aria-pressed', voted ? 'true' : 'false');
        button.setAttribute('aria-label', voted ? button.dataset.on : button.dataset.off);
        button.querySelector('[data-fw-score]').textContent = Number(score).toLocaleString();
    };
    document.addEventListener('submit', async (e) => {
        const form = e.target.closest?.('form[data-fw-vote]');
        if (!form) return;
        e.preventDefault();
        const button = form.querySelector('button');
        if (button.dataset.busy) return;
        const was = button.getAttribute('aria-pressed') === 'true';
        const before = Number(button.querySelector('[data-fw-score]').textContent.replace(/[^\d]/g, '')) || 0;
        button.dataset.busy = '1';
        paint(button, !was, Math.max(0, before + (was ? -1 : 1)));
        try {
            const res = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (res.status === 401) { location.href = (await res.json()).login; return; }
            if (!res.ok) throw new Error(String(res.status));
            const data = await res.json();
            paint(button, data.voted, data.score);
        } catch {
            paint(button, was, before);
        } finally {
            delete button.dataset.busy;
        }
    });
})();

// Reactions: the picker, its characters and their moves (react.js) download when someone first reaches for one, and
// what they did meanwhile is handed over. A page where words have reactions loads it once it's idle, to mark them.
(() => {
    let mod = null;
    let up = false;
    const load = () => (mod ??= import('./react.js').catch((e) => { mod = null; throw e; }));
    const at = (e) => (e.target instanceof Element ? e.target.closest('.fw-rx button') : null);
    const reach = (e) => { if (at(e)) load().then((m) => m.wake(e, up)).catch(() => {}); };
    ['pointerover', 'pointerdown', 'focusin'].forEach((t) => document.addEventListener(t, (e) => { if (!window.fwReact) { if (t === 'pointerdown') up = false; reach(e); } }));
    addEventListener('pointerup', () => { up = true; }, true);
    document.addEventListener('click', (e) => {
        if (window.fwReact || !at(e)) return; // it listens itself from here on
        e.preventDefault();
        load().then((m) => m.wake(e, true)).catch(() => at(e).form.requestSubmit(at(e)));
    });
    // Android's own long press would take the finger away before the tray is there.
    document.addEventListener('contextmenu', (e) => { if (at(e) && e.pointerType !== 'mouse') e.preventDefault(); });
    const form = () => document.getElementById(`rx-post-${document.querySelector('[data-fw-live-thread]')?.dataset.post}`);
    document.addEventListener('fw:pulse', (e) => { if (e.detail.reactions && form()) { if (mod || form().dataset.fwReact.indexOf(JSON.stringify(e.detail.reactions).slice(1, -1)) < 0) load().then((m) => m.follow(form(), e.detail.reactions)).catch(() => {}); } });
    if (document.querySelector('.fw-rx[data-fw-react*=\'"words"\']')) (window.requestIdleCallback || setTimeout)(() => load().catch(() => {}));
})();

// The knowledge base's own bits (its search box, ticks on the starting path, "Was this helpful?", copy buttons).
if (document.querySelector('[data-fw-kb-search], [data-fw-kb-path], [data-fw-kb-article]')) import('./knowledge.js');
// The menu on selected words (words.js), with Pro's colors and notes where it has them (highlights.js): downloaded when
// a member selects words, or when the page has marks of theirs.
(() => {
    const menu = document.querySelector('[data-fw-words-menu]');
    if (!menu) return;
    const marks = document.querySelector('[data-fw-hi]');
    const [highlights] = Object.values(import.meta.glob('../../packages/pro/resources/js/highlights.js')); // not in the free code
    let asked = false;
    const load = () => {
        if (asked) return;
        asked = true;
        Promise.all([import('./words.js'), marks && highlights?.().catch(() => null)])
            .then(([words, pro]) => words.start(pro?.default)).catch(() => { asked = false; });
    };
    document.addEventListener('selectionchange', () => {
        const s = getSelection();
        if (s && !s.isCollapsed && s.anchorNode?.parentElement?.closest('[data-fw-words]')) load();
    });
    if (document.querySelector('.fw-quoted') || (marks && !marks.textContent.includes('"marks":{}'))) load();
})();
// My highlights: picking a place shows it at once, and the page made for paper prints itself.
document.querySelector('[data-fw-hi-filter] select')?.addEventListener('change', (e) => e.target.form.requestSubmit());
if (document.querySelector('[data-fw-print]')) addEventListener('load', () => print());

// Alpine (menus, inline replies, "show more"): Livewire brings its own on pages with a Livewire component, and its
// script runs before this one; everywhere else Alpine comes on its own (16 KB), the same version Livewire bundles.
if (!window.Livewire && !window.Alpine && document.querySelector('[x-data]')) {
    import('alpinejs').then(({ default: Alpine }) => { window.Alpine = Alpine; Alpine.start(); });
}

// A row of tabs that scrolls on a phone: the one you're on is scrolled into view.
document.querySelectorAll('[data-fw-tabs]').forEach((nav) => {
    const on = nav.querySelector('[aria-current="page"]');
    if (!on || nav.scrollWidth <= nav.clientWidth) return;
    // Measured from the row itself: offsetLeft counts from the page's edge on wide screens. Works right to left too.
    const [row, tab] = [nav.getBoundingClientRect(), on.getBoundingClientRect()];
    nav.scrollLeft += tab.left + tab.width / 2 - row.left - row.width / 2;
});

// Banner position (profile and group settings): drag the picture up or down in the preview, or use the slider; the
// preview follows at once. The slider is the form field, so the choice is saved with the rest.
(() => {
    const scope = (el) => el.closest('form, section, div.mx-auto') || document;
    const imgOf = (range) => scope(range).querySelector('[data-fw-banner-img]');
    const set = (img, range, v) => {
        const f = Math.max(0, Math.min(100, Math.round(v)));
        img.style.objectPosition = `50% ${f}%`;
        if (range && Number(range.value) !== f) {
            range.value = String(f);
            range.dispatchEvent(new Event('input', { bubbles: true }));
        }
    };
    document.addEventListener('input', (e) => {
        const range = e.target.closest?.('[data-fw-banner-focus]');
        const img = range && imgOf(range);
        if (img) img.style.objectPosition = `50% ${range.value}%`;
    });
    // A picture that already shows in full has nothing to move: the slider steps aside.
    const fit = (img) => {
        const range = scope(img).querySelector('[data-fw-banner-focus]');
        if (!range || !img.naturalWidth) return;
        const box = img.parentElement.getBoundingClientRect();
        const still = box.width * (img.naturalHeight / img.naturalWidth) - box.height < 2;
        range.closest('[data-fw-banner-slider]')?.toggleAttribute('hidden', still);
    };
    document.addEventListener('load', (e) => { if (e.target.matches?.('[data-fw-banner-img]')) fit(e.target); }, true);
    document.querySelectorAll('[data-fw-banner-img]').forEach((img) => (img.complete ? fit(img) : null));
    document.addEventListener('pointerdown', (e) => {
        const img = e.target.closest?.('[data-fw-banner-img]');
        if (!img || e.button !== 0) return;
        const range = scope(img).querySelector('[data-fw-banner-focus]');
        const box = img.parentElement.getBoundingClientRect();
        // How far the picture can move: its drawn height (it covers the box) minus the box.
        const drawn = img.naturalWidth ? Math.max(box.height, box.width * (img.naturalHeight / img.naturalWidth)) : box.height;
        const room = drawn - box.height;
        if (room < 2) return;
        e.preventDefault();
        img.setPointerCapture(e.pointerId);
        const startY = e.clientY;
        const start = Number(range?.value ?? 50);
        const move = (ev) => set(img, range, start - ((ev.clientY - startY) / room) * 100);
        const up = () => { img.removeEventListener('pointermove', move); img.removeEventListener('pointerup', up); img.removeEventListener('pointercancel', up); };
        img.addEventListener('pointermove', move);
        img.addEventListener('pointerup', up);
        img.addEventListener('pointercancel', up);
    });
})();

// A push that arrives while this page is open (phones show no banner then): a small notice at the top, linking
// to what it's about; it goes by itself after 8 seconds.
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', (e) => {
        const d = e.data || {};
        if (d.type !== 'fw-push' || document.visibilityState !== 'visible') return;
        const note = document.createElement('a');
        note.className = 'fw-toast';
        note.href = d.url || '/';
        note.setAttribute('role', 'status');
        const t = document.createElement('strong');
        t.textContent = d.title || '';
        const b = document.createElement('span');
        b.textContent = d.body || '';
        note.append(t, b);
        document.body.append(note);
        setTimeout(() => note.classList.add('is-going'), 7600);
        setTimeout(() => note.remove(), 8000);
    });
}

// Polls: a vote swaps the card for its results in place (no reload); a single-choice poll votes on the tap itself.
// "Change my vote" and "See results" switch views. Without JavaScript the form posts and the page reloads.
(() => {
    document.documentElement.classList.add('fw-js'); // a single-choice poll needs no Vote button then
    const swap = async (form, extra) => {
        const card = form.closest('[data-fw-poll-card]');
        const data = new FormData(form);
        if (extra) data.set(extra, '1');
        const res = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!res.ok) return form.submit();
        const { html } = await res.json();
        const tpl = document.createElement('template');
        tpl.innerHTML = html.trim();
        const next = tpl.content.firstElementChild;
        next.querySelectorAll('.fw-poll-bar').forEach((b) => { const w = b.style.inlineSize; b.style.inlineSize = '0%'; requestAnimationFrame(() => requestAnimationFrame(() => { b.style.inlineSize = w; })); });
        card.replaceWith(next);
    };
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-fw-poll]')) return;
        e.preventDefault();
        swap(form, e.submitter?.name === 'clear' ? 'clear' : null);
    });
    document.addEventListener('change', (e) => {
        const form = e.target.closest?.('form[data-fw-poll-instant]');
        if (form && e.target.type === 'radio') swap(form);
    });
    document.addEventListener('click', (e) => {
        const btn = e.target.closest?.('[data-fw-poll-change], [data-fw-poll-peek]');
        if (!btn) return;
        const card = btn.closest('[data-fw-poll-card]');
        const showForm = btn.hasAttribute('data-fw-poll-change');
        card.querySelector('[data-fw-poll-results]').hidden = showForm;
        const form = card.querySelector('form[data-fw-poll]');
        if (form) form.hidden = !showForm;
        btn.hidden = true;
    });
})();

// Pro · image editor: lazy, only on sites that have it. window.fwEditPicture(file) resolves with the edited file
// (or null). Composer photos get an Edit button; the text editor offers it for each picture it adds (editor.js).
if (document.body.hasAttribute('data-fw-image-editor')) {
    const [editorChunk] = Object.values(import.meta.glob('../../packages/pro/resources/js/image-editor/index.ts')); // not in the free code
    window.fwEditPicture = async (file, primary, notice) => (await editorChunk()).editPicture(file, primary, notice);
    const label = document.body.dataset.fwEditPicture || 'Edit picture';
    const addButtons = () => document.querySelectorAll('[data-fw-photo-thumb]:not([data-fw-editable])').forEach((thumb) => {
        thumb.setAttribute('data-fw-editable', '');
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'fw-photo-edit';
        b.setAttribute('aria-label', label);
        b.title = label;
        b.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4l5 5L9 20H4v-5zM13 6l5 5"/></svg>';
        b.addEventListener('click', async () => {
            const img = thumb.querySelector('img');
            const host = thumb.closest('[wire\\:id]');
            if (!img || !host || !window.Livewire) return;
            const blob = await (await fetch(img.src)).blob();
            const file = new File([blob], thumb.dataset.name || 'picture.jpg', { type: blob.type });
            const edited = await window.fwEditPicture(file, document.body.dataset.fwUsePicture || 'Use this picture');
            if (edited) window.Livewire.find(host.getAttribute('wire:id'))?.upload(`photos.${thumb.dataset.fwPhotoThumb}`, edited);
        });
        thumb.append(b);
    });
    addButtons();
    new MutationObserver(addButtons).observe(document.body, { childList: true, subtree: true });
}

// Courses: the lesson outline is a side column on wide screens and a drawer on phones (open without JavaScript).
(() => {
    const outline = document.querySelector('details[data-fw-outline]');
    if (outline) {
        const wide = window.matchMedia('(min-width: 1024px)');
        const sync = () => { outline.open = wide.matches; };
        sync();
        wide.addEventListener('change', sync);
    }
    // An uploaded lesson video reports how far it got every 15 seconds; at 90% the lesson counts as done.
    const video = document.querySelector('video[data-fw-watch]');
    if (!video) return;
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let sent = 0;
    const report = (force) => {
        const at = Math.floor(video.currentTime);
        if (!force && at - sent < 15) return;
        sent = at;
        fetch(video.dataset.url, { method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': token },
            body: new URLSearchParams({ seconds: String(at), zone: zone() }) })
            .then((r) => r.ok ? r.json() : null)
            .then((d) => {
                if (!d || !d.done) return;
                video.removeAttribute('data-fw-watch');
                // Show it done without interrupting the video.
                const mark = document.querySelector('[data-fw-mark]');
                if (mark) {
                    mark.setAttribute('aria-pressed', 'true');
                    mark.classList.remove('bg-fw-accent', 'text-fw-on-accent');
                    mark.classList.add('bg-emerald-600', 'text-white');
                    mark.textContent = `✓ ${mark.dataset.doneLabel}`;
                    mark.form?.querySelector('input[name="done"]')?.setAttribute('value', '0');
                    // That was the last one: a way to what comes next (a certificate), once the video is over or now.
                    if (d.finished) {
                        const go = Object.assign(document.createElement('a'), { href: d.finished, textContent: mark.dataset.finishedLabel });
                        go.className = mark.className;
                        mark.replaceWith(go);
                    }
                }
            })
            .catch(() => {});
    };
    video.addEventListener('timeupdate', () => report(false));
    video.addEventListener('pause', () => report(true));
    video.addEventListener('ended', () => report(true));
})();

// Pro · Calls: the call itself is a script of its own, loaded when there's one. A page shown in a call's frame (they're
// browsing on, see calls/browse.js) hands everything to the page that holds the call.
(() => {
    const [load] = Object.values(import.meta.glob('../../packages/pro/resources/js/calls/index.js')); // not in the free code
    const [loadCheck] = Object.values(import.meta.glob('../../packages/pro/resources/js/calls/check.js'));
    if (!load || !document.querySelector('meta[name="fw-calls"]')) return;
    const framed = (() => { try { return window !== top && top.fwCalls; } catch { return null; } })();
    const calls = () => (framed ? Promise.resolve(framed) : load().then((m) => (window.fwCalls = m)));
    const button = (e) => e.target.closest?.('[data-fw-call]');
    document.addEventListener('click', (e) => {
        const b = button(e);
        if (b) calls().then((m) => m.start(b.dataset.fwCall, b.hasAttribute('data-video'))).catch(() => {});
    });
    for (const near of ['pointerenter', 'focusin']) document.addEventListener(near, (e) => { if (e.target.closest && button(e)) calls().then((m) => m.preload()).catch(() => {}); }, true);
    const check = document.querySelector('[data-fw-call-check]');
    if (check) loadCheck().then((m) => m.check(check)).catch(() => {});
    // Somebody was blocked in a chat: is it who they're talking to? Then it's over now, not at the next look.
    window.addEventListener('fw-blocked', () => (framed || window.fwCalls)?.nudge());
    if (window !== top) return;
    document.addEventListener('fw:same', () => window.fwCalls?.still(null));
    document.addEventListener('fw:pulse', (e) => window.fwCalls?.still(e.detail.on_call ?? null));
    document.addEventListener('fw:pulse', (e) => { if (e.detail.call) calls().then((m) => m.incoming(e.detail.call)).catch(() => {}); });
    document.addEventListener('fw:call', () => calls().then((m) => m.nudge()).catch(() => {}));
    navigator.serviceWorker?.addEventListener('message', (e) => {
        if (e.data?.type === 'fw-call-ring') document.dispatchEvent(new CustomEvent('fw:call'));
        if (e.data?.type === 'fw-call') calls().then((m) => m.resume({ tapped: true, answer: e.data.answer })).catch(() => {});
    });
    const q = new URLSearchParams(location.search);
    const [tapped, answer] = [q.has('call'), q.get('answer')]; // read now: both leave the address below
    let was = null;
    try { was = sessionStorage.getItem('fw-call'); } catch { /* private mode */ }
    if (tapped || was) calls().then((m) => m.resume({ tapped, answer })).catch(() => {});
    if (tapped) { q.delete('call'); q.delete('answer'); history.replaceState(history.state, '', location.pathname + (q.size ? `?${q}` : '')); }
})();

// Search filters: on a computer they sit beside the results and work the moment they change; on a phone they wait for
// "Show results". "Written by" offers members' names as you type.
(() => {
    const box = document.querySelector('[data-fw-filters]');
    if (!box) return;
    const wide = matchMedia('(min-width: 64rem)');
    wide.addEventListener('change', () => { box.open = wide.matches; box.toggleAttribute('data-auto', wide.matches); });
    const form = box.querySelector('form');
    const send = () => {
        form.querySelectorAll('input:not([type=checkbox]), select').forEach((f) => { if (!f.value) f.disabled = true; }); // a short address
        form.submit();
    };
    form.addEventListener('submit', (e) => { e.preventDefault(); send(); });
    form.addEventListener('change', () => { if (wide.matches) send(); });
    window.addEventListener('pageshow', () => form.querySelectorAll(':disabled').forEach((f) => { f.disabled = false; }));
    const by = form.querySelector('[data-fw-people]');
    let wait = 0;
    let asking = null;
    by?.addEventListener('input', () => {
        clearTimeout(wait);
        wait = setTimeout(async () => {
            const q = by.value.trim();
            if (q.length < 2) return;
            asking?.abort();
            asking = new AbortController();
            const people = await fetch(`${by.dataset.fwPeople}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, signal: asking.signal }).then((r) => (r.ok ? r.json() : [])).catch(() => []);
            by.list.replaceChildren(...people.map((p) => Object.assign(document.createElement('option'), { value: p.handle, label: p.name })));
        }, 200);
    });
})();
