// What the editor writes beyond TipTap's starter set: the marker (four fixed colors, checked again on the server) and
// checklists, saved as plain lists with a data-checked on each line, so they survive anywhere a list does.
import { Mark, mergeAttributes } from '@tiptap/core';
import { TaskItem, TaskList } from '@tiptap/extension-list';

/** The same list as Forumwright\Content\RichText::COLORS. */
export const COLORS = ['yellow', 'green', 'blue', 'pink'];

/**
 * Marked words are always kept and can always be cleared; only a site with the marker offers to add them.
 * priority: around links and bold, so one highlight stays one piece.
 */
export const Highlight = Mark.create({
    name: 'highlight',
    priority: 1100,
    addAttributes() {
        return { color: { default: 'yellow', parseHTML: (el) => el.dataset.color, renderHTML: ({ color }) => ({ 'data-color': color }) } };
    },
    parseHTML: () => COLORS.map((color) => ({ tag: `mark[data-color="${color}"]` })),
    renderHTML: ({ HTMLAttributes }) => ['mark', mergeAttributes(HTMLAttributes), 0],
});

export const checklist = (label) => [
    TaskList,
    TaskItem.extend({
        renderHTML: ({ node, HTMLAttributes }) => ['li', mergeAttributes(HTMLAttributes, { 'data-type': 'taskItem', 'data-checked': String(node.attrs.checked) }), 0],
    }).configure({ nested: true, a11y: { checkboxLabel: (node) => `${label}: ${node.firstChild?.textContent || '…'}` } }),
];
