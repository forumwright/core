// Jobs and schools. The one thing nearly every one of them has is a line with its dates: what's around that line says the rest.
import { dateOf, isNow, span } from './dates.js';
import { joinUp, strip } from './lines.js';
import { DEGREE, JOB, ORG, SCHOOL } from './words.js';

const ABBREVIATION = /\b(?:inc|co|ltd|corp|e\.v|s\.a|s\.l|st|jr|sr)\.$/i;
/** Short, no full stop, no point of a list: the title of a job, a company, a place. */
const isHead = (l) => !l.bullet && l.text.length < 95 && l.text.split(' ').length <= 13 && (!/[.!?;:]$/.test(l.text) || ABBREVIATION.test(l.text)) && !/^\p{Ll}/u.test(l.text) && !(/\p{Ll}{4,}\.\s+\p{Lu}/u.test(l.text) && l.text.split(' ').length > 8);

const STATE = '(?:A[KLRZ]|C[AOT]|D[CE]|FL|GA|HI|I[ADLN]|K[SY]|LA|M[ADEINOST]|N[CDEHJMVY]|O[HKR]|PA|RI|S[CD]|T[NX]|UT|V[AT]|W[AIVY])';
/** "Austin, TX", "Juniper Bay FL", "10115 Berlin", "Remote": certainly a place. "Bad Quellenrode, Hessen" only may be one. */
const PLACE = new RegExp(`^(?:[Rr]emote|[Hh]ybrid|\\p{Lu}[\\p{L}.'’\\- ]+(?:,\\s*[A-Z]{2}| ${STATE})(?:\\s+\\d{5})?|\\d{5}\\s+\\p{Lu}\\p{L}+)$`, 'u');
const MAYBE_PLACE = /^\p{Lu}[\p{L}.'’\- ]+(?:,\s*\p{Lu}[\p{L}. ]+){0,2}$/u;
const NOT_A_JOB = /^(?:career break|elternzeit|parental leave|maternity leave|sabbatical|congé parental)/i;
const HOW_LONG = /\([^)]*\d+\s*(?:years?|months?|yrs?|mos?|jahre?|monate?|años?|mes(?:es)?|ans|mois)[^)]*\)/giu;
/** Somebody working for themselves has no company, whatever stands above. */
const ON_THEIR_OWN = /(?<!\p{L})(?:freelanc\w*|self-? ?employed|independent|indépendante?|freiberuflich\w*|selbst?ständig\w*|autónom[oa])(?!\p{L})/iu;
/** "slowclay.example" is who they work for. "Node.js" isn't. */
const ADDRESS = /^(?:[a-z\d-]+\.)+(?!js$|ts$)[a-z]{2,12}$/;
const BESIDE_A_DATE = /^(?:expected|graduated|ongoing|voraussichtlich|class of|issued|finished|completed|abgeschlossen|de|du|from|von)$/i;

/** 1: sounds like a job (or a degree), -1: like a company (or a school), 0: like both or neither. */
const leaning = (text, { kind, job, company }) => (kind === 'work' && SURELY_A_JOB.test(text) ? 1 : Number(job.test(text)) - Number(company.test(text)));
/** "Press Room Manager" has a company's word in it, and is none. */
const SURELY_A_JOB = /(?:manager|operator|assistant|engineer|developer|designer|technician|director|supervisor|coordinator|specialist|analyst|clerk|teacher|driver|nurse)$/i;

/** @returns [{title, org, place, from, to, text, check}]; check says what isn't sure */
export function entries(lines, kind, hint) {
    const filled = labeled(lines);
    if (filled.length) return filled;
    const words = kind === 'work' ? { kind, job: JOB, company: ORG } : { kind, job: DEGREE, company: SCHOOL };
    const dated = datedLines(lines, words);
    if (!dated.length) return undated(lines, words);
    const maybePlace = (l) => ((l.segs?.length ?? 1) < 2 && PLACE.test(l.text)) || (MAYBE_PLACE.test(l.text) && l.text.includes(',') && !JOB.test(l.text) && !words.job.test(l.text) && !words.company.test(l.text) && !l.bold);
    // How many lines stand above the first date is how this resume does it.
    let above = 0;
    while (above < 3 && dated[0].at - above > 0 && isHead(lines[dated[0].at - above - 1]) && isUnder(lines[dated[0].at - above - 1], dated[0].line)) above++;
    let last = -1;
    const heads = dated.map((date, n) => {
        const head = headAround(lines, date, { above, after: last, next: dated[n + 1]?.at ?? lines.length, isLast: n === dated.length - 1, isFirst: n === 0, maybePlace, words });
        last = head.end;
        return head;
    });
    return named(heads, lines, words, hint).filter((e) => (e.title || e.org) && !NOT_A_JOB.test(e.title));
}

