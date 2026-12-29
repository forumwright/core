// A community's own picture for shared links: its icon, name, tagline and address on its color, 1200 by 630. Drawn here and not on the
// server, because every browser can set every kind of writing, and PHP can't. A change to what it looks like needs a new
// DRAWN_VERSION in Settings\ShareImage, so that sites get the new one.
const W = 1200, H = 630, EDGE = 72, NAVY = '#0f141c', FONT = "'Instrument Sans', system-ui, -apple-system, 'Segoe UI', Roboto, 'Noto Sans', sans-serif";

const parts = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
const mix = (a, b, share) => '#' + parts(a).map((v, i) => Math.round(v * share + parts(b)[i] * (1 - share)).toString(16).padStart(2, '0')).join('');
const light = (rgb) => rgb.map((v) => (v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4).reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
const split = (text, by) => [...new Intl.Segmenter(undefined, { granularity: by }).segment(text)].map((s) => s.segment);

export async function draw({ name, line, host, accent, icon }) {
    const canvas = Object.assign(document.createElement('canvas'), { width: W, height: H });
    const c = canvas.getContext('2d', { willReadFrequently: true });
    const rtl = /^[^\p{L}]*[\p{Script=Arabic}\p{Script=Hebrew}\p{Script=Syriac}\p{Script=Thaana}]/u.test(name);
    const from = (x) => (rtl ? W - x : x);
    const font = (size) => { c.font = `600 ${size}px ${FONT}`; };
    const width = (text) => c.measureText(text).width;
    await document.fonts.load("600 50px 'Instrument Sans'", name + line + host);

    // White words need 4.5 to 1 wherever they stand: a pale color gets darker until they have it.
    for (let strength = 1; strength > 0.15; strength -= 0.05) {
        c.fillStyle = NAVY;
        c.fillRect(0, 0, W, H);
        for (const [x, y, r, color] of [[from(0), 0, 780, mix(accent, NAVY, 0.9 * strength)], [from(W), 0, 520, mix(accent, '#7c2d6b', 0.35 * strength)], [from(560), H + 120, 560, mix(accent, NAVY, 0.35 * strength)]]) {
            const glow = c.createRadialGradient(x, y, 0, x, y, r);
            glow.addColorStop(0, color);
            glow.addColorStop(1, color + '00');
            c.fillStyle = glow;
            c.fillRect(0, 0, W, H);
        }
        const { data } = c.getImageData(0, 215, W, H - 215);
        let palest = 0;
        for (let i = 0; i < data.length; i += 404) palest = Math.max(palest, light([data[i], data[i + 1], data[i + 2]]));
        if (1.05 / (palest + 0.05) >= 4.6) break;
    }

    const wrap = (text, max) => {
        const lines = [''];
        for (const word of split(text, 'word')) {
            if (lines.at(-1) && width(lines.at(-1) + word) > max) lines.push('');
            lines[lines.length - 1] += word;
        }
        return lines.map((l) => l.trim()).filter(Boolean);
    };
    const cut = (text, max) => {
        const letters = split(text, 'grapheme');
        while (letters.length && width(letters.join('') + '…') > max) letters.pop();
        return letters.join('').replace(/\s+\S*$/u, '') + '…'; // at the end of a word, where the writing has spaces
    };
    const room = W - 2 * EDGE;

    // The name on one line while that stays large, else on two.
    let size, title;
    const set = (to) => { size = to; font(size); title = wrap(name, room); };
    const fits = (lines) => title.length <= lines && title.every((l) => width(l) <= room);
    for (set(120); size > 84 && !fits(1);) set(size - 4);
    if (!fits(1)) for (set(96); size > 50 && !fits(2);) set(size - 4);
    if (!fits(2)) title = title.length > 2 ? [title[0], cut(title.slice(1).join(' '), room)] : title.map((l) => (width(l) > room ? cut(l, room) : l));

    let small = 38, under = [];
    for (; line && small >= 32; small -= 2) {
        font(small);
        under = wrap(line, room);
        if (under.length < 2 && width(under[0] ?? '') <= room) break;
    }
    if (under.length > 1 || (under[0] && width(under[0]) > room)) {
        font(small = 34);
        under = wrap(line, 960);
        if (under.length > 2) under = [under[0], cut(under.slice(1).join(' '), 960)];
        under = under.map((l) => (width(l) > 960 ? cut(l, 960) : l));
    }

    const tall = title.length * size * 1.08 + (under.length ? 16 + under.length * small * 1.34 : 0);
    const top = 215 + (H - 215 - 105 - tall) / 2;
    c.direction = rtl ? 'rtl' : 'ltr';
    c.textAlign = rtl ? 'right' : 'left';
    c.fillStyle = '#fff';
    font(size);
    title.forEach((l, i) => c.fillText(l, from(EDGE), top + size * 0.86 + i * size * 1.08));
    c.fillStyle = '#eef1f7';
    font(small);
    under.forEach((l, i) => c.fillText(l, from(EDGE), top + title.length * size * 1.08 + 16 + small + i * small * 1.34));
    if (host) {
        c.fillStyle = '#d5dbe8';
        c.direction = 'ltr';
        font(26);
        c.fillText(width(host) > room ? cut(host, room) : host, from(EDGE), H - 50);
    }

    const picture = new Image();
    picture.src = icon;
    await picture.decode();
    const left = rtl ? W - EDGE - 120 : EDGE;
    c.beginPath();
    c.roundRect(left, 60, 120, 120, 29);
    c.clip();
    c.drawImage(picture, left, 60, 120, 120);

    return canvas;
}

/** Draws it when the browser has a moment, and hands it to the server, which looks at it and keeps it. */
export async function send({ wire, words: { mark, ...words } }) {
    await new Promise((go) => (window.requestIdleCallback ?? setTimeout)(go));
    const jpeg = (await draw(words)).toDataURL('image/jpeg', 0.94);
    if (jpeg.startsWith('data:image/jpeg;base64,')) await wire.keep(mark, jpeg.slice(23));
}
