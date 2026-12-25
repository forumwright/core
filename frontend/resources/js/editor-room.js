// Where a menu at the caret goes: below it, or above when that has more room. It never runs behind the keyboard, the
// docked toolbar or the top of the screen: it gets shorter and scrolls instead, with half a row showing that there's
// more. The keyboard opens while people type, so it's placed again whenever the visible part of the page changes.
let shown = null;

export function placeMenu(menu, shell, caret) {
    shown = [menu, shell, caret];
    const at = caret();
    const view = window.visualViewport;
    const tall = view?.height ?? window.innerHeight;
    // The toolbar sits at the bottom of the visible part, so measure from it: with the keyboard open, iPhones count an
    // element's place from the visible part and Android from the page, and offsetTop only fits the second.
    const bar = document.querySelector('.fw-ed-bubble.is-docked:not([hidden])')?.getBoundingClientRect();
    const start = bar ? Math.max(0, bar.bottom - tall) : view?.offsetTop ?? 0;
    const below = (bar?.top ?? start + tall) - 8 - at.bottom - 6;
    const over = at.top - 6 - start - 8;
    const from = menu.scrollTop;
    menu.style.maxBlockSize = '';
    let height = menu.offsetHeight;
    const up = below < height && over > below;
    const room = up ? over : below;
    if (room < height) {
        const row = menu.firstElementChild?.offsetHeight || 46;
        height = Math.max(1, Math.floor(room / row - .5)) * row + row / 2;
        menu.style.maxBlockSize = `${height}px`;
        menu.scrollTop = from;
    }
    const box = shell.getBoundingClientRect();
    menu.style.insetBlockStart = `${(up ? at.top - height - 6 : at.bottom + 6) - box.top}px`;
    menu.style.left = `${Math.min(Math.max(0, at.left - box.left), Math.max(0, box.width - menu.offsetWidth))}px`;
}

const again = () => { if (shown?.[0].isConnected && !shown[0].hidden) placeMenu(...shown); };
onRoom(() => setTimeout(again)); // after the toolbar has moved
document.addEventListener('focusin', () => setTimeout(again, 50));

// The visible part of the page changed. iPhones report sizes from halfway the keyboard's slide and then say nothing
// more, so look once again when it has come to rest.
export function onRoom(run, signal) {
    let rest;
    const now = () => { requestAnimationFrame(run); clearTimeout(rest); rest = setTimeout(run, 400); };
    ['resize', 'scroll'].forEach((t) => window.visualViewport?.addEventListener(t, now, { signal }));
    window.addEventListener('scroll', now, { signal, passive: true });
}
