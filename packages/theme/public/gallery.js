import {reveal} from 'adzercms/reveal';

const PAUSE = 150;
const KEYS = {ArrowLeft: -1, ArrowRight: 1};
const STEP = '[data-step]';

const calm = matchMedia('(prefers-reduced-motion: reduce)');

const equip = (gallery, from = 0) => {
    const strip = gallery.querySelector('[data-strip]');
    const slides = [...strip.children];
    const dots = [...gallery.querySelectorAll('[data-dot]')];
    let aim = null;
    let pause = null;
    let seen = false;

    const at = () => aim ?? Math.round(strip.scrollLeft / strip.clientWidth);

    const ready = () => [at() - 1, at() + 1].forEach(near => {
        const picture = slides[near]?.querySelector('img');
        if (picture) {
            picture.loading = 'eager';
        }
    });

    const show = (to, behavior = calm.matches ? 'instant' : 'smooth') => {
        aim = (to + slides.length) % slides.length;
        strip.scrollTo({left: aim * strip.clientWidth, behavior});
    };

    const mark = () => dots.forEach((dot, index) => {
        const current = String(index === at());
        if (dot.getAttribute('aria-current') !== current) {
            dot.setAttribute('aria-current', current);
            if (index === at()) {
                reveal(dot);
            }
        }
    });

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
        const button = target.closest(`${STEP}, [data-dot]`);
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

    if (from) {
        show(from, 'instant');
    }
};

const magnify = (picture, x, y) => {
    const small = picture.getBoundingClientRect();
    picture.parentElement.classList.toggle('full');
    const full = picture.getBoundingClientRect();
    picture.parentElement.scrollBy(
        full.left + (x - small.left) / small.width * full.width - x,
        full.top + (y - small.top) / small.height * full.height - y,
    );
};

export const enlarge = photo => {
    const gallery = photo.closest('[data-gallery]');
    const photos = gallery ? [...gallery.querySelectorAll('a[data-zoom]')] : [photo];
    const dialog = Object.assign(document.createElement('dialog'), {className: 'zoom'});
    const strip = Object.assign(document.createElement('ul'), {className: 'gallery-strip'});
    strip.dataset.strip = '';
    strip.append(...photos.map(link => {
        const slide = document.createElement('li');
        slide.append(Object.assign(document.createElement('img'), {
            loading: link === photo ? 'eager' : 'lazy',
            alt: link.querySelector('img')?.alt ?? '',
            src: link.href,
        }));

        return slide;
    }));
    dialog.append(strip, ...(photos.length > 1 ? [...gallery.querySelectorAll(STEP)].map(step => step.cloneNode(true)) : []));

    dialog.addEventListener('click', ({target, clientX, clientY}) => {
        if (target.closest(STEP)) {
            dialog.querySelector('.full')?.classList.remove('full');
        } else if (target.matches('img')) {
            magnify(target, clientX, clientY);
        } else {
            dialog.close();
        }
    });
    dialog.addEventListener('keydown', event => {
        const step = dialog.querySelector(`[data-step="${KEYS[event.key]}"]`);
        if (step && !dialog.querySelector('.full')) {
            event.preventDefault();
            step.click();
        }
    });
    dialog.addEventListener('close', () => dialog.remove());

    document.body.append(dialog);
    dialog.showModal();
    equip(dialog, photos.indexOf(photo));
};

document.querySelectorAll('[data-gallery]:has([data-dot])').forEach(gallery => equip(gallery));
