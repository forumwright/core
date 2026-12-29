// Words to glyphs: Arabic letters join, Hebrew and Arabic run from right to left with numbers and Latin words in them the other
// way, and "fi" is one shape. A browser does this for its pages, but doesn't tell a script how, and the PDF needs to know.
import SHAPES from './arabic.js';
import { font } from './font.js';

const isArabic = (c) => (c >= 0x600 && c <= 0x6ff) || (c >= 0xfb50 && c <= 0xfdff) || (c >= 0xfe70 && c <= 0xfefc);
const isHebrew = (c) => (c >= 0x590 && c <= 0x5ff) || (c >= 0xfb1d && c <= 0xfb4f);
const isMark = (letter) => /^\p{Mn}/u.test(letter);
const LIGATURES = [['ffi', '\ufb03'], ['ffl', '\ufb04'], ['ff', '\ufb00'], ['fi', '\ufb01'], ['fl', '\ufb02']];
const MIRRORED = { '(': ')', ')': '(', '[': ']', ']': '[', '«': '»', '»': '«', '<': '>', '>': '<' };
const [LAM, ALEFS, TATWEEL] = ['\u0644', '\u0622\u0623\u0625\u0627', '\u0640'];

/** Letters that no font here has, since the last time somebody asked. */
const missing = new Set();
export const takeMissing = () => {
    const out = [...missing];
    missing.clear();
    return out;
};

/* ---- which way */

/** L, R, M(ark), E(uropean number), N(othing of its own) */
function direction(letter) {
    const c = letter.codePointAt(0);
    if (isMark(letter)) return 'M';
    if (/\p{Nd}/u.test(letter)) return 'E';
    if (isArabic(c) || isHebrew(c)) return 'R';
    return /\p{L}/u.test(letter) ? 'L' : 'N';
}

/** Whether more of these words run from right to left than the other way. */
export function isRightToLeft(text) {
    let more = 0;
    for (const letter of text) more += { R: 1, L: -1 }[direction(letter)] ?? 0;
    return more > 0;
}

/** Unicode's rules for mixed directions, as far as one line without signs of its own needs them: odd numbers run right to left. */
function levels(letters, rightToLeft) {
    const base = rightToLeft ? 'R' : 'L';
    const kinds = letters.map(direction);
    kinds.forEach((kind, i) => { if (kind === 'M') kinds[i] = i ? kinds[i - 1] : base; });
    kinds.forEach((kind, i) => { // 12.50, 555-0142, +44
        if (kind !== 'N') return;
        if (kinds[i - 1] === 'E' && kinds[i + 1] === 'E' && '.,:/-'.includes(letters[i])) kinds[i] = 'E';
        else if (letters[i] === '+' && kinds[i + 1] === 'E') kinds[i] = 'E';
    });
    let strong = base;
    kinds.forEach((kind, i) => {
        if (kind === 'L' || kind === 'R') strong = kind;
        else if (kind === 'E' && strong === 'L') kinds[i] = 'L';
    });
    for (let i = 0; i < kinds.length; i++) { // what has no direction takes that of its neighbors, if they agree
        if (kinds[i] !== 'N') continue;
        let end = i;
        while (kinds[end] === 'N') end++;
        const side = (kind) => (kind === undefined ? base : kind === 'E' ? 'R' : kind);
        const [before, after] = [side(kinds[i - 1]), side(kinds[end])];
        kinds.fill(before === after ? before : base, i, end);
    }
    return kinds.map((kind) => (kind === 'R' ? 1 : kind === 'L' && !rightToLeft ? 0 : 2));
}

/* ---- which shape */

/** @returns [[the letter's code in the font, what it stands for]] */
function joined(letters) {
    const shapes = (i) => SHAPES[letters[i]?.codePointAt(0)];
    const beside = (i, step) => {
        do i += step; while (letters[i] !== undefined && isMark(letters[i]));
        return i;
    };
    const out = [];
    for (let i = 0; i < letters.length; i++) {
        const own = shapes(i);
        if (!own) {
            out.push([letters[i].codePointAt(0), letters[i]]);
            continue;
        }
        const [before, after] = [beside(i, -1), beside(i, 1)];
        const tiedBefore = letters[before] === TATWEEL || !!shapes(before)?.[2];
        const alef = letters[i] === LAM && after === i + 1 ? ALEFS.indexOf(letters[after]) : -1;
        if (letters[after] !== undefined && alef >= 0) { // lam and alef are one sign
            out.push([0xfef5 + alef * 2 + (tiedBefore ? 1 : 0), letters[i] + letters[after]]);
            i++;
            continue;
        }
        const tiedAfter = !!own[2] && (letters[after] === TATWEEL || !!shapes(after)?.[1]);
        const [alone, last, first, middle] = own;
        out.push([(tiedBefore ? (tiedAfter ? middle : last) : tiedAfter ? first : alone) || letters[i].codePointAt(0), letters[i]]);
    }
    return out;
}

function latin(letters, name, spaced, turned) {
    let text = letters.join('');
    if (!spaced && !turned && font(name).glyph(0xfb01)) for (const [apart, one] of LIGATURES) text = text.replaceAll(apart, one);
    return [...text].map((c) => [c.codePointAt(0), LIGATURES.find(([, one]) => one === c)?.[0] ?? c]);
}

/* ---- both */

