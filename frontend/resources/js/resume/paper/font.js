// A TrueType font, read straight from its file: how wide letters are, what they look like, and a copy with only the ones
// used, for the PDF. The preview draws the same outlines, so it's exactly what the PDF shows.

const OWN = {
    'inter-400': new URL('../../../fonts/resume/inter-400.ttf', import.meta.url),
    'inter-700': new URL('../../../fonts/resume/inter-700.ttf', import.meta.url),
    'arabic-400': new URL('../../../fonts/resume/arabic-400.ttf', import.meta.url),
    'arabic-700': new URL('../../../fonts/resume/arabic-700.ttf', import.meta.url),
    'hebrew-400': new URL('../../../fonts/resume/hebrew-400.ttf', import.meta.url),
    'hebrew-700': new URL('../../../fonts/resume/hebrew-700.ttf', import.meta.url),
};
const places = { ...OWN };
const loaded = new Map();

/** Fonts a design brings along: {name: address}. */
export const bring = (fonts) => Object.assign(places, fonts);

/** Fetches what isn't here yet. Drawing never waits: whatever it needs has to be loaded before. */
export const load = (names) => Promise.all(names.filter((name) => !loaded.has(name)).map(async (name) => {
    const answer = await fetch(places[name]);
    if (!answer.ok) throw new Error(`The font ${name} didn't come.`);
    loaded.set(name, new Font(name, new Uint8Array(await answer.arrayBuffer())));
}));

export function font(name) {
    const found = loaded.get(name);
    if (!found) throw new Error(`The font ${name} isn't loaded.`);
    return found;
}

export const join = (parts) => {
    const out = new Uint8Array(parts.reduce((n, p) => n + p.length, 0));
    let at = 0;
    for (const p of parts) {
        out.set(p, at);
        at += p.length;
    }
    return out;
};
const even = (bytes) => { // tables and glyphs start at multiples of four
    const out = new Uint8Array((bytes.length + 3) & ~3);
    out.set(bytes);
    return out;
};

class Font {
    #glyphs = new Map();
    #outlines = new Map();

    constructor(name, bytes) {
        this.name = name;
        this.bytes = bytes;
        this.view = new DataView(bytes.buffer);
        this.tables = {};
        const { view } = this;
        for (let i = 0; i < view.getUint16(4); i++) {
            const at = 12 + i * 16;
            this.tables[String.fromCharCode(...bytes.subarray(at, at + 4))] = [view.getUint32(at + 8), view.getUint32(at + 12)];
        }
        const [head] = this.tables.head;
        this.unitsPerEm = view.getUint16(head + 18);
        this.longLoca = view.getUint16(head + 50) === 1;
        this.metrics = view.getUint16(this.tables.hhea[0] + 34);
        this.count = view.getUint16(this.tables.maxp[0] + 4);
        this.pairs = this.tables.kern ? view.getUint16(this.tables.kern[0] + 10) : 0;
        const [cmap] = this.tables.cmap;
        for (let i = 0; i < view.getUint16(cmap + 2); i++) {
            const at = cmap + view.getUint32(cmap + 8 + i * 8);
            if (view.getUint16(at) === 4) this.map = at;
        }
        this.segments = view.getUint16(this.map + 6) / 2;
    }

    /** The glyph of a letter; 0: this font doesn't have it. */
    glyph(code) {
        let glyph = this.#glyphs.get(code);
        if (glyph === undefined) this.#glyphs.set(code, (glyph = code > 0xffff ? 0 : this.#find(code)));
        return glyph;
    }

