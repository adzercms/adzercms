let script = null;

const draw = scope => {
    const widgets = [...scope.querySelectorAll('[data-captcha]:not([data-drawn])')];
    if (widgets.length === 0) {
        return;
    }

    const [first] = widgets;
    const api = window[first.dataset.captcha];
    if (!api?.render) {
        if (!script) {
            window[first.dataset.captchaOnload] = () => draw(document);
            script = document.head.appendChild(Object.assign(document.createElement('script'), {src: first.dataset.captchaScript, async: true}));
        }
        return;
    }

    widgets.forEach(widget => {
        widget.dataset.drawn = '';
        api.render(widget, {sitekey: widget.dataset.sitekey});
    });
};

document.addEventListener('htmx:load', event => draw(event.target));
draw(document);
