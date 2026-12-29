// A PDF: letters at places on paper. The order people read them in has to be found again.
import { span } from './dates.js';
import { PAGES } from './limits.js';
import { clean } from './lines.js';
import { headOf } from './understand.js';

const PIECES = 8000; // per page: a crowded one has about 1,500
const BULLET = /^[•·▪■●○◦‣∙*\-–—]$/;
const NUMBERED = /^(?:page|seite|página)?\s*\d+(?:\s*(?:of|\/|von|de)\s*\d+)?$/i;
const highest = (list) => list.reduce((a, b) => Math.max(a, b), -Infinity);
const lowest = (list) => list.reduce((a, b) => Math.min(a, b), Infinity);

/** @returns {Promise<object[][]>} the lines of the main column, and those of a second one beside it */
export async function pdfLines(doc) {
    const [main, side] = [[], []];
    const seen = new Set();
    for (let n = 1; n <= Math.min(doc.numPages, PAGES); n++) {
        const page = await doc.getPage(n);
        const height = page.view[3] - page.view[1];
        const segs = segments(await pieces(page));
        const beside = columns(segs, page.view[2] - page.view[0], height);
        // A page number, or a line at the edge that every page repeats.
        const keep = (lines) => lines.filter((l) => {
            const edge = l.y > height * 0.93 || l.y < height * 0.06;
            const furniture = edge && (NUMBERED.test(l.text.trim()) || /\b(?:page|seite|página) \d/i.test(l.text) || seen.has(l.text));
            if (l.y > height * 0.93 || l.y < height * (n === 1 ? 0.2 : 0.08)) seen.add(l.text);
            return !furniture;
        });
        main.push(...keep(lines(beside ? segs.filter((s) => !beside.has(s)) : segs, n)));
        if (beside) side.push(...keep(lines([...beside], n)));
        page.cleanup();
    }
    return [main, side].filter((s) => s.length);
}

async function pieces(page) {
    const height = page.view[3] - page.view[1];
    const items = [];
    const reader = page.streamTextContent().getReader();
    while (items.length < PIECES) {
        const { done, value } = await reader.read();
        if (done) break;
        for (const i of value.items) if (i.str?.trim() && Math.abs(i.transform[1]) < 0.01) items.push(i);
    }
    await reader.cancel().catch(() => {});
    // A page that's this full isn't a resume's, and its drawing list is even longer.
    const bold = items.length < PIECES ? await boldFonts(page, new Set(items.map((i) => i.fontName))) : new Set();
    return items.slice(0, PIECES).map((i) => ({
        text: i.str.slice(0, 1000), x: i.transform[4], y: height - i.transform[5], width: i.width, size: Math.hypot(i.transform[2], i.transform[3]) || i.height, bold: bold.has(i.fontName),
    })).filter((p) => [p.x, p.y, p.width, p.size].every(Number.isFinite)).sort((a, b) => a.y - b.y || a.x - b.x);
}

/** Only the drawing list says which font is bold. A page reads without it, too. */
async function boldFonts(page, names) {
    const bold = new Set();
    try {
        await page.getOperatorList();
        for (const name of names) {
            const font = page.commonObjs.has(name) ? page.commonObjs.get(name) : null;
            if (font?.bold || font?.black || /bold|black|heavy|demi|-[678]00(?!\d)/i.test(font?.name || '')) bold.add(name);
        }
    } catch {
        // no weights then
    }
    return bold;
}

/** Pieces that touch are one stretch of words; a gap wider than a letter starts the next. */
function segments(all) {
    const rows = [];
    for (const p of all) {
        const row = rows.findLast((r) => Math.abs(r.y - p.y) < Math.min(r.size, p.size) * 0.35);
        if (row) {
            row.pieces.push(p);
            row.size = Math.max(row.size, p.size);
        } else {
            rows.push({ y: p.y, size: p.size, pieces: [p] });
        }
    }
    const segs = [];
    for (const row of rows) {
        let last = null;
        for (const p of row.pieces.sort((a, b) => a.x - b.x)) {
            const gap = last ? p.x - last.end : 0;
            if (!last || gap > Math.min(p.size, last.size) * 1.3) {
                last = { text: p.text, x: p.x, end: p.x + p.width, y: row.y, size: p.size, letters: p.text.length, bold: p.bold ? p.text.length : 0 };
                segs.push(last);
                continue;
            }
            last.text += (gap > p.size * 0.16 && !/\s$/.test(last.text) && !/^\s/.test(p.text) ? ' ' : '') + p.text;
            last.end = p.x + p.width;
            last.size = Math.max(last.size, p.size);
            last.letters += p.text.length;
            if (p.bold) last.bold += p.text.length;
        }
    }
    return segs;
}

