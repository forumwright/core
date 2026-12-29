// A Word file: paragraphs with their styles, and tables that are really columns.
import { clean } from './lines.js';
import { headOf } from './understand.js';
import { all, xml } from './xml.js';

const kid = (node, name) => node?.kids.find((k) => k.name === name);
const inside = (node, ...names) => names.reduce(kid, node);
const value = (node) => node?.attrs.val ?? null;
const isOn = (node) => !!node && !['0', 'false', 'none'].includes(value(node));
const HEADING = /^(?:heading|überschrift|título|titre)\s*(\d)/i;

export function word(files) {
    const { style, base } = styles(files['word/styles.xml']);
    const boxes = [];
    const streams = [[], []];

    const paragraph = (node) => {
        const about = kid(node, 'pPr');
        const id = value(kid(about, 'pStyle')) || 'Normal';
        const out = [];
        let segs = [''];
        let [size, strong, letters] = [0, 0, 0];
        const put = (text, run) => {
            text.split('\t').forEach((part, i) => (i ? segs.push(part) : (segs[segs.length - 1] += part)));
            const looks = kid(run, 'rPr');
            const n = text.trim().length;
            const bold = kid(looks, 'b');
            letters += n;
            if (bold ? isOn(bold) : style(id, 'bold')) strong += n;
            if (n) size = Math.max(size, Number(value(kid(looks, 'sz')) || 0) / 2 || style(id, 'size'));
        };
        const done = () => {
            const s = segs.map(clean).filter(Boolean);
            if (s.length) {
                const bullet = !!inside(about, 'numPr') || !!style(id, 'list');
                out.push({ text: s.join('  '), segs: s, size: size || base, bold: strong > letters * 0.6, heading: style(id, 'heading') || 0, bullet, para: true });
            }
            segs = [''];
        };
        const walk = (n) => {
            for (const c of n.kids) {
                if (c.name === 't') put(c.text, n);
                else if (c.name === 'tab' && n.name === 'r') segs.push('');
                else if (c.name === 'br' || c.name === 'cr') done();
                else if (c.name === 'txbxContent') boxes.push(c);
                else if (!['Fallback', 'pPr', 'rPr', 'del', 'tab'].includes(c.name)) walk(c);
            }
        };
        walk(node);
        done();
        return out;
    };

    const body = (node) => (node?.kids ?? []).flatMap((c) => {
        if (c.name === 'p') return paragraph(c);
        if (c.name === 'tbl') return table(c);
        return c.name === 'sdt' ? body(kid(c, 'sdtContent')) : [];
    });

    const table = (node) => node.kids.filter((k) => k.name === 'tr').flatMap((row) => {
        const cells = row.kids.filter((k) => k.name === 'tc').map(body).filter((c) => c.length);
        if (cells.length < 2) return cells.flat();
        // Two long cells with headings of their own are two columns of a page; anything else is one line after the other.
        if (cells.length === 2 && cells.every((c) => c.length > 3 && c.some((l) => headOf(l, base)))) {
            const long = (c) => c.reduce((n, l) => n + l.text.length, 0);
            const [wide, side] = long(cells[0]) >= long(cells[1]) ? cells : [cells[1], cells[0]];
            streams[1].push(...side);
            return wide;
        }
        const first = cells.map((c) => c[0]);
        const line = { ...first.at(-1), bold: first.some((f) => f.bold), text: first.map((f) => f.text).join('  '), segs: first.flatMap((f) => f.segs), bullet: false };
        return [line, ...cells.flatMap((c) => c.slice(1))];
    });

    for (const name of Object.keys(files).filter((f) => /^word\/header\d*\.xml$/.test(f))) streams[0].push(...body(xml(files[name]).kids.find((k) => k.name === 'hdr')));
    streams[0].push(...body(all(xml(files['word/document.xml']), 'body')[0]));
    for (let i = 0; i < boxes.length; i++) streams.push(body(boxes[i]));
    return streams.filter((s) => s.length);
}

function styles(source) {
    const found = Object.create(null);
    let base = 11;
    if (source) {
        const root = xml(source);
        base = Number(value(inside(all(root, 'docDefaults')[0], 'rPrDefault', 'rPr', 'sz')) || 20) / 2;
        for (const s of all(root, 'style')) {
            const name = value(kid(s, 'name')) || '';
            const level = value(inside(s, 'pPr', 'outlineLvl'));
            const bold = inside(s, 'rPr', 'b');
            found[s.attrs.styleId] = {
                up: value(kid(s, 'basedOn')),
                size: Number(value(inside(s, 'rPr', 'sz')) || 0) / 2,
                bold: bold ? isOn(bold) : null,
                heading: HEADING.test(name) ? Number(name.match(/\d/)[0]) : level !== null ? Number(level) + 1 : 0,
                list: /list/i.test(name),
            };
        }
    }
    const style = (id, what) => {
        for (let i = 0, s = found[id]; s && i < 9; i++, s = found[s.up]) if (s[what]) return s[what];
        return what === 'size' ? base : 0;
    };
    return { style, base };
}
