// The owner's menu in the header, on top of what the browser does by itself (groups open and close, one at a time):
// Escape closes, a press beside it closes, arrow keys walk, Home and End jump, and a panel stays inside the window.
// It listens on the document, and before the others there: a header may be put in later, or be replaced by another one.
const ROW = '[data-fw-menu]';
const open = () => document.querySelector(`${ROW} details[open]`);
const rtl = (nav) => getComputedStyle(nav).direction === 'rtl';
const seen = (list) => [...list].filter((el) => el.getClientRects().length);

function inside(group) {
    const pop = group.querySelector('.fw-nav-pop');
    pop.style.removeProperty('--fw-nudge');
    const { left, right } = pop.getBoundingClientRect(), room = document.documentElement.clientWidth - 12;
    const by = right > room ? room - right : left < 12 ? 12 - left : 0;
    if (by) pop.style.setProperty('--fw-nudge', `${by}px`);
}

document.addEventListener('toggle', ({ target }) => {
    if (!target.open) return;
    // The Menu on phones: opening a group folds up the one above it, and everything below moves up. The one just pressed stays in sight.
    if (target.matches('.fw-phone details')) target.firstElementChild.scrollIntoView({ block: 'nearest' });
    const nav = target.closest(ROW);
    if (!nav) return;
    for (const other of nav.querySelectorAll('details[open]')) if (other !== target) other.open = false; // browsers without <details name>
    inside(target);
}, true);
addEventListener('resize', () => open() && inside(open()));
document.addEventListener('click', ({ target }) => { if (open() && !open().contains(target)) open().open = false; });
document.addEventListener('focusout', ({ target, relatedTarget }) => { if (relatedTarget && target.closest(ROW) && open() && !open().contains(relatedTarget)) open().open = false; });

document.addEventListener('keydown', (e) => {
    const nav = e.target.closest?.(ROW);
    if (!nav || e.altKey || e.ctrlKey || e.metaKey) return;
    const group = e.target.closest('details'), pop = e.target.closest('.fw-nav-pop');
    if (e.key === 'Escape' && group?.open) {
        group.open = false;
        group.firstElementChild.focus();
    } else if (e.key === 'ArrowDown' && group && !pop) {
        group.open = true;
        seen(group.querySelectorAll('.fw-nav-pop a'))[0]?.focus();
    } else {
        const step = { ArrowDown: pop && 1, ArrowUp: pop && -1, ArrowRight: rtl(nav) ? -1 : 1, ArrowLeft: rtl(nav) ? 1 : -1 }[e.key];
        const list = seen(pop ? pop.querySelectorAll('a') : nav.querySelectorAll(':scope > a, :scope > details > summary'));
        const at = e.key === 'Home' ? 0 : e.key === 'End' ? list.length - 1 : step ? list.indexOf(e.target) + step : -1;
        if (!list[at]) return;
        list[at].focus();
    }
    e.preventDefault();
}, true);
if (open()) inside(open()); // it was opened before this arrived
