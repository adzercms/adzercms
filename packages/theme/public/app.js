import 'adzercms/anchors';
import 'adzercms/dialogs';
import 'adzercms/passwords';
import 'adzercms/photos';
import {placeOver} from 'adzercms/tips';
import {conditions} from 'adzercms/conditions';
import htmx from 'htmx.org';
import Sortable from 'sortablejs';
import {reveal} from 'adzercms/reveal';
import {finished, isSending, running, started} from 'adzercms/sending';
import {showToasts, toast} from 'adzercms/toasts';

// ACMS-UI-0242
htmx.config.historyRestoreAsHxRequest = false;

const sidebar = document.querySelector('.panel-sidebar');
const section = sidebar?.querySelector('.nav-item.active');
if (section && section.getBoundingClientRect().bottom > sidebar.getBoundingClientRect().bottom) {
    reveal(section, sidebar);
}

const openPane = tab => {
    const scope = tab.closest('[data-panes]');
    scope.querySelectorAll('[data-pane]').forEach(button => button.classList.toggle('active', button === tab));
    scope.querySelectorAll('[data-pane-body]').forEach(pane => {
        pane.hidden = !pane.dataset.paneBody.split(' ').includes(tab.dataset.pane);
    });
    reveal(tab);
};

// ACMS-UI-0257
let dismissing = false;

document.addEventListener('pointerdown', event => {
    dismissing = document.querySelector('.menu:popover-open') !== null && !event.target.closest('.menu');
}, true);

const opensRow = target => !dismissing && !target.closest('a, button, input, select, form, .menu, .row-pick, [data-order-id]');

document.addEventListener('click', event => {
    const preset = event.target.closest('.amounts button[data-amount]');
    if (preset) {
        const form = preset.closest('form');
        const amount = form.querySelector('input[name="amount"]');
        amount.value = preset.dataset.amount;
        amount.dispatchEvent(new Event('input', {bubbles: true}));
        form.querySelectorAll('.amounts button').forEach(button => button.classList.toggle('active', button === preset));
        return;
    }

    const tab = event.target.closest('[data-pane]');
    if (tab) {
        openPane(tab);
        return;
    }

    const article = event.target.closest('[data-help-insert]');
    if (article) {
        const reply = document.querySelector('.chat-reply textarea[name="body"]');
        import('adzercms/editor').then(editor => editor.insertLine(reply, article.dataset.helpInsert));
        return;
    }

    const copier = event.target.closest('[data-copy]');
    if (copier) {
        const source = document.querySelector(copier.dataset.copy);
        navigator.clipboard.writeText(source.value ?? source.textContent).then(() => {
            if (copier.matches('.icon-act')) {
                toast(copier.dataset.copied);
            } else {
                copier.textContent = copier.dataset.copied;
            }
        });
        return;
    }

    const printer = event.target.closest('[data-print]');
    if (printer) {
        document.querySelector(printer.dataset.print).contentWindow.print();
        return;
    }

    const readonlyArea = event.target.closest('textarea[readonly]');
    if (readonlyArea) {
        readonlyArea.select();
        return;
    }

    if (event.target.closest('a[data-zoom]')) {
        return;
    }

    const opener = event.target.closest('[data-modal], [data-record]');
    if (opener && (opener.tagName !== 'TR' || opensRow(event.target))) {
        if (opener.tagName === 'A' && (event.ctrlKey || event.metaKey || event.shiftKey)) {
            return;
        }
        event.preventDefault();
        if (opener.dataset.record) {
            htmx.ajax('GET', opener.dataset.record, {target: '#record'});
        } else {
            const modal = document.getElementById(opener.dataset.modal);
            modal.showModal();
            editors(modal);
        }
        return;
    }

    const row = event.target.closest('[data-href]');
    if (row && opensRow(event.target)) {
        location.assign(row.dataset.href);
    }
});

// ACMS-UI-0028
const mirrored = ({dataset: {mirrorAs: pattern = '{}', mirrorOnly: only = '.+'}}, value) => (new RegExp(`^(?:${only})$`, 'su').test(value)
    ? pattern.replace('{}', () => value)
    : '');

const follows = (follower, source) => (follower.dataset.own === undefined
    ? follower.defaultValue === mirrored(follower, source.defaultValue)
    : follower.dataset.own === '');

const keepOwn = field => {
    field.dataset.own = field.value === mirrored(field, field.form.elements[field.dataset.mirror]?.value ?? '') ? '' : '1';
};

document.addEventListener('input', event => {
    const field = event.target;
    const form = field.form;
    if (!form) {
        return;
    }

    if (field.dataset.mirror) {
        keepOwn(field);

        return;
    }

    const followers = [...form.querySelectorAll(`[data-mirror="${CSS.escape(field.name)}"]`)].filter(follower => follows(follower, field));
    if (followers.length) {
        followers.forEach(follower => {
            follower.value = mirrored(follower, field.value);
        });
        conditions(form);
    }
});