const known = new Map();

/**
 * The words as they stand on paper, from left to right.
 *
 * @param style {family, weight, spacing}
 * @returns {{runs: {font: string, glyphs: {glyph: number, says: string, advance: number, kern: number, shift: number}[]}[], width: number, count: number}} in ems
 */
export function shape(text, { family, weight, spacing = 0 }, rightToLeft = false) {
    const key = [family, weight, rightToLeft ? 'r' : 'l', spacing ? 's' : '', text].join('|');
    const before = known.get(key);
    if (before) {
        for (const letter of before.lacks) missing.add(letter);
        return before;
    }
    const letters = [...text.normalize('NFC')];
    // A phone number or an address reads the same everywhere. Two years don't: the earlier one stands on the right.
    const base = rightToLeft && (text.includes(' – ') || letters.some((l) => direction(l) === 'R'));
    const level = levels(letters, base);
    const bold = weight >= 600 ? 700 : 400;
    const fontOf = (letter) => {
        const c = letter.codePointAt(0);
        return isArabic(c) ? `arabic-${bold}` : isHebrew(c) ? `hebrew-${bold}` : `${family}-${weight}`;
    };
    let runs = [];
    letters.forEach((letter, i) => {
        const last = runs.at(-1);
        const name = isMark(letter) && last && !isArabic(letter.codePointAt(0)) && !isHebrew(letter.codePointAt(0)) ? last.font : fontOf(letter);
        if (last && last.font === name && last.level === level[i]) last.letters.push(letter);
        else runs.push({ font: name, level: level[i], letters: [letter] });
    });
    for (let high = Math.max(0, ...level); high > 0; high--) runs = turned(runs, high);
    let [width, count] = [0, 0];
    const lacks = [];
    const out = runs.map((run) => {
        const back = run.level % 2 === 1;
        let list = run.font.startsWith('arabic') ? joined(run.letters) : latin(run.letters, run.font, spacing, back);
        if (back) list = list.reverse().map(([code, says]) => [MIRRORED[says]?.codePointAt(0) ?? code, says]);
        const glyphs = placed(list, font(run.font), back, lacks);
        for (const g of glyphs) width += g.advance + g.kern;
        count += glyphs.length;
        return { font: run.font, glyphs };
    });
    if (known.size > 5000) known.clear();
    for (const letter of lacks) missing.add(letter);
    const shaped = { runs: out, width, count, lacks };
    known.set(key, shaped);
    return shaped;
}

/** Runs of this level or higher change places: a number inside Arabic reads from left to right again. */
function turned(runs, high) {
    const out = [];
    for (let i = 0; i < runs.length;) {
        let end = i;
        while (end < runs.length && runs[end].level >= high) end++;
        out.push(...(end > i ? runs.slice(i, end).reverse() : [runs[i]]));
        i = Math.max(end, i + 1);
    }
    return out;
}

function placed(list, from, back, lacks) {
    const glyphs = [];
    let last = 0;
    for (const [code, says] of list) {
        const glyph = from.glyph(code);
        if (!glyph) {
            if (code > 32 && !/^\p{Default_Ignorable_Code_Point}/u.test(says)) lacks.push(says);
            continue; // no empty box: what's missing is said beside the preview
        }
        const kern = from.kern(last, glyph);
        last = glyph;
        glyphs.push({ glyph, says, advance: isMark(says) ? 0 : from.advance(glyph), kern, shift: 0 });
    }
    glyphs.forEach((g, i) => { // a mark stands over the middle of its letter
        if (!isMark(g.says)) return;
        const step = back ? 1 : -1;
        let at = i;
        while (glyphs[at] && isMark(glyphs[at].says)) at += step;
        if (glyphs[at]) g.shift = (step * glyphs[at].advance) / 2 - from.middle(g.glyph);
    });
    return glyphs;
}

/** Air between letters would tear joined ones apart. */
export const spacingOf = (text, style) => (/[\u0600-\u06ff]/.test(text) ? 0 : style.spacing ?? 0);

/** In points. style: {family, weight, size, spacing} */
export function widthOf(text, style, rightToLeft) {
    const { width, count } = shape(text, style, rightToLeft);
    return width * style.size + count * spacingOf(text, style);
}

const graphemes = typeof Intl.Segmenter === 'function' ? new Intl.Segmenter(undefined, { granularity: 'grapheme' }) : null;
const signs = (word) => (graphemes ? [...graphemes.segment(word)].map((s) => s.segment) : [...word]);

/** Lines no wider than this. A word that's too long alone is broken after a hyphen or a slash, or else where it has to be. */
export function wrap(text, style, most, rightToLeft) {
    const fits = (words) => widthOf(words, style, rightToLeft) <= most;
    const lines = [];
    for (const paragraph of text.split('\n')) {
        let line = '';
        for (const word of paragraph.split(/ +/)) {
            const longer = line ? `${line} ${word}` : word;
            if (fits(longer)) {
                line = longer;
                continue;
            }
            if (line) lines.push(line);
            line = '';
            for (const sign of fits(word) ? [word] : word.split(/(?<=[-/])/).flatMap((part) => (fits(part) ? [part] : signs(part)))) {
                if (line && !fits(line + sign)) {
                    lines.push(line);
                    line = '';
                }
                line += sign;
            }
        }
        lines.push(line);
    }
    return lines;
}
