// Just enough XML for a Word file, because a worker has no parser for it. No outside parts, no entities of the file's own,
// and a limit on how much there can be.
const NODES = 400_000;
const DEEP = 200;
const SIGNS = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'" };

const plain = (text) =>
    text.replace(/&(?:#(\d{1,7})|#x([\da-f]{1,6})|(\w{1,8}));/gi, (all, ten, hex, name) => {
        if (name) return SIGNS[name] ?? '';
        const code = ten ? Number(ten) : parseInt(hex, 16);
        return code > 0 && code <= 0x10ffff && (code < 0xd800 || code > 0xdfff) ? String.fromCodePoint(code) : '';
    });

/** @returns {{name: string, attrs: Record<string, string>, kids: object[], text: string}} the root; names without their prefix */
export function xml(source) {
    const root = { name: '', attrs: {}, kids: [], text: '' };
    const open = [root];
    let nodes = 0;
    let at = 0;
    while (at < source.length) {
        const from = source.indexOf('<', at);
        if (from < 0) break;
        if (from > at) open.at(-1).text += plain(source.slice(at, from));
        const skipped = [
            ['<!--', '-->'],
            ['<![CDATA[', ']]>'],
            ['<?', '?>'],
            ['<!', '>'],
        ].find(([start]) => source.startsWith(start, from));
        if (skipped) {
            const to = source.indexOf(skipped[1], from + skipped[0].length);
            if (to < 0) break;
            if (skipped[0] === '<![CDATA[') open.at(-1).text += source.slice(from + 9, to);
            at = to + skipped[1].length;
            continue;
        }
        const to = source.indexOf('>', from);
        if (to < 0) break;
        at = to + 1;
        if (source[from + 1] === '/') {
            if (open.length > 1) open.pop();
            continue;
        }
        if (++nodes > NODES || open.length > DEEP) throw new Error('big');
        const alone = source[to - 1] === '/';
        const tag = source.slice(from + 1, alone ? to - 1 : to);
        const node = { name: tag.split(/\s/, 1)[0].split(':').pop(), attrs: Object.create(null), kids: [], text: '' };
        for (const [, name, double, single] of tag.matchAll(/([\w:.-]+)\s*=\s*(?:"([^"]*)"|'([^']*)')/g))
            node.attrs[name.split(':').pop()] = plain(double ?? single);
        open.at(-1).kids.push(node);
        if (!alone) open.push(node);
    }
    return root;
}

/** Every element with this name, however deep. */
export function all(node, name, out = []) {
    for (const kid of node.kids) {
        if (kid.name === name) out.push(kid);
        all(kid, name, out);
    }
    return out;
}