['click', 'auxclick'].forEach(type => document.addEventListener(type, event => {
    const link = event.target.closest?.('a[data-from]');
    if (link) {
        link.href = link.dataset.url.replace('{}', encodeURIComponent(link.closest('form')?.elements[link.dataset.from]?.value ?? ''));
    }
}));

document.addEventListener('input', event => {
    if (!event.target.matches('.pay input[name="amount"]')) {
        return;
    }

    event.target.form.querySelectorAll('.amounts button').forEach(button => button.classList.remove('active'));
});

const STEP = '[data-step]';
const stepsOf = form => [...form.querySelectorAll(STEP)].filter(step => !step.hidden);

const showStep = (form, key) => {
    const steps = stepsOf(form);
    const at = Math.max(0, steps.findIndex(step => step.dataset.step === key));
    const last = steps.length - 1;
    if (!steps.length) {
        return;
    }

    form.dataset.stepAt = steps[at].dataset.step;
    form.querySelectorAll(STEP).forEach(step => step.classList.toggle('current', step === steps[at]));
    const nav = form.querySelector(':scope > .steps-nav') ?? form.insertAdjacentElement('afterbegin',
        Object.assign(document.createElement('ol'), {className: 'steps-nav'}));
    nav.replaceChildren(...steps.map((step, index) => {
        const item = Object.assign(document.createElement('li'), {textContent: step.dataset.stepTitle});
        item.classList.toggle('done', index < at);
        item.classList.toggle('current', index === at);
        if (index < at) {
            item.dataset.stepGo = step.dataset.step;
        }
        return item;
    }));
    form.querySelectorAll('[data-step-back]').forEach(button => button.hidden = at === 0);
    form.querySelectorAll('[data-step-next]').forEach(button => button.hidden = at === last);
    form.querySelectorAll('[data-step-submit]').forEach(button => button.hidden = at !== last);
    saveDraft(form);
};

const moveStep = (form, shift) => {
    const steps = stepsOf(form);
    const at = steps.findIndex(step => step.dataset.step === form.dataset.stepAt);
    const fields = shift > 0 ? [...steps[at].querySelectorAll('input, select, textarea')] : [];

    if (fields.every(field => field.disabled || field.closest('[hidden]') || field.reportValidity())) {
        goStep(form, steps[Math.min(Math.max(at + shift, 0), steps.length - 1)].dataset.step);
    }
};

const goStep = (form, key) => {
    showStep(form, key);
    const nav = form.querySelector(':scope > .steps-nav');
    if (nav.getBoundingClientRect().top < parseFloat(getComputedStyle(nav).scrollMarginTop)) {
        nav.scrollIntoView({block: 'start'});
    }
};

const UNDRAFTED = ['hidden', 'file', 'password', 'submit', 'button', 'reset'];
const draftKey = form => `steps:${new URL(form.action, location.href).pathname}`;
const checkable = field => ['checkbox', 'radio'].includes(field.type);
const entered = field => checkable(field) ? (field.checked ? field.value : null) : field.value;
const served = field => {
    if (checkable(field)) {
        return field.defaultChecked ? field.value : null;
    }
    if (field.options) {
        return ([...field.options].find(option => option.defaultSelected) ?? field.options[0])?.value ?? '';
    }

    return field.defaultValue;
};

const drafted = form => {
    const named = new Map();
    [...form.elements].filter(field => field.name && !UNDRAFTED.includes(field.type))
        .forEach(field => named.set(field.name, [...(named.get(field.name) ?? []), field]));

    return named;
};

const historyEntry = () => {
    if (!history.state?.draftEntry) {
        history.replaceState({...history.state, draftEntry: String(performance.timeOrigin)}, '');
    }

    return history.state.draftEntry;
};

const saveDraft = form => sessionStorage.setItem(draftKey(form), JSON.stringify({
    entry: historyEntry(),
    step: form.dataset.stepAt,
    fields: [...drafted(form)].map(([name, fields]) => [name, fields.map(entered), fields.map(served)]),
}));

const draftOf = form => {
    try {
        return JSON.parse(sessionStorage.getItem(draftKey(form)) ?? 'null');
    } catch {
        return null;
    }
};

const restoreDraft = form => {
    const draft = draftOf(form);
    if (draft?.entry !== historyEntry()) {
        return null;
    }
    const saved = new Map(draft.fields.map(([name, values, bases]) => [name, {values, bases}]));
    drafted(form).forEach((fields, name) => {
        const {values, bases} = saved.get(name) ?? {};
        if (JSON.stringify(bases) !== JSON.stringify(fields.map(served))) {
            return;
        }
        fields.forEach((field, at) => {
            if (checkable(field)) {
                field.checked = values[at] === field.value;
            } else {
                field.value = values[at];
            }
            if (field.dataset.mirror) {
                keepOwn(field);
            }
        });
    });

    return draft.step;
};

const steppers = scope => [scope, ...scope.querySelectorAll('form[data-steps]')]
    .filter(node => node.matches?.('form[data-steps]'))
    .forEach(form => {
        const step = restoreDraft(form);
        conditions(form);
        showStep(form, form.dataset.stepOpen ?? step);
    });

