let script = null;

const field = new ResizeObserver(entries => entries.filter(({contentRect}) => contentRect.width > 0).forEach(({target, contentRect}) => {
    field.unobserve(target);
    const {captcha, sitekey} = target.dataset;
    const sizes = JSON.parse(target.dataset.sizes);
    const {name} = sizes.find(({width}) => width <= contentRect.width) ?? sizes.at(-1);
    target.dataset.drawn = '';
    window[captcha].render(target, {sitekey, size: name});
}));

const draw = scope => {
    const widgets = [...scope.querySelectorAll('[data-captcha]:not([data-drawn])')];
    if (widgets.length === 0) {
        return;
    }

    const [{dataset: {captcha, captchaScript, captchaOnload}}] = widgets;
    if (window[captcha]?.render) {
        widgets.forEach(widget => field.observe(widget));
    } else if (!script) {
        window[captchaOnload] = () => draw(document);
        script = document.head.appendChild(Object.assign(document.createElement('script'), {src: captchaScript, async: true}));
    }
};

document.addEventListener('htmx:load', event => draw(event.target));
draw(document);
