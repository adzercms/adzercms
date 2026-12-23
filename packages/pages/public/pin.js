const EDGES = ['top', 'bottom'];
const root = document.documentElement;
const blocks = [...document.querySelectorAll('.site-section:not(dialog *)')];
let pins = [];

const reserve = () => EDGES.forEach(edge => {
    const heights = pins.filter(pin => pin.edge === edge && (pin.shown || edge === 'top')).map(({block}) => block.offsetHeight);
    root.style.setProperty(`--pinned-${edge}`, `${Math.max(0, ...heights)}px`);
});

const settle = () => {
    const at = Math.max(0, scrollY);
    const moved = pins.filter(({after, shown}) => at >= after !== shown);
    for (const pin of moved) {
        pin.shown = !pin.shown;
        pin.block.dataset.pinned = pin.shown;
    }
    if (moved.length) {
        reserve();
    }
};

const gather = () => {
    for (const {dataset} of blocks) {
        delete dataset.pin;
        delete dataset.pinned;
    }
    pins = blocks.map(block => {
        const style = getComputedStyle(block);

        return {block, edge: style.getPropertyValue('--pin').trim(), after: parseFloat(style.getPropertyValue('--pin-after')), shown: false};
    }).filter(({edge}) => EDGES.includes(edge));
    settle();
    for (const {block, edge} of pins) {
        block.dataset.pin = edge;
    }
};

const watcher = new ResizeObserver(reserve);

gather();
blocks.forEach(block => watcher.observe(block));
addEventListener('scroll', settle, {passive: true});
addEventListener('resize', gather);