/** The same column, or centered under one another. Word files don't say where lines are. */
function isUnder(l, date) {
    if (l.x === undefined || date.x === undefined) return true;
    return (date.starts ?? [date.x]).some((x) => Math.abs(x - l.x) < 5) || Math.abs((l.x + l.x1) / 2 - (date.x + date.x1) / 2) < 6;
}

function datedLines(lines, { kind, job, company }) {
    const find = (single) => lines.flatMap((line, at) => {
        const when = line.bullet ? null : span(line.text, single);
        if (!when) return [];
        const rest = strip(line.text.replace(when.was, ' \u0001 ').replace(/\u0001\s*\([^)]*(?:year|month|yr|mo|jahr|monat|año|mes)[^)]*\)/iu, '\u0001'));
        const sentence = when.one && line.text.endsWith('.') && line.text.length > 60;
        const inside = line.text.slice(0, when.i).trim() && line.text.slice(when.i + when.was.length).trim();
        return rest.length > 110 || sentence || (inside && line.text.length > 90) ? [] : [{ at, line, when }];
    });
    if (kind !== 'work') return find(true);
    const spans = find(false);
    if (!spans.length) return find(true);
    // Between jobs with a start and an end, "Camp Counselor, Summer 2018" is one as well.
    const known = new Set(spans.map((s) => s.at));
    const single = lines.flatMap((line, at) => {
        if (line.bullet || known.has(at) || line.text.length >= 80 || /[.!?]\s/.test(line.text) || !(job.test(line.text) || company.test(line.text))) return [];
        const when = span(line.text, true);
        return when?.one && (when.i + when.was.length >= line.text.length - 2 || when.i < 2) ? [{ at, line, when: { ...when, from: when.to } }] : [];
    });
    return [...spans, ...single].sort((a, b) => a.at - b.at);
}

/** The lines around a date that name the job, the company and the place. */
function headAround(lines, { at, line, when }, { above, after, next, isLast, isFirst, maybePlace, words }) {
    const own = (line.segs?.length > 1 ? line.segs : [line.text]).flatMap((s) => strip(s.replace(when.was, ' | ').replace(HOW_LONG, '')).split(/\s\|\s/)).map(strip).filter((s) => s && !BESIDE_A_DATE.test(s));
    let rest = '';
    own.forEach((s, i) => { // "Second violin, Lowland Players. About thirty concerts a year": what's after the full stop is what they did
        const m = s.match(/^(.{8,}?[^\s.]{3,})\.\s+(\p{Lu}.*)$/u);
        if (m && !ABBREVIATION.test(`${m[1]}.`) && !/\b(?:St|Dr|Mr|Ms|Mrs|No)$/.test(m[1])) [, own[i], rest] = m;
    });
    const parts = own.length ? [{ segs: own, text: own.join('  ') }] : [];
    let place = '';
    let up = 0;
    while (up < above && at - up - 1 > after && parts.length < 3) {
        const l = lines[at - up - 1];
        if (!isHead(l) || !isUnder(l, line)) break;
        if (parts.length && maybePlace(l) && !place && at - up - 2 >= 0 && up + 1 < above) place = l.text;
        else parts.unshift({ text: l.text, segs: l.segs });
        up++;
    }
    const names = () => parts.reduce((n, p) => n + (p.segs?.length > 1 ? p.segs.filter((s) => !PLACE.test(s)).length : p.text.split(SEPARATOR).length), 0);
    const sameCompany = !isFirst && above > 0 && up < above; // one more job there: the company isn't said again
    let end = at;
    for (let i = at + 1; i < next && i <= at + 3; i++) {
        const l = lines[i];
        const asPlace = maybePlace(l) && !place;
        if (!isHead(l) || !isUnder(l, line) || (l.bold === false && line.bold && names() >= 2 && !maybePlace(l))) break;
        if (!isLast && i >= next - above && !asPlace) break; // it belongs to the next one
        const enough = names() >= 2;
        if (enough || (sameCompany && (maybePlace(l) || !(words.job.test(l.text) || words.company.test(l.text))))) {
            if (!asPlace) break;
            place = l.text;
            end = i;
            if (enough) continue;
            break;
        }
        parts.push({ text: l.text, segs: l.segs });
        end = i;
    }
    const several = parts.filter((p) => !PLACE.test(p.text)).length > 1;
    const bits = parts.flatMap((p, line) => cutUp(p).map((b) => ({ ...b, line })));
    function cutUp(p) {
        const cut = split(p, words);
        if (!several || p.segs?.length > 1 || cut.length < 2 || /\s[|·•—–]\s|\s-\s|\sat\s|\sbei\s/.test(p.text)) return cut;
        // Over two lines, a comma in the job's line belongs to the job, and one in the company's comes before the place.
        if (words.job.test(p.text) && !words.company.test(p.text) && !cut.some((c) => (c.place && PLACE.test(c.text)) || ADDRESS.test(c.text))) return [{ text: p.text }];
        return cut.length === 2 && !cut[1].place && !ADDRESS.test(cut[1].text) ? [cut[0], { text: cut[1].text, place: true }] : cut;
    }
    if (place) bits.push({ text: place, place: true });
    const isPlace = (b) => b.place || PLACE.test(b.text);
    const said = bits.filter((b) => !isPlace(b));
    // Company, and under it the job: only then more jobs can follow that don't say it again.
    const onTop = said.length > 1 && said[0].line === 0 && said[1].line > 0;
    return { start: at - up, end, when, rest, names: said.map((b) => b.text), place: bits.find(isPlace)?.text ?? '', onTop, again: sameCompany };
}

