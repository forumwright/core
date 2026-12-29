// From a profile, what its member chose, and how to reach them, to a drawn resume.
import { load } from './font.js';
import { isRightToLeft, takeMissing } from './letters.js';
import { Sheet } from './sheet.js';

/** Fewer skills than this aren't worth a page: then it says that it's too much. */
const FEW = 10;

/** To fit on one page, the air between things goes first, then the letters get a little smaller. Never smaller than this. */
const STEPS = [...[1, 0.85, 0.7, 0.55, 0.4].map((tight) => [tight, 1]), ...Array.from({ length: 10 }, (_, i) => [0.4, 1 - (i + 1) * 0.015])];

const bare = (url) => decode(url).replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '');
const decode = (url) => {
    try {
        return decodeURI(url);
    } catch {
        return url;
    }
};
const link = (url) => (url ? { words: bare(url), to: url } : null);

/**
 * What's on the resume, for every design the same.
 *
 * @param profile what the server sent: name, headline, work, education, certificates, earned, skills, languages, links
 * @param chosen ResumeChoices: order, off, without, about …
 * @param person {name, email, phone, place}: only ever in this browser
 */
export function resume(profile, chosen, person, words) {
    const name = person.name || profile.name;
    const said = [name, profile.headline, chosen.about, ...[...profile.work, ...profile.education].flatMap((e) => [e.title, e.org, e.text])].filter(Boolean).join(' ');
    const rightToLeft = isRightToLeft(said);
    const comma = rightToLeft && /[\u0600-\u06ff]/.test(said) ? '\u060c ' : words.comma; // the Arabic one looks the other way
    const on = (list) => list.filter((e) => !chosen.without.includes(e.id));
    const earned = profile.earned.filter((c) => !chosen.without_earned.includes(c.no)).map((c) => ({ ...c, earned: !!c.url }));
    const parts = {
        about: () => ({ words: chosen.about }),
        work: () => ({ entries: on(profile.work) }),
        education: () => ({ entries: on(profile.education) }),
        certificates: () => ({ entries: [...earned, ...on(profile.certificates)].map((c) => ({ ...c, link: link(c.url) })) }),
        skills: () => ({ words: profile.skills.join(comma), list: profile.skills }),
        languages: () => ({ words: profile.languages.map((l) => (l.level ? `${l.title} (${l.level})` : l.title)).join(comma), list: profile.languages }),
        links: () => ({ entries: on(profile.links).map((l) => ({ title: l.title, link: link(l.url) })) }),
    };
    return {
        name, headline: profile.headline, comma, rightToLeft, scan: words.scan, check: words.check,
        reach: [
            person.email && { words: person.email, link: `mailto:${person.email}` },
            person.phone && { words: person.phone, link: `tel:${person.phone.replace(/[^\d+]/g, '')}` },
            person.place && { words: person.place },
        ].filter(Boolean),
        parts: chosen.order.filter((part) => !chosen.off.includes(part)).map((part) => ({ kind: part, name: words.parts[part], ...parts[part]() })).filter((p) => p.words || p.entries?.length),
    };
}

/**
 * @param design {fonts, default: draw(sheet, resume, {color})}
 * @returns {Promise<{sheet: Sheet, tooMuch: boolean, skills: number|null, missing: string[]}>} skills: how many of them, when not all fit on the page
 */
export async function draw(design, content, { paper, onePage, color }) {
    const text = JSON.stringify(content);
    const more = [/[\u0600-\u06ff\ufb50-\ufdff\ufe70-\ufefc]/.test(text) && 'arabic', /[\u0590-\u05ff\ufb1d-\ufb4f]/.test(text) && 'hebrew'].filter(Boolean);
    await load([...design.fonts, ...more.flatMap((script) => [`${script}-400`, `${script}-700`])]);
    const lay = ([tight, scale], what) => {
        const sheet = new Sheet(paper, { rightToLeft: content.rightToLeft, tight, scale });
        design.default(sheet, what, { color });
        return sheet;
    };
    let first = null;
    for (const step of onePage ? STEPS : STEPS.slice(0, 1)) {
        const sheet = lay(step, content);
        first ??= sheet;
        if (sheet.pages.length === 1) return { sheet, tooMuch: false, skills: null, missing: takeMissing() };
    }
    // Still too much, and a long list of skills: as many of the first ones as the page holds.
    let [best, low, high] = [null, FEW, onePage ? (content.parts.find((p) => p.kind === 'skills')?.list.length ?? 0) - 1 : 0];
    while (low <= high) {
        const count = (low + high) >> 1;
        const sheet = lay(STEPS.at(-1), { ...content, parts: content.parts.map((p) => (p.kind === 'skills' ? { ...p, list: p.list.slice(0, count), words: p.list.slice(0, count).join(content.comma) } : p)) });
        if (sheet.pages.length === 1) [best, low] = [{ sheet, tooMuch: false, skills: count }, count + 1];
        else high = count - 1;
    }
    return { ...(best ?? { sheet: first, tooMuch: onePage, skills: null }), missing: takeMissing() };
}
