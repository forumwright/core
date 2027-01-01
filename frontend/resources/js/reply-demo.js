// "How writing works" with a reply being written: the finished one stands in the page, and this plays how it came about. A heading
// is typed, then a sentence whose bold words get selected, then a list. Again and again while it's in sight, never otherwise.
import { calm } from './editor-demo';

const make = (tag, cls = '') => { const el = document.createElement(tag); if (cls) el.className = cls; return el; };

export function reply(box) {
    if (box.dataset.pbWritingReply) return;
    box.dataset.pbWritingReply = 'on';
    const says = JSON.parse(box.dataset.words);
    const page = box.querySelector('.pb-rd-page');
    const bar = box.querySelector('.pb-rd-bar');
    const hint = box.querySelector('.pb-rd-hint');
    const saved = box.querySelector('.pb-rd-saved');
    const done = [...page.children].map((el) => el.cloneNode(true)); // as it was written by the owner
    const caret = make('span', 'pb-rd-caret');
    let run = 0;
    let timer = 0;
    let quit = () => {};

    const wait = (ms) => new Promise((go, no) => { quit = no; timer = setTimeout(go, ms); });
    const type = async (el, words) => {
        for (const letter of words) {
            el.append(letter, caret);
            await wait(letter === ' ' ? 55 : 26 + Math.random() * 30);
        }
    };
    const appear = (el) => { el.hidden = false; el.classList.remove('is-in'); void el.offsetWidth; el.classList.add('is-in'); };
    const say = (words = '', key = '') => {
        hint.hidden = true;
        if (!words) return;
        const [before, after] = words.split(':key');
        hint.replaceChildren(before);
        if (after !== undefined) { const k = make('kbd'); k.textContent = key; hint.append(k, after); }
        appear(hint);
    };
    /** Types a shortcut on a new line, and turns the line into what it makes. */
    const become = async (key, el, words) => {
        const line = make('p');
        page.append(line);
        say(says.type, key);
        await type(line, `${key} `);
        await wait(250);
        el.classList.add('is-new');
        line.replaceWith(el);
        say(words);
    };
    const play = async () => {
        page.replaceChildren();
        bar.hidden = true;
        saved.classList.add('is-off');
        say();
        await wait(700);
        for (const part of done) {
            if (part.matches('.pb-rd-h')) {
                const h = make('p', 'pb-rd-h');
                await become('##', h, says.heading);
                await type(h, part.textContent);
            } else if (part.matches('ul')) {
                const list = make('ul');
                const line = make('li');
                list.append(line);
                await become('-', list, says.list);
                await type(line, part.textContent);
            } else {
                const p = make('p');
                page.append(p);
                say();
                const bold = [];
                for (const bit of part.childNodes) {
                    if (bit.nodeName === 'B') { const some = make('span'); p.append(some); bold.push(some); await type(some, bit.textContent); } else await type(p, bit.textContent);
                }
                caret.remove();
                await wait(450);
                for (const some of bold) await embolden(some);
            }
            await wait(500);
        }
        say();
        saved.classList.remove('is-off');
        await wait(3200);
    };
    const embolden = async (some) => {
        some.className = 'is-sel';
        say(says.select);
        const [r, b] = [some.getBoundingClientRect(), box.getBoundingClientRect()];
        bar.hidden = false; // it has a width only now
        bar.style.left = `${Math.max(8, Math.min(r.left - b.left + r.width / 2 - bar.offsetWidth / 2, b.width - bar.offsetWidth - 8))}px`;
        bar.style.top = `${r.top - b.top - 44}px`;
        appear(bar);
        await wait(900);
        bar.firstElementChild.classList.add('is-press');
        say(says.bold);
        await wait(350);
        const strong = make('b', 'is-sel');
        strong.textContent = some.textContent;
        some.replaceWith(strong);
        await wait(700);
        bar.firstElementChild.classList.remove('is-press');
        bar.hidden = true;
        strong.classList.remove('is-sel');
    };
    const stop = () => {
        run += 1;
        clearTimeout(timer);
        quit();
        page.replaceChildren(...done.map((el) => el.cloneNode(true)));
        bar.hidden = true;
        bar.firstElementChild.classList.remove('is-press');
        say();
        saved.classList.remove('is-off');
    };
    const start = async () => {
        const mine = (run += 1);
        page.style.minHeight = `${page.offsetHeight}px`; // the page below never moves
        try { while (mine === run) await play(); } catch { /* it went out of sight */ }
    };
    let seen = false;
    new IntersectionObserver(([e]) => {
        const now = e.isIntersecting && e.intersectionRatio >= .4 && !calm.matches;
        if (now === seen) return;
        seen = now;
        if (seen) start(); else stop();
    }, { threshold: [0, .4] }).observe(page);
    calm.addEventListener('change', () => { if (calm.matches && seen) { seen = false; stop(); } });
}
