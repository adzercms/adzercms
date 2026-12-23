import 'adzercms/dialogs';
import htmx from 'htmx.org';
import Sortable from 'sortablejs';
import {showToasts} from 'adzercms/toasts';

const revealTab = tab => {
    const row = tab.parentElement;
    row.scrollLeft += tab.getBoundingClientRect().left - row.getBoundingClientRect().left - (row.clientWidth - tab.offsetWidth) / 2;
};

const openPane = tab => {
    const scope = tab.closest('[data-panes]');
    scope.querySelectorAll('[data-pane]').forEach(button => button.classList.toggle('active', button === tab));
    scope.querySelectorAll('[data-pane-body]').forEach(pane => {
        pane.hidden = !pane.dataset.paneBody.split(' ').includes(tab.dataset.pane);
    });
    revealTab(tab);
};

document.addEventListener('click', event => {
    const preset = event.target.closest('.amounts button[data-amount]');
    if (preset) {
        const form = preset.closest('form');
        form.querySelector('input[name="amount"]').value = preset.dataset.amount;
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
            copier.textContent = copier.dataset.copied;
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

    const zoom = event.target.closest('dialog.zoom');
    if (zoom) {
        if (event.target === zoom.firstElementChild) {
            zoom.classList.toggle('full');
        } else {
            zoom.close();
        }
        return;
    }

    const photo = event.target.closest('a[data-zoom]');
    if (photo && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
        event.preventDefault();
        const dialog = document.querySelector('dialog.zoom')
            ?? document.body.appendChild(Object.assign(document.createElement('dialog'), {className: 'zoom'}));
        dialog.classList.remove('full');
        dialog.replaceChildren(Object.assign(document.createElement('img'), {src: photo.href, alt: photo.querySelector('img')?.alt ?? ''}));
        dialog.showModal();
        return;
    }

    const opener = event.target.closest('[data-modal], [data-record]');
    if (opener && (opener.tagName !== 'TR' || !event.target.closest('a, button, input, select, form, [data-order-id]'))) {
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
    if (row && !event.target.closest('a, button, input, select, form, [data-order-id]')) {
        location.assign(row.dataset.href);
    }
});

const TIP_GAP = 6;

const TIP = '.tip-text';

let tipped = null;
let pointed = null;

const placeTip = () => {
    const text = tipped.querySelector(TIP);
    const spot = tipped.getBoundingClientRect();
    const box = text.getBoundingClientRect();
    const above = spot.top - box.height - TIP_GAP;

    text.style.left = `${Math.min(Math.max(spot.left + (spot.width - box.width) / 2, TIP_GAP), innerWidth - box.width - TIP_GAP)}px`;
    text.style.top = `${above < TIP_GAP ? spot.bottom + TIP_GAP : above}px`;
};

const tip = owner => {
    if (owner === tipped) {
        return;
    }
    tipped?.querySelector(TIP)?.hidePopover();
    tipped = owner;
    if (tipped) {
        tipped.querySelector(TIP).showPopover();
        placeTip();
    }
};

const tipOf = target => target.closest?.(`:has(> ${TIP})`) ?? null;

document.addEventListener('pointermove', event => {
    if (event.pointerType !== 'touch' && event.target !== pointed) {
        pointed = event.target;
        tip(tipOf(pointed));
    }
});
document.addEventListener('pointerdown', event => tip(tipOf(event.target)));
document.addEventListener('focusin', event => event.target.matches(':focus-visible') && tip(tipOf(event.target)));
document.addEventListener('keydown', event => event.key === 'Escape' && tip(null));
document.addEventListener('scroll', event => tipped && event.target.contains(tipped) && placeTip(), {capture: true, passive: true});

const follows = (follower, source) => (follower.dataset.own === undefined
    ? follower.defaultValue === source.defaultValue
    : follower.dataset.own === '');

document.addEventListener('input', event => {
    const field = event.target;
    const form = field.form;
    if (!form) {
        return;
    }

    if (field.dataset.mirror) {
        field.dataset.own = field.value === form.elements[field.dataset.mirror]?.value ? '' : '1';
    } else {
        form.querySelectorAll(`[data-mirror="${CSS.escape(field.name)}"]`).forEach(follower => {
            if (follows(follower, field)) {
                follower.value = field.value;
            }
        });
    }
    conditionals(form);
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

const FIELDS = 'input, select, textarea';
const switchedOff = field => field.closest('[data-when][hidden]') !== null;

const liveValue = (fields, name) => {
    const found = fields?.[name];
    const named = found instanceof RadioNodeList ? [...found] : found ? [found] : [];

    return named.find(field => !switchedOff(field) && (!['checkbox', 'radio'].includes(field.type) || field.checked))?.value ?? '';
};

const holds = (fields, condition) => {
    const [, name, sign, expected] = condition.match(/^([^=~]+)([=~])(.*)$/);
    const value = liveValue(fields, name);

    return sign === '~' ? new RegExp(expected).test(value) : expected.split('|').includes(value);
};

const conditionals = scope => {
    const nodes = [...scope.querySelectorAll('[data-when]')];
    let changed = true;

    for (let pass = 0; changed && pass <= nodes.length; pass++) {
        changed = false;
        nodes.forEach(node => {
            const fields = node.closest('form')?.elements;
            const hidden = !node.dataset.when.split(';').some(set => set.split('&').every(condition => holds(fields, condition)));
            changed ||= node.hidden !== hidden;
            node.hidden = hidden;
        });
    }

    nodes.flatMap(node => [node, ...node.querySelectorAll(FIELDS)]).filter(field => field.matches(FIELDS)).forEach(field => {
        if (switchedOff(field) && !field.disabled) {
            field.disabled = true;
            field.dataset.whenOff = '';
        } else if (!switchedOff(field) && field.dataset.whenOff !== undefined) {
            field.disabled = false;
            delete field.dataset.whenOff;
        }
    });
};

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
                field.dataset.own = field.value === form.elements[field.dataset.mirror]?.value ? '' : '1';
            }
        });
    });

    return draft.step;
};

