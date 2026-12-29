// A row that scrolls sideways (profile tabs, label chips): fade the edge that has more, so it never looks cut off,
// and bring the current tab into view. Works right to left too (scrollLeft goes negative there).
const hint = (row) => {
    const max = row.scrollWidth - row.clientWidth;
    // One laid out in reverse (the profile's timeline) starts at its end, and counts from there.
    const from = Math.abs(row.scrollLeft);
    const at = row.dataset.fwScrollHint === 'reverse' ? max - from : from;
    row.toggleAttribute('data-more-start', max > 1 && at > 1);
    row.toggleAttribute('data-more-end', max > 1 && at < max - 1);
};

/** Starts it on one row. Drawn again? Call it for the new one. The look is in app.css, under [data-fw-scroll-hint]. */
export const scrollHint = (row) => {
    row.setAttribute('data-fw-hint-wired', '');
    row.addEventListener('scroll', () => hint(row), { passive: true });
    new ResizeObserver(() => hint(row)).observe(row);
    // Only the row moves: scrollIntoView would take the page along when the row is below the edge of the screen.
    const now = row.querySelector('[aria-current="page"]')?.getBoundingClientRect();
    const box = row.getBoundingClientRect();
    if (now) row.scrollLeft += now.left + now.width / 2 - box.left - box.width / 2;
    hint(row);
};
