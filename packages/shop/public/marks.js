import htmx from 'htmx.org';
import {finished} from 'adzercms/sending';
import {toast} from 'adzercms/toasts';

const scripted = {'X-Requested-With': 'XMLHttpRequest'};
const turns = new Map();

const marks = () => [...document.querySelectorAll('[data-mark]')];
const counters = () => [...document.querySelectorAll('[data-marked]')];

const show = (mark, marked) => {
    mark.elements.marked.value = marked ? 0 : 1;
    mark.querySelector('[aria-pressed]').setAttribute('aria-pressed', marked);
};

const showAll = ({mark: list, product}, marked) => marks()
    .filter(({dataset}) => dataset.mark === list && dataset.product === product)
    .forEach(mark => show(mark, marked));

const settle = (list, products) => {
    marks().filter(({dataset}) => dataset.mark === list).forEach(mark => show(mark, products.includes(Number(mark.dataset.product))));
    counters().filter(({dataset}) => dataset.marked === list).forEach(counter => {
        counter.hidden = products.length < Number(counter.dataset.least);
        counter.querySelector('[data-count]').textContent = products.length;
    });
};

const read = async (address, options) => {
    try {
        const response = await fetch(address, {headers: scripted, ...options});

        return {accepted: response.ok, answer: await response.json()};
    } catch {
        return {accepted: false, answer: {}};
    }
};

const send = async (mark, body, marked) => {
    const {accepted, answer} = await read(mark.action, {method: 'POST', body, keepalive: true});
    if (accepted) {
        return answer;
    }

    showAll(mark.dataset, !marked);
    if (answer.refusal) {
        toast(answer.refusal, 'error');
    } else if (answer.login && document.getElementById('record')) {
        htmx.ajax('GET', answer.login, {target: '#record'});
    } else {
        mark.submit();
    }

    return null;
};

const reread = async list => {
    const {accepted, answer} = await read(list, {cache: 'no-store'});

    return accepted ? answer : null;
};

const enqueue = (list, work) => {
    const turn = (turns.get(list) ?? Promise.resolve()).then(work).then(products => {
        if (products && turns.get(list) === turn) {
            settle(list, products);
        }
    });
    turns.set(list, turn);
};

document.addEventListener('submit', event => {
    const {target: mark} = event;
    if (event.defaultPrevented || !mark.matches('[data-mark]')) {
        return;
    }

    event.preventDefault();
    const body = new URLSearchParams(new FormData(mark));
    const marked = body.get('marked') === '1';
    showAll(mark.dataset, marked);
    finished(mark);
    enqueue(mark.dataset.mark, () => send(mark, body, marked));
});

window.addEventListener('pageshow', event => {
    if (event.persisted || performance.getEntriesByType('navigation')[0]?.type === 'back_forward') {
        new Set([...marks().map(({dataset}) => dataset.mark), ...counters().map(({dataset}) => dataset.marked)])
            .forEach(list => enqueue(list, () => reread(list)));
    }
});
