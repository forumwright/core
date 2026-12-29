// Links that open up, already while somebody writes: the card stands where it will stand in the post, with a few buttons for
// how it's shown. Which link opens and how large is decided by the server (Embeds::whileWriting), with the rules of the
// finished post; here it's only asked and drawn. The text itself never changes: a link stays a link, with one word on it.
import { Extension } from '@tiptap/core';
import { Plugin, PluginKey, TextSelection } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';

const KEY = new PluginKey('fwEmbeds');
const bare = (s) => s.trim().replace(/^(?:https?:\/\/)?(?:www\.)?/i, '').replace(/\/$/, '').toLowerCase();
const siteOf = (url) => { try { return new URL(url, location.href).host.replace(/^www\./, ''); } catch { return url; } };

/** The links of a text, in order: where they are, how they're to be shown, whether they stand alone on their line. */
const found = new WeakMap();
function links(doc) {
    if (found.has(doc)) return found.get(doc);
    const all = [];
    doc.forEach((block, start) => {
        const scan = (node, at) => {
            const $at = doc.resolve(at);
            let quiet = false;
            for (let d = 1; d <= $at.depth; d++) quiet ||= ['blockquote', 'codeBlock', 'table'].includes($at.node(d).type.name);
            const top = node === block;
            const lines = [{ text: '', links: [] }];
            node.forEach((child, offset) => {
                const line = lines[lines.length - 1];
                if (child.type.name === 'hardBreak') { lines.push({ text: '', links: [] }); return; }
                const text = child.isText ? child.text : '\ufffc';
                line.text += text;
                const mark = child.marks.find((m) => m.type.name === 'link');
                const url = mark?.attrs.href ?? '';
                if (!/^(?:https?:\/\/|\/(?!\/))/i.test(url) || (url.startsWith('/@') && text.startsWith('@'))) return;
                const last = line.links[line.links.length - 1];
                if (last && last.to === at + offset && last.url === url) { last.to += child.nodeSize; last.text += text; } else line.links.push({ from: at + offset, to: at + offset + child.nodeSize, url, text, show: mark.attrs.show || null });
            });
            lines.forEach((line) => line.links.forEach((l) => all.push({
                ...l, quiet, top, block: at - 1, end: at - 1 + node.nodeSize, after: start + block.nodeSize,
                alone: ! quiet && node.type.name === 'paragraph' && line.links.length === 1 && line.text.trim() === l.text.trim() && bare(l.text) === bare(l.url),
                whole: lines.length === 1,
            })));
        };
        // `at`: where the words of a paragraph begin.
        if (block.isTextblock) scan(block, start + 1);
        else block.descendants((node, pos) => { if (node.isTextblock) scan(node, start + pos + 2); return !node.isTextblock; });
    });
    found.set(doc, all);
    return all;
}

/** The same link twice in a text is two. */
const named = (all, page) => { const seen = {}; return all.map((l) => ({ ...l, alone: l.alone && (page || l.top) })).map((l) => { const k = `${l.url} ${l.show} ${l.alone}`; seen[k] = (seen[k] ?? 0) + 1; return { ...l, key: `${k} ${seen[k]}` }; }); };

