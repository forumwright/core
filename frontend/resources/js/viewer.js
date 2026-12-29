// The full-size picture viewer (app.js loads it when the first picture opens). In a discussion it goes through every
// picture on the page, the post's and the replies'; anywhere else, through the pictures of that one text. The list is
// made on opening, so replies that arrived live count, and what the page doesn't show (hidden, folded) isn't in it.
const PICTURES = '.fw-prose img[src^="/i/"]:not(.fw-embed *), a[data-fw-photo]';
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const icon = (d) => `<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
const words = JSON.parse(document.body.dataset.fwViewer);
const say = (text, values) => text.replace(/\{(\w+)\}/g, (_, key) => values[key]);

const address = (el) => el.href || el.currentSrc || el.src;
const onPage = (el) => (el.matches('img') ? el : el.querySelector('img'));
const shown = (el) => el.getClientRects().length > 0 && !el.closest('details:not([open])');
// The best answer is shown twice: its pictures count once, where the reply itself is.
const original = (el) => {
    const reply = document.getElementById(el.closest('[data-fw-copy]')?.dataset.fwCopy);
    return reply && [...reply.querySelectorAll(PICTURES)].find((p) => shown(p) && address(p) === address(el));
};

const dialog = document.createElement('dialog');
dialog.className = 'fw-viewer';
dialog.tabIndex = -1;
dialog.innerHTML = `<div class="fw-viewer-stage"><div class="fw-viewer-track"></div></div>
<button type="button" class="fw-viewer-button fw-viewer-close">${icon('M6 6l12 12M18 6 6 18')}</button>
<p class="fw-viewer-count" aria-hidden="true"></p>
<div class="fw-viewer-bar"><button type="button" class="fw-viewer-button" data-step="-1">${icon('m15 5-7 7 7 7')}</button><p><bdi></bdi> <a></a></p><button type="button" class="fw-viewer-button" data-step="1">${icon('m9 5 7 7-7 7')}</button></div>
<div class="fw-viewer-row"></div><p class="fw-hp" role="status"></p>`;
const $ = (part) => dialog.querySelector(part);
const [stage, track, count, name, link, row, spoken] = ['.fw-viewer-stage', '.fw-viewer-track', '.fw-viewer-count', 'bdi', 'a', '.fw-viewer-row', '[role=status]'].map($);
const [previous, next] = dialog.querySelectorAll('[data-step]');
$('.fw-viewer-close').setAttribute('aria-label', document.body.dataset.fwClose);
previous.setAttribute('aria-label', words.previous);
next.setAttribute('aria-label', words.next);
document.body.append(dialog);

let pics = [];
let at = 0;
let opened = null; // the picture that was tapped, and its place in the list
let target = null; // the post or reply to go to after closing
let leaving = false;
const rtl = () => getComputedStyle(dialog).direction === 'rtl';

export function view(from) {
    if (!history.state?.fwViewer) history.scrollRestoration = 'auto'; // Back came before this was loaded
    if (dialog.open || !history.state?.fwViewer) return;
    const list = from.closest('[data-fw-by]') ? document.querySelectorAll(`[data-fw-by] :is(${PICTURES})`)
        : from.matches('img') ? from.closest('.fw-prose').querySelectorAll(PICTURES) : [from];
    const first = original(from) || from;
    pics = [...list].filter((el) => el === first || (shown(el) && !original(el))).map((el) => ({ el, by: el.closest('[data-fw-by]') }));
    at = pics.findIndex((p) => p.el === first);
    opened = { el: from, at };
    target = null;
    dialog.toggleAttribute('data-many', pics.length > 1);
    row.hidden = pics.length < 3;
    row.replaceChildren(...(row.hidden ? [] : pics.map((pic, i) => {
        pic.small = document.createElement('button');
        pic.small.type = 'button';
        pic.small.textContent = i + 1;
        pic.small.setAttribute('aria-label', say(words.picture, { n: i + 1 }));
        pic.small.addEventListener('click', () => go(i));
        preview(pic);
        return pic.small;
    })));
    paint();
    dialog.setAttribute('aria-label', pics.length > 1 ? spoken.textContent : onPage(from).alt || words.picture_only);
    dialog.showModal();
    dialog.focus(); // says which picture it is; the first Tab is Close
    center();
}

// The small one is the page's own copy, once the browser has it: until then its number.
function preview(pic) {
    const img = onPage(pic.el);
    if (!pic.small || pic.small.firstElementChild || !((img.complete && img.naturalWidth) || pic.ready)) return;
    const small = new Image();
    small.alt = '';
    small.src = address(img);
    pic.small.replaceChildren(small);
}

function slide(pic) {
    if (pic.slide) return pic.slide;
    const box = pic.slide = document.createElement('div');
    const img = new Image();
    box.dataset.state = 'loading';
    img.alt = onPage(pic.el).alt;
    img.onload = () => { box.removeAttribute('data-state'); pic.ready = true; preview(pic); };
    img.onerror = () => {
        const line = document.createElement('p');
        line.textContent = words.failed;
        box.dataset.state = 'failed';
        box.replaceChildren(line);
        if (pics[at] === pic) spoken.textContent += ` ${words.failed}`;
    };
    img.src = address(pic.el);
    box.append(img);
    return box;
}

// Three at most are in the page: this one, and its neighbors so they're ready.
function paint() {
    pics.forEach((pic, i) => {
        if (Math.abs(i - at) > 1) {
            pic.slide?.remove();
            if (pic.slide?.dataset.state === 'failed') pic.slide = null; // tried again next time
            return;
        }
        const box = slide(pic);
        box.style.insetInlineStart = `${(i - at) * 100}%`;
        box.toggleAttribute('inert', i !== at);
        if (!box.isConnected) track.append(box);
    });
    if (pics.length < 2) return;
    const { by, slide: box } = pics[at];
    const values = { n: at + 1, total: pics.length, name: by?.dataset.fwBy };
    count.textContent = say(words.count, values);
    spoken.textContent = say(by ? words.say : words.say_plain, values) + (box.dataset.state === 'failed' ? ` ${words.failed}` : '');
    previous.setAttribute('aria-disabled', at === 0);
    next.setAttribute('aria-disabled', at === pics.length - 1);
    name.textContent = values.name ?? '';
    link.hidden = !by;
    if (by) {
        link.href = `#${by.id}`;
        link.textContent = by.id === 'post' ? words.to_post : words.to_reply;
    }
    pics.forEach((pic, i) => {
        pic.small?.setAttribute('aria-current', i === at);
        if (pic.small) pic.small.tabIndex = i === at ? 0 : -1;
    });
}

