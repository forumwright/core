// The formatting popup: over the selection on a desktop, docked above the keyboard on phones and tablets (where the
// system's own copy and paste menu takes the place over the selection). Alt+F10 moves the keyboard into it, arrows
// move along it, Escape goes back to the text.
import { COLORS } from './editor-marks';
import { onRoom } from './editor-room';

const LISTS = { bullets: 'bulletList', numbers: 'orderedList', checklist: 'taskList' };
const mac = /Mac|iPhone|iPad/.test(navigator.platform);
const keys = (combo) => combo.split(' ').map((k) => (mac ? { Mod: '⌘', Alt: '⌥', Shift: '⇧' }[k] ?? k : k === 'Mod' ? 'Ctrl' : k)).join(mac ? '' : ' ');

/** An address typed by hand: "example.com" means https, one of ours ("/groups") and mailto: stay as they are. */
export const address = (typed) => (typed === '' || /^([a-z][a-z0-9+.-]*:|[/#])/i.test(typed) ? typed : `https://${typed}`);

export function formatPopup({ shell, icon, words, label, linkLabel, highlight, docked }) {
    const w = (key, fallback) => words[key] || fallback;
    const el = document.createElement('div');
    el.className = docked ? 'fw-ed-bubble is-docked' : 'fw-ed-bubble';
    el.setAttribute('role', 'toolbar');
    el.setAttribute('aria-label', label);
    el.setAttribute('aria-keyshortcuts', 'Alt+F10');
    const row = document.createElement('div');
    row.className = 'fw-ed-pop-row';
    if (docked) row.dataset.fwScrollHint = ''; // it scrolls sideways: fade the edge that has more
    el.append(row);

    let editor;
    let open = null;
    const gone = new AbortController(); // the page's listeners go with the editor
    const chain = () => editor.chain().focus();
    const BLOCKS = {
        text: { icon: 'text', name: w('text', 'Text'), keys: 'Mod Alt 0', is: () => true, run: (c) => c.clearNodes() },
        heading: { icon: 'heading', name: w('heading', 'Heading'), keys: 'Mod Alt 2', is: () => editor.isActive('heading', { level: 2 }), run: (c) => c.clearNodes().setHeading({ level: 2 }) },
        subheading: { icon: 'subheading', name: w('subheading', 'Small heading'), keys: 'Mod Alt 3', is: () => editor.isActive('heading', { level: 3 }), run: (c) => c.clearNodes().setHeading({ level: 3 }) },
        bullets: { icon: 'bullet', name: w('bullets', 'Bulleted list'), keys: 'Mod Shift 8', run: (c) => c.toggleBulletList() },
        numbers: { icon: 'ordered', name: w('numbers', 'Numbered list'), keys: 'Mod Shift 7', run: (c) => c.toggleOrderedList() },
        checklist: { icon: 'checklist', name: w('checklist', 'Checklist'), keys: 'Mod Shift 9', run: (c) => c.toggleTaskList() },
        quote: { icon: 'quote', name: w('quote', 'Quote'), keys: 'Mod Shift B', is: () => editor.isActive('blockquote'), run: (c) => c.clearNodes().setBlockquote() },
        codeblock: { icon: 'codeblock', name: w('codeblock', 'Code block'), keys: 'Mod Alt C', is: () => editor.isActive('codeBlock'), run: (c) => c.clearNodes().setCodeBlock() },
    };
    // The list the caret is in: the innermost one, so a checklist inside a bulleted list says Checklist.
    const list = () => {
        const { $from } = editor.state.selection;
        for (let d = $from.depth; d > 0; d -= 1) {
            const hit = Object.keys(LISTS).find((k) => LISTS[k] === $from.node(d).type.name);
            if (hit) return hit;
        }
        return null;
    };
    const kind = () => list() ?? ['heading', 'subheading', 'codeblock', 'quote'].find((k) => BLOCKS[k].is()) ?? 'text';
    const turn = (to) => {
        close();
        const now = kind();
        if (now === to) return to === 'text' ? chain().run() : chain().clearNodes().run();
        // From a quote or a heading into a list: out of it first. From one list to another: straight over, nesting kept.
        BLOCKS[to].run(LISTS[to] && !LISTS[now] ? chain().clearNodes() : chain()).run();
    };

    const make = (name, text, onClick, cls = 'fw-ed-btn') => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = cls;
        b.tabIndex = -1;
        if (name) b.innerHTML = icon(name);
        b.setAttribute('aria-label', text);
        b.title = text;
        b.addEventListener('mousedown', (e) => e.preventDefault()); // the selection stays in the text
        b.addEventListener('click', onClick);
        return b;
    };
    const states = [];
    const toggle = (name, text, run, on, enabled = () => true) => {
        const b = make(name, text, () => { close(); run(); });
        states.push(() => { b.setAttribute('aria-pressed', String(on())); b.toggleAttribute('data-active', on()); b.disabled = !enabled(); });
        return b;
    };
    const line = () => { const s = document.createElement('span'); s.className = 'fw-ed-pop-line'; s.setAttribute('aria-hidden', 'true'); return s; };

    // ---- the panels under (or over) the row
    const panels = {};
    const triggers = {};
    const close = (back = false) => {
        if (!open) return;
        panels[open].hidden = true;
        triggers[open].setAttribute('aria-expanded', 'false');
        if (back) triggers[open].focus();
        open = null;
    };
    const show = (name, byKey) => {
        const again = open === name;
        close();
        if (again) return;
        open = name;
        const panel = panels[name];
        panel.hidden = false;
        triggers[name].setAttribute('aria-expanded', 'true');
        refresh();
        if (!docked) {
            // Under its button, kept inside the popup; over the row when there's no room below.
            const box = el.getBoundingClientRect();
            const at = triggers[name].getBoundingClientRect();
            const rtl = getComputedStyle(el).direction === 'rtl';
            const start = rtl ? at.right - box.left - panel.offsetWidth : at.left - box.left;
            panel.style.left = `${Math.max(0, Math.min(start, box.width - panel.offsetWidth))}px`;
            panel.toggleAttribute('data-up', box.bottom + panel.offsetHeight + 12 > (window.visualViewport?.height ?? window.innerHeight) && box.top > panel.offsetHeight + 12);
        }
        if (name === 'link') { input.value = editor.getAttributes('link').href || ''; input.focus(); input.select(); } else if (byKey) items(panel)[0]?.focus();
    };
    const opens = (name, b, popup = 'menu') => {
        b.setAttribute('aria-haspopup', popup);
        b.setAttribute('aria-expanded', 'false');
        triggers[name] = b;
        return b;
    };
    const panel = (name, text, tag = 'div') => {
        const p = document.createElement(tag);
        p.className = `fw-ed-pop-panel is-${name}`;
        p.hidden = true;
        if (tag === 'div') { p.setAttribute('role', 'menu'); p.setAttribute('aria-label', text); }
        panels[name] = p;
        el.append(p);
        return p;
    };
    const item = (name, text, combo, run) => {
        const b = make(name, text, run, 'fw-ed-pop-item');
        b.removeAttribute('title');
        b.setAttribute('role', 'menuitem');
        const t = document.createElement('span');
        t.textContent = text;
        b.append(t);
        if (combo && !docked) { const k = document.createElement('kbd'); k.textContent = keys(combo); k.setAttribute('aria-hidden', 'true'); b.append(k); }
        return b;
    };

    // Turn into
    const now = document.createElement('span');
    const turnButton = opens('turn', make('', w('turn', 'Turn into'), (e) => show('turn', e.detail === 0), 'fw-ed-btn fw-ed-pop-turn'));
    turnButton.innerHTML = icon('down');
    turnButton.prepend(now);
    const turnPanel = panel('turn', w('turn', 'Turn into'));
    Object.entries(BLOCKS).forEach(([id, b]) => {
        const i = item(b.icon, b.name, b.keys, () => { if (kind() === id) { close(); chain().run(); } else turn(id); });
        i.setAttribute('role', 'menuitemradio');
        states.push(() => i.setAttribute('aria-checked', String(kind() === id)));
        turnPanel.append(i);
    });
    states.push(() => { now.textContent = BLOCKS[kind()].name; turnButton.setAttribute('aria-label', `${w('turn', 'Turn into')}: ${now.textContent}`); });

    const inWords = () => !editor.isActive('codeBlock'); // code is kept exactly as typed: no bold in it
    const inline = [
        toggle('bold', w('bold', 'Bold'), () => chain().toggleBold().run(), () => editor.isActive('bold'), inWords),
        toggle('italic', w('italic', 'Italic'), () => chain().toggleItalic().run(), () => editor.isActive('italic'), inWords),
        toggle('underline', w('underline', 'Underline'), () => chain().toggleUnderline().run(), () => editor.isActive('underline'), inWords),
        toggle('strike', w('strike', 'Strikethrough'), () => chain().toggleStrike().run(), () => editor.isActive('strike'), inWords),
        toggle('code', w('code', 'Code'), () => chain().toggleCode().run(), () => editor.isActive('code'), inWords),
    ];
    if (highlight) {
        const b = opens('mark', make('marker', w('highlight', 'Highlight'), (e) => show('mark', e.detail === 0)));
        states.push(() => { b.toggleAttribute('data-active', editor.isActive('highlight')); b.disabled = !inWords(); });
        const p = panel('mark', w('highlight', 'Highlight'));
        COLORS.forEach((color) => {
            const c = make('', w(color, color[0].toUpperCase() + color.slice(1)), () => { close(); chain().setMark('highlight', { color }).run(); }, 'fw-ed-pop-color');
            c.setAttribute('role', 'menuitemradio');
            c.innerHTML = `<span data-color="${color}"></span>`;
            states.push(() => c.setAttribute('aria-checked', String(editor.isActive('highlight', { color }))));
            p.append(c);
        });
        const none = item('', w('none', 'None'), '', () => { close(); chain().unsetMark('highlight', { extendEmptyMarkRange: true }).run(); });
        p.append(none);
        inline.push(b);
    }
    // Link, in place
    const linkButton = opens('link', make('link', w('link', 'Link'), () => show('link')), 'dialog');
    states.push(() => { linkButton.toggleAttribute('data-active', editor.isActive('link')); linkButton.disabled = !inWords(); });
    inline.push(linkButton);
    const linkPanel = panel('link', '');
    linkPanel.setAttribute('role', 'group');
    linkPanel.setAttribute('aria-label', w('link', 'Link'));
    const input = document.createElement('input');
    input.type = 'text'; // "example.com" is fine here; a url field would refuse it
    input.inputMode = 'url';
    input.autocapitalize = 'off';
    input.spellcheck = false;
    input.placeholder = w('paste_link', 'Paste a link');
    input.setAttribute('aria-label', linkLabel);
    const setLink = () => {
        const href = address(input.value.trim());
        const c = editor.chain().extendMarkRange('link');
        const done = href === '' ? c.unsetLink().run() : c.setLink({ href }).run();
        input.setAttribute('aria-invalid', String(!done));
        if (!done) return;
        close();
        chain().run();
    };
    const save = make('', w('save', 'Save'), setLink, 'fw-ed-pop-save');
    save.textContent = w('save', 'Save');
    save.removeAttribute('title');
    save.tabIndex = 0;
    const unlink = make('unlink', w('unlink', 'Remove link'), () => { close(); chain().extendMarkRange('link').unsetLink().run(); });
    unlink.tabIndex = 0;
    states.push(() => { unlink.hidden = !editor.isActive('link'); });
    linkPanel.append(input, save, unlink);

    const blocks = [['bullet', 'bullets'], ['ordered', 'numbers'], ['checklist', 'checklist'], ['quote', 'quote']]
        .map(([i, id]) => toggle(i, BLOCKS[id].name, () => turn(id), () => kind() === id));
    // More
    const more = opens('more', make('more', w('more', 'More'), (e) => show('more', e.detail === 0)));
    const morePanel = panel('more', w('more', 'More'));
    const listItem = () => (list() === 'checklist' ? 'taskItem' : 'listItem');
    const moveIn = item('indent', w('move_in', 'Move in'), 'Tab', () => { close(); chain().sinkListItem(listItem()).run(); });
    const moveOut = item('outdent', w('move_out', 'Move out'), 'Shift Tab', () => { close(); chain().liftListItem(listItem()).run(); });
    [moveIn, moveOut].forEach((b) => b.classList.add('is-flip')); // the arrow points along the writing
    const clear = () => { close(); return chain().unsetAllMarks().run(); };
    states.push(() => { moveIn.disabled = !list() || !editor.can().sinkListItem(listItem()); moveOut.disabled = !list(); });
    morePanel.append(moveIn, moveOut, item('clear', w('clear', 'Clear formatting'), 'Mod \\', clear));

    row.append(turnButton, line(), ...(docked ? [...blocks, line(), ...inline] : [...inline, line(), ...blocks]), line(), more);

    // ---- the keyboard
    const items = (box) => [...box.querySelectorAll('button')].filter((b) => !b.disabled && !b.hidden);
    const enter = () => {
        if (!el.isConnected || getComputedStyle(el).visibility === 'hidden' || el.hidden) return false;
        items(row)[0].focus();
        return true;
    };
    el.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation(); // not the page's own Escape (a dialog around the box)
            if (open) close(true); else chain().run();
            return;
        }
        if (e.target === input) {
            if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); setLink(); } // never the form around it
            return;
        }
        const menu = e.target.closest('[role="menu"]');
        const all = items(menu ?? row);
        const i = all.indexOf(e.target);
        if (i < 0) return;
        const rtl = getComputedStyle(el).direction === 'rtl';
        const next = menu ? ['ArrowDown', rtl ? 'ArrowLeft' : 'ArrowRight'] : [rtl ? 'ArrowLeft' : 'ArrowRight'];
        const prev = menu ? ['ArrowUp', rtl ? 'ArrowRight' : 'ArrowLeft'] : [rtl ? 'ArrowRight' : 'ArrowLeft'];
        const to = next.includes(e.key) ? i + 1 : prev.includes(e.key) ? i - 1 : e.key === 'Home' ? 0 : e.key === 'End' ? all.length - 1 : null;
        if (to !== null) { e.preventDefault(); all[(to + all.length) % all.length].focus(); return; }
        if (e.key === 'ArrowDown' && e.target.getAttribute('aria-haspopup') === 'menu') { e.preventDefault(); if (e.target.getAttribute('aria-expanded') !== 'true') e.target.dispatchEvent(new MouseEvent('click', { detail: 0, bubbles: true })); }
    });

    const refresh = () => { if (editor) states.forEach((s) => s()); };

    return {
        el, refresh, enter, clear, turn,
        /** Once the editor exists: keep the buttons in step with it, and dock the popup where it belongs. */
        wire(ed) {
            editor = ed;
            editor.on('selectionUpdate', () => { if (open !== 'link') close(); });
            document.addEventListener('mousedown', (e) => { if (!el.contains(e.target)) close(); }, { signal: gone.signal });
            if (!docked) { el.tabIndex = -1; return; }
            el.hidden = true;
            const vv = window.visualViewport;
            // With Safari's bars folded away the page is taller, and only innerHeight says so: without it the bar lies on Safari's.
            const tall = () => (CSS.supports('-webkit-touch-callout: none') ? window.innerHeight : document.documentElement.clientHeight);
            const place = () => { el.style.bottom = `${vv ? Math.max(0, tall() - vv.height - vv.offsetTop) : 0}px`; };
            const check = () => setTimeout(() => {
                const inside = shell.contains(document.activeElement);
                if (!inside) close();
                el.hidden = !inside;
                if (inside) place();
            });
            shell.addEventListener('focusin', check);
            shell.addEventListener('focusout', check);
            onRoom(() => { if (!el.hidden) place(); }, gone.signal);
        },
        destroy: () => gone.abort(),
    };
}
