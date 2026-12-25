// The chat head on a phone never sits in the way: it's there at the top of a page and when you scroll back up, and
// steps aside while you type, while you read on (scroll down), and wherever it would sit on a button or a writing box.
// At the top of a page that goes on, only a button that sends something or a box makes it yield: a small scroll frees the rest.
// A control so small that nobody would see it's there ("···") doesn't vanish under it: it moves up a little, to a free place.
// Someone's new message still shows, except while you type. The header's Messages link is always there.
const root = document.documentElement;
const CONTROL = 'button, input, select, textarea, summary, label, [role="button"], [contenteditable="true"]';
const FIELD = 'textarea, select, [contenteditable="true"], input:not([type=button], [type=submit], [type=reset], [type=checkbox], [type=radio], [type=range], [type=file], [type=color])';
const head = () => document.querySelector('button.fw-chat-head');
let last = Math.max(0, scrollY);
let down = false;
let timer;

const SENDS = `${FIELD}, form button:not([type=button])`;
const atTop = () => scrollY <= 40 && root.scrollHeight > innerHeight + 200;
const control = (el) => {
    if (el.closest('[data-fw-chat]')) return false;
    if (atTop()) return !!el.closest(SENDS);
    if (el.closest(CONTROL)) return true;
    const link = el.closest('a');
    const tall = link?.offsetHeight ?? 0;
    return tall >= 34 && tall <= 80; // a link that looks like a button, not words in a line or a whole card
};
const covers = () => {
    const box = head()?.getBoundingClientRect();
    if (!box?.width) return false;
    const by = parseFloat(getComputedStyle(head()).translate.split(' ')[1]) || 0; // it may still be on its way to where it goes
    const [x, y] = [box.left + box.width / 2, box.top + box.height / 2 - by - parseFloat(root.style.getPropertyValue('--fw-head-lift') || 0)];
    return [[0, 0], [-28, 0], [28, 0], [0, -28], [0, 28]].some(([dx, dy]) => document.elementsFromPoint(x + dx, y + dy).some(control));
};
// How far up it has to go so that no small control is hidden, one below the other included; 0 when no place nearby is free.
const STEP = 72; // its own size and a little air
const lift = () => {
    const now = head()?.getBoundingClientRect();
    if (!now?.width || !atTop()) return 0;
    const at = parseFloat(getComputedStyle(head()).translate.split(' ')[1]) || 0;
    const hides = (by) => {
        const top = now.top - at - by; // where it would be, wherever it is now
        return [0, 1, 2].some((i) => [0, 1, 2].some((j) => document.elementsFromPoint(now.left + 6 + i * (now.width - 12) / 2, top + 6 + j * (now.height - 12) / 2).some((el) => {
            const hit = el.closest('[data-fw-chat]') ? null : el.closest(`${CONTROL}, a`);
            if (!hit) return false;
            if (by && hit.matches(SENDS)) return true; // never from "···" onto "Post reply"
            const r = hit.getBoundingClientRect();
            const seen = Math.max(0, Math.min(r.right, now.right) - Math.max(r.left, now.left)) * Math.max(0, Math.min(r.bottom, top + now.height) - Math.max(r.top, top));
            return r.width <= 64 && r.height <= 64 && seen > r.width * r.height * .5;
        })));
    };
    return [0, STEP, 2 * STEP, 3 * STEP].find((by) => !hides(by)) ?? 0;
};
const settle = () => {
    root.style.setProperty('--fw-head-lift', `${lift()}px`);
    root.classList.toggle('fw-head-away', down || covers());
};
const later = () => { clearTimeout(timer); timer = setTimeout(settle, 150); };

if (document.querySelector('[data-fw-chat]')) {
    addEventListener('scroll', () => {
        const y = Math.min(Math.max(0, scrollY), root.scrollHeight - innerHeight); // iOS bounces past both ends
        if (Math.abs(y - last) < 8) return;
        down = y > last && y > 40;
        last = y;
        if (down) root.classList.add('fw-head-away');
        later();
    }, { passive: true });
    addEventListener('resize', later);
    new ResizeObserver(later).observe(document.body); // a picture or a font that arrives moves what's under the bubble
    document.addEventListener('fw:pulse', later);
    const typing = () => setTimeout(() => {
        const at = document.activeElement;
        root.classList.toggle('fw-head-typing', !!at?.matches(FIELD) && !at.closest('[data-fw-chat]'));
        later();
    });
    document.addEventListener('focusin', typing);
    document.addEventListener('focusout', typing);
    typing();
}
