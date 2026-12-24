// What a knowledge base article can have beyond a post: numbered steps, notes, warnings and tables. Downloaded with the
// editor only for a box marked data-fw-article. The server cleans the same markup again (Content\ArticleText).
import { Extension, Node, mergeAttributes } from '@tiptap/core';
import { TableKit } from '@tiptap/extension-table';
import { TextSelection } from '@tiptap/pm/state';

const ICONS = {
    step: '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M6 9v6M13 6h7M13 18h7"/>',
    note: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.8v.01"/>',
    warning: '<path d="M12 4 2.5 20h19zM12 10v4.5M12 17.3v.01"/>',
    table: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M3 14.5h18M10 5v14"/>',
};
const icon = (name) => `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name]}</svg>`;

const EMPTY_STEP = { type: 'step', content: [{ type: 'heading', attrs: { level: 3 } }] };

/** Which step the caret is in: its node, where it starts, and how deep it is. */
const stepAt = ($pos) => {
    for (let depth = $pos.depth; depth > 0; depth--) {
        if ($pos.node(depth).type.name === 'step') return { node: $pos.node(depth), start: $pos.before(depth), depth };
    }
    return null;
};

const Steps = Node.create({
    name: 'steps',
    // No priority here: the schema fills an empty block with its first one, and that has to stay the paragraph.
    group: 'block',
    content: 'step+',
    parseHTML: () => [{ tag: 'ol[data-type="steps"]', priority: 60 }],
    renderHTML: ({ HTMLAttributes }) => ['ol', mergeAttributes(HTMLAttributes, { 'data-type': 'steps' }), 0],
    addCommands() {
        return {
            // Inside steps: the next one. Anywhere else: the first.
            addStep: () => ({ state, tr, dispatch, chain }) => {
                const here = stepAt(state.selection.$from);
                if (!here) return chain().insertContent({ type: 'steps', content: [EMPTY_STEP] }).command(({ tr: t }) => toHeading(t)).run();
                if (dispatch) {
                    const end = here.start + tr.doc.nodeAt(here.start).nodeSize;
                    tr.insert(end, state.schema.nodeFromJSON(EMPTY_STEP)).setSelection(TextSelection.create(tr.doc, end + 2)).scrollIntoView();
                }
                return true;
            },
        };
    },
});

// After the first step is put in, the caret goes to its title.
const toHeading = (tr) => {
    const here = stepAt(tr.selection.$from);
    if (here) tr.setSelection(TextSelection.create(tr.doc, here.start + 2));
    return true;
};

const Step = Node.create({
    name: 'step',
    content: 'block+',
    defining: true,
    parseHTML: () => [{ tag: 'li', context: 'steps/', priority: 60 }],
    renderHTML: ({ HTMLAttributes }) => ['li', HTMLAttributes, 0],
});

const StepKeys = Extension.create({
    name: 'stepKeys',
    priority: 1100, // before Enter's usual meanings
    addKeyboardShortcuts() {
        return {
            // An empty line at the end of a step starts the next step. In a step with nothing in it, it ends the steps.
            Enter: () => this.editor.commands.command(({ state, tr, dispatch }) => {
                const { $from, empty } = state.selection;
                const here = stepAt($from);
                if (!here || !empty || $from.depth !== here.depth + 1 || $from.parent.content.size > 0) return false;
                const steps = $from.node(here.depth - 1);
                if (here.node.textContent === '' && !here.node.firstChild.isAtom && $from.index(here.depth - 1) === steps.childCount - 1) {
                    if (dispatch) {
                        const only = steps.childCount === 1;
                        const from = only ? $from.before(here.depth - 1) : here.start;
                        tr.delete(from, from + (only ? steps.nodeSize : here.node.nodeSize));
                        const at = only ? from : from + 1; // after the list
                        tr.insert(at, state.schema.nodes.paragraph.create()).setSelection(TextSelection.create(tr.doc, at + 1)).scrollIntoView();
                    }
                    return true;
                }
                if ($from.parent.type.name !== 'paragraph' || $from.index(here.depth) !== here.node.childCount - 1 || here.node.childCount < 2) return false;
                if (dispatch) {
                    tr.delete($from.before(), $from.after());
                    const end = here.start + tr.doc.nodeAt(here.start).nodeSize;
                    tr.insert(end, state.schema.nodeFromJSON(EMPTY_STEP)).setSelection(TextSelection.create(tr.doc, end + 2)).scrollIntoView();
                }
                return true;
            }),
        };
    },
});

