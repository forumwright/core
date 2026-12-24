// A post's own pictures in a row (partials/picture.blade.php): move them by dragging, by touch (hold one first) or with
// the arrows, take one off, add some. In the edit form nothing is final before Save: the order is in the hidden fields,
// what goes keeps its place with an Undo, and new files wait in the file field. In a composer ("live") Livewire is told.
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const tiles = (list) => [...list.children];
const staying = (list) => tiles(list).filter((t) => !('gone' in t.dataset));
const wordsOf = (list) => (list.fwWords ??= JSON.parse(list.dataset.words));
const say = (text, values) => text.replace(/\{(\w+)\}/g, (_, key) => values[key]);

const spoken = Object.assign(document.createElement('p'), { className: 'fw-hp' });
spoken.setAttribute('role', 'status');
document.body.append(spoken);
const tell = (text) => { spoken.textContent = ''; setTimeout(() => { spoken.textContent = text; }, 60); };
const where = (list, tile) => {
    const all = staying(list);
    const at = all.indexOf(tile);
    return { n: at + 1, total: all.length, shown: at < Number(list.dataset.shows) ? ` ${wordsOf(list).on_card}.` : '' };
};

// Everything that follows from the order and from what goes: names, ends, the hidden fields, the file field.
function sync(list) {
    const words = wordsOf(list);
    const all = staying(list);
    all.forEach((tile, i) => {
        tile.querySelector('img').alt = say(words.one, { n: i + 1 });
        ['earlier', 'later', 'remove'].forEach((what) => {
            const b = tile.querySelector(`[data-fw-pic-do=${what}]`);
            b.setAttribute('aria-label', say(words[what], { n: i + 1 }));
            b.toggleAttribute('aria-disabled', false);
            if ((what === 'earlier' && i === 0) || (what === 'later' && i === all.length - 1)) b.setAttribute('aria-disabled', 'true');
        });
    });
    if (list.dataset.fwPics === 'live') {
        tiles(list).forEach((t, i) => { t.querySelector('.fw-pic-face').dataset.fwPhotoThumb = i; });
        return;
    }
    const files = new DataTransfer();
    tiles(list).forEach((tile) => {
        const gone = 'gone' in tile.dataset;
        const order = tile.querySelector('input[name="order[]"]');
        const off = tile.querySelector('input[name="remove[]"]');
        if (tile.fwFile) {
            order.disabled = gone;
            if (!gone) order.value = `new${files.items.length}`;
            if (!gone) files.items.add(tile.fwFile);
        } else if (gone && !off) {
            tile.append(Object.assign(document.createElement('input'), { type: 'hidden', name: 'remove[]', value: tile.dataset.fwPic }));
        } else if (!gone) off?.remove();
    });
    const field = fieldOf(list);
    if (field) field.files = files.files;
}

const fieldOf = (list) => list.closest('form').querySelector('[data-fw-pics-add]');
const trouble = (list, text) => { list.closest('fieldset').querySelector('[data-fw-pics-error]').textContent = text; };
const wire = (list) => window.Livewire.find(list.closest('[wire\\:id]').getAttribute('wire:id'));
const settle = (list, tile) => {
    sync(list);
    tell(say(wordsOf(list).moved, where(list, tile)) + where(list, tile).shown);
    if (list.dataset.fwPics === 'live') wire(list).sortPhotos(tiles(list).map((t) => t.dataset.fwPic));
};

// `tile` takes the place of `over`. The others step aside, so the one being dragged (or focused) never leaves the page.
function place(tile, over) {
    const list = tile.parentElement;
    const all = tiles(list);
    const [from, to] = [all.indexOf(tile), all.indexOf(over)];
    const was = new Map(all.map((t) => [t, [t.offsetLeft, t.offsetTop]]));
    if (to < from) {
        const next = tile.nextSibling;
        all.slice(to, from).forEach((t) => list.insertBefore(t, next));
    } else all.slice(from + 1, to + 1).forEach((t) => list.insertBefore(t, tile));
    if (calm.matches) return;
    was.forEach(([x, y], t) => {
        const [dx, dy] = [x - t.offsetLeft, y - t.offsetTop];
        if ((dx || dy) && !t.classList.contains('is-held')) t.animate([{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'none' }], { duration: 170, easing: 'ease-out' });
    });
}

