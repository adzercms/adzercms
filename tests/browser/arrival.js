// ACMS-TEST-0217
const listen = () => {
    const arrival = { asked: [], moved: [] };
    window.arrival = arrival;

    const title = (node) => {
        const el = node?.nodeType === Node.TEXT_NODE ? node.parentElement : node;

        return el ? `${el.localName}${el.id ? `#${el.id}` : ''}${[...el.classList].map((name) => `.${name}`).join('')}` : 'a removed element';
    };
    const place = ({ x, y, width, height }) => `${[x, y].map(Math.round)} ${[width, height].map(Math.round).join('×')}`;
    document.addEventListener('htmx:beforeRequest', ({ detail: { elt, requestConfig } }) => {
        if (requestConfig.verb === 'get' && !/\b(delay|every)\b/.test(elt.getAttribute('hx-trigger') ?? '')) {
            arrival.asked.push(requestConfig.path);
        }
    });
    new PerformanceObserver((list) => list.getEntries()
        .filter((entry) => !entry.hadRecentInput)
        .forEach(({ startTime, sources }) => arrival.moved.push({
            at: startTime,
            places: sources.map(({ node, previousRect, currentRect }) => `${title(node)} ${place(previousRect)} → ${place(currentRect)}`).join('; '),
        })))
        .observe({ type: 'layout-shift', buffered: true });
};

const arrived = async (page) => {
    const { asked, moved } = await page.evaluate(() => {
        const shown = performance.getEntriesByName('first-paint')[0]?.paintTime ?? Infinity;

        return { ...window.arrival, moved: window.arrival.moved.filter(({ at }) => at > shown) };
    });

    return [
        asked.length > 0 ? `asks for its content past the answer — ${asked.join(', ')}` : null,
        moved.length > 0 ? `moves after it is shown — ${moved.map(({ at, places }) => `${Math.round(at)} ms ${places}`).join(', ')}` : null,
    ].filter((defect) => defect !== null);
};

module.exports = { arrived, listen };