const Aside = Node.create({
    name: 'aside',
    group: 'block',
    content: 'block+',
    defining: true,
    addAttributes: () => ({ type: { default: 'note', parseHTML: (el) => (el.dataset.type === 'warning' ? 'warning' : 'note'), renderHTML: ({ type }) => ({ 'data-type': type }) } }),
    parseHTML: () => [{ tag: 'aside' }],
    renderHTML: ({ HTMLAttributes }) => ['aside', HTMLAttributes, 0],
});

// A picture's second version, for dark pages. Two attributes on the picture itself, so it moves and goes with it.
const DarkPicture = Extension.create({
    name: 'darkPicture',
    addGlobalAttributes: () => [{
        types: ['image'],
        attributes: {
            dark: { default: null, parseHTML: (el) => el.getAttribute('data-dark'), renderHTML: ({ dark }) => (dark ? { 'data-dark': dark } : {}) },
            darkSize: { default: null, parseHTML: (el) => el.getAttribute('data-dark-size'), renderHTML: ({ darkSize }) => (darkSize ? { 'data-dark-size': darkSize } : {}) },
        },
    }],
});

/**
 * @param {HTMLTextAreaElement} textarea its data-fw-article holds the words as JSON
 * @returns {{ extensions: any[], slash: any[], ready: (editor: any, docked: boolean, send: (file: File) => Promise<any>) => void }}
 */
