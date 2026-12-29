// The archive LinkedIn gives its members: tables, so there's nothing to guess.
import { dateOf } from './dates.js';
import { levelOf } from './words.js';

const ROWS = 500;

/** @returns {Record<string, string>[]} each row, by the names in the first one */
function table(text = '') {
    const rows = [[]];
    let cell = '';
    let quoted = false;
    const next = () => {
        rows.at(-1).push(cell.trim());
        cell = '';
    };
    for (const [c] of text.replace(/^\ufeff/, '').matchAll(/""|[\s\S]/g)) {
        if (rows.length > ROWS + 1) break;
        if (c === '""') cell += quoted ? '"' : '';
        else if (c === '"') quoted = !quoted;
        else if (quoted || !/[,\n]/.test(c)) cell += c;
        else {
            next();
            if (c === '\n') rows.push([]);
        }
    }
    next();
    const [names = [], ...rest] = rows.filter((r) => r.length > 1 || r[0]);
    return rest.map((r) => Object.fromEntries(names.map((name, i) => [name, r[i] ?? ''])));
}

export function linkedin(files) {
    const rows = (name) => table(files[Object.keys(files).find((f) => f.split('/').pop().toLowerCase() === name)]);
    const date = (said) => dateOf(said)?.at ?? null;
    return {
        from: 'linkedin',
        about: !!rows('profile.csv')[0]?.Summary,
        work: rows('positions.csv').map((x) => ({
            title: x.Title, org: x['Company Name'], place: x.Location, from: date(x['Started On']), to: x['Finished On'] ? date(x['Finished On']) : null, text: x.Description,
        })),
        education: rows('education.csv').map((x) => ({
            title: x['Degree Name'], org: x['School Name'], from: date(x['Start Date']), to: date(x['End Date']) ?? undefined, text: x.Notes,
        })),
        skills: rows('skills.csv').map((x) => ({ name: x.Name })),
        languages: rows('languages.csv').map((x) => ({ title: x.Name, ...levelOf(x.Proficiency) })),
        certs: rows('certifications.csv').map((x) => ({ title: x.Name, org: x.Authority, from: date(x['Started On']), url: x.Url })),
    };
}