export function embeds({ url, words, page }) {
    const w = (key, fallback) => words[key] || fallback;
    return Extension.create({
        name: 'fwEmbeds',
        addGlobalAttributes: () => [{
            types: ['link'],
            attributes: { show: { default: null, parseHTML: (el) => el.dataset.show || null, renderHTML: ({ show }) => (show ? { 'data-show': show } : {}) } },
        }],
        addProseMirrorPlugins() {
            const editor = this.editor;
            const change = (key, how) => {
                const { state, view } = editor;
                const link = named(links(state.doc), page).find((l) => l.key === key);
                if (!link) return;
                const { tr } = state;
                if (how === 'out') {
                    const block = state.doc.nodeAt(link.block);
                    if (link.alone && link.whole && link.top && state.doc.childCount > 1) tr.delete(link.block, link.block + block.nodeSize);
                    else tr.delete(link.from, link.to);
                } else {
                    state.doc.nodesBetween(link.from, link.to, (node, pos) => {
                        const mark = node.isText && node.marks.find((m) => m.type.name === 'link');
                        if (mark) tr.addMark(Math.max(pos, link.from), Math.min(pos + node.nodeSize, link.to), mark.type.create({ ...mark.attrs, show: how }));
                    });
                    tr.setSelection(TextSelection.create(tr.doc, link.to));
                }
                view.dispatch(tr);
                view.focus();
            };
            const button = (label, act, pressed) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = label;
                if (pressed !== undefined) b.setAttribute('aria-pressed', String(pressed));
                b.addEventListener('mousedown', (e) => e.preventDefault());
                b.addEventListener('click', act);
                return b;
            };
            const box = (name) => { const el = document.createElement('div'); el.className = name; el.contentEditable = 'false'; return el; };
            const card = (link, answer, here) => () => {
                const el = box('fw-ed-embed');
                if (here) {
                    const bar = document.createElement('div');
                    bar.className = 'fw-ed-embed-tools';
                    bar.setAttribute('role', 'toolbar');
                    bar.setAttribute('aria-label', w('tools', 'This link'));
                    bar.append(
                        button(w('large', 'Large'), () => change(link.key, 'large'), !answer.small),
                        button(w('small', 'Small'), () => change(link.key, 'small'), answer.small),
                        button(w('link', 'Just a link'), () => change(link.key, 'link'), false),
                        button(w('out', 'Take out'), () => change(link.key, 'out')),
                    );
                    el.append(bar);
                }
                const drawn = document.createElement('div');
                drawn.innerHTML = answer.html; // drawn and cleaned by our own server
                drawn.inert = true;
                el.append(drawn);
                // Pressing the card puts the caret at its link: the address and the buttons come out.
                el.addEventListener('mousedown', (e) => {
                    if (e.target.closest('button')) return;
                    e.preventDefault();
                    const now = named(links(editor.state.doc), page).find((l) => l.key === link.key);
                    if (now) { editor.view.dispatch(editor.state.tr.setSelection(TextSelection.create(editor.state.doc, now.to))); editor.view.focus(); }
                });
                return el;
            };
            const looking = (link) => () => {
                const el = box('fw-ed-embed fw-ed-embed-wait');
                const line = document.createElement('span');
                line.textContent = w('looking', 'Looking at :site…').replace(':site', siteOf(link.url));
                el.append(line, document.createElement('i'), document.createElement('i'), document.createElement('i'));
                return el;
            };
            const note = () => { const el = box('fw-ed-embed-note'); el.textContent = w('none', 'This page has nothing to show, so it stays a link.'); return el; };
            const again = (link) => () => {
                const el = box('fw-ed-embed-tools is-one');
                el.append(button(w('show', 'Show the page'), () => change(link.key, null)));
                return el;
            };
            const spec = (key) => ({ key, side: 1, ignoreSelection: true, stopEvent: () => true });
            const draw = (state, answers) => {
                const { from, to } = state.selection;
                const out = [];
                named(links(state.doc), page).forEach((link) => {
                    const answer = answers.get(link.key);
                    const here = from >= link.from && to <= link.to;
                    const at = link.alone ? (link.whole ? link.end : link.to) : link.after;
                    if (answer?.state === 'card') {
                        if (link.alone && link.whole) out.push(Decoration.node(link.block, link.end, { class: here ? 'fw-ed-address is-here' : 'fw-ed-address' }));
                        out.push(Decoration.widget(at, card(link, answer, here), spec(`card ${here} ${answer.small} ${link.key} ${answer.n}`)));
                    } else if (answer?.state === 'looking') {
                        out.push(Decoration.widget(at, looking(link), spec(`wait ${link.key}`)));
                    } else if (answer?.state === 'none') {
                        out.push(Decoration.widget(at, note, spec(`none ${link.key}`)));
                    } else if (link.show === 'link' && here) {
                        out.push(Decoration.widget(at, again(link), spec(`again ${link.key}`)));
                    }
                });
                return DecorationSet.create(state.doc, out);
            };
            return [new Plugin({
                key: KEY,
                state: {
                    init: () => ({ answers: new Map() }),
                    apply: (tr, value) => tr.getMeta(KEY) ?? value,
                },
                props: { decorations: (state) => draw(state, KEY.getState(state).answers) },
                view: (view) => {
                    let timer = null;
                    let pending = null;
                    let asked = '';
                    let count = 0;
                    let rounds = 0;
                    const set = (answers) => view.dispatch(view.state.tr.setMeta(KEY, { answers }).setMeta('addToHistory', false).setMeta('preventUpdate', true));
                    // A card that has just come may lie behind the keyboard or below the box: up it goes, as far as the caret allows.
                    const reveal = () => {
                        const el = view.dom.querySelector('.fw-ed-embed [role="toolbar"]')?.parentElement;
                        if (!el || !view.hasFocus()) return;
                        const most = (top) => Math.max(0, view.coordsAtPos(view.state.selection.head).top - top);
                        const box = view.dom.getBoundingClientRect();
                        view.dom.scrollTop += Math.min(Math.max(0, el.getBoundingClientRect().bottom - box.bottom), most(box.top + 8));
                        const bar = document.querySelector('.fw-ed-bubble.is-docked')?.getBoundingClientRect().top;
                        const end = Math.min(bar || Infinity, (window.visualViewport?.offsetTop ?? 0) + (window.visualViewport?.height ?? window.innerHeight)) - 10;
                        window.scrollBy({ top: Math.min(Math.max(0, el.getBoundingClientRect().bottom - end), most(page ? 170 : 80)), behavior: 'instant' });
                    };
                    const ask = async (all, sig) => {
                        pending?.abort();
                        const mine = pending = new AbortController();
                        let said = null;
                        try {
                            const res = await fetch(url, {
                                method: 'POST', credentials: 'same-origin', signal: mine.signal,
                                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                                body: JSON.stringify({ page: page ? 1 : 0, links: all.slice(0, 50).map(({ url: u, show, alone, quiet }) => ({ url: u, show, alone, quiet })) }),
                            });
                            said = res.ok ? (await res.json()).links : null;
                        } catch { /* no answer: it stays a link while writing, and opens in the post */ }
                        if (mine.signal.aborted || view.isDestroyed || sig !== asked) return;
                        count += 1;
                        const answers = new Map();
                        let more = false;
                        all.forEach((l, i) => {
                            const a = said?.[i];
                            if (!a || a.state === 'later') return;
                            more ||= a.state === 'next';
                            answers.set(l.key, a.state === 'next' ? { state: l.alone ? 'looking' : 'next' } : { ...a, n: count });
                        });
                        const waited = KEY.getState(view.state).answers;
                        const { from, to } = view.state.selection;
                        const came = all.some((l) => from >= l.from && to <= l.to && answers.get(l.key)?.state === 'card' && waited.get(l.key)?.state !== 'card');
                        set(answers);
                        if (came) requestAnimationFrame(reveal);
                        rounds += 1;
                        if (more && rounds < 6) ask(all, sig);
                    };
                    const look = () => {
                        const all = named(links(view.state.doc), page);
                        const sig = JSON.stringify(all.map(({ key, quiet }) => [key, quiet]));
                        if (sig === asked) return;
                        asked = sig;
                        rounds = 0;
                        clearTimeout(timer);
                        pending?.abort();
                        const { answers } = KEY.getState(view.state);
                        if (!all.some((l) => l.show !== 'link' && !l.quiet)) {
                            if (answers.size) queueMicrotask(() => !view.isDestroyed && set(new Map()));
                            return;
                        }
                        timer = setTimeout(() => {
                            // One that's new and alone on its line says that it's being looked at. The others keep what they have.
                            const now = KEY.getState(view.state).answers;
                            const next = new Map(all.filter((l) => now.has(l.key)).map((l) => [l.key, now.get(l.key)]));
                            all.filter((l) => l.alone && l.show === null && !now.has(l.key)).forEach((l) => next.set(l.key, { state: 'looking' }));
                            set(next);
                            ask(all, sig);
                        }, 350);
                    };
                    setTimeout(() => !view.isDestroyed && look(), 0);
                    return { update: look, destroy: () => { clearTimeout(timer); pending?.abort(); } };
                },
            })];
        },
    });
}
