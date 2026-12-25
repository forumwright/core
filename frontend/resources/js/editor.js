// The Forumwright editor: a social-style writing box over a plain <textarea>. The textarea stays the form's
// field (it holds the formatted text as HTML, which the server cleans; without JavaScript it stays a plain box).
import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { Placeholder, CharacterCount, Selection } from '@tiptap/extensions';
import BubbleMenu from '@tiptap/extension-bubble-menu';
import { slashMenu } from './editor-slash';
import { mentionMenu } from './editor-mention';
import { Highlight, checklist } from './editor-marks';
import { formatPopup } from './editor-popup';
import Image from '@tiptap/extension-image';

// Pictures keep their size (the page doesn't jump while they load) and load lazily.
const Picture = Image.extend({
    addAttributes() {
        return { ...this.parent?.(), width: { default: null }, height: { default: null } };
    },
}).configure({ allowBase64: false, HTMLAttributes: { loading: 'lazy', decoding: 'async' } });

const EMOJI = ['😀', '😂', '😊', '😍', '🤔', '😮', '😢', '😡', '👍', '👎', '👏', '🙏', '🎉', '🔥', '❤️', '💯', '✅', '❌', '⭐', '📷', '🎞️', '🌅', '🌃', '🙌', '👀', '💡', '🤝', '😅', '🥳', '🤯'];

const ICONS = {
    bold: '<path d="M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z"/>',
    italic: '<path d="M14 5h-4M14 19h-4M14 5l-4 14"/>',
    strike: '<path d="M5 12h14M16 7a4 4 0 0 0-4-2c-2.2 0-4 1.3-4 3 0 1.4 1 2.3 3 3M8 17a4 4 0 0 0 4 2c2.2 0 4-1.3 4-3"/>',
    heading: '<path d="M6 5v14M18 5v14M6 12h12"/>',
    quote: '<path d="M7 7h4v4H8l-1 4M15 7h4v4h-3l-1 4"/>',
    bullet: '<path d="M10 6h10M10 12h10M10 18h10"/><circle cx="5" cy="6" r="1"/><circle cx="5" cy="12" r="1"/><circle cx="5" cy="18" r="1"/>',
    ordered: '<path d="M10 6h10M10 12h10M10 18h10M4 6h2v4M4 10h3M4 14h3l-3 4h3"/>',
    code: '<path d="M9 8l-4 4 4 4M15 8l4 4-4 4"/>',
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    underline: '<path d="M7 4v7a5 5 0 0 0 10 0V4M5 20h14"/>',
    marker: '<path d="M14 4l6 6-8 8H8l-2-2v-4zM4 21h16"/>',
    checklist: '<path d="M4 6l1.5 1.5L8 5M4 16l1.5 1.5L8 15M12 6.5h8M12 16.5h8"/>',
    text: '<path d="M5 6h14M12 6v13"/>',
    more: '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3"/>',
    down: '<path d="M7 10l5 5 5-5"/>',
    indent: '<path d="M4 5h16M11 10h9M11 14h9M4 19h16M4 9.5l3 2.5-3 2.5"/>',
    outdent: '<path d="M4 5h16M11 10h9M11 14h9M4 19h16M7 9.5L4 12l3 2.5"/>',
    clear: '<path d="M6 5h12M12 5l-2 8M4 20L20 4M9 19h3"/>',
    unlink: '<path d="M9 15l-2 2a3.5 3.5 0 0 1-5-5l3-3M15 9l2-2a3.5 3.5 0 0 1 5 5l-3 3M4 4l16 16"/>',
    format: '<path d="M4 18 9 6l5 12M5.7 14h6.6M16 18v-6.5a2.5 2.5 0 0 1 5 0V18M16 14h5"/>',
    subheading: '<path d="M6 7v10M14 7v10M6 12h8M18 13l2-1v5"/>',
    codeblock: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 10l-2 2 2 2M14 10l2 2-2 2"/>',
    divider: '<path d="M4 12h16M8 7h8M8 17h8"/>',
    picture: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
    how: '<path d="M8 5v14l11-7z"/>',
    emoji: '<circle cx="12" cy="12" r="9"/><path d="M8.5 14.5a4 4 0 0 0 7 0M9 9.5h.01M15 9.5h.01"/>',
};

export const icon = (name) => `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name]}</svg>`;

