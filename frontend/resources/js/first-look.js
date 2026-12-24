// The editor shows itself, once, the first time someone writes; "Show me how" in the "/" menu brings it back. Beside the
// box where there's room, else under the line being written; on a phone between that line and the bar above the keyboard.
// It never takes the focus: typing closes it, and so do Escape, a tap elsewhere and the X. Closed is closed for good.
import { calm, play } from './editor-demo.js';

const WIDTH = 412; // beside the box it may be narrower, down to 340
let shown = null; // the open one's close()
let asked = false;

const send = (url, what) => fetch(url, {
    method: 'POST', credentials: 'same-origin', keepalive: true, body: new URLSearchParams({ do: what }),
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
}).then((r) => (r.ok ? r.json() : { show: false }), () => ({ show: false }));

/** The keyboard has come up, or isn't going to. */
const settled = () => new Promise((done) => {
    const vv = window.visualViewport;
    let quiet = setTimeout(done, 700);
    vv?.addEventListener('resize', function wait() {
        clearTimeout(quiet);
        quiet = setTimeout(() => { vv.removeEventListener('resize', wait); done(); }, 200);
    });
});

export async function firstLook({ editor, shell, bar, icon, highlight, url, again }) {
    if (shown || (asked && !again)) return;
    asked = true;
    let typing = false;
    const typed = () => { typing = true; };
    editor.on('update', typed);
    const [{ show, words }] = await Promise.all([send(url, again ? 'again' : 'ask'), bar && !again ? settled() : null]);
    editor.off('update', typed);
    if (!show || typing || shown || editor.isDestroyed || !shell.isConnected) return;

    const el = document.createElement('section');
    el.className = 'fw-look';
    el.setAttribute('aria-label', words.title);
    el.innerHTML = '<div class="fw-look-head"><b></b><button type="button" class="fw-look-close"></button></div><div class="fw-look-demo"></div><div class="fw-look-end" hidden><p><b></b> <span></span></p><button type="button" class="fw-look-again"></button><button type="button" class="fw-btn fw-btn-primary"></button></div>';
    const $ = (part) => el.querySelector(part);
    const [close, once, go] = ['.fw-look-close', '.fw-look-again', '.fw-btn'].map($);
    $('.fw-look-head b').textContent = calm.matches ? words.title_still : words.title;
    $('.fw-look-end b').textContent = words.your_turn;
    $('.fw-look-end span').textContent = words[bar ? 'touch' : 'desk'].your_turn;
    close.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
    once.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.5-5.8M4 4v5h5"/></svg>';
    [[close, words.close], [once, words.again]].forEach(([b, label]) => { b.setAttribute('aria-label', label); b.title = label; });
    once.hidden = calm.matches;
    go.textContent = words.try;

    let demo = null;
    let scrolled = false;
    const gone = new AbortController();
    const line = () => editor.view.coordsAtPos(editor.state.selection.from);
    const smooth = calm.matches ? 'auto' : 'smooth';
    // On a phone, what's left between the line being written and the bar decides how tall the little editor is.
    const space = () => bar.getBoundingClientRect().top - (window.visualViewport?.offsetTop ?? 0) - 8 - 44 - 132;
    const place = () => {
        const [box, at] = [shell.getBoundingClientRect(), line()];
        if (bar) {
            if (scrolled) return; // they're looking elsewhere: the page doesn't jump back
            let room = Math.min(150, space());
            const fit = () => {
                el.style.setProperty('--stage', `${Math.max(92, room)}px`);
                el.style.setProperty('--room', `${Math.max(120, space() - 150 + room + 56)}px`);
                demo.fit();
            };
            fit();
            const over = () => line().bottom + 10 - (bar.getBoundingClientRect().top - 8 - el.offsetHeight); // its own place is still moving
            if (over() > 0) window.scrollBy({ top: over(), behavior: 'instant' });
            if (over() > 0) room -= over(); // the page ends here: a smaller one
            fit();
            return;
        }
        const page = document.documentElement;
        const rtl = getComputedStyle(shell).direction === 'rtl';
        const free = (rtl ? box.left : page.clientWidth - box.right) - 26;
        const beside = free >= 340;
        const width = beside ? Math.min(WIDTH, free) : WIDTH;
        el.dataset.side = beside ? 'beside' : 'under';
        el.style.inlineSize = `${width}px`;
        const height = el.offsetHeight;
        if (beside) {
            const top = Math.max(76, Math.min(box.top, window.innerHeight - height - 16));
            el.style.top = `${top - box.top}px`;
            el.style.left = `${rtl ? -width - 18 : box.width + 16}px`;
            el.style.setProperty('--tip', `${Math.max(20, Math.min(at.top - top + 2, height - 40))}px`);
            return;
        }
        const left = Math.max(8 - box.left, Math.min(at.left - box.left - 30, page.clientWidth - 8 - WIDTH - box.left));
        el.style.top = `${at.bottom - box.top + 16}px`;
        el.style.left = `${left}px`;
        el.style.setProperty('--tip', `${Math.max(16, Math.min(at.left - box.left - left - 8, WIDTH - 32))}px`);
        const over = at.bottom + 16 + height + 12 - window.innerHeight;
        if (over > 0) window.scrollBy({ top: Math.min(over, at.top - 90), behavior: smooth });
    };

    if (bar) {
        el.dataset.side = 'dock';
        if (space() < 92 && !calm.matches) return; // a phone on its side: another time
        bar.append(el);
    } else {
        shell.append(el);
    }
    demo = play($('.fw-look-demo'), {
        words, icon, highlight, touch: bar !== null,
        ended: () => { el.classList.add('is-ended'); $('.fw-look-end').hidden = false; },
    });
    place();

    // Said once, without moving anyone: the cursor stays in the text.
    const heard = Object.assign(document.createElement('p'), { className: 'fw-hp' });
    heard.setAttribute('role', 'status');
    document.body.append(heard);
    setTimeout(() => { heard.textContent = words[bar ? 'heard_touch' : 'heard']; }, 150);

    const away = () => {
        if (!shown) return;
        shown = null;
        gone.abort();
        editor.off('update', away);
        editor.off('destroy', away);
        demo.stop();
        el.remove();
        heard.remove();
        document.querySelectorAll('[data-look-first]').forEach((box) => box.removeAttribute('data-look-first'));
        if (!again) send(url, 'done');
    };
    shown = away;
    editor.on('update', away);
    editor.on('destroy', away);
    const on = (target, type, handler, capture = false) => target.addEventListener(type, handler, { signal: gone.signal, capture });
    on(el, 'mousedown', (e) => e.preventDefault()); // the cursor stays in the text, and a phone's keyboard stays up
    on(close, 'click', away);
    on(go, 'click', () => { away(); editor.commands.focus(); });
    on(once, 'click', () => { el.classList.remove('is-ended'); $('.fw-look-end').hidden = true; demo.again(); });
    // A click elsewhere closes it, and so does a tap; a finger that scrolls the page doesn't.
    let touch = null;
    on(document, 'pointerdown', (e) => {
        if (el.contains(e.target) || shell.contains(e.target)) return;
        if (e.pointerType === 'mouse') away(); else if (e.isPrimary) touch = e;
    });
    on(document, 'pointerup', (e) => {
        if (touch?.pointerId === e.pointerId && Math.hypot(e.clientX - touch.clientX, e.clientY - touch.clientY) < 10) away();
        touch = null;
    });
    on(document, 'pointercancel', () => { touch = null; });
    on(document, 'touchmove', () => { scrolled = true; });
    on(document, 'keydown', (e) => {
        if (e.key !== 'Escape') return;
        e.preventDefault();
        e.stopPropagation();
        const inside = el.contains(document.activeElement);
        away();
        if (inside) editor.commands.focus();
    }, true);
    on(window, 'resize', place);
    // A keyboard that's slow to come up, and the browser scrolling to the box by itself right after it.
    const later = () => [50, 450].forEach((ms) => setTimeout(() => shown === away && place(), ms));
    if (bar) {
        later();
        if (window.visualViewport) on(window.visualViewport, 'resize', later);
    }
}
