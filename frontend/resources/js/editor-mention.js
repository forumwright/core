// The @ list: type @ and a few letters, pick a member, and they're mentioned (a link to their profile, which
// also tells them). Arrows or the mouse pick, Enter or Tab inserts, Escape closes. Inside code it never opens.
import { Extension } from '@tiptap/core';
import { Plugin, PluginKey } from '@tiptap/pm/state';

const KEY = new PluginKey('fwMention');
const TRIGGER = /(?:^|[\s(])@([A-Za-z0-9_]{0,30})$/;

export function mentionMenu({ shell, url, label }) {
    return Extension.create({
        name: 'fwMention',
        addProseMirrorPlugins() {
            const editor = this.editor;
            const menu = document.createElement('div');
            menu.className = 'fw-ed-slash fw-ed-mention';
            menu.id = `fw-mention-${Math.random().toString(36).slice(2, 8)}`;
            menu.setAttribute('role', 'listbox');
            menu.setAttribute('aria-label', label);
            menu.hidden = true;
            shell.append(menu);

            let shown = [];
            let active = 0;
            let range = null;
            let dismissedAt = null;
            let timer = null;
            let pending = null;
            const cache = new Map();

            const surface = () => editor.view.dom;
            const close = () => {
                clearTimeout(timer);
                pending?.abort();
                if (menu.hidden) return;
                menu.hidden = true;
                range = null;
                surface().removeAttribute('aria-activedescendant');
                surface().setAttribute('aria-expanded', 'false');
            };
            const highlight = (n) => {
                if (!shown.length) return;
                active = (n + shown.length) % shown.length;
                [...menu.children].forEach((el, i) => el.setAttribute('aria-selected', String(i === active)));
                const el = menu.children[active];
                el?.scrollIntoView({ block: 'nearest' });
                if (el) surface().setAttribute('aria-activedescendant', el.id);
            };
            const pick = (person) => {
                const r = range;
                close();
                if (!r || !person) return;
                editor.chain().focus().deleteRange(r).insertContent([
                    { type: 'text', text: `@${person.handle}`, marks: [{ type: 'link', attrs: { href: `/@${person.handle}` } }] },
                    { type: 'text', text: ' ' },
                ]).run();
            };
            const place = () => {
                const at = editor.view.coordsAtPos(range.from);
                const box = shell.getBoundingClientRect();
                const height = menu.offsetHeight;
                const roomBelow = (window.visualViewport?.height ?? window.innerHeight) - at.bottom;
                const above = roomBelow < height + 12 && at.top > height + 12;
                menu.style.insetBlockStart = `${(above ? at.top - height - 6 : at.bottom + 6) - box.top}px`;
                menu.style.left = `${Math.min(Math.max(0, at.left - box.left), Math.max(0, box.width - menu.offsetWidth))}px`;
            };
            const render = (people) => {
                shown = people;
                if (!people.length || !range) return close();
                menu.replaceChildren(...people.map((p, i) => {
                    const opt = document.createElement('button');
                    opt.type = 'button';
                    opt.className = 'fw-ed-slash__item';
                    opt.id = `${menu.id}-${p.handle}`;
                    opt.setAttribute('role', 'option');
                    opt.tabIndex = -1;
                    const face = document.createElement('span');
                    face.className = 'fw-ed-mention__face';
                    if (p.avatar) {
                        const img = document.createElement('img');
                        img.src = p.avatar;
                        img.alt = '';
                        img.width = 32;
                        img.height = 32;
                        face.append(img);
                    } else {
                        face.textContent = p.initials;
                    }
                    const text = document.createElement('span');
                    text.className = 'fw-ed-slash__text';
                    const name = document.createElement('b');
                    name.textContent = p.name;
                    const handle = document.createElement('small');
                    handle.textContent = `@${p.handle}`;
                    text.append(name, handle);
                    opt.append(face, text);
                    opt.addEventListener('mousedown', (e) => e.preventDefault());
                    opt.addEventListener('mousemove', () => { if (active !== i) highlight(i); });
                    opt.addEventListener('click', () => pick(p));
                    return opt;
                }));
                menu.hidden = false;
                surface().setAttribute('aria-controls', menu.id);
                surface().setAttribute('aria-expanded', 'true');
                highlight(Math.min(active, people.length - 1));
                place();
            };
            const search = (q) => {
                clearTimeout(timer);
                if (cache.has(q)) return render(cache.get(q));
                timer = setTimeout(async () => {
                    pending?.abort();
                    pending = new AbortController();
                    try {
                        const res = await fetch(`${url}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, signal: pending.signal, credentials: 'same-origin' });
                        if (!res.ok) return;
                        const people = await res.json();
                        cache.set(q, people);
                        render(people);
                    } catch (e) {
                        if (e.name !== 'AbortError') close();
                    }
                }, 120);
            };
            const check = (view) => {
                const { selection } = view.state;
                const $from = selection.$from;
                const inCode = $from.parent.type.spec.code || $from.marks().some((m) => m.type.name === 'code' || m.type.name === 'link');
                if (!selection.empty || !view.hasFocus() || !$from.parent.isTextblock || inCode) return close();
                const match = TRIGGER.exec($from.parent.textBetween(0, $from.parentOffset, undefined, '￼'));
                if (!match) { dismissedAt = null; return close(); }
                const from = selection.from - match[1].length - 1;
                if (dismissedAt === from) return close();
                if (range?.from !== from) active = 0;
                range = { from, to: selection.from };
                search(match[1]);
            };

            return [new Plugin({
                key: KEY,
                view: () => ({ update: check, destroy: () => { close(); menu.remove(); } }),
                props: {
                    handleKeyDown(view, event) {
                        if (menu.hidden) return false;
                        if (event.key === 'ArrowDown') { highlight(active + 1); return true; }
                        if (event.key === 'ArrowUp') { highlight(active - 1); return true; }
                        if ((event.key === 'Enter' && !event.metaKey && !event.ctrlKey) || event.key === 'Tab') { pick(shown[active]); return true; }
                        if (event.key === 'Escape') { dismissedAt = range?.from ?? null; close(); return true; }
                        return false;
                    },
                    handleDOMEvents: { blur: () => { close(); return false; } },
                },
            })];
        },
    });
}
