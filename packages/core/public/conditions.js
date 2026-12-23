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

export const conditions = scope => {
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

['input', 'change'].forEach(type => document.addEventListener(type, event => event.target.form && conditions(event.target.form)));

conditions(document);