const act = {
    earlier: (list, tile) => step(list, tile, -1),
    later: (list, tile) => step(list, tile, 1),
    remove(list, tile) {
        const words = wordsOf(list);
        if (list.dataset.fwPics === 'live') {
            const next = tile.nextElementSibling || tile.previousElementSibling;
            const field = fieldOf(list);
            wire(list).removePhoto(tile.dataset.fwPic);
            tile.remove();
            sync(list);
            (next?.querySelector('[data-fw-pic-do=remove]') || field)?.focus();
            tell(words.removed_now);
            return;
        }
        tile.dataset.gone = '';
        trouble(list, '');
        sync(list);
        tile.querySelector('[data-fw-pic-do=undo]').focus();
        tell(words.removed);
    },
    undo(list, tile) {
        if (staying(list).length >= Number(list.dataset.max)) return trouble(list, say(wordsOf(list).full, { max: list.dataset.max }));
        delete tile.dataset.gone;
        sync(list);
        tile.querySelector('[data-fw-pic-do=remove]').focus();
        tell(say(wordsOf(list).kept, where(list, tile)));
    },
};
function step(list, tile, by) {
    const all = staying(list);
    const over = all[all.indexOf(tile) + by];
    if (!over) return;
    place(tile, over);
    settle(list, tile);
}
document.addEventListener('click', (e) => {
    const b = e.target.closest?.('[data-fw-pic-do]');
    if (b && b.getAttribute('aria-disabled') !== 'true') act[b.dataset.fwPicDo](b.closest('[data-fw-pics]'), b.closest('[data-fw-pic]'));
});

// Dragging. A mouse picks a picture up when it moves; a finger when it stays a moment, so the page still scrolls.
let held = null; // { tile, list, x, y, dx, dy, id, up, timer, over, first }
const lift = () => {
    held.up = true;
    held.tile.classList.add('is-held');
    navigator.vibrate?.(12);
    follow();
};
const follow = () => {
    const box = held.list.getBoundingClientRect();
    held.tile.style.transform = `translate(${held.x - box.left - held.tile.offsetLeft - held.dx}px, ${held.y - box.top - held.tile.offsetTop - held.dy}px) scale(1.04)`;
};
const drop = (keep) => {
    const { tile, list, up, timer, first } = held;
    clearTimeout(timer);
    held = null;
    if (!up) return;
    tile.classList.remove('is-held');
    const from = tile.style.transform;
    tile.style.transform = '';
    if (!keep) first.forEach((t) => list.append(t));
    if (!calm.matches) tile.animate([{ transform: from, zIndex: 5 }, { transform: 'none', zIndex: 5 }], { duration: 150, easing: 'ease-out' });
    if (tiles(list).some((t, i) => t !== first[i])) settle(list, tile);
};
document.addEventListener('pointerdown', (e) => {
    const img = e.target.closest?.('[data-fw-pic]:not([data-gone]) .fw-pic-face img');
    if (!img || e.button !== 0 || !e.isPrimary || held) return;
    const tile = img.closest('[data-fw-pic]');
    const list = tile.parentElement;
    if (staying(list).length < 2) return;
    const box = tile.getBoundingClientRect();
    held = { tile, list, x: e.clientX, y: e.clientY, sx: e.clientX, sy: e.clientY, dx: e.clientX - box.left, dy: e.clientY - box.top, id: e.pointerId, first: tiles(list), touch: e.pointerType !== 'mouse' };
    if (held.touch) held.timer = setTimeout(lift, 230);
});
document.addEventListener('pointermove', (e) => {
    if (!held || e.pointerId !== held.id) return;
    held.x = e.clientX;
    held.y = e.clientY;
    if (!held.up) {
        const far = Math.hypot(held.x - held.sx, held.y - held.sy);
        if (held.touch ? far > 9 : far > 4) held.touch ? drop(false) : lift();
        return;
    }
    const box = held.list.getBoundingClientRect();
    const [x, y] = [held.x - box.left, held.y - box.top];
    const over = staying(held.list).find((t) => t !== held.tile && x >= t.offsetLeft && x <= t.offsetLeft + t.offsetWidth && y >= t.offsetTop && y <= t.offsetTop + t.offsetHeight);
    if (over && over !== held.over) place(held.tile, over);
    held.over = over;
    follow();
});
document.addEventListener('pointerup', (e) => { if (held?.id === e.pointerId) drop(true); });
document.addEventListener('pointercancel', (e) => { if (held?.id === e.pointerId) drop(false); });
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || !held?.up) return;
    e.preventDefault();
    drop(false);
});
document.addEventListener('touchmove', (e) => { if (held?.up) e.preventDefault(); }, { passive: false });
document.addEventListener('contextmenu', (e) => { if (held?.touch) e.preventDefault(); }); // Android's own, for a held picture