    #find(code) {
        const { view, map, segments: n } = this;
        for (let i = 0; i < n; i++) {
            if (view.getUint16(map + 14 + i * 2) < code) continue;
            const start = view.getUint16(map + 16 + n * 2 + i * 2);
            if (start > code) return 0;
            const delta = view.getUint16(map + 16 + n * 4 + i * 2);
            const at = map + 16 + n * 6 + i * 2;
            const offset = view.getUint16(at);
            if (!offset) return (code + delta) & 0xffff;
            const glyph = view.getUint16(at + offset + (code - start) * 2);
            return glyph ? (glyph + delta) & 0xffff : 0;
        }
        return 0;
    }

    /** In ems, like everything below that says how wide or how high. */
    advance(glyph) {
        return this.view.getUint16(this.tables.hmtx[0] + Math.min(glyph, this.metrics - 1) * 4) / this.unitsPerEm;
    }

    kern(left, right) {
        if (!left || !right || !this.pairs) return 0;
        const base = this.tables.kern[0] + 18;
        const key = left * 65536 + right;
        for (let low = 0, high = this.pairs - 1; low <= high;) {
            const middle = (low + high) >> 1;
            const found = this.view.getUint32(base + middle * 6);
            if (found === key) return this.view.getInt16(base + middle * 6 + 4) / this.unitsPerEm;
            if (found < key) low = middle + 1;
            else high = middle - 1;
        }
        return 0;
    }

    /** Where a glyph's drawing is in the file, and its length. */
    #place(glyph) {
        const { view, longLoca } = this;
        const [loca] = this.tables.loca;
        const at = (g) => (longLoca ? view.getUint32(loca + g * 4) : view.getUint16(loca + g * 2) * 2);
        return [this.tables.glyf[0] + at(glyph), at(glyph + 1) - at(glyph)];
    }

    /** The middle of a mark, to set it over its letter. */
    middle(glyph) {
        const [at, length] = this.#place(glyph);
        return length ? (this.view.getInt16(at + 2) + this.view.getInt16(at + 6)) / 2 / this.unitsPerEm : 0;
    }

    /** What é is put together from; null when it's drawn as one. */
    #parts(glyph) {
        const { view } = this;
        const [from, length] = this.#place(glyph);
        if (!length || view.getInt16(from) >= 0) return null;
        const parts = [];
        let at = from + 10;
        let flags;
        const fraction = () => view.getInt16((at += 2) - 2) / 16384;
        do {
            flags = view.getUint16(at);
            const part = { glyph: view.getUint16(at + 2), a: 1, b: 0, c: 0, d: 1, x: 0, y: 0 };
            at += 4;
            const wide = flags & 1;
            if (flags & 2) [part.x, part.y] = wide ? [view.getInt16(at), view.getInt16(at + 2)] : [view.getInt8(at), view.getInt8(at + 1)];
            at += wide ? 4 : 2;
            if (flags & 8) part.a = part.d = fraction();
            else if (flags & 0x40) [part.a, part.d] = [fraction(), fraction()];
            else if (flags & 0x80) [part.a, part.b, part.c, part.d] = [fraction(), fraction(), fraction(), fraction()];
            parts.push(part);
        } while (flags & 0x20);
        return parts;
    }

    /** @returns [['M' | 'L' | 'Q' | 'Z', ...numbers]] in font units, y up */
    outline(glyph) {
        let lines = this.#outlines.get(glyph);
        if (lines) return lines;
        lines = [];
        this.#outlines.set(glyph, lines); // before the parts: one that contains itself ends here
        const parts = this.#parts(glyph);
        if (parts) {
            for (const p of parts) {
                for (const [kind, ...n] of this.outline(p.glyph)) {
                    lines.push([kind, ...n.map((v, i) => (i % 2 ? p.b * n[i - 1] + p.d * v + p.y : p.a * v + p.c * n[i + 1] + p.x))]);
                }
            }
            return lines;
        }
        for (const points of this.#contours(glyph)) lines.push(...curve(points));
        return lines;
    }

    /** @returns [[[x, y, on the line?]]] */
    #contours(glyph) {
        const { view } = this;
        const [from, length] = this.#place(glyph);
        if (!length) return [];
        let at = from + 10;
        const ends = Array.from({ length: view.getInt16(from) }, () => view.getUint16((at += 2) - 2));
        at += 2 + view.getUint16(at); // instructions
        const flags = [];
        while (flags.length <= ends.at(-1)) {
            const flag = view.getUint8(at++);
            flags.push(flag);
            if (flag & 8) for (let n = view.getUint8(at++); n > 0; n--) flags.push(flag);
        }
        const numbers = (short, same) => {
            let value = 0;
            return flags.map((flag) => {
                if (flag & short) value += flag & same ? view.getUint8(at++) : -view.getUint8(at++);
                else if (!(flag & same)) value += view.getInt16((at += 2) - 2);
                return value;
            });
        };
        const [xs, ys] = [numbers(2, 16), numbers(4, 32)];
        return ends.map((end, i) => {
            const start = i ? ends[i - 1] + 1 : 0;
            return flags.slice(start, end + 1).map((flag, n) => [xs[start + n], ys[start + n], flag & 1]);
        }).filter((points) => points.length > 1);
    }

    /** What a PDF wants to know, in thousandths of an em. */
    facts() {
        const { view, tables } = this;
        const mille = (at) => Math.round((view.getInt16(at) * 1000) / this.unitsPerEm);
        const os2 = tables['OS/2'];
        return {
            ascent: mille(tables.hhea[0] + 4), descent: mille(tables.hhea[0] + 6),
            cap: os2 && view.getUint16(os2[0]) > 1 ? mille(os2[0] + 88) : 700, box: [36, 38, 40, 42].map((o) => mille(tables.head[0] + o)),
        };
    }

    /** A font file with these glyphs only. They keep their numbers. */
    subset(glyphs) {
        const keep = new Set([0]);
        for (const todo = [...glyphs]; todo.length;) {
            const glyph = todo.pop();
            if (keep.has(glyph)) continue;
            keep.add(glyph);
            todo.push(...(this.#parts(glyph) ?? []).map((p) => p.glyph));
        }
        const loca = new DataView(new ArrayBuffer((this.count + 1) * 4));
        const drawings = [];
        let size = 0;
        for (let glyph = 0; glyph <= this.count; glyph++) {
            loca.setUint32(glyph * 4, size);
            const [at, length] = glyph < this.count && keep.has(glyph) ? this.#place(glyph) : [0, 0];
            if (!length) continue;
            drawings.push(even(this.bytes.subarray(at, at + length)));
            size += drawings.at(-1).length;
        }
        const copy = (table) => this.bytes.slice(this.tables[table][0], this.tables[table][0] + this.tables[table][1]);
        const head = copy('head');
        head.set([0, 0, 0, 0], 8); // its checksum, worked out at the end
        head.set([0, 1], 50); // long numbers in loca
        return file({ glyf: join(drawings), head, hhea: copy('hhea'), hmtx: copy('hmtx'), loca: new Uint8Array(loca.buffer), maxp: copy('maxp') });
    }
}

/** TrueType leaves out points that lie in the middle between two others. */
function curve(points) {
    const middle = (a, b) => [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
    const first = points.findIndex((p) => p[2]);
    const [startX, startY] = first < 0 ? middle(points[0], points.at(-1)) : points[first];
    const lines = [['M', startX, startY]];
    let bend = null;
    for (let i = 1; i <= points.length; i++) {
        const [x, y, on] = points[(first + i + points.length) % points.length];
        if (on) lines.push(bend ? ['Q', ...bend, x, y] : ['L', x, y]);
        else if (bend) lines.push(['Q', ...bend, ...middle(bend, [x, y])]);
        bend = on ? null : [x, y];
    }
    if (bend) lines.push(['Q', ...bend, startX, startY]);
    return [...lines, ['Z']];
}

function file(tables) {
    const checksum = (bytes) => {
        const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
        let sum = 0;
        for (let i = 0; i + 3 < bytes.length; i += 4) sum = (sum + view.getUint32(i)) >>> 0;
        return sum;
    };
    const names = Object.keys(tables).sort();
    const directory = new DataView(new ArrayBuffer(12 + names.length * 16));
    const power = 2 ** Math.floor(Math.log2(names.length));
    directory.setUint32(0, 0x00010000);
    [names.length, power * 16, Math.log2(power), (names.length - power) * 16].forEach((v, i) => directory.setUint16(4 + i * 2, v));
    let at = directory.byteLength;
    let headAt = 0;
    const bodies = names.map((name, i) => {
        const body = even(tables[name]);
        [...name].forEach((c, n) => directory.setUint8(12 + i * 16 + n, c.charCodeAt(0)));
        [checksum(body), at, tables[name].length].forEach((v, n) => directory.setUint32(16 + i * 16 + n * 4, v));
        if (name === 'head') headAt = at;
        at += body.length;
        return body;
    });
    const whole = join([new Uint8Array(directory.buffer), ...bodies]);
    new DataView(whole.buffer).setUint32(headAt + 8, (0xb1b0afba - checksum(whole)) >>> 0);
    return whole;
}
