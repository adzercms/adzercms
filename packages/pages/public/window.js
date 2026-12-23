import {anchored} from 'adzercms/anchors';

const WINDOW = '.site-window';
let pressed = null;

anchored(name => {
    const block = document.getElementById(name);
    const holder = block?.closest(WINDOW);
    if (!holder || getComputedStyle(block).display === 'none') {
        return false;
    }
    if (!holder.open) {
        holder.showModal();
    }

    return true;
});

document.addEventListener('pointerdown', ({target}) => {
    pressed = target;
});

document.addEventListener('click', ({target}) => {
    if (target === pressed && target.matches(WINDOW)) {
        target.close();
    }
});

for (const holder of document.querySelectorAll(WINDOW)) {
    holder.addEventListener('close', () => holder.querySelectorAll('iframe').forEach(frame => frame.replaceWith(frame.cloneNode())));
}
