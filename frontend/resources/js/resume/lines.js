// Small things every part of the reader needs for a line of text.
export const clean = (s) =>
    s
        .normalize('NFC')
        .replace(/[\u00a0\u2002-\u200a\u202f]/g, ' ')
        .replace(/[\u200b\u00ad\ufeff]/g, '')
        .replace(/ {2,}/g, ' ')
        .trim();

export const BULLET = /^\s*(?:[•·▪▫■□●○◦‣⁃∙➢➤✓✔►▸*]|[-–—]\s)\s*/;

export const strip = (s) =>
    s
        .replace(/^[\s,;:|·•–—\-()/]+|[\s,;:|·•–—\-(/]+$/g, '')
        .replace(/^\((.*)\)$/, '$1')
        .replace(/\s+\)$/, '')
        .trim();

/** Lines that were broken only because the paper ended belong together. Points of a list and paragraphs stay apart. */
export function joinUp(lines) {
    const out = [];
    lines.forEach((l, i) => {
        const starts = l.bullet || l.para || (lines[i - 1]?.short && /^[\p{Lu}\d]/u.test(l.text)); // the line before ended early
        const last = out.at(-1);
        if (last === undefined || starts || last.endsWith(':')) out.push((l.bullet ? '• ' : '') + l.text);
        else if (/\p{L}-$/u.test(last) && /^\p{Ll}/u.test(l.text)) out[out.length - 1] = last.slice(0, -1) + l.text; // photo-/graphs
        else out[out.length - 1] = `${last} ${l.text}`;
    });
    return out.join('\n');
}
