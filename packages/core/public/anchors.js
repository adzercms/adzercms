const openers = [];

const here = link => link.origin === location.origin && link.pathname === location.pathname && link.search === location.search;

const arrive = open => {
    if (location.hash && open(location.hash.slice(1), null)) {
        history.replaceState(history.state, '', location.pathname + location.search);
    }
};

document.addEventListener('click', event => {
    const link = event.target.closest('a[href]');
    if (!link?.hash || !here(link)) {
        return;
    }

    if (openers.some(open => open(link.hash.slice(1), link))) {
        event.preventDefault();
    } else {
        link.closest('dialog')?.close();
        link.closest(':popover-open')?.hidePopover();
    }
});

window.addEventListener('hashchange', () => openers.forEach(arrive));

export const anchored = open => {
    openers.push(open);
    arrive(open);
};