/** Which comes first, the job or the company? The clear ones decide for the unclear ones. */
function named(heads, lines, words, hint) {
    const jobFirst = heads.reduce((n, { names: [a, b] }) => n + (b === undefined ? 0 : Math.sign(leaning(a, words) - leaning(b, words))), hint.from === 'linkedin-pdf' ? -9 : 0) >= 0;
    // The company several jobs have in common, while they really stand under it. A job that only says no company has none: to put
    // somebody at the wrong one is worse than an empty field that asks to be looked at.
    let over = null;
    const under = (head) => over && !ON_THEIR_OWN.test(head.names[0]) && (over.years ? within(head.when, over.years) : hint.from === 'linkedin-pdf' || head.again);
    const done = heads.map((head, n) => {
        let [title, org, ward] = ['', '', false];
        const [a, b, more = ''] = head.names;
        if (b !== undefined) {
            const lean = leaning(a, words) - leaning(b, words);
            [title, org] = lean < 0 || (lean === 0 && !jobFirst) ? [b, a] : [a, b];
            if (words.kind === 'work' && over?.years && title === a && within(head.when, over.years)) {
                // "Staff Nurse, Cardiac Step-Down" under a hospital with its own years: that's the ward. If it could be a company, too, they look.
                over.used = true;
                if (ORG.test(org)) ward = true;
                else [title, org] = [`${title}, ${org}`, over.org];
            } else over = hint.from === 'linkedin-pdf' || (head.onTop && org === a) ? { org } : null;
        } else if (a !== undefined) {
            if (leaning(a, words) < 0) [org, over] = [a, { org: a, years: head.when, at: n }];
            else if (words.kind === 'work' && under(head)) {
                [title, org] = [a, over.org];
                over.used = true;
            } else [title, over] = [a, null];
        }
        if (over) over.used ??= false;
        const top = over;
        org = org.replace(/\s*[,|]$/, '');
        ward ||= ON_THEIR_OWN.test(title) && !!org && !ORG.test(org); // "Freelance translator, Lisbon": a town, or a company?
        const text = [head.rest, joinUp(lines.slice(head.end + 1, heads[n + 1]?.start ?? lines.length))].filter(Boolean).join(' ');
        const unsure = words.kind === 'work' && !JOB.test(title) && !ORG.test(org);
        return { title, org, place: head.place || (more.length < 40 ? more : ''), from: head.when.from, to: head.when.to, text, check: !title ? 'title' : !org || ward ? 'org' : unsure ? 'both' : null, top, n };
    });
    // A company with its own years, and its jobs below: that line has said what it had to.
    return done.filter(({ title, top, n }) => title || !top?.used || top.at !== n).map(({ top, n, ...entry }) => entry);
}

/** Whether these years lie in those. */
const within = (one, all) => {
    const [from, to, first, last] = [one.from, one.to, all.from, all.to].map((d) => (d === null ? '9999' : d?.slice(0, 4)));
    return !!from && !!first && from >= first && (to ?? from) <= (last ?? '9999');
};

const SEPARATOR = /\s+[|·•—–@]\s+|\s+-\s+/;
const COMMA = /,\s+(?!\p{Lu}[\p{L}.]+\s(?:&|and|und)\s\p{Lu})/u; // not the one in "Hask, Doyle & Partners"

/** "Line cook, Bistro Nord, Austin" is three things. @returns [{text, place}] */
function split({ text, segs }, words) {
    const bits = (segs?.length > 1 ? segs : [text]).flatMap((s) => s.split(/\s+[|·•—–]\s+|\s{3,}|\s+-\s+/)).map(strip).filter(Boolean);
    return bits.flatMap((bit) => (bits.length > 1 && words.job.test(bit) && !words.company.test(bit) ? [{ text: bit }] : commas(bit, words)));
}

