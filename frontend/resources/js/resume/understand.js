// From lines to jobs, schools, skills and languages. What isn't clear is marked, never guessed quietly.
import { EDGE, END, span } from './dates.js';
import { entries } from './entries.js';
import { SKILLS } from './limits.js';
import { BULLET, clean, strip } from './lines.js';
import { HEADS, JOB, levelOf, TONGUES } from './words.js';

const LOOSE = [
    ['other', /reference|referee|publication|member|project|award|\bwins\b|interest|hobb|volunt|activit|contact|personal|hobbys|loisir|intérêt/i],
    ['certs', /licen[sc]|certif|\bcerts?\b|accredit/i],
    ['languages', /speak|languag|sprach|idioma|langue/i],
    ['skills', /skill|tool ?box|\btools?\b|good at|strength|kenntniss|kompeten|compéten|stack/i],
    ['education', /school|learn|educat|\bstud(?:y|ies)|training|ausbildung|formation/i],
    ['work', /experience|employ|\bwork(?!s\b)|\bjobs?\b|career|teaching|playing|berufs|worked/i],
    ['about', /^(?:a little )?about|\bme$|profile|summary/i],
];
const KNOWN = Object.entries(HEADS).map(([k, r]) => [k, new RegExp(`^(?:${r})(?:\\s*(?:&|and|und|y|et|\\/|,|\\+)\\s*[\\p{L} ,&]+)?$`, 'iu')]);
export function headOf(l, body, look) {
    const deco = /^\s*[*~#=_<>+]+\s*\p{L}.*[*~#=_<>+]+\s*$/u.test(l.text);
    let t = strip(l.text.replace(/^[\s*~#=_<>+]+|[\s*~#=_<>+]+$/g, '').replace(/\s*\([^)]*\)\s*$/, '')).replace(/\s+/g, ' ');
    if (/^(?:\S{1,2} ){3,}\S{1,2}$/.test(t) && t.match(/(?<!\S)\S(?!\S)/g)?.length > 3) t = t.replace(/ /g, ''); // E D U C AT I O N
    if (!t || t.length > 60 || t.split(/\s+/).length > 7 || /\d{3}/.test(t) || l.bullet) return null;
    const loud = deco || l.heading || l.bold || l.size > body * 1.08 || (t === t.toUpperCase() && /\p{L}{3}/u.test(t));
    for (const [k, r] of KNOWN) if (r.test(t)) return loud || l.alone || (l.para && !look?.[1] && /^\p{Lu}/u.test(t) && t.split(' ').length < 4) ? k : null;
    const k3 = look && !look[1] && l.para && Math.abs(l.size - body) < 0.3 && !/[\d.,;]/.test(t) && t.split(' ').length < 5;
    if ((!loud && !k3) || t.split(/\s+/).length > 6) return null;
    const alike = look && Math.abs(l.size - look[0]) < 0.3 && !!l.bold === !!look[1] && (l.text === l.text.toUpperCase()) === look[2];
    if (
        (deco ||
            l.heading ||
            (l.size > body * 1.12 && (!look || alike)) ||
            (alike && (l.size > body * 1.05 || look[2])) ||
            (l.para && !look?.[1] && !l.bold && k3) ||
            (!look && t === t.toUpperCase())) &&
        !JOB.test(t)
    )
        for (const [k, q] of LOOSE) if (q.test(t)) return k;
    if ((l.heading || l.size > body * 1.15 || l.bold) && /\b(?:i|we|my|me|i['’]ve|mein|mi)\b/i.test(t)) {
        if (/work|job|career|kitchen|employ/i.test(t)) return 'work';
        if (/learn|stud|school|train/i.test(t)) return 'education';
        if (/good at|can do|know|skill/i.test(t)) return 'skills';
        if (/speak|language/i.test(t)) return 'languages';
        if (/am|about/i.test(t)) return 'about';
    }
    return null;
}

export function understand(streams, hint = {}) {
    const lines = streams.flat(),
        sizes = {};
    for (const l of lines) sizes[Math.round(l.size * 2) / 2] = (sizes[Math.round(l.size * 2) / 2] || 0) + l.text.length;
    const body = +(Object.entries(sizes).sort((a, b) => b[1] - a[1])[0]?.[0] || 10),
        S = { top: [], work: [], education: [], skills: [], languages: [], certs: [], about: [], other: [] },
        unknown = [],
        left = [],
        heads = {};
    for (const st of streams) {
        let at = 'top',
            look = null;
        for (const l of st) {
            l.text = clean(l.text);
            if (!l.text) continue;
            if (BULLET.test(l.text) && !/^\s*[*~#=_<>+]+\s*\p{L}.*[*~#=_<>+]+\s*$/u.test(l.text) && l.text.replace(BULLET, '').length > 1) {
                l.bullet = true;
                l.text = l.text.replace(BULLET, '');
                if (l.segs) l.segs = l.segs.map((x, i) => (i ? x : x.replace(BULLET, ''))).filter(Boolean);
            }
            const h = headOf(l, body, look);
            if (h) {
                at = h;
                heads[h] ??= strip(l.text);
                if (h === 'other' && !/^(?:contact|kontakt|contacto|details|personal details|persönliche daten|links)\b/i.test(l.text)) left.push(strip(l.text));
                look = [l.size, l.bold, l.text === l.text.toUpperCase()];
                continue;
            }
            const run = l.text.match(/^([\p{L} &\/-]{3,34}):\s+(.+)$/u);
            if (run && !l.bullet) {
                const k = headOf({ text: run[1], bold: true, size: body, alone: true }, body);
                if (k && ['skills', 'languages', 'certs'].includes(k) && !(at === 'skills' && k === 'skills')) {
                    S[k].push({ ...l, text: run[2], segs: null, group: k === 'skills' ? '' : undefined });
                    continue;
                }
            }
            if (l.segs?.length > 1 && (!/:\s*$/.test(l.segs[0]) || /skill|lang|sprach|kennt/i.test(l.segs[0]))) {
                const k = headOf({ ...l, text: l.segs[0], bold: true }, body);
                if (k) {
                    at = k;
                    const rest = l.segs.slice(1);
                    S[at].push({ ...l, text: rest.join('  '), segs: rest });
                    continue;
                }
            } // "Experience" in the margin, beside the first job
            if (
                (l.heading === 1 ||
                    l.size > body * 1.25 ||
                    (look && !l.bullet && at !== 'education' && l.size > body * 1.05 && Math.abs(l.size - look[0]) < 0.3 && l.bold === look[1] && (l.text === l.text.toUpperCase()) === look[2])) &&
                at !== 'top' &&
                !span(l.text, true) &&
                l.text.split(' ').length < 6 &&
                at !== 'work'
            ) {
                unknown.push(l.text);
                at = 'other';
                continue;
            }
            S[at].push(l);
        }
    }
    return {
        from: hint.from,
        about: S.about.length > 0,
        aboutName: heads.about,
        work: entries(S.work, 'work', hint),
        education: entries(S.education, 'education', hint),
        skills: skills(S.skills, S),
        languages: tongues(S.languages),
        certs: papers(S.certs),
        odd: [...new Set(unknown)],
        left: [...new Set(left)],
    };
}
const pieces = (t) =>
    t.split(/\s*[,;|•·\t▪●]\s*|\s{3,}/).reduce((a, x) => {
        const l = a[a.length - 1];
        if (l && l.split('(').length > l.split(')').length) a[a.length - 1] = l + ', ' + x;
        else a.push(x);
        return a;
    }, []);
/** "Making" beside or above "Glazing, Slip casting" is the name of a group and no skill. @returns which lines, and how */
function groups(ls) {
    const lone = (t) => pieces(t).length === 1 && t.length < 35 && t.split(' ').length <= 4 && !/[.:]$/.test(t);
    const listed = (l) => l && !l.bullet && pieces(l.text).length > 1;
    const beside = ls.filter((l) => l.segs?.length === 2 && lone(l.segs[0]));
    const tables = ls.filter((l) => l.segs?.length > 1);
    // One column says a word, the other a list: once may be chance.
    const sure = beside.length > 1 && beside.length >= tables.length * 0.6 && beside.filter((l) => pieces(l.segs[1]).length > 1).length > 1;
    const above = ls.filter((l, i) => {
        const next = ls[i + 1];
        if (l.bullet || l.segs?.length > 1 || !lone(l.text) || !next || /[,;|·]$/.test(ls[i - 1]?.text ?? '')) return false;
        return listed(next) || (next.bullet && ls.some((x) => x.bullet));
    });
    const heads = above.filter((l) => above.length > 1 || l.bold);
    return new Map([...(sure ? beside.map((l) => [l, 'beside']) : []), ...heads.map((l) => [l, 'above'])]);
}
function skills(ls, S) {
    const out = [];
    let hang = null;
    const named = groups(ls);
    for (const l of ls) {
        if (named.get(l) === 'above') {
            hang = null;
            continue;
        }
        let t = named.get(l) === 'beside' ? `${l.segs[0]}: ${l.segs[1]}` : l.text,
            group = '';
        const m = t.match(/^([\p{L} &\/-]{3,34}):\s*(.*)$/u);
        if (m) {
            if (new RegExp(`^(?:${HEADS.languages})$`, 'iu').test(m[1])) {
                S.languages.push({ ...l, text: m[2], segs: null });
                continue;
            }
            group = m[1];
            t = m[2];
        } else if (hang && !l.bullet && !l.para) group = hang;
        hang = m ? group : null;
        const bits = (l.segs?.length > 1 && !m ? l.segs : [t])
            .flatMap(pieces)
            .flatMap((x) => (x.length > 45 ? x.split(/\s+(?:and|und|y)\s+/) : [x]))
            .map((x) =>
                strip(x)
                    .replace(/\.$/, '')
                    .replace(/^(?:and|und|y)\s+/i, ''),
            );
        for (const b of bits) {
            if (b.length < 2 || b.length > 60 || b.split(' ').length > 7) continue;
            if (!out.some((o) => o.name.toLowerCase() === b.toLowerCase())) out.push({ name: b, group });
        }
    }
    return out.slice(0, SKILLS + 1); // one more, so it can be said that there were more
}
function tongues(ls) {
    const out = [],
        text = ls.map((l) => (l.segs?.length > 1 ? l.segs.join(' ; ') : l.text)).join(' ; ');
    for (const bit of text.split(/\s*[;,•|·]\s*(?![^(]*\))/)) {
        if (!bit) continue;
        const low = bit.toLowerCase(),
            hits = TONGUES.filter((t) => new RegExp(`${EDGE}${t}${END}`, 'iu').test(low))
                .sort((a, b) => b.length - a.length)
                .filter((t, i, a) => !a.slice(0, i).some((b) => b.includes(t))),
            hit = hits[0];
        if (hits.length > 1) {
            for (const t of hits.sort((a, b) => low.indexOf(a) - low.indexOf(b)))
                if (!out.some((o) => o.title.toLowerCase() === t)) out.push({ title: t.replace(/^./, (c) => c.toUpperCase()), level: null, guess: '' });
            continue;
        }
        if (!hit) {
            const last = out[out.length - 1];
            if (last && !last.level && levelOf(bit).level) Object.assign(last, levelOf(bit));
            continue;
        }
        if (out.some((o) => o.title.toLowerCase() === hit)) continue;
        const i = low.indexOf(hit);
        out.push({ title: bit.slice(i, i + hit.length).replace(/^./, (c) => c.toUpperCase()), ...levelOf(bit.replace(new RegExp(hit, 'i'), '')) });
    }
    return out;
}
function papers(ls) {
    const out = [];
    for (const l of ls) {
        if (/^\p{Lu}\p{L}+(?: \p{L}+)?,\s*(?:den\s+)?\d{1,2}\.\s*[\p{L}\d]+\.?\s*\d{4}$/u.test(l.text)) break;
        const s = span(l.text, true),
            t = strip(s ? l.text.replace(s.was, ' ').replace(/\(\s*\)/, '') : l.text),
            last = out[out.length - 1],
            when = s ? s.from || s.to : null;
        if (/^(?:check it:?\s*)?(?:https?:\/\/)?[\w-]+(?:\.[\w-]+)+(?:\/\S*)?$/i.test(t) || /^[A-Z0-9]{4}-[A-Z0-9]{4}$/.test(t)) {
            if (last && t.includes('/')) last.url = t.replace(/^check it:?\s*/i, '');
            continue;
        }
        if (!t) {
            if (last && s && !last.from) last.from = when;
            continue;
        }
        if (t.length > 130) continue;
        const bits = (l.segs?.length > 1 ? l.segs.map((x) => strip(s ? x.replace(s.was, '') : x)) : t.split(/\s+[|·•—–]\s+|\s+-\s+|,\s+/)).map(strip).filter(Boolean);
        if (last && !last.org && !last.from && !l.bullet && !l.para && (s || (last.bold && !l.bold))) {
            last.org = bits.join(', ');
            last.from = when;
            continue;
        }
        out.push({ title: bits[0], org: bits.slice(1).join(', '), from: when, bold: l.bold });
    }
    return out.map(({ bold, ...x }) => x);
}