document.addEventListener('input', event => {
    const form = event.target.form;
    if (form?.matches('[data-steps]')) {
        saveDraft(form);
    }
});

document.addEventListener('submit', event => {
    if (event.target.matches('form[data-steps]') && !event.defaultPrevented) {
        sessionStorage.removeItem(draftKey(event.target));
    }
});

document.addEventListener('click', event => {
    const control = event.target.closest('[data-step-next], [data-step-back], [data-step-go]');
    const form = control?.closest('form[data-steps]');
    if (!form) {
        return;
    }

    if (control.dataset.stepGo !== undefined) {
        goStep(form, control.dataset.stepGo);
    } else {
        moveStep(form, control.dataset.stepNext !== undefined ? 1 : -1);
    }
});

const checking = new WeakMap();

document.addEventListener('invalid', event => {
    const field = event.target;
    const form = field.form;
    const step = field.closest(STEP);
    if (!form?.matches('[data-steps]') || !step) {
        return;
    }

    if (!checking.has(form)) {
        checking.set(form, step);
        setTimeout(() => {
            checking.delete(form);
            if (!step.classList.contains('current')) {
                goStep(form, step.dataset.step);
                field.reportValidity();
            }
        });
    }
    if (!checking.get(form).classList.contains('current')) {
        event.preventDefault();
    }
}, true);

const midway = form => form?.matches('[data-steps]') && stepsOf(form).at(-1)?.dataset.step !== form.dataset.stepAt;

// ACMS-UI-0257
document.addEventListener('click', event => {
    if (event.target.closest?.('a, button')) {
        event.target.closest('.menu:popover-open')?.hidePopover();
    }
});

// ACMS-UI-0303
document.addEventListener('toggle', event => {
    const place = event.newState === 'open' ? event.target.querySelector?.(':scope > [data-latest]') : null;
    if (place) {
        htmx.ajax('GET', place.dataset.latest, {target: place});
    }
}, true);

// ACMS-UI-0293
const plain = text => text.trim().toLocaleLowerCase().replaceAll('ё', 'е');
const labelOf = item => (item.querySelector('.nav-item-label') ?? item).textContent;
const seek = search => {
    const menu = search.closest('.sidebar-nav');
    const sought = plain(search.value);
    menu.classList.toggle('nav-sought', sought !== '');
    menu.querySelectorAll('.nav-item').forEach(item => {
        item.hidden = !plain(labelOf(item)).includes(sought);
    });
};

document.addEventListener('input', event => {
    if (event.target.matches('.nav-search')) {
        seek(event.target);
    }
});
document.addEventListener('htmx:afterSettle', () => document.querySelectorAll('.nav-search').forEach(seek));
document.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches('.nav-search') && plain(event.target.value) !== '') {
        event.target.closest('.sidebar-nav').querySelector('.nav-item:not([hidden])')?.click();
    }
});