export function article(textarea) {
    let words = {};
    try { words = JSON.parse(textarea.dataset.fwArticle || '{}'); } catch { words = {}; }
    const word = (id, title, hint) => ({ title: words[id]?.[0] || title, hint: words[id]?.[1] || hint });
    const aside = (type) => (c) => c.insertContent({ type: 'aside', attrs: { type }, content: [{ type: 'paragraph' }] });

    return {
        extensions: [Steps, Step, StepKeys, Aside, DarkPicture, TableKit.configure({ table: { resizable: false } })],
        slash: [
            { id: 'step', icon: icon('step'), keys: ['step', 'steps', 'number'], ...word('step', 'Step', 'The next number, by itself'), run: (c) => c.addStep() },
            { id: 'note', icon: icon('note'), keys: ['note', 'info', 'tip'], ...word('note', 'Note', 'Good to know'), run: aside('note') },
            { id: 'warning', icon: icon('warning'), keys: ['warning', 'careful', 'alert'], ...word('warning', 'Warning', 'Stop and read this first'), run: aside('warning') },
            { id: 'table', icon: icon('table'), keys: ['table', 'grid', 'settings'], ...word('table', 'Table', 'Settings and what to fill in'), run: (c) => c.insertTable({ rows: 3, cols: 2, withHeaderRow: true }) },
        ],
        ready(editor, docked, send) {
            const bar = document.createElement('div');
            bar.className = 'fw-ed-table';
            bar.setAttribute('role', 'toolbar');
            bar.setAttribute('aria-label', words.table?.[0] || 'Table');
            bar.hidden = true;
            const actions = [
                ['add_row', 'Add a row', 'addRowAfter'], ['add_column', 'Add a column', 'addColumnAfter'],
                ['name_column', 'Names in the first column', 'toggleHeaderColumn'],
                ['remove_row', 'Remove row', 'deleteRow'], ['remove_column', 'Remove column', 'deleteColumn'], ['remove_table', 'Remove table', 'deleteTable'],
            ];
            bar.append(...actions.map(([id, label, command]) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = words[id] || label;
                b.addEventListener('mousedown', (e) => e.preventDefault()); // keep the caret in its cell
                b.addEventListener('click', () => editor.chain().focus()[command]().run());
                return b;
            }));
            const top = docked && document.querySelector('.fw-kb-tools'); // the format buttons are at the keyboard there
            if (top) {
                top.append(bar);
                const head = document.querySelector('.fw-kb-bar'); // its height changes with what it says about saving
                // An iPhone with its keyboard open moves the page up behind the edge of the screen: "the top" is lower then.
                const view = window.visualViewport;
                const place = () => { top.style.insetBlockStart = `${Math.max(head?.offsetHeight ?? 0, Math.ceil(view?.offsetTop ?? 0))}px`; };
                if (head) new ResizeObserver(place).observe(head);
                view?.addEventListener('resize', place);
                view?.addEventListener('scroll', place);
                editor.on('destroy', () => { view?.removeEventListener('resize', place); view?.removeEventListener('scroll', place); });
            }
            else editor.view.dom.parentElement.insertAdjacentElement('afterend', bar);
            const refresh = () => { bar.hidden = !editor.isActive('table'); };
            editor.on('selectionUpdate', refresh);
            editor.on('transaction', refresh);
            refresh();

            // Which language a code block is in: the server colors it when the article is published.
            const code = document.createElement('div');
            code.className = 'fw-ed-table fw-ed-code';
            code.setAttribute('role', 'group');
            code.setAttribute('aria-label', words.code || 'Code block');
            const label = document.createElement('label');
            const pick = document.createElement('select');
            pick.className = 'fw-input';
            pick.append(new Option(words.plain || 'Plain text', ''), ...Object.entries(words.languages ?? {}).map(([id, name]) => new Option(name, id)));
            label.append(words.language || 'Language', pick);
            const hint = document.createElement('span');
            hint.textContent = words.colors || 'Readers see it in color.';
            code.append(label, hint);
            bar.insertAdjacentElement('afterend', code);
            pick.addEventListener('change', () => {
                const language = pick.value || null; // read first: on a phone focus() is immediate, and puts the picker back
                editor.chain().focus().updateAttributes('codeBlock', { language }).run();
            });
            const which = () => {
                code.hidden = !editor.isActive('codeBlock') && document.activeElement !== pick;
                if (code.hidden) return;
                const language = editor.getAttributes('codeBlock').language ?? '';
                pick.value = language;
                if (pick.value !== language) pick.value = '';
                hint.hidden = pick.value === '';
            };
            editor.on('selectionUpdate', which);
            editor.on('transaction', which);
            which();

            // The picked picture's version for dark pages.
            const dark = document.createElement('div');
            dark.className = 'fw-ed-table fw-ed-code';
            dark.setAttribute('role', 'group');
            dark.setAttribute('aria-label', words.dark_picture || 'Picture for dark mode');
            const seen = Object.assign(new Image(), { alt: '', className: 'fw-ed-dark' });
            const file = Object.assign(document.createElement('input'), { type: 'file', accept: 'image/jpeg,image/png,image/gif,image/webp', hidden: true });
            const act = (run) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.addEventListener('mousedown', (e) => e.preventDefault()); // keep the picture picked
                b.addEventListener('click', run);
                return b;
            };
            let at = null; // where the picture was when its second one was asked for
            const add = act(() => { at = editor.state.selection.from; file.click(); });
            const remove = act(() => { editor.chain().focus().updateAttributes('image', { dark: null, darkSize: null }).run(); });
            remove.textContent = words.remove_dark || 'Remove dark version';
            const about = document.createElement('span');
            about.textContent = words.dark_hint || 'Shown to readers who use dark mode.';
            dark.append(seen, add, remove, about, file);
            code.insertAdjacentElement('afterend', dark);
            file.addEventListener('change', async () => {
                const [picked] = file.files;
                file.value = '';
                const src = editor.state.doc.nodeAt(at)?.attrs.src;
                const sent = picked && src ? await send(picked) : null;
                if (!sent) return;
                // The text may have moved while it was uploading: the picture is found again by its address.
                editor.commands.command(({ tr, state }) => {
                    state.doc.descendants((node, pos) => {
                        if (node.type.name === 'image' && node.attrs.src === src) tr.setNodeMarkup(pos, null, { ...node.attrs, dark: sent.src, darkSize: `${sent.width}x${sent.height}` });
                    });
                    return true;
                });
            });
            const picture = () => {
                dark.hidden = !editor.isActive('image');
                if (dark.hidden) return;
                const has = editor.getAttributes('image').dark;
                seen.hidden = remove.hidden = !has;
                about.hidden = Boolean(has);
                if (has && seen.getAttribute('src') !== has) seen.src = has;
                add.textContent = has ? words.change_dark || 'Change dark version' : words.add_dark || 'Add a dark version';
            };
            editor.on('selectionUpdate', picture);
            editor.on('transaction', picture);
            picture();
        },
    };
}