function commas(text, words) {
    const { kind, job, company } = words;
    const whole = [{ text }];
    const [first] = text.split(',');
    if (PLACE.test(text) && !company.test(first) && !job.test(first)) return whole;
    const at = text.match(/^(.+?)\s+(?:at(?: the)?|bei|@|chez|for)\s+(\p{Lu}.+)$/u);
    if (at) return [at[1], at[2]].flatMap((side) => split({ text: side }, words)).map((b) => ({ text: b.text }));
    const parts = text.split(COMMA);
    while (parts.length > 2 && /^\p{Ll}/u.test(parts.at(-1)) && parts.at(-1).split(' ').length > 3) parts.pop();
    if (parts.length > 1 && /^(?:inc|llc|ltd|co|gmbh)\b/i.test(parts[1])) parts.splice(0, 2, `${parts[0]}, ${parts[1]}`);
    if (parts.length < 2) return [{ text: parts[0] === undefined || text.split(COMMA).length < 2 ? text : parts[0] }];
    if (kind === 'education' && job.test(parts[0]) && !company.test(text)) return whole;
    if (parts.length === 2) {
        const lower = kind === 'work' && job.test(parts[0]) && !company.test(parts[1]) && parts[1].split(' ').length <= 2 && !/^\p{Lu}/u.test(parts[1]) && !ADDRESS.test(parts[1]);
        return lower ? whole : [{ text: parts[0] }, { text: parts[1], place: company.test(parts[0]) && !job.test(parts[1]) }];
    }
    if (/^[A-Z]{2}$/.test(parts.at(-1))) parts.splice(-2, 2, `${parts.at(-2)}, ${parts.at(-1)}`);
    if (parts.length === 2) return [{ text: parts[0] }, { text: parts[1], place: true }];
    const i = Math.max(1, parts.findIndex((p) => company.test(p)));
    const [title, org, place] = [parts.slice(0, i).join(', '), parts[i], parts.slice(i + 1).join(', ')];
    return [{ text: title }, { text: org }, ...(place ? [{ text: place, place: true }] : [])];
}

/** No dates at all: a school or a job is still worth showing, marked. */
function undated(lines, words) {
    const out = [];
    const { job, company } = words;
    for (let i = 0; i < lines.length; i++) {
        const l = lines[i];
        if (!(job.test(l.text) || company.test(l.text)) || (!isHead(l) && !(job.test(l.text) && company.test(l.text)))) continue;
        const bits = split(l, words);
        const next = lines[i + 1];
        if (bits.filter((b) => !b.place).length < 2 && next && isHead(next) && (job.test(next.text) || company.test(next.text)) && leaning(next.text, words) !== leaning(l.text, words)) {
            bits.push(...split(next, words));
            i++;
        }
        const names = bits.filter((b) => !b.place).map((b) => b.text);
        if (!names.length) continue;
        let [title, org = ''] = names;
        if (org ? leaning(title, words) < leaning(org, words) : leaning(title, words) < 0) [title, org] = [org, title];
        out.push({ title, org, place: bits.find((b) => b.place)?.text ?? '', from: null, to: undefined, text: '', check: 'dates' });
    }
    return out;
}

const LABELS = [
    ['org', /^(?:employer|company|organi[sz]ation|school|college|institution|arbeitgeber|firma|schule|empresa|centro|employeur|établissement)$/i],
    ['title', /^(?:position|job title|title|role|post|course|qualification|degree|stelle|tätigkeit|abschluss|puesto|cargo|título|poste|diplôme)$/i],
    ['from', /^(?:from|start(?: date)?|von|beginn|desde|de|début)$/i],
    ['to', /^(?:to|until|end(?: date)?|bis|ende|hasta|à|fin)$/i],
    ['text', /^(?:duties|responsibilities|description|tasks|details|aufgaben|funciones|missions)$/i],
];

/** A form: "Employer: …", "Position: …", "From: …", "To: …", over and over. */
function labeled(lines) {
    const forms = [];
    let waiting = null; // a label whose answer stands in the next line
    for (const l of lines) {
        const [label, ...said] = l.segs?.length > 1 ? l.segs : l.text.split(/:\s+/);
        const field = LABELS.find(([, words]) => words.test(strip(label ?? '')))?.[0];
        const value = field ? strip(said.join(' ')) : l.text;
        if (!field && !waiting) continue;
        const current = field ?? waiting;
        if (field && (!forms.length || (forms.at(-1)[field] !== undefined && field !== 'text'))) forms.push({});
        forms.at(-1)[current] = value;
        waiting = value ? null : current;
    }
    return forms.filter((f) => f.org && f.title).map((f) => {
        const [org, ...place] = f.org.split(/,\s+/);
        return { title: f.title, org, place: place.join(', '), from: dateOf(f.from)?.at ?? null, to: isNow(f.to) ? null : dateOf(f.to)?.at, text: f.text ?? '', check: null };
    });
}
