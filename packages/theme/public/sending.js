let forms = new WeakSet();

export const running = show => {
    const present = document.querySelector('.running-bar.page');
    if (show && !present) {
        document.body.prepend(Object.assign(document.createElement('div'), {className: 'running-bar page'}));
    }
    if (!show) {
        present?.remove();
    }
};

export const isSending = form => forms.has(form);

export const started = form => {
    forms.add(form);
    running(true);
};

export const finished = form => {
    forms.delete(form);
    running(false);
};

window.addEventListener('pageshow', () => {
    forms = new WeakSet();
    running(false);
});
