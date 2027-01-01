import {placeOver} from 'adzercms/tips';

const BYTES = 256;

const draw = (alphabet, length) => {
    const even = BYTES - BYTES % alphabet.length;
    const drawn = [];
    while (drawn.length < length) {
        drawn.push(...crypto.getRandomValues(new Uint8Array(length)).filter(byte => byte < even));
    }

    return drawn.slice(0, length).map(byte => alphabet[byte % alphabet.length]).join('');
};

const show = (place, shown) => {
    const control = place.querySelector('[data-show]');
    const tip = control.querySelector('.tip-text');
    place.querySelector('input').classList.toggle('secret', !shown);
    control.ariaLabel = tip.textContent = shown ? control.dataset.hide : control.dataset.show;
    if (tip.matches(':popover-open')) {
        placeOver(tip, control.getBoundingClientRect());
    }
};

// ACMS-UI-0289
document.addEventListener('click', event => {
    const control = event.target.closest?.('.reveal-field > button');
    if (!control) {
        return;
    }

    const place = control.parentElement;
    const field = place.querySelector('input');
    const {alphabet, length} = control.dataset;
    if (alphabet) {
        field.value = draw(alphabet, Number(length));
        field.dispatchEvent(new Event('input', {bubbles: true}));
    }
    show(place, alphabet !== undefined || field.matches('.secret'));
});
