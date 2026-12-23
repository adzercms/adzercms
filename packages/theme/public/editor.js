import {Editor} from '@tiptap/core';
import Image from '@tiptap/extension-image';
import {TaskItem, TaskList} from '@tiptap/extension-list';
import {Paragraph} from '@tiptap/extension-paragraph';
import {TableKit} from '@tiptap/extension-table';
import {Markdown} from '@tiptap/markdown';
import StarterKit from '@tiptap/starter-kit';

const MARKS = {
    bold: ['bold', 'toggleBold'],
    italic: ['italic', 'toggleItalic'],
    bullets: ['bulletList', 'toggleBulletList'],
    numbers: ['orderedList', 'toggleOrderedList'],
    quote: ['blockquote', 'toggleBlockquote'],
};

const VALUE = /\{\{\s*(?:\w|\\_)+\.(?:\w|\\_)+\s*\}\}/g;
const PICTURE = /<img\b[^>]*>/gi;

const Line = Paragraph.extend({
    parseMarkdown(token, helpers) {
        const parsed = this.parent(token, helpers);

        return Array.isArray(parsed) ? helpers.createNode('paragraph', undefined, parsed) : parsed;
    },
});

const editors = new WeakMap();
const bars = new WeakMap();

const paint = (bar, editor) => bar.querySelectorAll('[data-editor-mark]').forEach(button => {
    button.setAttribute('aria-pressed', String(editor.isActive(MARKS[button.dataset.editorMark][0])));
});

export const written = editor => editor.getMarkdown().trim().replace(VALUE, value => value.replaceAll('\\', ''));

export const write = (bar, {element, content, attributes = {}, onUpdate = () => {}}) => {
    const editor = new Editor({
        element,
        extensions: [
            StarterKit.configure({underline: false, paragraph: false, link: {openOnClick: false}}),
            Line,
            TaskList,
            TaskItem.configure({nested: true}),
            TableKit,
            Image.configure({inline: true}),
            Markdown,
        ],
        content,
        contentType: 'markdown',
        editorProps: {attributes: {'aria-multiline': 'true', ...attributes}, transformPastedHTML: html => html.replace(PICTURE, '')},
        onUpdate,
        onTransaction: ({editor: own}) => paint(bar, own),
    });
    bars.set(bar, editor);

    return editor;
};

const build = box => {
    const field = box.querySelector('textarea');
    const area = Object.assign(document.createElement('div'), {className: 'editor-area'});
    area.style.setProperty('--rows', field.rows);
    field.after(area);

    const bar = box.querySelector('[data-editor-bar]');
    const editor = write(bar, {
        element: area,
        content: field.value,
        attributes: {class: 'prose', 'aria-label': box.querySelector('label').textContent.trim()},
        onUpdate: ({editor: own}) => {
            field.value = written(own);
        },
    });

    field.required = false;
    field.hidden = true;
    bar.hidden = false;
    editors.set(box, {editor, field, area});
};

export const mount = scope => scope.querySelectorAll('[data-editor]').forEach(box => {
    if (!editors.has(box) && !box.closest('dialog:not([open])')) {
        build(box);
    }
});

const source = (box, button) => {
    const {editor, field, area} = editors.get(box);
    const raw = field.hidden;

    if (!raw) {
        editor.commands.setContent(field.value, {contentType: 'markdown', emitUpdate: false});
    }
    field.hidden = !raw;
    area.hidden = raw;
    button.setAttribute('aria-pressed', String(raw));
    box.querySelectorAll('[data-editor-mark]').forEach(mark => mark.disabled = raw);
    raw ? field.focus() : editor.commands.focus();
};

export const insertLine = (field, text) => {
    const box = field.closest('[data-editor]');
    const built = box && editors.get(box);

    if (built && field.hidden) {
        built.editor.chain().focus().insertContent({type: 'paragraph', content: [{type: 'text', text}]}).run();
        return;
    }

    const at = field.selectionStart;
    const before = field.value.slice(0, at);
    field.setRangeText(`${before && !before.endsWith('\n') ? '\n' : ''}${text}\n`, at, field.selectionEnd, 'end');
    field.focus();
};

document.addEventListener('mousedown', event => {
    if (event.target.closest('[data-editor-mark]')) {
        event.preventDefault();
    }
});

document.addEventListener('click', event => {
    const mark = event.target.closest('[data-editor-mark]');
    if (mark) {
        bars.get(mark.closest('[data-editor-bar]'))?.chain().focus()[MARKS[mark.dataset.editorMark][1]]().run();
        return;
    }

    const box = event.target.closest('[data-editor]');
    const built = box && editors.get(box);
    if (!built) {
        return;
    }

    const toggle = event.target.closest('[data-editor-source]');
    if (toggle) {
        source(box, toggle);
        return;
    }

    if (event.target.closest('label') && built.field.hidden) {
        event.preventDefault();
        built.editor.commands.focus();
    }
});
