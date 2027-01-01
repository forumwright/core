// "How writing works" on a built page: the editor's own demo, each time it comes into sight, and once more on request.
// In the page editor it's the still pictures: nothing moves there while somebody works.
import { icon } from './editor-icons';
import { calm, play } from './editor-demo';

function show(box) {
    const place = box.querySelector('.pb-writing-demo');
    const again = box.querySelector('button');
    const still = calm.matches || box.closest('.is-editing') !== null;
    box.dataset.pbWriting = 'on';
    const demo = play(place, { words: JSON.parse(box.dataset.words), icon, still, touch: matchMedia('(hover: none) and (pointer: coarse)').matches, ended: () => { again.hidden = still; } });
    if (still) return;
    const start = () => { again.hidden = true; demo.again(); };
    again.addEventListener('click', start);
    let gone = false;
    new IntersectionObserver(([e]) => {
        if (!e.isIntersecting && !gone) { gone = true; demo.stop(); } else if (e.intersectionRatio >= .4 && gone) { gone = false; start(); }
    }, { threshold: [0, .4] }).observe(place);
}
const all = () => {
    document.querySelectorAll('[data-pb-writing=""]').forEach(show);
    const replies = document.querySelectorAll('[data-pb-writing-reply=""]');
    if (replies.length && !calm.matches && !document.querySelector('.pb.is-editing')) import('./reply-demo').then(({ reply }) => replies.forEach(reply)).catch(() => {}); // finished as it stands
};
all();
if (document.querySelector('.pb.is-editing')) new MutationObserver(all).observe(document.querySelector('.pb'), { childList: true, subtree: true });
