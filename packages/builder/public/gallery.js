const PAUSE = 150;

const calm = matchMedia('(prefers-reduced-motion: reduce)');

const equip = gallery => {
    const strip = gallery.querySelector('[data-strip]');
    const dots = [...gallery.querySelectorAll('[data-dot]')];
    let aim = null;
    let pause = null;
    let seen = false;

    const at = () => aim ?? Math.round(strip.scrollLeft / strip.clientWidth);

    const ready = () => [at() - 1, at() + 1].forEach(near => {
        const picture = strip.children[near]?.querySelector('img');
        if (picture) {
            picture.loading = 'eager';
        }
    });

    const show = to => {
        aim = (to + dots.length) % dots.length;
        strip.scrollTo({left: aim * strip.clientWidth, behavior: calm.matches ? 'instant' : 'smooth'});
    };

    const mark = () => dots.forEach((dot, index) => dot.setAttribute('aria-current', String(index === at())));

    strip.addEventListener('scroll', () => {
        mark();
        clearTimeout(pause);
        pause = setTimeout(() => {
            aim = null;
            mark();
            ready();
        }, PAUSE);
    });
    gallery.addEventListener('click', ({target}) => {
        const button = target.closest('[data-step], [data-dot]');
        if (button) {
            show(button.dataset.step ? at() + Number(button.dataset.step) : dots.indexOf(button));
        }
    });

    new IntersectionObserver(entries => {
        seen = entries.at(-1).isIntersecting;
        if (seen) {
            ready();
        }
    }, {threshold: 0.5}).observe(gallery);

    if (gallery.dataset.interval) {
        const turning = setInterval(() => {
            if (seen && !calm.matches && !document.hidden && !gallery.matches(':hover, :focus-within')) {
                show(at() + 1);
            }
        }, gallery.dataset.interval * 1000);
        for (const act of ['pointerdown', 'click']) {
            gallery.addEventListener(act, () => clearInterval(turning));
        }
    }
};

document.querySelectorAll('[data-gallery]:has([data-dot])').forEach(equip);
