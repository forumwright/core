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
