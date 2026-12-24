// Editing a discussion's tags (posts/partials/edit-tags): the main tag isn't offered again as an extra one, no more
// extras than allowed, only the prefixes that go with the main tag, and what is picked now next to "Tags".
export function pick(box) {
    const form = box.closest('form');
    const extras = [...box.querySelectorAll('input[name="tags[]"]')];
    const prefixes = form.querySelector('[data-fw-prefixes]');
    const now = box.querySelector('[data-fw-tags-now]');
    const show = () =>
        now.replaceChildren(
            ...[...box.querySelectorAll('.fw-tag-pick input:checked')].map((i) => {
                const chip = document.createElement('span');
                chip.className = 'fw-tag-now';
                chip.append(...[...i.closest('label').querySelectorAll(':scope > i, :scope > span > bdi')].map((e) => e.cloneNode(true)));
                chip.insertAdjacentHTML('beforeend', '<span class="sr-only">, </span>');
                return chip;
            }),
        );
    const sync = () => {
        const main = box.querySelector('input[name=tag]:checked')?.value;
        extras.forEach((i) => {
            i.closest('label').hidden = i.value === main;
            if (i.value === main) i.checked = false;
        });
        const full = extras.filter((i) => i.checked).length >= Number(box.dataset.max);
        extras.forEach((i) => (i.disabled = full && !i.checked));
        show();
        if (!prefixes) return;
        const labels = [...prefixes.querySelectorAll('[data-fw-under]')];
        labels.forEach((l) => {
            l.hidden = !l.dataset.fwUnder.split(' ').includes(main);
            if (l.hidden && l.querySelector('input').checked) prefixes.querySelector('input[value=""]').checked = true;
        });
        prefixes.hidden = labels.every((l) => l.hidden);
    };
    box.addEventListener('change', sync);
    sync();
}