/**
 * A gap down the page that nothing crosses makes two columns, unless one side only holds the other's dates or headings.
 * There can be several such gaps: the widest view of the page counts first.
 */
function columns(segs, width, height) {
    const gaps = new Map();
    for (let x = width * 0.18; x < width * 0.82; x += 3) {
        const edges = [0, ...segs.filter((s) => s.x < x - 2 && s.end > x + 2).map((s) => s.y), height].sort((a, b) => a - b);
        for (let i = 1; i < edges.length; i++) {
            if (edges[i] - edges[i - 1] < height * 0.3) continue;
            const here = segs.filter((s) => s.y > edges[i - 1] + 1 && s.y < edges[i] - 1);
            const left = here.filter((s) => s.end <= x + 2);
            const right = here.filter((s) => s.x >= x - 2);
            const room = lowest(right.map((s) => s.x)) - highest(left.map((s) => s.end));
            if (left.length < 4 || right.length < 4 || room < 8) continue;
            const ys = here.map((s) => s.y);
            gaps.set(`${left.length} ${right.length} ${Math.round(edges[i])}`, { left, right, score: highest(ys) - lowest(ys) + Math.min(room, 40) });
        }
    }
    for (const { left, right } of [...gaps.values()].sort((a, b) => b.score - a.score)) {
        const letters = (side) => side.reduce((n, s) => n + s.letters, 0);
        const [few, many] = letters(left) < letters(right) ? [left, right] : [right, left];
        const own = ownPart(few, many);
        if (own.length) return new Set(own);
    }
    return null;
}

const isTitle = (s) => !!headOf({ text: s.text, bold: true, size: 9, alone: true }, 9);

/** A date and nothing else. A course with its year isn't one. */
const isDate = ({ text }) => {
    const found = span(text, true);
    return !!found && text.replace(found.was, '').replace(/[^\p{L}\d]/gu, '').length < 4;
};

/** What of the narrower side is a column of its own, and not the margin of the wider one. */
function ownPart(few, many) {
    const words = few.filter((s) => !isTitle(s));
    const dates = words.filter((s) => span(s.text, true)).length;
    const level = few.filter((s) => many.some((m) => Math.abs(m.y - s.y) < 4)).length;
    if (dates >= words.length * 0.45 || (few.length - words.length >= few.length * 0.7 && level >= few.length * 0.5) || (level > few.length * 0.85 && dates > words.length * 0.25)) return [];
    // "Experience" with nothing but dates under it, above "Skills" with skills: only the second is a column.
    const parts = [[]];
    for (const s of [...few].sort((a, b) => a.y - b.y)) {
        if (isTitle(s)) parts.push([]);
        parts.at(-1).push(s);
    }
    return parts.filter((part) => {
        const said = part.filter((s) => !isTitle(s));
        return !said.length || said.filter(isDate).length < said.length * 0.6;
    }).flat();
}

function lines(segs, page) {
    const rows = [];
    for (const s of [...segs].sort((a, b) => a.y - b.y || a.x - b.x)) {
        const row = rows.findLast((r) => Math.abs(r[0].y - s.y) < 3.2);
        if (row) row.push(s);
        else rows.push([s]);
    }
    const out = rows.map((row) => {
        row.sort((a, b) => a.x - b.x);
        while (row.length > 1 && BULLET.test(row[0].text.trim())) {
            const [mark] = row.splice(0, 1);
            row[0] = { ...row[0], text: `• ${row[0].text}`, x: mark.x };
        }
        const [first] = row;
        return {
            text: row.map((s) => s.text).join('  '), segs: row.map((s) => clean(s.text)).filter(Boolean), starts: row.map((s) => s.x),
            size: highest(row.map((s) => s.size)), bold: first.bold > first.letters * 0.6, x: first.x, x1: row.at(-1).end, y: first.y, page,
        };
    });
    // A wider gap above starts a new paragraph; a line that ends early ends one.
    const above = out.map((l, i) => (i ? l.y - out[i - 1].y : 99));
    const steps = above.filter((v) => v > 0 && v < 40).sort((a, b) => a - b);
    const step = steps[Math.floor(steps.length * 0.35)] || 14;
    const right = highest(out.map((l) => l.x1));
    out.forEach((l, i) => {
        l.para = above[i] > step * 1.45 || undefined;
        l.short = l.x1 < right - 34;
    });
    return out;
}
