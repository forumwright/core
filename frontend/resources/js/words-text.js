// Finding exact words in a post or lesson, the way the server does (Reactions::squeeze): the text without its white
// space and the AI helper's source numbers, and which time the words appear. Shared by the reactions (react.js) and the highlights (words.js).
const GAPS = /[\s\p{Z}\u200b\ufeff]/u;
export const LETTER = /[\p{L}\p{N}]/u;

/** The text without white space, and for every letter of it: its text node and place there. */
export function textOf(prose) {
    const walk = document.createTreeWalker(prose, NodeFilter.SHOW_TEXT, (n) => (n.parentElement.closest('.fw-rx-spot, .fwh-n, .fw-embed') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT));
    let text = '';
    const at = [];
    for (let n = walk.nextNode(); n; n = walk.nextNode()) {
        for (let i = 0; i < n.data.length; i++) if (!GAPS.test(n.data[i])) { text += n.data[i]; at.push([n, i]); }
    }
    return { text, at };
}

/** Where the words are the nth time (counted like PHP does: without overlaps), or -1. */
export function find(text, words, nth) {
    let i = text.indexOf(words);
    while (i >= 0 && nth-- > 0) i = text.indexOf(words, i + words.length);
    return i;
}

/** Which time these words, starting here, appear; -1 when they only start here inside an earlier time. */
export function timesBefore(text, words, start) {
    let nth = 0;
    let i = text.indexOf(words);
    while (i >= 0 && i < start) { i = text.indexOf(words, i + words.length); nth++; }
    return i === start ? nth : -1;
}

/** Wraps a run of letters, one element from make() for each text node it's in. Returns them in order. */
export function wrap(at, from, length, make) {
    const pieces = new Map(); // text node => [first letter, last letter]
    at.slice(from, from + length).forEach(([n, o]) => { const p = pieces.get(n); if (p) p[1] = o; else pieces.set(n, [o, o]); });
    const made = [];
    pieces.forEach(([a, b], n) => {
        const part = a > 0 ? n.splitText(a) : n;
        if (b + 1 - a < part.data.length) part.splitText(b + 1 - a);
        const el = make();
        part.replaceWith(el);
        el.append(part);
        made.push(el);
    });
    return made;
}

/** The first and last letter of what's selected in this text, stretched to whole words; null when it holds none. */
export function chosen({ text, at }, range) {
    const probe = document.createRange();
    const inside = at.map(([n, o]) => { probe.setStart(n, o); probe.setEnd(n, o + 1); return range.compareBoundaryPoints(Range.END_TO_START, probe) < 0 && range.compareBoundaryPoints(Range.START_TO_END, probe) > 0; });
    let a = inside.indexOf(true);
    let b = inside.lastIndexOf(true);
    if (a < 0) return null;
    const joined = (i, j) => at[i] && at[j] && at[i][0] === at[j][0] && Math.abs(at[i][1] - at[j][1]) === 1 && LETTER.test(text[i]) && LETTER.test(text[j]);
    while (joined(a, a - 1)) a--;
    while (joined(b, b + 1)) b++;
    return LETTER.test(text.slice(a, b + 1)) ? [a, b] : null;
}