// ACMS-UI-0294
document.addEventListener('click', event => {
    const control = event.target.closest?.('.nav-tools > button');
    if (!control) {
        return;
    }

    const tools = control.parentElement;
    const search = tools.querySelector('.nav-search');
    const folded = control.matches('.nav-fold');
    if (folded && search) {
        search.value = '';
        seek(search);
    }
    document.documentElement.classList.toggle('menu-folded', folded);
    document.cookie = `${tools.dataset.cookie}=1; path=/; max-age=${folded ? 31536000 : 0}; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
    (control.matches('.nav-seek') ? search : tools.querySelector(folded ? '.nav-unfold' : '.nav-fold')).focus();
});

document.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches('input') && midway(event.target.form)) {
        event.preventDefault();
        moveStep(event.target.form, 1);
    }
});

document.addEventListener('submit', event => {
    if (midway(event.target)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        moveStep(event.target, 1);
    }
}, true);

let switched = null;

document.addEventListener('change', event => {
    if (event.target.matches('[data-submit]')) {
        switched = event.target;
        event.target.form.requestSubmit();
        switched = null;
        return;
    }

    const form = event.target.closest('form');
    const preset = event.target.selectedOptions?.[0]?.dataset.sets;
    if (form && preset) {
        const [name, value] = preset.split('=');
        if (form.elements[name]) {
            form.elements[name].value = value;
            conditions(form);
        }
    }
    if (form?.matches('[data-steps]')) {
        showStep(form, form.dataset.stepAt);
    }
});

const TEXT_FIELD = 'textarea, input[type="text"]';
let lastText = null;

document.addEventListener('focusin', event => {
    if (event.target.matches(TEXT_FIELD)) {
        lastText = event.target;
    }
});

document.addEventListener('change', event => {
    const choice = event.target.closest('select[data-inserts]');
    if (!choice?.value) {
        return;
    }

    const group = choice.closest('[data-places]');
    const field = group.contains(lastText) ? lastText : group.querySelector(TEXT_FIELD);
    field.setRangeText(choice.value, field.selectionStart, field.selectionEnd, 'end');
    choice.value = '';
    field.focus();
    field.dispatchEvent(new Event('input', {bubbles: true}));
});

const polling = element => (element?.getAttribute('hx-trigger') ?? '').includes('every');

const LEAVING = ['HX-Redirect', 'HX-Refresh'];
let approved = null;

const question = (form, submitter) => submitter?.dataset.confirm
    ?? form.querySelector('option:checked[data-confirm]')?.dataset.confirm
    ?? form.dataset.confirm;

const ask = (text, agreed, declined = () => {}) => {
    const dialog = document.getElementById('confirm');

    dialog.querySelector('[data-confirm-text]').textContent = text;
    dialog.returnValue = '';
    dialog.addEventListener('close', () => {
        if (dialog.returnValue === 'yes') {
            agreed();
        } else {
            declined();
        }
    }, {once: true});
    dialog.showModal();
};

document.addEventListener('submit', event => {
    if (event.submitter && isSending(event.target)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);
document.addEventListener('submit', event => {
    const form = event.target;
    const submitter = event.submitter ?? null;
    const asked = question(form, submitter);

    if (asked && approved !== form) {
        const toggled = switched;
        event.preventDefault();
        ask(asked, () => {
            approved = form;
            form.requestSubmit(submitter);
        }, () => {
            if (toggled instanceof HTMLSelectElement) {
                for (const option of toggled.options) {
                    option.selected = option.defaultSelected;
                }
            } else if (toggled) {
                toggled.checked = !toggled.checked;
            }
        });

        return;
    }

    approved = null;
    if ((submitter?.formMethod || form.method) !== 'dialog') {
        started(form);
    }
});
document.addEventListener('htmx:confirm', event => {
    const cause = event.detail.triggeringEvent;

    if (cause?.type === 'submit') {
        if (approved !== cause.target && question(cause.target, cause.submitter)) {
            event.preventDefault();
        }

        return;
    }

    const asked = event.detail.elt?.dataset?.confirm;

    if (asked) {
        event.preventDefault();
        ask(asked, () => event.detail.issueRequest(true));
    }
});
document.addEventListener('htmx:beforeRequest', event => running(!polling(event.detail.elt)));
document.addEventListener('htmx:afterRequest', event => {
    if (LEAVING.some(header => event.detail.xhr?.getResponseHeader(header))) {
        return;
    }
    finished(event.detail.elt);
});

document.addEventListener('htmx:beforeSwap', event => {
    if (event.detail.target && event.detail.target.id === 'record') {
        event.detail.swapOverride = 'innerHTML';
    }
});

// ACMS-UI-0118
let typed = null;

document.addEventListener('htmx:beforeSwap', event => {
    const input = document.activeElement;
    typed = input?.type === 'search' && input.id && event.detail.target?.contains(input) ? {id: input.id, value: input.value} : null;
});
document.addEventListener('htmx:afterSwap', () => {
    const input = typed && document.getElementById(typed.id);
    if (input?.form && input.value !== typed.value) {
        input.value = typed.value;
        typed.form = input.form;
    }
});
document.addEventListener('htmx:afterSettle', () => {
    const form = typed?.form;
    typed = null;
    form?.requestSubmit();
});

const ORDER_FIELD = 'ids[]';
const ORDER_ANIMATION = 150;

const groupOf = row => row.querySelector('[data-order-id]').dataset.orderGroup;

const arrange = scope => scope.querySelectorAll('tbody[data-order]').forEach(body => {
    if (Sortable.get(body)) {
        return;
    }

    Sortable.create(body, {
        handle: '[data-order-id]',
        animation: ORDER_ANIMATION,
        onMove: event => groupOf(event.related) === groupOf(event.dragged),
        onEnd: event => {
            if (event.oldIndex === event.newIndex) {
                return;
            }

            const form = document.getElementById(body.dataset.order);
            const group = groupOf(event.item);
            form.querySelectorAll(`input[name="${ORDER_FIELD}"]`).forEach(input => input.remove());
            body.querySelectorAll(`[data-order-group="${CSS.escape(group)}"]`).forEach(handle => {
                form.append(Object.assign(document.createElement('input'), {type: 'hidden', name: ORDER_FIELD, value: handle.dataset.orderId}));
            });
            form.requestSubmit();
        },
    });
});

const photos = scope => scope.querySelectorAll('[data-photos]').forEach(list => {
    if (!Sortable.get(list)) {
        Sortable.create(list, {animation: ORDER_ANIMATION, filter: '[data-photo-drop], input', preventOnFilter: false});
    }
});

document.addEventListener('click', event => event.target.closest('[data-photo-drop]')?.closest('[data-photos] > *').remove());

const FITTED = 'iframe[data-fit]';

const fit = frame => {
    const root = frame.contentDocument.documentElement;
    new frame.contentWindow.ResizeObserver(() => frame.style.height = `${root.offsetHeight}px`).observe(root);
};

document.addEventListener('load', event => event.target.matches?.(FITTED) && fit(event.target), true);
document.querySelectorAll(FITTED).forEach(frame => {
    if (frame.contentDocument?.readyState === 'complete' && frame.contentDocument.URL !== 'about:blank') {
        fit(frame);
    }
});

const present = dialog => {
    const opening = !dialog.open;
    if (opening) {
        dialog.showModal();
    }

    const field = dialog.querySelector('input:not([type="hidden"]), select, textarea');
    const sunk = opening && field?.getBoundingClientRect().bottom > dialog.getBoundingClientRect().bottom;
    (sunk ? dialog : field ?? dialog).focus();
};

document.addEventListener('htmx:afterSwap', event => event.target.id === 'record' && present(event.target));

const UPLOAD_KEY = '_uploads[]';
const uploads = new Map();
const waiting = new Map();
let opener = null;

const busy = form => [...uploads.keys()].some(input => input.form === form);

const mirror = form => {
    const entry = waiting.get(form);
    if (entry?.bar) {
        const values = [...uploads.keys()].filter(input => input.form === form).map(input => input.parentElement.querySelector('.file-progress').value);
        entry.bar.value = Math.min(100, ...values);
    }
};

const send = form => {
    const entry = waiting.get(form);
    waiting.delete(form);
    entry.row?.remove();
    if (form.checkValidity()) {
        form.addEventListener('htmx:afterRequest', () => entry.holder?.remove(), {once: true});
        form.requestSubmit(entry.submitter);

        return;
    }

    running(false);
    if (entry.holder) {
        const record = document.getElementById('record');
        record.replaceChildren(...entry.holder.childNodes);
        entry.holder.remove();
        record.showModal();
    }
    form.reportValidity();
};

const settle = () => {
    for (const form of waiting.keys()) {
        if (!busy(form)) {
            send(form);
        }
    }
};

const pendingRow = form => {
    const scope = opener?.closest('main') ?? document.querySelector('main') ?? document.body;
    const label = form.querySelector('input[type="text"]')?.value
        || [...form.querySelectorAll('.file-names')].map(names => names.textContent).filter(Boolean).join(', ');
    const bar = Object.assign(document.createElement('progress'), {max: 100, value: 0});
    const body = scope.querySelector('table tbody');
    const row = document.createElement(body ? 'tr' : 'p');
    const place = body ? row.appendChild(Object.assign(document.createElement('td'), {colSpan: body.closest('table').tHead?.rows[0]?.cells.length ?? 1})) : row;
    place.append(Object.assign(document.createElement('strong'), {textContent: label}), bar);
    row.className = 'pending-row';
    if (body) {
        body.prepend(row);
    } else {
        const empty = scope.querySelector('.empty-state');
        empty ? empty.before(row) : scope.prepend(row);
    }

    return {row, bar};
};

const fail = (input, reason = input.parentElement.dataset.failed) => {
    input.setCustomValidity(reason);
    if (!waiting.has(input.form)) {
        input.reportValidity();
    }
};

const renew = input => {
    const names = input.parentElement.querySelector('.file-names');
    if (names) {
        names.textContent = [...input.files].map(file => file.name).join(', ');
    }
    input.parentElement.querySelector('.file-progress').hidden = true;
    input.setCustomValidity('');
    input.parentElement.querySelectorAll(`input[name="${UPLOAD_KEY}"]`).forEach(key => key.remove());
    uploads.get(input)?.forEach(work => work.abort());
    uploads.delete(input);
};

const pick = input => {
    const field = input.parentElement;
    const progress = field.querySelector('.file-progress');
    const files = [...input.files];

    renew(input);
    if (!field.dataset.upload) {
        return;
    }

    input.dataset.name ??= input.name;
    input.removeAttribute('name');
    progress.value = 0;
    progress.hidden = files.length === 0;
    if (files.length === 0) {
        settle();

        return;
    }

    const total = files.reduce((sum, file) => sum + file.size, 0) || 1;
    const loaded = files.map(() => 0);
    let left = files.length;
    const requests = files.map((file, index) => {
        const request = new XMLHttpRequest();
        const body = new FormData();
        body.append('_token', input.form.elements._token?.value ?? '');
        body.append('field', input.dataset.name);
        body.append('file', file);
        request.responseType = 'json';
        request.upload.addEventListener('progress', event => {
            loaded[index] = event.loaded;
            progress.value = Math.round(loaded.reduce((sum, part) => sum + part, 0) * 100 / total);
            mirror(input.form);
        });
        request.addEventListener('load', () => {
            if (request.status === 200 && request.response?.key) {
                field.append(Object.assign(document.createElement('input'), {type: 'hidden', name: UPLOAD_KEY, value: request.response.key}));
            } else {
                fail(input);
            }
        });
        request.addEventListener('error', () => fail(input));
        request.addEventListener('loadend', () => {
            left -= 1;
            if (left === 0 && uploads.get(input) === requests) {
                uploads.delete(input);
                progress.hidden = true;
                settle();
            }
        });
        request.open('POST', field.dataset.upload);
        request.send(body);

        return request;
    });
    uploads.set(input, requests);
};

const prepared = new WeakSet();

const prepare = async (input, task) => {
    const progress = input.parentElement.querySelector('.file-progress');
    const work = new AbortController();
    renew(input);
    uploads.set(input, [work]);
    progress.removeAttribute('value');
    progress.hidden = false;

    let refusal = null;
    const transfer = new DataTransfer();
    try {
        (await task([...input.files], work.signal)).forEach(file => transfer.items.add(file));
    } catch (error) {
        refusal = error;
    }
    if (work.signal.aborted) {
        return;
    }

    uploads.delete(input);
    progress.hidden = true;
    if (refusal) {
        fail(input, refusal.message);
    } else {
        input.files = transfer.files;
        prepared.add(input);
        input.dispatchEvent(new Event('change', {bubbles: true}));
    }
    settle();
};

const CROP_SIDE = 4096;
const CROP_QUALITY = 0.92;

const dataUrl = file => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.addEventListener('load', () => resolve(reader.result));
    reader.addEventListener('error', () => reject(reader.error));
    reader.readAsDataURL(file);
});

const bounds = (image, canvas) => {
    const box = image.getBoundingClientRect();
    const origin = canvas.getBoundingClientRect();

    return {x: box.left - origin.left, y: box.top - origin.top, width: box.width, height: box.height};
};

const frame = async (dialog, file, at, count) => {
    const area = dialog.querySelector('[data-crop-area]');
    area.replaceChildren(dialog.querySelector('[data-crop-frame]').content.cloneNode(true));
    dialog.querySelector('[data-crop-count]').textContent = count > 1 ? `${at + 1} / ${count}` : '';
    dialog.returnValue = '';
    const closed = new Promise(resolve => dialog.addEventListener('close', () => resolve(dialog.returnValue), {once: true}));
    dialog.showModal();

    const canvas = area.querySelector('cropper-canvas');
    const image = area.querySelector('cropper-image');
    const selection = area.querySelector('cropper-selection');
    image.src = await dataUrl(file);
    const picture = await image.$ready();
    image.$center('contain');
    const whole = bounds(image, canvas);
    selection.$change(whole.x, whole.y, whole.width, whole.height);
    selection.addEventListener('change', event => {
        const {x, y, width, height} = event.detail;
        if (x < whole.x || y < whole.y || x + width > whole.x + whole.width || y + height > whole.y + whole.height) {
            event.preventDefault();
        }
    });

    const answer = await closed;
    const {width, height} = selection;
    if (answer !== 'done' || (width >= whole.width - 1 && height >= whole.height - 1)) {
        area.replaceChildren();

        return file;
    }

    const scale = Math.min(picture.naturalWidth / whole.width, CROP_SIDE / Math.max(width, height));
    const cut = await selection.$toCanvas({width: Math.round(width * scale), height: Math.round(height * scale)});
    area.replaceChildren();
    const blob = await new Promise(resolve => cut.toBlob(resolve, file.type, CROP_QUALITY));

    return blob ? new File([blob], file.name, {type: blob.type}) : file;
};

const crop = async files => {
    const dialog = document.getElementById('crop');
    const cut = [];
    try {
        await import('cropperjs');
        for (const [at, file] of files.entries()) {
            cut.push(await frame(dialog, file, at, files.length));
        }
    } catch {
        dialog.close();

        return files;
    }

    return cut;
};

document.addEventListener('file:prepare', event => {
    if (event.target.parentElement.matches('[data-crop]') && document.getElementById('crop')) {
        event.detail.task = crop;
    }
});

document.addEventListener('change', event => {
    const input = event.target;
    if (!input.matches('.file-field > input[type="file"]')) {
        return;
    }
    const offer = {files: [...input.files], task: null};
    if (!prepared.delete(input) && offer.files.length > 0) {
        input.dispatchEvent(new CustomEvent('file:prepare', {bubbles: true, detail: offer}));
    }
    if (offer.task) {
        event.stopImmediatePropagation();
        prepare(input, offer.task);

        return;
    }
    pick(input);
}, true);

document.addEventListener('click', event => {
    const drop = event.target.closest('[data-picture-drop]');
    if (drop) {
        const picture = drop.closest('[data-picture]');
        const name = picture.querySelector(':scope > input[type="hidden"]');
        name.value = '';
        picture.querySelector('.picture-preview').hidden = true;
        drop.hidden = true;
        name.dispatchEvent(new Event('change', {bubbles: true}));
    }
});

const drawnRow = html => Object.assign(document.createElement('template'), {innerHTML: html}).content.querySelector('[data-row]');

['input', 'change'].forEach(type => document.addEventListener(type, event => {
    const rows = event.target.closest('[data-rows]');
    const last = [...rows?.querySelectorAll(':scope > [data-row]') ?? []].at(-1);
    if (last?.contains(event.target)) {
        const blank = rows.dataset.rows;
        const added = drawnRow(blank.replaceAll(drawnRow(blank).dataset.row, Number(last.dataset.row) + 1));
        last.after(added);
        htmx.process(added);
        htmx.trigger(added, 'htmx:load');
    }
}));

document.addEventListener('submit', event => {
    const form = event.target;
    if (!busy(form) || (question(form, event.submitter) && approved !== form)) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    if (waiting.has(form)) {
        return;
    }

    const record = form.closest('#record');
    if (!record) {
        waiting.set(form, {submitter: event.submitter});
        running(true);

        return;
    }

    const holder = Object.assign(document.createElement('div'), {hidden: true});
    document.body.append(holder);
    holder.append(...record.childNodes);
    record.close();
    waiting.set(form, {submitter: event.submitter, holder, ...pendingRow(form)});
    mirror(form);
}, true);

document.addEventListener('close', event => {
    for (const [input, requests] of uploads) {
        if (event.target.contains(input)) {
            requests.forEach(request => request.abort());
            uploads.delete(input);
        }
    }
}, true);

document.addEventListener('htmx:beforeRequest', event => {
    if (event.detail.target?.id === 'record' && !event.detail.elt.closest('#record')) {
        opener = event.detail.elt;
    }
});

window.addEventListener('beforeunload', event => {
    if (waiting.size > 0 || [...uploads.keys()].some(input => input.isConnected)) {
        event.preventDefault();
    }
});

document.addEventListener('change', event => {
    const toggle = event.target.closest('.chart-toggle input[data-line]');
    if (toggle) {
        document.getElementById(toggle.dataset.line)?.classList.toggle('is-off', !toggle.checked);
    }
});

let probed = null;

const unprobe = () => {
    probed?.querySelector('.chart-probe').setAttribute('hidden', '');
    probed = null;
};

const probe = event => {
    const field = event.target.closest?.('.chart-field');
    if (!field) {
        return false;
    }

    const shares = field.dataset.shares.split(',').map(Number);
    const box = field.getBoundingClientRect();
    const share = (event.clientX - box.left) / box.width;
    const at = shares.reduce((near, value, index) => Math.abs(value - share) < Math.abs(shares[near] - share) ? index : near, 0);
    const number = new Intl.NumberFormat(document.documentElement.lang, { maximumFractionDigits: Number(field.dataset.digits) });
    const shown = field.querySelector('.chart-probe');

    shown.querySelector('.chart-moment').textContent = field.dataset.moments.split('|')[at];
    for (const row of shown.querySelectorAll('.chart-value')) {
        const line = document.getElementById(row.dataset.of);
        const value = line.dataset.values.split(',')[at];
        row.hidden = value === '' || line.classList.contains('is-off');
        row.querySelector('output').textContent = value === '' ? '' : number.format(Number(value));
        if (line.dataset.amounts) {
            row.querySelector('small').textContent = line.dataset.amounts.split('|')[at];
        }
    }

    shown.style.left = `${shares[at] * 100}%`;
    shown.classList.toggle('is-flipped', shares[at] > 0.5);
    if (probed !== field) {
        unprobe();
        probed = field;
    }
    shown.removeAttribute('hidden');

    return true;
};

document.addEventListener('pointermove', probe);
document.addEventListener('pointerdown', event => probe(event) || unprobe());
document.addEventListener('pointerout', event => {
    if (event.pointerType !== 'touch' && probed?.contains(event.target) && !probed.contains(event.relatedTarget)) {
        unprobe();
    }
});

// ACMS-UI-0275
let pointedShare = null;

const leaveShare = () => {
    const shares = pointedShare?.closest('.shares');
    shares?.classList.remove('is-picking');
    shares?.querySelectorAll('.is-picked').forEach(part => part.classList.remove('is-picked'));
    shares?.querySelector('.shares-readout').hidePopover();
    pointedShare = null;
};

const shareAt = (ring, event) => {
    const box = ring.getBoundingClientRect();
    const x = event.clientX - box.left - box.width / 2;
    const y = event.clientY - box.top - box.height / 2;
    if (Math.hypot(x, y) > box.width / 2) {
        return -1;
    }

    const turn = (Math.atan2(x, -y) / (2 * Math.PI) + 1) % 1 * 100;
    let end = 0;

    return [...ring.querySelectorAll('.shares-arc')].findIndex(arc => {
        end += parseFloat(arc.getAttribute('stroke-dasharray'));

        return turn < end;
    });
};

const pointShare = event => {
    const part = event.target.closest?.('.shares-ring, .share');
    const shares = part?.closest('.shares');
    const rows = [...shares?.querySelectorAll('.share') ?? []];
    const ringed = part?.matches('.shares-ring') ?? false;
    const at = ringed ? shareAt(part, event) : rows.indexOf(part);
    const row = rows[at] ?? null;

    if (row !== pointedShare) {
        leaveShare();
        pointedShare = row;
        shares?.classList.toggle('is-picking', row !== null);
        row?.classList.add('is-picked');
        shares?.querySelectorAll('.shares-arc')[at]?.classList.add('is-picked');
    }

    const readout = shares?.querySelector('.shares-readout');
    if (ringed && row) {
        readout.querySelector('strong').textContent = row.querySelector('.share-label').textContent;
        readout.querySelector('span').textContent = row.querySelector('.share-value').textContent;
        readout.style.setProperty('--tone', row.style.getPropertyValue('--tone'));
        readout.togglePopover(true);
        placeOver(readout, new DOMRect(event.clientX, event.clientY));
    } else {
        readout?.hidePopover();
    }
};

document.addEventListener('pointermove', pointShare);
document.addEventListener('pointerdown', pointShare);
document.addEventListener('pointerout', event => event.pointerType !== 'touch' && !event.relatedTarget && leaveShare());
document.addEventListener('pointercancel', leaveShare);

document.addEventListener('input', event => {
    const palette = event.target.closest('.palette');
    if (!palette) {
        return;
    }

    if (event.target.matches('[data-palette-own]')) {
        const own = event.target.previousElementSibling;
        own.value = event.target.value;
        own.checked = true;
    }

    const picked = palette.querySelector('input[type="radio"]:checked');
    document.documentElement.style.setProperty('--brand', picked.dataset.color ?? picked.value);
});

const editors = scope => {
    if (scope.querySelector('[data-editor]')) {
        import('adzercms/editor').then(editor => editor.mount(scope));
    }
};

const unseen = new Set();
const reported = new WeakSet();

const report = () => {
    if (document.visibilityState !== 'visible') {
        return;
    }
    unseen.forEach(form => {
        unseen.delete(form);
        if (form.isConnected) {
            reported.add(form);
            fetch(form.action, {method: 'POST', body: new FormData(form), credentials: 'same-origin'}).catch(() => {});
        }
    });
};

const seen = scope => {
    scope.querySelectorAll('form[data-seen]').forEach(form => reported.has(form) || unseen.add(form));
    report();
};

document.addEventListener('visibilitychange', report);

// ACMS-UI-0277
const PICK = '[data-pick]';
const TOOLED = '[data-tools]';
const picks = list => [...list.querySelectorAll(`tbody ${PICK}`)];
const pickedRows = list => picks(list).filter(box => box.checked).map(box => box.closest('tr'));
const rowAct = (row, act) => row.querySelector(`[data-act="${CSS.escape(act)}"]`);

const arm = list => {
    const rows = pickedRows(list);
    const all = list.querySelector(`thead ${PICK}`);
    if (all) {
        all.checked = rows.length > 0 && rows.length === picks(list).length;
        all.indeterminate = rows.length > 0 && !all.checked;
    }
    list.querySelectorAll('[data-tool]').forEach(tool => {
        const isSole = tool.dataset.many === undefined;
        tool.disabled = !rows.some(row => rowAct(row, tool.dataset.tool)) || (isSole && rows.length > 1);
    });
    // ACMS-UI-0285
    list.querySelectorAll('.table-tools .menu').forEach(menu => {
        list.querySelector(`[popovertarget="${menu.id}"]`).disabled = !menu.querySelector('[data-tool]:enabled');
    });
};

document.addEventListener('change', event => {
    const pick = event.target.closest?.(PICK);
    if (!pick) {
        return;
    }
    const list = pick.closest(TOOLED);
    if (pick.closest('thead')) {
        picks(list).forEach(box => {
            box.checked = pick.checked;
        });
    }
    arm(list);
});

document.addEventListener('click', event => {
    const tool = event.target.closest?.('[data-tool]:not([data-many])');
    if (tool) {
        rowAct(pickedRows(tool.closest(TOOLED))[0], tool.dataset.tool).click();
    }
});

const tooled = scope => [scope, ...scope.querySelectorAll(TOOLED)].filter(node => node.matches?.(TOOLED)).forEach(arm);

// ACMS-UI-0278
const FITS = ['is-tight', 'is-narrow', 'is-broken'];

const fitted = new WeakMap();
const sizeOf = list => `${list.clientWidth} ${list.clientHeight}`;

const lists = new ResizeObserver(entries => entries.forEach(({target}) => {
    if (fitted.get(target) === sizeOf(target)) {
        return;
    }

    target.classList.remove(...FITS);
    for (const step of FITS) {
        if (target.scrollWidth <= target.clientWidth) {
            break;
        }
        target.classList.add(step);
    }
    fitted.set(target, sizeOf(target));
}));

const enhance = scope => {
    scope.querySelectorAll('.table-responsive').forEach(list => lists.observe(list));
    seen(scope);
    editors(scope);
    conditions(scope);
    steppers(scope);
    arrange(scope);
    photos(scope);
    tooled(scope);
};

document.addEventListener('htmx:load', event => event.target === document.body || enhance(event.target));

const hashed = location.hash.length > 1 && document.querySelector(`[data-pane="${CSS.escape(location.hash.slice(1))}"]`);
if (hashed) {
    openPane(hashed);
}
document.querySelectorAll('.tabs > .tab.active').forEach(tab => reveal(tab));
enhance(document);
const addressed = document.querySelector('#record[data-open]');
if (addressed) {
    const page = new URL(location.href);
    page.searchParams.delete('record');
    history.replaceState(history.state, '', page);
    present(addressed);
}
document.querySelector('form[data-autosubmit]')?.requestSubmit();
showToasts();
