// Dates the way people write them on resumes.
const MONTHS = [
    'jan(?:uary|uar|vier)?|ene(?:ro)?|jänner',
    'feb(?:ruary|ruar|rero)?|fév(?:rier)?|fevr?',
    'mar(?:ch|zo|s)?|märz?|mrz',
    'apr(?:il)?|abr(?:il)?|avr(?:il)?',
    'may|mai|mayo',
    'june?|juni|junio|juin',
    'july?|juli|julio|juil(?:let)?',
    'aug(?:ust)?|ago(?:sto)?|août',
    'sept?(?:ember|iembre|embre)?|set(?:iembre)?',
    'oct(?:ober|ubre|obre)?|okt(?:ober)?',
    'nov(?:ember|iembre|embre)?',
    'dec(?:ember)?|dez(?:ember)?|dic(?:iembre)?|déc(?:embre)?',
];
export const MM = `(?:${MONTHS.join('|')})`,
    SEASON = '(?:spring|summers?|fall|autumn|winter|frühjahr|sommer|herbst|primavera|verano|otoño|invierno|printemps|été|automne|hiver)',
    DATE = `(?:(?:\\d{1,2}\\.?\\s+)?(?:${MM})\\.?,?\\s+(?:\\d{1,2},\\s*)?(?:de\\s+)?(?:19|20)\\d{2}|(?:${MM})\\.?\\s*['’]\\d{2}|(?:\\d{1,2}\\.)?(?:0?[1-9]|1[0-2])\\s?[\\/.]\\s?(?:19|20)\\d{2}|(?:19|20)\\d{2}[-/](?:0[1-9]|1[0-2])(?!\\d)|(?:${SEASON})\\s+(?:de\\s+)?(?:19|20)\\d{2}|(?:19|20)\\d{2})`;
const NOW = "(?:date|present|now|current(?:ly)?|today|ongoing|heute|jetzt|laufend|(?:la\\s+)?actual(?:idad|mente)?|presente|hoy|aujourd['’]hui|présent|en cours)";
const DASH = '\\s*(?:[-–—‒]|\\bto\\b|\\buntil\\b|\\bthrough\\b|\\bbis\\b|\\bhasta\\b|\\ba\\b|(?<!\\p{L})à(?!\\p{L})|\\bau\\b|\\band\\b)\\s*(?:la\\s+)?';
export const EDGE = '(?<![\\p{L}\\d])';
export const END = '(?![\\p{L}\\d])';
const RANGE = new RegExp(`${EDGE}(${DATE})${DASH}(${DATE}|${NOW}|\\d{2})${END}`, 'iu'),
    SINCE = new RegExp(`${EDGE}(?:since|seit|desde|depuis|from|ab|von)\\s+(${DATE})${END}`, 'iu'),
    ONE = new RegExp(`${EDGE}(?:expected\\s+)?(${DATE})${END}`, 'iu');
/** "Present", "heute" … */
export const isNow = (said) => new RegExp(`^${NOW}$`, 'iu').test((said ?? '').trim());

export function dateOf(s) {
    if (!s) return null;
    s = String(s).trim();
    let m;
    const y = s.match(/(19|20)\d{2}/),
        short = s.match(/['’](\d{2})$/),
        year = y ? y[0] : short ? (+short[1] > 50 ? '19' : '20') + short[1] : null;
    if (!year) return null;
    for (let i = 0; i < 12; i++) if (new RegExp(`${EDGE}(?:${MONTHS[i]})${END}`, 'iu').test(s)) return { at: `${year}-${String(i + 1).padStart(2, '0')}` };
    if ((m = s.match(/(?:\d{1,2}\.)?(\d{1,2})\s?[\/.]\s?(?:19|20)\d{2}/)) && +m[1] >= 1 && +m[1] <= 12) return { at: `${year}-${m[1].padStart(2, '0')}` };
    if ((m = s.match(/(\d{4})[-/](\d{2})(?!\d)/))) return { at: m[1] + '-' + m[2] };
    return { at: year };
}
/** A stretch of time in a line: {from, to (null: until today, undefined: not said), was: the words it stood in} */
const HALF = new RegExp(`${EDGE}(${MM})\\.?${DASH}(${DATE})${END}`, 'iu');
export function span(t, single) {
    let m = t.match(RANGE);
    if (!m && (m = t.match(HALF))) {
        const b = dateOf(m[2]).at,
            a = dateOf(m[1] + ' ' + b.slice(0, 4));
        return { from: a.at, to: b, was: m[0], i: m.index };
    }
    if (m) {
        const now = isNow(m[2]),
            a = dateOf(m[1]).at;
        return { from: a, to: now ? null : /^\d{2}$/.test(m[2]) ? a.slice(0, 2) + m[2] : dateOf(m[2]).at, was: m[0], i: m.index };
    }
    if ((m = t.match(SINCE))) return { from: dateOf(m[1]).at, to: null, was: m[0], i: m.index };
    if (single && (m = t.match(ONE))) return { from: null, to: dateOf(m[1]).at, was: m[0], i: m.index, one: true };
    return null;
}
