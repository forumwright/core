// Writes a sheet as a PDF, here in the browser: that's what keeps a phone number and an address off the server. Real text in
// fonts of its own (only the letters used), so it can be selected, searched, read aloud and read by programs.
import { font, join } from './font.js';

const latin1 = (text) => Uint8Array.from(text, (c) => c.charCodeAt(0) & 255);
const hex = (n) => n.toString(16).toUpperCase().padStart(4, '0');
const utf16 = (text) => Array.from({ length: text.length }, (_, i) => hex(text.charCodeAt(i))).join('');
const n = (value) => String(Math.round(value * 1000) / 1000);
const all = (...values) => values.map(n).join(' ');
const color = (c) => all(...[1, 3, 5].map((i) => parseInt(c.slice(i, i + 2), 16) / 255));
const deflate = async (bytes) => new Uint8Array(await new Response(new Blob([bytes]).stream().pipeThrough(new CompressionStream('deflate'))).arrayBuffer());

/** @returns {Promise<Uint8Array>} */
export async function toPdf(sheet, { title, author, language }) {
    const objects = [];
    const add = (body) => objects.push(typeof body === 'string' ? latin1(body) : body); // its number: the first is 1
    const stream = async (facts, data) => {
        const packed = await deflate(typeof data === 'string' ? latin1(data) : data);
        return add(join([latin1(`<< ${facts} /Filter /FlateDecode /Length ${packed.length} >>\nstream\n`), packed, latin1('\nendstream')]));
    };
    const tree = add('');
    const fonts = new Map(); // name => {number, used: glyph => what it says}
    const pages = [];
    for (const items of sheet.pages) {
        const { body, links } = content(items, sheet, fonts);
        pages.push({ body: await stream('', body), links });
    }
    const names = [];
    for (const [name, { number, used }] of fonts) names.push(`/F${number} ${await embed(name, number, used, add, stream)} 0 R`);
    const { width, height, scale } = sheet;
    const kids = pages.map(({ body, links }) => add(`<< /Type /Page /Parent ${tree} 0 R /MediaBox [0 0 ${all(width * scale, height * scale)}] /Contents ${body} 0 R /Resources << /Font << ${names.join(' ')} >> >> /Annots [${links.join(' ')}] >>`));
    objects[tree - 1] = latin1(`<< /Type /Pages /Kids [${kids.map((k) => `${k} 0 R`).join(' ')}] /Count ${kids.length} >>`);
    const root = add(`<< /Type /Catalog /Pages ${tree} 0 R /Lang (${/^[a-z]{2,3}(-\w+)*$/i.test(language) ? language : 'en'}) /ViewerPreferences << /DisplayDocTitle true ${sheet.rightToLeft ? '/Direction /R2L ' : ''}>> >>`);
    const info = add(`<< /Title <FEFF${utf16(title)}> /Author <FEFF${utf16(author)}> /Producer (Forumwright) >>`);
    return file(objects, root, info);
}

function file(objects, root, info) {
    const parts = [latin1('%PDF-1.6\n%\xE2\xE3\xCF\xD3\n')];
    let at = parts[0].length;
    const places = objects.map((body, i) => {
        const place = at;
        const object = join([latin1(`${i + 1} 0 obj\n`), body, latin1('\nendobj\n')]);
        parts.push(object);
        at += object.length;
        return place;
    });
    parts.push(latin1(`xref\n0 ${objects.length + 1}\n0000000000 65535 f \n${places.map((p) => `${String(p).padStart(10, '0')} 00000 n \n`).join('')}`
        + `trailer\n<< /Size ${objects.length + 1} /Root ${root} 0 R /Info ${info} 0 R >>\nstartxref\n${at}\n%%EOF\n`));
    return join(parts);
}

/** A page's drawing instructions. A PDF counts up from the bottom, a sheet down from the top. */
function content(items, { height, scale }, fonts) {
    const links = [];
    const body = items.map((item) => {
        if (item.is === 'box') return `${color(item.color)} rg ${box(item, height)}f`;
        if (item.is === 'path') return figure(item, height);
        if (item.link) {
            const area = [item.x, height - item.y - item.size * 0.3, item.x + item.width, height - item.y + item.size * 0.85].map((v) => v * scale);
            links.push(`<< /Type /Annot /Subtype /Link /Border [0 0 0] /Rect [${all(...area)}] /A << /S /URI /URI (${encodeURI(decode(item.link)).replace(/[()\\]/g, '\\$&')}) >> >>`);
        }
        return words(item, height, fonts);
    });
    return { body: `${scale === 1 ? '' : `${all(scale, 0, 0, scale, 0, 0)} cm\n`}${body.join('\n')}\n`, links };
}

/** An address that's escaped already isn't escaped twice. */
const decode = (link) => {
    try {
        return decodeURI(link);
    } catch {
        return link;
    }
};

