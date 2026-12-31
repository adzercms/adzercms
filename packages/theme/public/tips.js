const TIP_GAP = 6;

const TIP = '.tip-text';

let tipped = null;
let pointed = null;

export const placeOver = (text, spot) => {
    const box = text.getBoundingClientRect();
    const above = spot.top - box.height - TIP_GAP;

    text.style.left = `${Math.min(Math.max(spot.left + (spot.width - box.width) / 2, TIP_GAP), innerWidth - box.width - TIP_GAP)}px`;
    text.style.top = `${above < TIP_GAP ? spot.bottom + TIP_GAP : above}px`;
};

const placeTip = () => placeOver(tipped.querySelector(TIP), tipped.getBoundingClientRect());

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

const tipOf = target => target.closest?.(`:has(> ${TIP})`) ?? null;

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
