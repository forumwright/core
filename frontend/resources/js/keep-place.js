// Something is put into, or taken out of, the replies: whoever is reading or typing keeps their place. What stays
// still is the box being typed in, else the first reply in view, else whatever is in the middle of the screen.
export default function keepPlace(change) {
    const root = document.documentElement;
    const seen = (el) => { const r = el.getBoundingClientRect(); return r.height > 0 && r.bottom > 0 && r.top < innerHeight; };
    const typing = document.activeElement?.closest('form, textarea, [contenteditable="true"]');
    const hold = typing && seen(typing) ? document.activeElement
        : [...document.querySelectorAll('[data-fw-replies] [id^="r"]')].find((el) => { const r = el.getBoundingClientRect(); return r.height > 0 && r.top >= 0 && r.top < innerHeight; })
        || document.elementFromPoint(innerWidth / 2, innerHeight / 2);
    const from = hold?.getBoundingClientRect().top;
    root.style.overflowAnchor = 'none'; // the browser's own way of doing this would count it twice
    const out = change();
    const by = hold?.isConnected ? hold.getBoundingClientRect().top - from : 0;
    if (Math.abs(by) > 0.5) scrollBy({ top: by, behavior: 'instant' });
    requestAnimationFrame(() => { root.style.overflowAnchor = ''; });
    return out;
}
