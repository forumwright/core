// <x-fw::time-zone>: a select with every zone, and this makes a search field of it. The select stays, hidden, and keeps the value: forms
// and Livewire only ever deal with it. What's built here stands in an element Livewire leaves alone.
const plain = (s) => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
const make = (tag, attrs = {}, ...kids) => { const e = document.createElement(tag); Object.entries(attrs).forEach(([k, v]) => e.setAttribute(k, v)); e.append(...kids); return e; };
const MOST = 60;
let made = 0;

export const start = () => document.querySelectorAll('.fwk-zone > .fwk-search:empty').forEach(search);

function search(box) {
    const select = box.previousElementSibling;
    const words = JSON.parse(box.parentElement.dataset.fwkZone);
    const id = `fwk-search-${++made}`;
    const list = make('ul', { role: 'listbox', id, 'aria-label': words.list });
    const said = make('p', { role: 'status' });
    const pop = make('div', { class: 'fwk-found' }, list, said);
    pop.hidden = true;
    const field = make('input', { type: 'text', class: select.className, role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': id, autocomplete: 'off', autocapitalize: 'none', autocorrect: 'off', spellcheck: 'false', placeholder: words.type });
    box.append(field, pop);
    let found = [];
    let at = 0;

    const chosen = () => select.selectedOptions[0];
    /** What the select says about itself, also after Livewire has changed it. */
    const same = () => {
        if (pop.hidden) field.value = chosen()?.value ? chosen().text.split(', ')[0] : '';
        field.placeholder = select.options[0]?.value === '' && select.options[0].text.trim() ? select.options[0].text.trim() : words.type;
        field.disabled = select.disabled;
        for (const a of ['aria-describedby', 'aria-invalid', 'aria-label', 'aria-labelledby', 'required']) {
            if (select.hasAttribute(a)) field.setAttribute(a, select.getAttribute(a)); else field.removeAttribute(a);
        }
        const label = select.labels?.[0];
        if (label && !select.hasAttribute('aria-labelledby')) field.setAttribute('aria-labelledby', (label.id ||= `${id}-label`));
    };
    const draw = () => {
        const q = plain(field.value.trim()).replaceAll('_', ' ');
        const rank = (o) => {
            const [city, land = ''] = plain(o.text.trim()).split(', ');
            return city === q || land === q ? 0 : city.startsWith(q) ? 1 : land.startsWith(q) ? 2 : ` ${city} ${land} ${o.value.toLowerCase().replaceAll('_', ' ')}`.includes(q) ? 3 : 4;
        };
        const all = [...select.options].filter((o) => o.value !== '' || (q === '' && o.text.trim()));
        // Among those that fit equally well: where most people live, then plain names (New York) before places in them (North Dakota/New Salem).
        const later = (o) => (o.dataset.main ? o.dataset.main - 100 : o.value.split('/').length);
        found = q === '' ? all : all.map((o) => [rank(o), later(o), o]).filter(([r]) => r < 4).sort((a, b) => a[0] - b[0] || a[1] - b[1]).map(([, , o]) => o);
        at = 0;
        const time = new Intl.DateTimeFormat(document.documentElement.lang || 'en', { timeStyle: 'short', timeZone: 'UTC' });
        list.replaceChildren(...found.slice(0, MOST).map((o, i) => {
            const [city, ...land] = o.text.trim().split(', ');
            const li = make('li', { role: 'option', id: `${id}-${i}` }, make('span', {}, city, ...(land.length ? [make('small', {}, land.join(', '))] : [])));
            if (o.dataset.away) li.append(make('em', { dir: 'auto' }, time.format(Date.now() + o.dataset.away * 6e4)));
            return li;
        }));
        said.textContent = found.length === 0 ? words.none : (found.length === 1 ? words.one : words.many.replace('{n}', found.length));
        mark();
    };
    const mark = () => {
        [...list.children].forEach((li, i) => li.setAttribute('aria-selected', String(i === at)));
        if (found.length) field.setAttribute('aria-activedescendant', `${id}-${at}`); else field.removeAttribute('aria-activedescendant');
        list.children[at]?.scrollIntoView({ block: 'nearest' });
    };
    const open = (typed) => {
        if (!pop.hidden || field.disabled) return;
        if (!typed) field.value = '';
        pop.hidden = false;
        field.setAttribute('aria-expanded', 'true');
        draw();
    };
    const shut = () => {
        if (pop.hidden) return;
        pop.hidden = true;
        field.setAttribute('aria-expanded', 'false');
        field.removeAttribute('aria-activedescendant');
        same();
        if (document.activeElement === field) field.select();
    };
    const pick = (o) => {
        if (!o) return;
        const other = select.value !== o.value;
        select.value = o.value;
        if (matchMedia('(pointer: coarse)').matches) field.blur(); // the keyboard goes, and what was chosen can be seen
        shut();
        if (other) ['input', 'change'].forEach((t) => select.dispatchEvent(new Event(t, { bubbles: true })));
    };

    field.addEventListener('focus', () => open());
    field.addEventListener('click', () => open());
    field.addEventListener('input', (e) => { e.stopPropagation(); if (pop.hidden) open(true); else draw(); });
    field.addEventListener('change', (e) => e.stopPropagation());
    field.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (pop.hidden) return open();
            at = Math.max(0, Math.min(list.children.length - 1, at + (e.key === 'ArrowDown' ? 1 : -1)));
            mark();
        } else if (!pop.hidden && e.key === 'Enter') {
            e.preventDefault();
            pick(found[at]);
        } else if (!pop.hidden && e.key === 'Escape') {
            e.preventDefault(); // only the list, not a dialog around it
            e.stopPropagation();
            shut();
        } else if (e.key === 'Tab') {
            shut();
        }
        return undefined;
    });
    const row = (e) => [...list.children].indexOf(e.target.closest('li'));
    list.addEventListener('mousemove', (e) => { const i = row(e); if (i >= 0 && i !== at) { at = i; mark(); } });
    list.addEventListener('mousedown', (e) => e.preventDefault());
    list.addEventListener('click', (e) => pick(found[row(e)]));
    // Never when it loses the focus: the list goes while the button is still down, the page moves, and the click misses.
    document.addEventListener('click', (e) => {
        if (!box.isConnected) return;
        if (select.labels?.[0]?.contains(e.target)) field.focus();
        else if (!box.contains(e.target)) shut();
    });
    new MutationObserver(same).observe(select, { attributes: true, childList: true, subtree: true });
    select.addEventListener('change', same);
    window.Livewire?.hook('commit', ({ succeed }) => succeed(() => setTimeout(same))); // a value set by the server makes no event
    select.form?.addEventListener('reset', () => setTimeout(same));
    same();
}