const center = () => {
    const small = pics[at].small;
    if (small) row.scrollBy({ left: small.getBoundingClientRect().left + small.offsetWidth / 2 - row.getBoundingClientRect().left - row.clientWidth / 2, behavior: calm.matches ? 'auto' : 'smooth' });
};

function go(to, dragged = 0) {
    to = Math.max(0, Math.min(pics.length - 1, to));
    const steps = to - at;
    track.style.transform = '';
    if (steps) {
        at = to;
        paint();
        center();
    }
    if (calm.matches || Math.abs(steps) > 1 || (!steps && !dragged)) return;
    const start = dragged + steps * stage.clientWidth * (rtl() ? -1 : 1);
    track.animate([{ transform: `translateX(${start}px)` }, { transform: 'none' }], { duration: 240, easing: 'cubic-bezier(.2,.7,.2,1)' });
}

dialog.addEventListener('click', (e) => {
    const button = e.target.closest('[data-step]');
    if (button) go(at + Number(button.dataset.step));
    else if (e.target.closest('.fw-viewer-close') || e.target === dialog || (stage.contains(e.target) && !e.target.matches('img, p'))) dialog.close();
    else if (e.target.closest('a') && !e.metaKey && !e.ctrlKey && !e.shiftKey) {
        e.preventDefault();
        target = pics[at].by;
        dialog.close();
    }
});

document.addEventListener('keydown', (e) => {
    if (!dialog.open || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
    const forward = rtl() ? 'ArrowLeft' : 'ArrowRight';
    const to = { ArrowLeft: at - 1, ArrowRight: at - 1, [forward]: at + 1, Home: 0, End: pics.length - 1 }[e.key];
    if (to === undefined) return;
    e.preventDefault();
    go(to);
});

// A finger moves the picture along and lets go of it to the next. Zoomed in, the browser moves the picture itself.
let finger = null;
const zoomed = () => (window.visualViewport?.scale ?? 1) > 1.01;
window.visualViewport?.addEventListener('resize', () => dialog.toggleAttribute('data-zoomed', zoomed()));
stage.addEventListener('pointerdown', (e) => {
    if (finger) { finger = null; go(at); } // a second finger: a pinch
    else if (e.isPrimary && e.pointerType !== 'mouse' && pics.length > 1 && !zoomed()) finger = { id: e.pointerId, x: e.clientX, time: e.timeStamp, moved: 0 };
});
stage.addEventListener('pointermove', (e) => {
    if (e.pointerId !== finger?.id) return;
    const moved = e.clientX - finger.x;
    if (!finger.moved && Math.abs(moved) < 8) return;
    const step = (moved < 0) === rtl() ? -1 : 1;
    finger.moved = pics[at + step] ? moved : moved / 3; // nothing further that way: it only gives a little
    finger.step = pics[at + step] ? step : 0;
    track.style.transform = `translateX(${finger.moved}px)`;
});
['pointerup', 'pointercancel'].forEach((type) => stage.addEventListener(type, (e) => {
    if (e.pointerId !== finger?.id) return;
    const { moved, step, time } = finger;
    finger = null;
    const far = Math.abs(moved);
    const enough = type === 'pointerup' && (far > stage.clientWidth / 4 || (far > 24 && far / (e.timeStamp - time) > 0.35));
    if (moved) go(enough ? at + step : at, moved);
}));

// Back closes it, and every other way of closing goes back too, so no step is left behind in the history.
dialog.addEventListener('close', () => {
    leaving = true;
    if (history.state?.fwViewer) history.back();
    else done();
});
window.addEventListener('popstate', () => {
    if (dialog.open) dialog.close();
    else if (leaving) done();
});

function done() {
    leaving = false;
    history.scrollRestoration = 'auto';
    const el = at === opened.at ? opened.el : pics[at].el;
    track.replaceChildren();
    row.replaceChildren();
    pics = [];
    if (target) {
        location.hash = target.id;
        target.scrollIntoView({ behavior: 'instant' });
        target.tabIndex = -1;
        target.focus({ preventScroll: true });
        return;
    }
    if (el !== opened.el) el.scrollIntoView({ block: 'center', behavior: 'instant' });
    el.focus({ preventScroll: true });
}
