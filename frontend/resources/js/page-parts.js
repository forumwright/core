// Loaded only on a built page that has something moving: a countdown, a video waiting to be played.
const pad = (n) => String(n).padStart(2, '0');
let timer = null;
function tick() {
    const all = document.querySelectorAll('[data-pb-until]');
    clearTimeout(timer);
    if (!all.length) return;
    for (const el of all) {
        const left = Math.floor((Date.parse(el.dataset.pbUntil) - Date.now()) / 1000);
        const over = el.dataset.pbEnd && Date.parse(el.dataset.pbEnd) <= Date.now();
        el.dataset.state = left > 0 ? 'before' : over ? 'over' : 'now';
        if (left <= 0) continue;
        const parts = { d: String(Math.floor(left / 86400)), h: pad(Math.floor(left / 3600) % 24), m: pad(Math.floor(left / 60) % 60), s: pad(left % 60) };
        for (const [k, v] of Object.entries(parts)) { const b = el.querySelector(`[data-pb="${k}"]`); if (b && b.textContent !== v) b.textContent = v; }
    }
    if (!document.hidden) timer = setTimeout(tick, 1000 - (Date.now() % 1000));
}
tick();
document.addEventListener('visibilitychange', tick);
new MutationObserver(() => { if (document.querySelector('[data-pb-until]:not([data-state])')) tick(); }).observe(document.querySelector('.pb') ?? document.body, { childList: true, subtree: true }); // the editor draws blocks again

// A moment in the reader's own time zone.
for (const el of document.querySelectorAll('time[data-pb-when]')) el.textContent = new Date(el.dateTime).toLocaleString(document.documentElement.lang, { weekday: 'long', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' });

// Nothing comes from the video's site until someone presses play.
document.addEventListener('click', (e) => {
    const b = e.target.closest?.('[data-pb-video]');
    if (!b) return;
    const f = document.createElement('iframe');
    const url = new URL(b.dataset.pbVideo);
    url.searchParams.set('autoplay', '1');
    Object.assign(f, { src: url.href, title: b.getAttribute('aria-label') || '', allow: 'autoplay; fullscreen; picture-in-picture', allowFullscreen: true, referrerPolicy: 'strict-origin-when-cross-origin' });
    b.replaceWith(f);
    f.focus();
});

// "Line by line": what isn't on the screen yet waits, and comes in when it gets there. An opening does it without any script.
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const UNITS = '.pb-words, .pb-head, .pb-head-one, .pb-scr, .pb-shot, .pb-feats, .pb-checks, .pb-qs, .pb-gs, .pb-g3, .pb-rows, .pb-pics, .pb-ppl, .pb-nums, .pb-wall, .pb-masonry, .pb-offers, .pb-parts, .pb-side, .pb-chips, .pb-cols, .pb-prose';
const lines = (box) => [...box.children].flatMap((el) => (el.matches('.pb-points, .pb-head > div, .pb-cols > .pb-prose') ? [...el.children] : [el]));
const arrive = (unit) => {
    const parts = unit.pbParts;
    parts.forEach((el) => el.classList.add('is-in'));
    setTimeout(() => parts.forEach((el) => { el.classList.remove('pb-come', 'pb-tip', 'is-in'); el.style.removeProperty('--i'); }), 1500 + parts.length * 70); // and is an ordinary page again
};
const seen = 'IntersectionObserver' in window ? new IntersectionObserver((all) => all.forEach(({ target, isIntersecting, intersectionRatio }) => {
    if (!isIntersecting || (intersectionRatio < .15 && target.offsetHeight < innerHeight * 2)) return; // a very long one never shows that much of itself
    seen.unobserve(target);
    arrive(target);
}), { rootMargin: '0px 0px -10% 0px', threshold: [0, .15] }) : null;
function comes(block, again = false) {
    const all = [...block.querySelectorAll(UNITS)].filter((el) => !el.parentElement.closest(UNITS));
    for (const unit of all.length ? all : block.querySelectorAll(':scope > .pb-w')) {
        if (!again && unit.getBoundingClientRect().top < innerHeight) continue;
        const tips = unit.matches('.pb-scr, .pb-shot');
        unit.pbParts = tips || !unit.children.length ? [unit] : lines(unit);
        unit.pbParts.forEach((el, i) => { el.style.setProperty('--i', i); el.classList.add(tips ? 'pb-tip' : 'pb-come'); });
        void unit.offsetWidth;
        if (again) setTimeout(() => arrive(unit), 50); else seen.observe(unit); // in the editor all of it at once: nothing may wait under the panel
    }
}
if (seen && !calm.matches) {
    document.querySelectorAll('.pb:not(.is-editing) .pb-enter-lines:not(.pb-opening, .pb-opening + .pb-jump)').forEach((el) => comes(el));
    document.addEventListener('pb-shows', (e) => { const el = e.target.querySelector('.pb-enter-lines:not(.pb-opening, .pb-jump)'); if (el) comes(el, true); }); // the editor, when somebody has just chosen it
}
if (matchMedia('(hover: hover) and (pointer: fine)').matches) {
    let near = null;
    const lean = (el, x, y) => { const shots = el?.querySelector('.pb-open-shots'); shots?.style.setProperty('--ry', x * 6); shots?.style.setProperty('--rx', y * -5); };
    document.addEventListener('pointermove', (e) => {
        if (calm.matches) return;
        const card = e.target.closest?.('.pb-enter-lines .pb-feat.pb-card');
        const at = (el) => { const r = el.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top, r]; };
        if (card) { const [x, y] = at(card); card.style.setProperty('--mx', `${x}px`); card.style.setProperty('--my', `${y}px`); }
        const now = e.target.closest?.('.pb-opening.pb-enter-lines') ?? null;
        if (near && near !== now) lean(near, 0, 0);
        near = now;
        if (now) { const [x, y, r] = at(now); lean(now, x / r.width - .5, y / r.height - .5); }
    }, { passive: true });
}
