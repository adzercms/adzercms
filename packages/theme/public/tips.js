const TIP_GAP = 8;

const TIP = '.tip-text';

let tipped = null;
let pointed = null;

const within = (start, size, room) => Math.max(Math.min(start, room - size - TIP_GAP), TIP_GAP);

const put = (text, side, left, top, arrow) => {
    text.dataset.side = side;
    text.style.left = `${left}px`;
    text.style.top = `${top}px`;
    text.style.setProperty('--arrow', `${arrow}px`);
};

export const placeOver = (text, spot) => {
    const box = text.getBoundingClientRect();
    const middle = spot.left + spot.width / 2;
    const left = within(middle - box.width / 2, box.width, document.documentElement.clientWidth);
    const above = spot.top - box.height - TIP_GAP;

    if (above < TIP_GAP) {
        put(text, 'below', left, spot.bottom + TIP_GAP, middle - left);
    } else {
        put(text, 'above', left, above, middle - left);
    }
};

// ACMS-UI-0286
const placeBeside = (text, spot) => {
    const box = text.getBoundingClientRect();
    const left = spot.right + TIP_GAP;

    if (left + box.width + TIP_GAP > document.documentElement.clientWidth) {
        placeOver(text, spot);

        return;
    }

    const middle = spot.top + spot.height / 2;
    const top = within(middle - box.height / 2, box.height, document.documentElement.clientHeight);
    put(text, 'beside', left, top, middle - top);
};

const placeTip = () => {
    const text = tipped.querySelector(TIP);
    (text.matches('.tip-beside') ? placeBeside : placeOver)(text, tipped.getBoundingClientRect());
};

const tip = owner => {
    if (owner === tipped) {
        return;
    }
    tipped?.querySelector(TIP)?.hidePopover();
    tipped = owner;
    if (tipped) {
        tipped.querySelector(TIP).showPopover();
        placeTip();
    }
};

// ACMS-UI-0288 ACMS-UI-0306
const isWhole = owner => {
    const text = owner.matches('.path-text, .line') ? owner.querySelector('.path-head, .line-text') : null;

    return text !== null && text.scrollWidth <= text.clientWidth;
};

// ACMS-UI-0306
const tell = line => {
    if (line && !line.querySelector(TIP) && !isWhole(line)) {
        const text = document.createElement('span');
        text.className = 'tip-text';
        text.popover = 'manual';
        text.textContent = line.textContent;
        line.append(text);
    }
};

// ACMS-UI-0294
const inPlace = owner => getComputedStyle(owner.querySelector(TIP)).position === 'static';

const tipOf = target => {
    tell(target.closest?.('.line'));
    const owner = target.closest?.(`:has(> ${TIP})`) ?? null;

    return owner && !isWhole(owner) && !inPlace(owner) ? owner : null;
};

document.addEventListener('pointermove', event => {
    if (event.pointerType !== 'touch' && event.target !== pointed) {
        pointed = event.target;
        tip(tipOf(pointed));
    }
});
document.addEventListener('pointerdown', event => tip(tipOf(event.target)));
document.addEventListener('focusin', event => event.target.matches(':focus-visible') && tip(tipOf(event.target)));
document.addEventListener('keydown', event => event.key === 'Escape' && tip(null));
document.addEventListener('scroll', event => tipped && event.target.contains(tipped) && placeTip(), {capture: true, passive: true});
