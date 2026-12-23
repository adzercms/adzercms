const ANCHOR = '#lead';
const PARAMETER = /^lead([A-Z].*)$/;
const HOLDER = '#lead, [data-lead-form]';
const GUARD = '[data-lead-guard]';
const BARE = `[data-lead-form] ${GUARD}:empty`;
const FAILED = '[data-failed]';
const dialog = document.getElementById('lead');
const guarding = new WeakMap();

const query = opener => {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(opener?.dataset ?? {})) {
        const name = key === 'lead' ? 'topic' : key.match(PARAMETER)?.[1];
        if (name && value !== '') {
            params.set(name.charAt(0).toLowerCase() + name.slice(1), value);
        }
    }

    return params;
};

const reveal = holder => {
    if (holder === dialog && !dialog.open) {
        dialog.showModal();
    }
};

const fail = holder => {
    const reason = holder.querySelector(FAILED);
    if (reason) {
        reason.hidden = false;
    } else {
        holder.replaceChildren(document.getElementById('lead-failed').content.cloneNode(true));
    }
    reveal(holder);
};

const load = async (holder, address, place) => {
    try {
        const {default: htmx} = await import('htmx.org');
        await htmx.ajax('GET', address, place);
    } catch {
        fail(holder);
    }
};

const open = opener => {
    dialog.replaceChildren();
    load(dialog, `${dialog.dataset.window}?${query(opener)}`, {target: dialog, swap: 'innerHTML'});
};

const guard = holder => {
    const bare = holder.querySelector(BARE);
    if (bare && !guarding.has(bare)) {
        guarding.set(bare, load(holder, holder.dataset.window, {target: bare, select: GUARD, swap: 'outerHTML'}).finally(() => guarding.delete(bare)));
    }

    return guarding.get(bare);
};

const anchored = link => link.hash === ANCHOR && link.origin === location.origin
    && link.pathname === location.pathname && link.search === location.search;

if (dialog) {
    document.addEventListener('click', event => {
        const opener = event.target.closest('[data-lead], a[href]');
        if (opener && (opener.dataset.lead !== undefined || anchored(opener))) {
            event.preventDefault();
            open(opener.dataset.lead === undefined ? null : opener);
        }
    });

    const arrived = () => {
        if (location.hash === ANCHOR) {
            history.replaceState(history.state, '', location.pathname + location.search);
            open(null);
        }
    };

    window.addEventListener('hashchange', arrived);
    arrived();
}

document.addEventListener('focusin', event => {
    const holder = event.target.closest('[data-lead-form]');
    if (holder) {
        guard(holder);
    }
});

document.addEventListener('submit', async event => {
    const {target: form, submitter} = event;
    if (!form.querySelector(BARE)) {
        return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    await guard(form.closest(HOLDER));
    if (!form.querySelector(BARE)) {
        form.requestSubmit(submitter);
    }
}, true);

for (const failure of ['htmx:responseError', 'htmx:sendError']) {
    document.addEventListener(failure, event => {
        const holder = event.detail.target?.closest(HOLDER);
        if (holder) {
            fail(holder);
        }
    });
}

document.addEventListener('htmx:afterSwap', ({target: holder}) => {
    if (holder.matches(HOLDER)) {
        reveal(holder);
        (holder.querySelector('input:not([type="hidden"]):not([tabindex="-1"]), textarea') ?? holder).focus();
    }
});