const steppers = scope => [scope, ...scope.querySelectorAll('form[data-steps]')]
    .filter(node => node.matches?.('form[data-steps]'))
    .forEach(form => {
        const step = restoreDraft(form);
        conditionals(form);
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

const closeMenus = keep => document.querySelectorAll('details.menu[open]').forEach(menu => {
    if (!menu.contains(keep)) {
        menu.open = false;
    }
});

document.addEventListener('click', event => closeMenus(event.target));

document.addEventListener('keydown', event => {
    const menu = event.key === 'Escape' && event.target.closest?.('details.menu[open]');
    if (menu) {
        menu.open = false;
        menu.querySelector('summary').focus();
    }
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
        }
    }
    if (form) {
        conditionals(form);
        if (form.matches('[data-steps]')) {
            showStep(form, form.dataset.stepAt);
        }
    }
});

const running = show => {
    const present = document.querySelector('.running-bar.page');
    if (show && !present) {
        document.body.prepend(Object.assign(document.createElement('div'), {className: 'running-bar page'}));
    }
    if (!show) {
        present?.remove();
    }
};

const polling = element => (element?.getAttribute('hx-trigger') ?? '').includes('every');

const LEAVING = ['HX-Redirect', 'HX-Refresh'];
let approved = null;
let sending = new WeakSet();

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
    if (event.submitter && sending.has(event.target)) {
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
        sending.add(form);
        running(true);
    }
});
document.addEventListener('htmx:confirm', event => {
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
    sending.delete(event.detail.elt);
    running(false);
});
window.addEventListener('pageshow', () => {
    sending = new WeakSet();
    running(false);
});

document.addEventListener('htmx:beforeSwap', event => {
    if (event.detail.target && event.detail.target.id === 'record') {
        event.detail.swapOverride = 'innerHTML';
    }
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

document.addEventListener('htmx:afterSwap', event => {
    if (event.target.id !== 'record') {
        return;
    }

    if (!event.target.open) {
        event.target.showModal();
    }

    const field = event.target.querySelector('input:not([type="hidden"]), select, textarea');
    (field ?? event.target).focus();
});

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

const fail = input => {
    input.setCustomValidity(input.parentElement.dataset.failed);
    if (!waiting.has(input.form)) {
        input.reportValidity();
    }
};

const pick = input => {
    const field = input.parentElement;
    const progress = field.querySelector('.file-progress');
    const files = [...input.files];
    const names = field.querySelector('.file-names');

    if (names) {
        names.textContent = files.map(file => file.name).join(', ');
    }
    if (!field.dataset.upload) {
        return;
    }

    input.dataset.name ??= input.name;
    input.removeAttribute('name');
    input.setCustomValidity('');
    field.querySelectorAll(`input[name="${UPLOAD_KEY}"]`).forEach(key => key.remove());
    uploads.get(input)?.forEach(request => request.abort());
    uploads.delete(input);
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

const CROP_SIDE = 4096;
const CROP_QUALITY = 0.92;
const framed = new WeakSet();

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

const crop = async input => {
    const dialog = document.getElementById('crop');
    const files = [...input.files];
    const transfer = new DataTransfer();
    try {
        await import('cropperjs');
        for (const [at, file] of files.entries()) {
            transfer.items.add(await frame(dialog, file, at, files.length));
        }
        input.files = transfer.files;
    } catch {
        dialog.close();
    }
    framed.add(input);
    input.dispatchEvent(new Event('change', {bubbles: true}));
};

document.addEventListener('change', event => {
    const input = event.target;
    if (!input.matches('.file-field > input[type="file"]')) {
        return;
    }
    if (!framed.delete(input) && input.files.length > 0 && input.parentElement.matches('[data-crop]') && document.getElementById('crop')) {
        event.stopImmediatePropagation();
        crop(input);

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

const FITS = ['is-tight', 'is-narrow'];

const lists = new ResizeObserver(entries => entries.forEach(({target}) => {
    target.classList.remove(...FITS);
    for (const step of FITS) {
        if (target.scrollWidth <= target.clientWidth) {
            break;
        }
        target.classList.add(step);
    }
}));

const enhance = scope => {
    scope.querySelectorAll('.table-responsive').forEach(list => lists.observe(list));
    seen(scope);
    editors(scope);
    conditionals(scope);
    steppers(scope);
    arrange(scope);
    photos(scope);
};

document.addEventListener('htmx:load', event => enhance(event.target));

const hashed = location.hash.length > 1 && document.querySelector(`[data-pane="${CSS.escape(location.hash.slice(1))}"]`);
if (hashed) {
    openPane(hashed);
}
document.querySelectorAll('.tabs > .tab.active').forEach(revealTab);
enhance(document);
const addressed = document.querySelector('#record[data-open]');
if (addressed) {
    const page = new URL(location.href);
    page.searchParams.delete('record');
    history.replaceState(history.state, '', page);
    htmx.ajax('GET', addressed.dataset.open, {target: addressed});
}
document.querySelector('form[data-autosubmit]')?.requestSubmit();
showToasts();
