const { test, expect } = require('@playwright/test');
const { faults } = require('../faults');

test.use({ storageState: { cookies: [], origins: [] } });

let caught = [];

const opened = async (page, wanted, missing) => {
    caught = faults(page);
    await page.goto('/');
    const pins = await page.locator('.site-section:not(dialog *)').evaluateAll((nodes) => nodes.map((node) => {
        const style = getComputedStyle(node);

        return { name: node.id, edge: style.getPropertyValue('--pin').trim(), after: parseFloat(style.getPropertyValue('--pin-after')) };
    }));
    const pin = pins.find(wanted);
    test.skip(!pin, missing);

    return { ...pin, block: page.locator(`#${pin.name}`), header: await page.locator('.site-header').evaluate((node) => node.offsetHeight) };
};

const scrolled = (page, top) => page.evaluate((y) => scrollTo({ top: y, behavior: 'instant' }), top);

const edges = (block) => block.evaluate((node) => {
    const { top, bottom } = node.getBoundingClientRect();

    return { top, bottom: innerHeight - bottom };
});

test.afterEach(() => {
    expect(caught, 'the page runs without script errors').toEqual([]);
});

test('[ACMS-PAGE-0054][ACMS-UI-0207][ACMS-US-0070] a block pinned to the top keeps its place, then stays under the header', async ({ page }) => {
    const { block, header } = await opened(page, ({ edge, after }) => edge === 'top' && after === 0, 'the home page has no block pinned to the top at once');
    const place = (await edges(block)).top;
    expect(place, 'the block stands at its place before the scroll').toBeGreaterThanOrEqual(header);

    await scrolled(page, place + 200);
    await expect.poll(async () => Math.abs((await edges(block)).top - header), 'the block stays under the header').toBeLessThan(2);
    await scrolled(page, 0);
    await expect.poll(async () => Math.abs((await edges(block)).top - place), 'the block returns to its place').toBeLessThan(2);
});

test('[ACMS-PAGE-0054][ACMS-PAGE-0055][ACMS-US-0070] a block pinned to the bottom stays at the edge and leaves the end of the page open', async ({ page }) => {
    const { block, after } = await opened(page, ({ edge }) => edge === 'bottom', 'the home page has no block pinned to the bottom');
    await scrolled(page, after);
    await expect(block).toBeVisible();
    await expect.poll(async () => Math.abs((await edges(block)).bottom), 'the block stands at the bottom of the screen').toBeLessThan(2);

    await expect.poll(async () => {
        await scrolled(page, 1e6);

        return page.evaluate((name) => document.querySelector('.site-footer').getBoundingClientRect().bottom - document.getElementById(name).getBoundingClientRect().top, await block.getAttribute('id'));
    }, 'the footer ends above the block').toBeLessThanOrEqual(1);
});

test('[ACMS-PAGE-0055][ACMS-US-0070] a block with a scroll before its show comes after it and leaves on the way back', async ({ page }) => {
    const { block, edge, after, header } = await opened(page, (pin) => pin.after > 0 && pin.edge !== 'none', 'the home page has no block pinned after a scroll');
    await expect(block, 'the block waits for the scroll').toBeHidden();
    await scrolled(page, after - 10);
    await expect(block).toBeHidden();
    await scrolled(page, after + 10);
    await expect(block).toBeVisible();
    await expect.poll(async () => Math.abs((await edges(block))[edge] - (edge === 'top' ? header : 0)), 'the block comes to its edge').toBeLessThan(2);
    await scrolled(page, 0);
    await expect(block).toBeHidden();
});

test('[ACMS-PAGE-0055][ACMS-US-0070] a link to a block of the page leads to it under the pinned one', async ({ page }) => {
    const { name, block, after } = await opened(page, ({ edge }) => edge === 'top', 'the home page has no block pinned to the top');
    const target = await page.locator('.site-section[id]:not(dialog *)').evaluateAll((nodes, [pinned, least]) => nodes.find((node) => node.id !== pinned
        && getComputedStyle(node).getPropertyValue('--pin').trim() === 'none'
        && document.getElementById(pinned).compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING
        && node.getBoundingClientRect().top > least + innerHeight / 2
        && document.scrollingElement.scrollHeight - node.getBoundingClientRect().top > innerHeight)?.id, [name, after]);
    test.skip(!target, 'the home page has no block far enough below the pinned one');

    await page.evaluate((id) => { location.hash = id; }, target);
    await expect(block).toBeVisible();
    await expect.poll(async () => Math.abs((await edges(page.locator(`#${target}`))).top - (await block.evaluate((node) => node.getBoundingClientRect().bottom))), 'the block stands right under the pinned one').toBeLessThan(2);
});

test('[ACMS-PAGE-0055][ACMS-US-0070] every pinned block stands at its place on paper', async ({ page }) => {
    await page.emulateMedia({ media: 'print' });
    const { block } = await opened(page, ({ edge }) => edge !== 'none', 'the home page has no pinned block');
    await expect(block).toBeVisible();
    await expect(block).toHaveCSS('position', 'static');
});
