// Plain: one column, ordinary headings, nothing beside anything. It's for the programs companies read resumes with, and for
// everybody who likes it quiet.
import { circle, fit, lineUp } from './sheet.js';

export const fonts = ['inter-400', 'inter-700'];

const INK = '#16181d';
const SOFT = '#454b57';
const letters = (weight, size, line, color = INK, spacing = 0) => ({ family: 'inter', weight, size, line, color, spacing });
const BODY = letters(400, 9.8, 14.6);
const STRONG = letters(700, 10.4, 15);

/** @param r the resume (compose.js): only what's on it, with dates and levels in words */
export default function plain(sheet, r) {
    const margin = 58;
    const width = sheet.width - margin * 2;
    const point = { indent: 12, draw: (page, x, y) => sheet.path(page, circle(1.5), x + 3, y, 1, { fill: INK }) };
    const lines = (words, style, more) => sheet.paragraph(words, style, margin, width, more);
    const kept = (blocks, keep = true) => blocks.map((b) => ({ ...b, keep: keep || b.keep }));
    const heading = (words) => [sheet.gap(17), {
        height: 25, keep: true,
        draw: (page, y) => {
            sheet.text(page, margin, y + 12, words, letters(700, 12.2, 16));
            sheet.box(page, margin, y + 18, width, 0.7, '#b9bfca');
        },
    }];
    const entry = (before) => ({ title, org, place, when, name, text, link }) => {
        // A certificate in another name than the resume's says so.
        const about = [[org, place].filter(Boolean).join(r.comma), when, name !== r.name && name].filter(Boolean).join('  |  ');
        return [
            ...(title ? kept(lines(title, STRONG)) : []),
            ...(about ? kept(lines(about, { ...BODY, color: SOFT }), !!text || !!link) : []),
            ...(text ? [{ height: 2.5, keep: true }, ...sheet.story(text, BODY, margin, width, point)] : []),
            ...(link ? lines(before + link.words, BODY, { link: link.to }) : []),
        ];
    };

    const top = [
        ...lines(r.name, fit(r.name, letters(700, 23, 29, INK, -0.3), width, sheet.rightToLeft)),
        ...(r.headline ? lines(r.headline, letters(400, 11.6, 17, SOFT)) : []),
        { height: 3 },
        ...reach(sheet, r.reach, margin, width),
    ];
    const parts = r.parts.flatMap(({ kind, name, words, entries }) => [
        ...heading(name),
        ...(words ? lines(words, BODY) : []),
        ...(entries ?? []).flatMap((e, i) => [...(i ? [sheet.gap(10.5)] : []), ...entry(kind === 'certificates' ? `${r.check}: ` : '')(e)]),
    ]);
    sheet.flow([...top, ...parts], { top: 54, next: 54, bottom: 50 });
}

/** Email | phone | city */
const reach = (sheet, items, margin, width) => lineUp(items, BODY, width, 17, sheet.rightToLeft).map((row) => ({
    height: 15,
    draw: (page, y) => row.items.forEach(({ words, link, x, style }, i) => {
        if (i) sheet.text(page, margin + x - 8.5, y + 11, '|', BODY, { anchor: 'middle', color: '#8a91a0' });
        sheet.text(page, margin + x, y + 11, words, style, { link });
    }),
}));