function button(name, label, onClick, isActive) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'fw-ed-btn';
    b.innerHTML = icon(name);
    b.setAttribute('aria-label', label);
    b.title = label;
    b.addEventListener('mousedown', (e) => e.preventDefault()); // keep the selection in the editor
    b.addEventListener('click', onClick);
    if (isActive) b.dataset.active = '';
    b._isActive = isActive;
    return b;
}

/** What's in the box: our own HTML, or what someone typed before the editor was here (on a slow line). That's kept to the letter: "a < b", new lines, the space they just typed. */
const written = (value) => (value === '' || /^\s*<[a-z]/i.test(value) ? value : {
    type: 'doc', content: value.split('\n').map((line) => ({ type: 'paragraph', content: line === '' ? [] : [{ type: 'text', text: line }] })),
});

/** @param extra what an article's box adds (editor-article.js); a post has none */
export function mount(textarea, extra = null) {
    textarea.dataset.fwEditorReady = '';
    const t = (key, fallback) => textarea.dataset[key] || fallback;
    const form = textarea.closest('form');

    // The page already drew the editor's frame around the box (partials/editor-open), so nothing jumps.
    const drawn = textarea.parentElement?.classList.contains('fw-ed') ? textarea.parentElement : null;
    const shell = drawn ?? document.createElement('div');
    shell.className = 'fw-ed';
    shell.querySelectorAll('[data-fw-ed-idle]').forEach((el) => el.remove());
    const surface = document.createElement('div');
    const formatBar = document.createElement('div');
    formatBar.className = 'fw-ed-format';
    formatBar.setAttribute('role', 'toolbar');
    formatBar.setAttribute('aria-label', t('labelFormatting', 'Formatting'));
    formatBar.hidden = true;
    const bottom = document.createElement('div');
    bottom.className = 'fw-ed-bar';
    let popupWords = {};
    try { popupWords = JSON.parse(textarea.dataset.popup || '{}'); } catch { popupWords = {}; }
    // Phones and tablets show their own menu over selected text, so ours sits above the keyboard there.
    const docked = window.matchMedia('(max-width: 640px), (pointer: coarse)').matches;
    shell.classList.toggle('is-docked', docked);
    const popup = formatPopup({ shell, icon, words: popupWords, docked, highlight: textarea.dataset.highlight !== undefined, label: t('labelFormatting', 'Formatting'), linkLabel: t('labelLinkAddress', 'Link address') });

    if (!drawn) textarea.insertAdjacentElement('beforebegin', shell);
    shell.prepend(surface);
    shell.append(formatBar, bottom, ...(docked ? [popup.el] : [])); // over a selection the editor adds it itself; hidden, it would widen a narrow page
    if (drawn && textarea.offsetHeight) surface.style.cssText = `display: grid; grid-template-columns: minmax(0, 1fr); min-block-size: ${textarea.offsetHeight}px`; // what's below stays where it is
    shell.appendChild(textarea); // the real field, hidden but submitted
    textarea.hidden = true;
    const wasRequired = textarea.required;
    textarea.required = false; // a hidden required field blocks the form silently; the editor checks instead

    const max = Number(textarea.getAttribute('maxlength')) || null;
    // Drafts: kept in this browser per page and box, until posted (cleared on sign-out by app.js). An article saves its own.
    const draftKey = textarea.id && textarea.dataset.fwArticle === undefined ? `fw-draft:${location.pathname}#${textarea.id}` : null;
    const sentKey = `${draftKey}~sent`;
    let saved = draftKey ? localStorage.getItem(draftKey) : null;
    let unsent = saved !== null && localStorage.getItem(sentKey) !== null; // sent, and no page has said that it arrived
    const said = (html) => new DOMParser().parseFromString(html, 'text/html').body.textContent.replace(/\s+/g, '');
    // It did arrive after all, and only the word of it got lost: it stands right here, by them. Nobody posts it twice.
    if (unsent && said(saved) !== '' && [...document.querySelectorAll('[data-fw-own] .fw-prose')].some((p) => said(p.innerHTML) === said(saved))) {
        [draftKey, sentKey].forEach((k) => localStorage.removeItem(k));
        saved = null; unsent = false;
    }
    if (saved && (unsent || textarea.value.trim() === '')) textarea.value = saved; // an edit's box is never empty
    let saveTimer = null;
    const saveDraft = (markdown) => {
        if (!draftKey) return;
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            localStorage.removeItem(sentKey); // something else now
            if (markdown === '') localStorage.removeItem(draftKey); else localStorage.setItem(draftKey, markdown);
        }, 400);
    };
    const label = textarea.labels?.[0];
    // The "/" menu's choices; its words come from the page (data-slash), with English fallbacks.
    let slashWords = {};
    try { slashWords = JSON.parse(textarea.dataset.slash || '{}'); } catch { slashWords = {}; }
    const word = (id, title, hint) => ({ title: slashWords[id]?.[0] || title, hint: slashWords[id]?.[1] || hint });
    const slashItems = [
        ...(extra?.slash ?? []),
        { id: 'heading', icon: icon('heading'), keys: ['heading', 'h2', 'title'], ...word('heading', 'Heading', 'A big section title'), run: (c) => c.setHeading({ level: 2 }) },
        { id: 'subheading', icon: icon('subheading'), keys: ['subheading', 'h3', 'small'], ...word('subheading', 'Small heading', 'A smaller title'), run: (c) => c.setHeading({ level: 3 }) },
        { id: 'bullets', icon: icon('bullet'), keys: ['bullet', 'list', 'ul'], ...word('bullets', 'Bulleted list', 'A simple list'), run: (c) => c.toggleBulletList() },
        { id: 'numbers', icon: icon('ordered'), keys: ['numbered', 'list', 'ol', '1'], ...word('numbers', 'Numbered list', 'A list with numbers'), run: (c) => c.toggleOrderedList() },
        { id: 'checklist', icon: icon('checklist'), keys: ['checklist', 'todo', 'task', 'check'], ...word('checklist', 'Checklist', 'Lines you can tick off'), run: (c) => c.toggleTaskList() },
        { id: 'quote', icon: icon('quote'), keys: ['quote', 'blockquote'], ...word('quote', 'Quote', 'Quote someone or something'), run: (c) => c.toggleBlockquote() },
        { id: 'codeblock', icon: icon('codeblock'), keys: ['code', 'pre'], ...word('codeblock', 'Code block', 'Code, kept exactly as typed'), run: (c) => c.toggleCodeBlock() },
        { id: 'divider', icon: icon('divider'), keys: ['divider', 'line', 'hr', 'rule'], ...word('divider', 'Divider', 'A line between two parts'), run: (c) => c.setHorizontalRule() },
        ...(textarea.dataset.uploadUrl ? [{ id: 'picture', icon: icon('picture'), keys: ['picture', 'image', 'photo', 'img'], ...word('picture', 'Picture', 'Upload a picture from your device'), run: (c) => { setTimeout(() => picker.click(), 0); return c; } }] : []),
        { id: 'emoji', icon: icon('emoji'), keys: ['emoji', 'smile'], ...word('emoji', 'Emoji', 'Pick an emoji'), run: (c) => { setTimeout(() => emoji.click(), 0); return c; } },
        ...(textarea.dataset.look ? [{ id: 'how', icon: icon('how'), keys: ['how', 'help', 'show', '?'], ...word('how', 'Show me how', 'The editor in ten seconds'), run: (c) => { setTimeout(() => look(true), 0); return c; } }] : []),
    ];
    // The editor playing by itself (first-look.js): once, for whoever hasn't seen it, and with "Show me how".
    const look = (again) => import('./first-look.js').then(({ firstLook }) => firstLook({ editor, shell, bar: docked ? popup.el : null, icon, highlight: textarea.dataset.highlight !== undefined, url: textarea.dataset.look, again }));

    const editor = new Editor({
        element: surface,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                link: { openOnClick: false, autolink: true, defaultProtocol: 'https', protocols: ['http', 'https', 'mailto'], HTMLAttributes: { rel: 'nofollow ugc noopener noreferrer' } },
                codeBlock: { HTMLAttributes: { class: 'fw-ed-pre' } },
            }),
            Placeholder.configure({ placeholder: textarea.getAttribute('placeholder') || '' }),
            CharacterCount.configure({ limit: max }),
            Highlight,
            ...(extra?.extensions ?? []),
            ...checklist(t('labelTick', 'Done')),
            Selection.configure({ className: 'fw-ed-held' }), // the words stay marked while the link is typed
            ...(docked ? [] : [BubbleMenu.configure({
                element: popup.el, updateDelay: 120, options: { placement: 'top', offset: 8, flip: { padding: 64 }, shift: { padding: 8 } },
                shouldShow: ({ editor: ed, state, from, to }) => ed.isEditable && !state.selection.empty && !state.selection.node && state.doc.textBetween(from, to) !== ''
                    && (ed.view.hasFocus() || popup.el.contains(document.activeElement)),
            })]),
            Extension.create({
                name: 'fwPopupKeys',
                addKeyboardShortcuts: () => ({
                    'Mod-\\': () => popup.clear(),
                    'Alt-F10': () => popup.enter() || (formatBar.hidden && aa.click(), formatButtons[0].focus(), true),
                    ...(textarea.dataset.highlight !== undefined ? { 'Mod-Shift-h': () => editor.chain().focus().toggleMark('highlight', { color: 'yellow' }).run() } : {}),
                }),
            }),
            slashMenu({ shell, label: t('labelSlash', 'Insert'), items: slashItems }),
            ...(textarea.dataset.uploadUrl ? [Picture] : []),
            ...(textarea.dataset.mentionUrl ? [mentionMenu({ shell, url: textarea.dataset.mentionUrl, label: t('labelMention', 'Mention someone') })] : []),
        ],
        content: written(textarea.value),
        editorProps: {
            // The line being written never hides under the docked toolbar, or under an article's bars.
            ...(docked || extra ? { scrollThreshold: { top: extra ? 160 : 8, right: 0, bottom: docked ? 64 : 120, left: 0 }, scrollMargin: { top: extra ? 168 : 8, right: 0, bottom: docked ? 72 : 128, left: 0 } } : {}),
            handlePaste: (view, event) => {
                const files = [...(event.clipboardData?.files ?? [])].filter((f) => f.type.startsWith('image/'));
                if (!files.length || !textarea.dataset.uploadUrl) return false;
                files.forEach((f) => upload(f));
                return true;
            },
            handleDrop: (view, event, slice, moved) => {
                const files = [...(event.dataTransfer?.files ?? [])].filter((f) => f.type.startsWith('image/'));
                if (moved || !files.length || !textarea.dataset.uploadUrl) return false;
                const at = view.posAtCoords({ left: event.clientX, top: event.clientY });
                files.forEach((f) => upload(f, at?.pos));
                event.preventDefault();
                return true;
            },
            attributes: {
                class: 'fw-ed-surface',
                role: 'textbox',
                'aria-multiline': 'true',
                ...(label ? { 'aria-labelledby': label.id || (label.id = `${textarea.id}-label`) /* Livewire views carry it themselves: an update would take this one away */ } : { 'aria-label': textarea.getAttribute('placeholder') || 'Write' }),
            },
        },
        onUpdate: ({ editor: ed }) => {
            textarea.value = ed.isEmpty ? '' : ed.getHTML();
            textarea.dispatchEvent(new Event('input', { bubbles: true })); // wire:model and character counters
            saveDraft(textarea.value);
        },
    });

    textarea.fwEditor = editor; // for tests and tools
    popup.wire(editor);
    extra?.ready(editor, docked, (file) => send(file));
    // Text that ends in a list or a quote gets its empty last line now. Left for later, it would come in the middle of the
    // first command on a touch screen (a picture picked before the box was tapped), and that command would fail.
    editor.view.dispatch(editor.state.tr.setMeta('preventUpdate', true));
    editor.on('destroy', popup.destroy);
    const chain = () => editor.chain().focus();
    const toLink = async () => {
        const previous = editor.getAttributes('link').href || '';
        const { ask } = await import('./ui.js');
        const url = await ask(t('labelLinkPrompt', 'Link address'), previous, null, 'url');
        if (url === null) return;
        if (url.trim() === '') return chain().extendMarkRange('link').unsetLink().run();
        chain().extendMarkRange('link').setLink({ href: url.trim() }).run();
    };

    // Pictures: uploaded as soon as they're pasted, dropped or picked; the status line says what's happening.
    const status = document.createElement('span');
    status.className = 'fw-ed-status';
    status.setAttribute('role', 'status');
    let uploading = 0;
    const say = (text, bad = false) => { status.textContent = text; status.classList.toggle('is-bad', bad); };
    if (unsent) say(t('labelUnsent', 'This wasn’t sent. It’s still here.'), true);
    const send = async (file) => {
        if (window.fwEditPicture && ['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
            const edited = await window.fwEditPicture(file, t('labelInsertPicture', 'Insert picture'), t('labelAsIs', 'To add it as it is, choose Cancel.'));
            if (edited) file = edited;
        }
        if (file.size > 10 * 1024 * 1024) { say(t('labelTooBig', 'That picture is over 10 MB.'), true); return null; }
        uploading += 1;
        say(t('labelUploading', 'Uploading picture…'));
        const body = new FormData();
        body.append('picture', file);
        try {
            const res = await fetch(textarea.dataset.uploadUrl, {
                method: 'POST', body, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data?.errors?.picture?.[0] || data?.message || t('labelUploadFailed', 'That picture couldn’t be uploaded.'));
            say('');
            return { ...data, alt: file.name.replace(/\.[a-z0-9]+$/i, '').slice(0, 120) };
        } catch (e) {
            say(e.message || t('labelUploadFailed', 'That picture couldn’t be uploaded.'), true);
            return null;
        } finally {
            uploading -= 1;
            if (uploading > 0) say(t('labelUploading', 'Uploading picture…'));
        }
    };
    const upload = async (file, pos) => {
        const sent = await send(file);
        if (!sent) return;
        const node = { type: 'image', attrs: { src: sent.src, width: sent.width, height: sent.height, alt: sent.alt } };
        (pos === undefined ? editor.chain().focus() : editor.chain().focus().setTextSelection(pos)).insertContent(node).run();
    };
    const picker = document.createElement('input');
    picker.type = 'file';
    picker.accept = 'image/jpeg,image/png,image/gif,image/webp';
    picker.multiple = true;
    picker.hidden = true;
    picker.addEventListener('change', () => { [...picker.files].forEach((f) => upload(f)); picker.value = ''; });
    shell.append(picker);

    const formatButtons = [
        button('bold', t('labelBold', 'Bold'), () => chain().toggleBold().run(), () => editor.isActive('bold')),
        button('italic', t('labelItalic', 'Italic'), () => chain().toggleItalic().run(), () => editor.isActive('italic')),
        button('underline', popupWords.underline || 'Underline', () => chain().toggleUnderline().run(), () => editor.isActive('underline')),
        button('strike', t('labelStrike', 'Strikethrough'), () => chain().toggleStrike().run(), () => editor.isActive('strike')),
        button('heading', t('labelHeading', 'Heading'), () => chain().toggleHeading({ level: 2 }).run(), () => editor.isActive('heading')),
        button('quote', t('labelQuote', 'Quote'), () => chain().toggleBlockquote().run(), () => editor.isActive('blockquote')),
        button('bullet', t('labelBullets', 'Bulleted list'), () => chain().toggleBulletList().run(), () => editor.isActive('bulletList')),
        button('ordered', t('labelNumbers', 'Numbered list'), () => chain().toggleOrderedList().run(), () => editor.isActive('orderedList')),
        button('checklist', popupWords.checklist || 'Checklist', () => chain().toggleTaskList().run(), () => editor.isActive('taskList')),
        button('code', t('labelCode', 'Code'), () => chain().toggleCode().run(), () => editor.isActive('code')),
        button('link', t('labelLink', 'Link'), toLink, () => editor.isActive('link')),
        ...(textarea.dataset.uploadUrl ? [button('picture', t('labelPicture', 'Picture'), () => picker.click())] : []),
    ];
    formatBar.append(...formatButtons);
    // A writing page has room: its toolbar is always there, where the page wants it. Docked, the formats are above the keyboard.
    const home = !docked && textarea.dataset.toolbar ? document.querySelector(textarea.dataset.toolbar) : null;
    if (home) {
        const table = slashItems.find((i) => i.id === 'table');
        if (table) {
            const b = button('table', table.title, () => table.run(chain()).run(), () => editor.isActive('table'));
            b.innerHTML = table.icon;
            formatButtons.push(b);
            formatBar.append(b);
        }
        formatBar.hidden = false;
        home.append(formatBar);
    }

    // Bottom bar: Aa (formatting), emoji, then the character count when it matters.
    const aa = button('format', t('labelFormatting', 'Formatting'), () => {
        formatBar.hidden = !formatBar.hidden;
        aa.setAttribute('aria-expanded', String(!formatBar.hidden));
    });
    aa.setAttribute('aria-expanded', 'false');
    const emojiWrap = document.createElement('div');
    emojiWrap.className = 'fw-ed-emoji-wrap';
    const panel = document.createElement('div');
    panel.className = 'fw-ed-emoji';
    panel.hidden = true;
    panel.setAttribute('role', 'group');
    panel.setAttribute('aria-label', t('labelEmoji', 'Emoji'));
    EMOJI.forEach((e) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = e;
        b.setAttribute('aria-label', e);
        b.addEventListener('mousedown', (ev) => ev.preventDefault());
        b.addEventListener('click', () => { chain().insertContent(e).run(); panel.hidden = true; emoji.setAttribute('aria-expanded', 'false'); });
        panel.appendChild(b);
    });
    const emoji = button('emoji', t('labelEmoji', 'Emoji'), () => {
        panel.hidden = !panel.hidden;
        emoji.setAttribute('aria-expanded', String(!panel.hidden));
    });
    emoji.setAttribute('aria-expanded', 'false');
    emojiWrap.append(emoji, panel);
    document.addEventListener('click', (e) => { if (!emojiWrap.contains(e.target)) { panel.hidden = true; emoji.setAttribute('aria-expanded', 'false'); } });
    const count = document.createElement('span');
    count.className = 'fw-ed-count';
    count.setAttribute('aria-live', 'polite');
    const tip = document.createElement('span');
    tip.className = 'fw-ed-tip';
    tip.innerHTML = '<kbd>/</kbd> <span></span>';
    tip.querySelector('span').textContent = (home && textarea.dataset.toolbarTip) || t('labelSlashTip', 'for headings, lists and more');
    if (home) formatBar.append(tip);
    // Docked, every format is above the keyboard already: pictures take Aa's place.
    const first = docked ? (textarea.dataset.uploadUrl ? [button('picture', t('labelPicture', 'Picture'), () => picker.click())] : []) : (home ? [] : [aa]);
    bottom.append(...first, emojiWrap, ...(home ? [] : [tip]), status, count);

    const refresh = () => {
        formatButtons.forEach((b) => {
            if (!b._isActive) return;
            const on = b._isActive();
            b.toggleAttribute('data-active', on);
            b.setAttribute('aria-pressed', String(on));
        });
        popup.refresh();
        tip.hidden = !home && !editor.isEmpty;
        if (max) {
            const left = max - editor.storage.characterCount.characters();
            count.textContent = left < 200 ? String(left) : '';
        }
    };
    editor.on('selectionUpdate', refresh);
    editor.on('transaction', refresh);
    refresh();

    // Submitting: same rules as the textarea had (required), with the focus put back in the editor.
    form?.addEventListener('submit', (e) => {
        if (uploading > 0) {
            e.preventDefault();
            e.stopImmediatePropagation();
            say(t('labelWait', 'Wait for the picture to finish uploading.'), true);
            return;
        }
        textarea.value = editor.isEmpty ? '' : editor.getHTML();
        if (wasRequired && textarea.value.trim() === '') {
            e.preventDefault();
            e.stopImmediatePropagation();
            editor.commands.focus();
            return;
        }
        clearTimeout(saveTimer);
        if (!draftKey) return;
        if (form.dataset.fwPosts === undefined) return void localStorage.removeItem(draftKey); // saved right here, the page stays
        // Posting leads to another page, and only that one knows whether it worked: the session may have ended meanwhile, or the
        // connection. So the draft stays, with a ticket that comes back once the text is saved (app.js, Support\Drafts).
        const ticket = Date.now().toString(36) + Math.random().toString(36).slice(2, 12);
        try { localStorage.setItem(draftKey, textarea.value); localStorage.setItem(sentKey, ticket); } catch { return; } // no room: the text is on its way all the same
        const parts = form.hasAttribute('wire:submit') && form.closest('[wire\\:id]');
        if (parts) return void window.Livewire.find(parts.getAttribute('wire:id')).set('ticket', ticket, false);
        const field = form.elements.fw_draft ?? form.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: 'fw_draft' }));
        field.value = ticket;
    }, true);
    // Ctrl/⌘ + Enter posts, like most social apps.
    surface.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && (e.metaKey || e.ctrlKey) && form) {
            e.preventDefault();
            form.requestSubmit();
        }
    });
    if (textarea.dataset.lookFirst !== undefined && editor.getText().trim().length < 40) editor.on('focus', () => look(false));
    // Code that focuses the box (Alpine's Reply button) focuses the editor instead.
    textarea.focus = () => editor.commands.focus('end');
    // A box that was focused when the editor arrived keeps the focus.
    if (document.activeElement === textarea || textarea.autofocus) editor.commands.focus('end');
    // A Livewire post box submits by wire:submit and then navigates: the submit handler above clears its draft.
    return editor;
}
