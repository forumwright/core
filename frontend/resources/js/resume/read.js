// Which kind of file it is, by what's in it and not by its name, and what a profile can hold of it.
import { ENTRIES, LARGEST, LINE, LINES, PAGES, SKILLS } from './limits.js';
import { linkedin } from './linkedin.js';
import { pdfLines } from './pdf.js';
import { understand } from './understand.js';
import { word } from './word.js';
import { unzip } from './zip.js';

const WORD = /^word\/(?:document|styles|header\d*)\.xml$/;
const LINKEDIN = /(?:^|\/)(?:Profile|Positions|Education|Skills|Languages|Certifications)\.csv$/i;

/** @returns what was found, or {why}: big, broken, old-word, kind, picture, locked, nothing */
export async function read(bytes, pdfjs) {
    if (bytes.length > LARGEST) return { why: 'big' };
    const starts = String.fromCharCode(...bytes.subarray(0, 1024));
    try {
        if (starts.includes('%PDF-')) return await readPdf(bytes, await pdfjs());
        if (starts.startsWith('PK\x03\x04')) return await readZip(bytes);
    } catch (e) {
        if (e?.message === 'big') return { why: 'big' };
        return { why: e?.name === 'PasswordException' ? 'locked' : 'broken' };
    }
    return { why: starts.startsWith('\xd0\xcf\x11\xe0') ? 'old-word' : 'kind' };
}

/** No line of a resume is longer than this, and patterns look at every one of them. */
const short = (lines) => lines.slice(0, LINES).map((l) => ({ ...l, text: l.text.slice(0, LINE), segs: l.segs?.slice(0, 20).map((s) => s.slice(0, LINE)) }));

/** Words somebody pasted: a line is a line, and a tab or a wide gap is one, too. */
export function readText(text) {
    const lines = text.slice(0, 200_000).split(/\r?\n/).slice(0, LINES);
    let empty = false;
    const found = tidy(understand([short(lines.flatMap((line) => {
        const segs = line.split(/\t|\s{4,}/).map((s) => s.trim()).filter(Boolean);
        const para = empty;
        empty = !segs.length;
        return segs.length ? [{ text: segs.join('  '), segs, size: 10, bold: false, para: para || undefined }] : [];
    }))]));
    return { ...found, words: said(lines) };
}

/** The words themselves, for when what was found isn't enough. They stay on the page (page.js). */
const said = (lines) => lines.join('\n').replace(hidden, '').slice(0, 60_000);

async function readPdf(bytes, lib) {
    const doc = await lib.getDocument({
        data: bytes, verbosity: 0, disableFontFace: true, useSystemFonts: false, fontExtraProperties: true, enableXfa: false, stopAtErrors: false,
        maxImageSize: 1, // no picture is ever unpacked
        disableAutoFetch: true, disableStream: true, disableRange: true, useWorkerFetch: false, // nothing is ever fetched
    }).promise;
    const streams = (await pdfLines(doc)).map(short);
    const text = streams.flat().map((l) => l.text).join('\n');
    const from = /linkedin\.com\/in\//i.test(text) && /top skills|page 1 of/i.test(text) ? 'linkedin-pdf' : 'pdf';
    if (text.replace(/\s/g, '').length < 60) return { why: 'picture' };
    return { ...tidy(understand(streams, { from })), more: doc.numPages > PAGES, words: said([text]) };
}

async function readZip(bytes) {
    const files = await unzip(bytes, (name) => WORD.test(name) || LINKEDIN.test(name));
    if (files['word/document.xml']) {
        const streams = word(files).map(short);
        const words = said(streams.flat().map((l) => l.text));
        return { ...tidy(understand(streams, { from: 'word' })), words };
    }
    return Object.keys(files).length ? tidy(linkedin(files)) : { why: 'kind' };
}

/** What nobody sees in a text but which can turn it around or hide something in it, and what a field can hold. */
const hidden = /[\u0000-\u0008\u000b-\u001f\u007f-\u009f\u00ad\u061c\u180e\u200b\u200e\u200f\u202a-\u202e\u2060-\u2069\ufeff\ufff9-\ufffb]|[\u{e0000}-\u{e0fff}]/gu;
const words = (text, most) => String(text ?? '').replace(hidden, '').replace(/\s+/g, ' ').trim().slice(0, most).trim();
const story = (text, most) => String(text ?? '').replace(hidden, '').replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim().slice(0, most).trim();
const web = (url) => (/^https?:\/\/[^\s"'<>\\]+$/i.test(url ?? '') && URL.canParse(url) ? url.slice(0, 500) : '');

function tidy(r) {
    const dated = (list) => list.slice(0, ENTRIES).map((e) => ({
        title: words(e.title, 120), org: words(e.org, 120), place: words(e.place, 80), from: e.from ?? null, to: e.to, text: story(e.text, 2000), check: e.check ?? null,
    })).filter((e) => e.title || e.org);
    const out = {
        from: r.from,
        work: dated(r.work),
        education: dated(r.education),
        skills: r.skills.slice(0, SKILLS).map((s) => words(s.name, 60)).filter(Boolean),
        languages: r.languages.slice(0, ENTRIES).map((l) => ({ title: words(l.title, 60), level: l.level, guess: words((l.guess ?? '').replace(/[()]/g, ' '), 60) })),
        certs: r.certs.slice(0, ENTRIES).map((c) => ({ title: words(c.title, 120), org: words(c.org, 120), from: c.from ?? null, url: web(c.url) })).filter((c) => c.title),
        left: [...new Set([...(r.left ?? []), ...(r.odd ?? []), ...(r.about ? [r.aboutName || 'Summary'] : [])].map((t) => words(t, 60)).filter(Boolean))].slice(0, 12),
    };
    out.cut = r.skills.length > SKILLS || [r.work, r.education, r.languages, r.certs].some((list) => list.length > ENTRIES);
    return ['work', 'education', 'skills', 'languages', 'certs'].some((k) => out[k].length) ? out : { why: 'nothing' };
}