function box({ x, y, width: w, height: h, radius: r }, height) {
    const [left, low] = [x, height - y - h];
    if (!r) return `${all(left, low, w, h)} re `;
    const c = r * 0.4477;
    const [right, high] = [left + w, low + h];
    return `${all(left + r, low)} m ${all(right - r, low)} l ${all(right - c, low, right, low + c, right, low + r)} c ${all(right, high - r)} l ${all(right, high - c, right - c, high, right - r, high)} c `
        + `${all(left + r, high)} l ${all(left + c, high, left, high - c, left, high - r)} c ${all(left, low + r)} l ${all(left, low + c, left + c, low, left + r, low)} c `;
}

const exact = (value) => String(Math.round(value * 1e5) / 1e5);
const lines = (d) => d.replace(/([MLCZ])([^MLCZ]*)/g, (_, kind, numbers) => (kind === 'Z' ? 'h ' : `${(numbers.match(/-?\d*\.?\d+/g) ?? []).join(' ')} ${kind.toLowerCase()} `));

function figure(item, height) {
    const turn = ((item.turn ?? 0) * Math.PI) / 180;
    const [cos, sin] = [Math.cos(turn) * item.size, Math.sin(turn) * item.size];
    const out = ['q'];
    if (item.clip) out.push(`${all(item.clip[0], height - item.clip[1] - item.clip[3], item.clip[2], item.clip[3])} re W n`);
    out.push(`${[cos, -sin, -sin, -cos].map(exact).join(' ')} ${all(item.x, height - item.y)} cm`);
    if (item.fill) out.push(`${color(item.fill)} rg ${lines(item.d)}f`);
    if (item.stroke) out.push(`${color(item.stroke)} RG ${n(item.lineWidth)} w ${item.round ? '1 J 1 j ' : ''}${lines(item.d)}S`);
    return [...out, 'Q'].join(' ');
}

function words(item, height, fonts) {
    let { x } = item;
    const out = [`BT ${color(item.color)} rg`];
    if (item.spacing) out.push(`${n(item.spacing)} Tc`);
    for (const run of item.runs) {
        if (!fonts.has(run.font)) fonts.set(run.font, { number: fonts.size, used: new Map() });
        const { number, used } = fonts.get(run.font);
        const from = font(run.font);
        let [show, width] = ['<', 0];
        const move = (ems) => { if (Math.abs(ems) > 0.001) show += `>${n(-ems * 1000)}<`; };
        for (const g of run.glyphs) {
            used.set(g.glyph, g.says);
            move(g.shift + g.kern);
            show += hex(g.glyph);
            move(g.advance - g.shift - Math.round(from.advance(g.glyph) * 1000) / 1000); // a mark takes no room of its own
            width += (g.advance + g.kern) * item.size + item.spacing;
        }
        out.push(`/F${number} ${n(item.size)} Tf 1 0 0 1 ${all(x, height - item.y)} Tm [${show}>] TJ`);
        x += width;
    }
    if (item.spacing) out.push('0 Tc');
    return [...out, 'ET'].join(' ');
}

async function embed(name, number, used, add, stream) {
    const from = font(name);
    const { ascent, descent, cap, box: around } = from.facts();
    const glyphs = [...used].sort(([a], [b]) => a - b);
    const tag = `FWRES${String.fromCharCode(65 + number)}+${name}`;
    const bytes = from.subset(used.keys());
    const file = await stream(`/Length1 ${bytes.length}`, bytes);
    const about = add(`<< /Type /FontDescriptor /FontName /${tag} /Flags 4 /FontBBox [${around.join(' ')}] /ItalicAngle 0 /Ascent ${ascent} /Descent ${descent} /CapHeight ${cap} /StemV 80 /FontFile2 ${file} 0 R >>`);
    const widths = glyphs.map(([g]) => `${g} [${Math.round(from.advance(g) * 1000)}]`).join(' ');
    const letters = add(`<< /Type /Font /Subtype /CIDFontType2 /BaseFont /${tag} /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor ${about} 0 R /W [${widths}] /CIDToGIDMap /Identity >>`);
    // What each glyph says, at most 100 to a block.
    const blocks = [];
    for (let i = 0; i < glyphs.length; i += 100) {
        const part = glyphs.slice(i, i + 100);
        blocks.push(`${part.length} beginbfchar\n${part.map(([g, says]) => `<${hex(g)}> <${utf16(says)}>`).join('\n')}\nendbfchar\n`);
    }
    const says = await stream('', '/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n'
        + `1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n${blocks.join('')}endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend`);
    return add(`<< /Type /Font /Subtype /Type0 /BaseFont /${tag} /Encoding /Identity-H /DescendantFonts [${letters} 0 R] /ToUnicode ${says} 0 R >>`);
}