// New pictures in the edit form. A phone's photo is made smaller here first: the server keeps 2000 px anyway, and four
// big ones in one go are more than many hosts take.
async function smaller(file, room) {
    if (file.type === 'image/gif' || file.size < Math.min(room, 1024 * 1024)) return file;
    const bitmap = await createImageBitmap(file);
    const by = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(bitmap.width * by), height: Math.round(bitmap.height * by) });
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp'; // webp keeps what's see-through; Safari makes a PNG of it
    let blob = null;
    for (const quality of [.92, .8, .6]) {
        blob = await new Promise((done) => { canvas.toBlob(done, type, quality); });
        if (!blob || blob.size < room) break;
    }
    return blob && blob.size < file.size ? new File([blob], file.name, { type: blob.type }) : file;
}
const opens = (src) => new Promise((yes) => { const i = new Image(); i.onload = () => yes(true); i.onerror = () => yes(false); i.src = src; });

let busy = Promise.resolve();
let adding = 0;
async function add(list, picked) {
    const words = wordsOf(list);
    trouble(list, '');
    let added = 0;
    const [each, most, max] = ['each', 'most', 'max'].map((what) => Number(list.dataset[what]));
    const room = Math.min(each, most ? most / max : each); // so that all of them fit in one go
    for (const raw of picked) {
        if (staying(list).length >= max) { trouble(list, say(words.full, { max })); break; }
        const src = URL.createObjectURL(raw);
        if (!await opens(src)) { trouble(list, words.unreadable); continue; }
        const file = await smaller(raw, room).catch(() => raw);
        const total = staying(list).reduce((sum, t) => sum + (t.fwFile?.size ?? 0), file.size);
        if (file.size > each || (most && total > most)) { trouble(list, words.too_big); continue; }
        const tile = list.closest('fieldset').querySelector('[data-fw-pic-new]').content.firstElementChild.cloneNode(true);
        tile.fwFile = file;
        tile.querySelector('img').src = src;
        list.append(tile);
        added++;
    }
    sync(list);
    if (added) tell(say(words.added, { total: staying(list).length }));
}
function take(field) {
    const list = field.form?.querySelector('[data-fw-pics=form]');
    if (!list) return;
    const picked = [...field.files];
    sync(list); // the field holds the ones already in the row again, also while these are being read
    adding++;
    busy = busy.then(() => add(list, picked)).finally(() => { adding--; });
}
document.addEventListener('change', (e) => { if (e.target.matches?.('[data-fw-pics-add]')) take(e.target); });
document.addEventListener('submit', (e) => {
    if (!adding || !e.target.querySelector?.('[data-fw-pics=form]')) return;
    e.preventDefault();
    const by = e.submitter;
    const error = e.target.querySelector('[data-fw-pics-error]');
    busy.then(() => { // one that couldn't be added: they see that first
        if (error.textContent.trim()) error.scrollIntoView({ block: 'center' });
        else e.target.requestSubmit(by);
    });
}, true);

// What was picked, or taken off, before this was loaded.
document.querySelectorAll('[data-fw-pics=form]').forEach((list) => {
    const field = fieldOf(list);
    if (field?.files.length) take(field); else sync(list);
});
