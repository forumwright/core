// The "/" menu: type / at the start of a line (or after a space) and pick a heading, a list, a quote… Typing on
// filters it; arrows or the mouse pick, Enter or Tab inserts, Escape closes. Inside code it never opens.
import { Extension } from '@tiptap/core';
import { Plugin, PluginKey } from '@tiptap/pm/state';

const KEY = new PluginKey('fwSlash');
const TRIGGER = /(?:^|\s)\/([^\s/]{0,24})$/u;

/**
 * @param {{ shell: HTMLElement, label: string, items: Array<{ id: string, title: string, hint: string, icon: string, keys: string[], run: (chain: any) => any }> }} options
 */
export function slashMenu({ shell, label, items }) {
    return Extension.create({
        name: 'fwSlash',
        addProseMirrorPlugins() {
            const editor = this.editor;
            const menu = document.createElement('div');
            menu.className = 'fw-ed-slash';
            menu.id = `fw-slash-${Math.random().toString(36).slice(2, 8)}`;
            menu.setAttribute('role', 'listbox');
            menu.setAttribute('aria-label', label);
            menu.hidden = true;
            shell.append(menu);

            let shown = [];
            let active = 0;
            let range = null;
            let dismissedAt = null;

            const surface = () => editor.view.dom;
            const close = () => {
                if (menu.hidden) return;
                menu.hidden = true;
                range = null;
                surface().removeAttribute('aria-activedescendant');
                surface().setAttribute('aria-expanded', 'false');
            };
            const highlight = (n) => {
                active = (n + shown.length) % shown.length;
                [...menu.children].forEach((el, i) => el.setAttribute('aria-selected', String(i === active)));
                const el = menu.children[active];
                el?.scrollIntoView({ block: 'nearest' });
                if (el) surface().setAttribute('aria-activedescendant', el.id);
            };
            const pick = (item) => {
                const r = range;
                close();
                if (!r) return;
                item.run(editor.chain().focus().deleteRange(r)).run();
            };
            const place = (view) => {
                const at = view.coordsAtPos(range.from);
                const box = shell.getBoundingClientRect();
                const height = menu.offsetHeight;
                const roomBelow = (window.visualViewport?.height ?? window.innerHeight) - at.bottom;
                const above = roomBelow < height + 12 && at.top > height + 12;
                menu.style.insetBlockStart = `${(above ? at.top - height - 6 : at.bottom + 6) - box.top}px`;
                const left = Math.min(Math.max(0, at.left - box.left), Math.max(0, box.width - menu.offsetWidth));
                menu.style.left = `${left}px`;
            };
            const render = (view) => {
                menu.replaceChildren(...shown.map((item, i) => {
                    const opt = document.createElement('button');
                    opt.type = 'button';
                    opt.className = 'fw-ed-slash__item';
                    opt.id = `${menu.id}-${item.id}`;
                    opt.setAttribute('role', 'option');
                    opt.tabIndex = -1;
                    opt.innerHTML = `<span class="fw-ed-slash__icon">${item.icon}</span><span class="fw-ed-slash__text"><b></b><small></small></span>`;
                    opt.querySelector('b').textContent = item.title;
                    opt.querySelector('small').textContent = item.hint;
                    opt.addEventListener('mousedown', (e) => e.preventDefault()); // keep the caret where it is
                    opt.addEventListener('mousemove', () => { if (active !== i) highlight(i); });
                    opt.addEventListener('click', () => pick(item));
                    return opt;
                }));
                menu.hidden = false;
                surface().setAttribute('aria-controls', menu.id);
                surface().setAttribute('aria-expanded', 'true');
                highlight(Math.min(active, shown.length - 1));
                place(view);
            };
            const check = (view) => {
                const { selection } = view.state;
                const $from = selection.$from;
                const inCode = $from.parent.type.spec.code || $from.marks().some((m) => m.type.name === 'code');
                if (!selection.empty || !view.hasFocus() || !$from.parent.isTextblock || inCode) return close();
                const match = TRIGGER.exec($from.parent.textBetween(0, $from.parentOffset, undefined, '￼'));
                if (!match) { dismissedAt = null; return close(); }
                const from = selection.from - match[1].length - 1;
                if (dismissedAt === from) return close();
                const query = match[1].toLowerCase();
                const next = items.filter((it) => query === '' || it.keys.some((k) => k.startsWith(query)) || it.title.toLowerCase().includes(query));
                if (next.length === 0) return close();
                if (range?.from !== from || next.length !== shown.length) active = 0;
                shown = next;
                range = { from, to: selection.from };
                render(view);
            };

            return [new Plugin({
                key: KEY,
                view: () => ({ update: check, destroy: () => menu.remove() }),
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
