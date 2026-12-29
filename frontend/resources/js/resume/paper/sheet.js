// The paper a design draws on. It's worked out once, in points, and then shown on a canvas (canvas.js) and written into a PDF
// (pdf.js): the same numbers for both. A design draws from left to right; a resume in Arabic or Hebrew is its mirror image.
import { shape, spacingOf, widthOf, wrap } from './letters.js';

export const PAPER = { letter: [612, 792], a4: [595.28, 841.89] };
const LINK = /^(?:https?:\/\/|mailto:|tel:)[^\s"'<>\\]+$/i;

export class Sheet {
    /** @param scale below 1: laid out on a larger sheet, then everything is made smaller together */
    constructor(paper, { rightToLeft = false, scale = 1, tight = 1 } = {}) {
        [this.width, this.height] = (PAPER[paper] ?? PAPER.letter).map((v) => v / scale);
        Object.assign(this, { rightToLeft, scale, tight, pages: [[]] });
    }

    page(n) {
        while (this.pages.length <= n) this.pages.push([]);
        return this.pages[n];
    }

    /** One line of words. y is where the letters stand. */
    text(page, x, y, words, style, { anchor = 'start', color = style.color, link } = {}) {
        if (!words) return 0;
        const { runs } = shape(words, style, this.rightToLeft);
        const width = widthOf(words, style, this.rightToLeft);
        const side = this.rightToLeft ? { start: 'end', end: 'start', middle: 'middle' }[anchor] : anchor;
        const left = (this.rightToLeft ? this.width - x : x) - { start: 0, middle: width / 2, end: width }[side];
        this.page(page).push({ is: 'text', x: left, y, width, runs, size: style.size, spacing: spacingOf(words, style), color, link: LINK.test(link ?? '') ? link : null });
        return width;
    }

    box(page, x, y, width, height, color, radius = 0) {
        this.page(page).push({ is: 'box', x: this.rightToLeft ? this.width - x - width : x, y, width, height, color, radius });
    }

    /**
     * A drawing of M, L, C and Z around its own 0 0, put at x, y. `wide`: how far to the right of 0 it reaches, when it isn't
     * centered. `clip`: [x, y, width, height] of the paper it stays in.
     */
    path(page, d, x, y, size, { wide = 0, clip, ...looks }) {
        const at = (left, width) => (this.rightToLeft ? this.width - left - width : left);
        this.page(page).push({ is: 'path', d, x: at(x, wide * size), y, size, ...looks, clip: clip && [at(clip[0], clip[2]), ...clip.slice(1)] });
    }

    /** Draws behind what's on the page already. */
    under(page, draw) {
        const items = this.page(page);
        const count = items.length;
        draw();
        items.unshift(...items.splice(count));
    }

    /* ---- blocks: things of a set height that go under one another */

    /** Air between blocks. It's what goes first when a resume has to fit on one page. */
    gap(height) {
        return { height: height * this.tight, isGap: true };
    }

    /** Lines of words as blocks. No page ends with the first line of a paragraph, or begins with its last. */
    paragraph(words, style, x, width, more = {}) {
        const line = this.line(style);
        return wrap(words, style, width, this.rightToLeft).map((text, i, all) => ({
            height: line, keep: (i === 0 && all.length > 1) || (i === all.length - 2 && all.length > 2),
            draw: (page, y) => this.text(page, x, y + style.size * 0.8 + (line - style.size) / 2, text, style, more),
        }));
    }

    /** How high a line is: up to 12% less before letters get smaller. */
    line(style) {
        return style.line * (0.8 + 0.2 * this.tight);
    }

    /** What somebody did: lines that begin with a sign become points of a list. */
    story(words, style, x, width, point) {
        return words.split('\n').filter((line) => line.trim()).flatMap((line) => {
            const [, sign, rest] = line.trim().match(/^([•·▪*–-])\s+(.+)$/) ?? [];
            if (!sign) return this.paragraph(line.trim(), style, x, width);
            const [first, ...more] = this.paragraph(rest, style, x + point.indent, width - point.indent);
            return [{ ...first, draw: (page, y) => { point.draw(page, x, y + first.height / 2); first.draw(page, y); } }, ...more];
        });
    }

    /**
     * Puts blocks under one another, on as many pages as it takes.
     *
     * @param blocks [{height, draw(page, y), keep: stays with the next one, isGap: left out at the top of a page}]
     */
    flow(blocks, { top, next, bottom, page = 0 }) {
        let y = top;
        let fresh = true;
        blocks.forEach((block, i) => {
            if (block.isGap && fresh) return;
            let needs = 0;
            for (let n = i; n < blocks.length; n++) {
                needs += blocks[n].height;
                if (!blocks[n].keep) break;
            }
            const room = this.height - bottom - next; // what stays together and is longer than a page can't
            if (!block.isGap && !fresh && y + Math.min(needs, room) > this.height - bottom + 0.01) {
                page++;
                y = next;
            }
            block.draw?.(page, y);
            fresh &&= !!block.isGap;
            y += block.height;
        });
        return { page, y };
    }
}

/**
 * Short things beside each other (email, phone, city), on as many rows as it takes.
 *
 * @returns [{width, items: [{words, link, x, wide, style}]}]
 */
export function lineUp(items, style, most, gap, rightToLeft) {
    const rows = [];
    for (const item of items) {
        const own = fit(item.words, style, most, rightToLeft);
        const wide = widthOf(item.words, own, rightToLeft);
        const last = rows.at(-1);
        const x = last ? last.width + gap : 0;
        if (last && x + wide <= most) {
            last.items.push({ ...item, x, wide, style: own });
            last.width = x + wide;
        } else {
            rows.push({ width: wide, items: [{ ...item, x: 0, wide, style: own }] });
        }
    }
    return rows;
}

/** Smaller letters for words that are too wide, down to a bit more than half. */
export function fit(words, style, most, rightToLeft, least = 0.55) {
    const k = Math.max(least, most / widthOf(words, style, rightToLeft));
    return k >= 1 ? style : { ...style, size: style.size * k, line: style.line * k, spacing: (style.spacing ?? 0) * k };
}

export const circle = (r) => {
    const c = r * 0.5523;
    return `M${r} 0C${r} ${c} ${c} ${r} 0 ${r}C${-c} ${r} ${-r} ${c} ${-r} 0C${-r} ${-c} ${-c} ${-r} 0 ${-r}C${c} ${-r} ${r} ${-c} ${r} 0Z`;
};
