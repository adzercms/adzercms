const { test, expect } = require('@playwright/test');
const { faults } = require('../faults');
const { players } = require('../players');

test.use({ storageState: { cookies: [], origins: [] } });

let caught = [];

const opened = async (page) => {
    caught = faults(page);
    await page.goto('/');
    const names = await page.locator('dialog.site-window > section').evaluateAll((nodes) => nodes.map((node) => node.id));
    const name = await page.locator('a[href^="#"]').evaluateAll((links, known) => links.map((link) => link.hash.slice(1)).find((hash) => known.includes(hash)), names);
    test.skip(!name, 'the home page has no window with a link to it');

    return { name, link: page.locator(`a[href="#${name}"]`).filter({ visible: true }).first(), window: page.locator(`dialog.site-window:has(> #${name})`) };
};

test.afterEach(() => {
    expect(caught, 'the page runs without script errors').toEqual([]);
});

test('[ACMS-PAGE-0051][ACMS-PAGE-0052][ACMS-UI-0076][ACMS-US-0070] a link opens the window, the button, a click beside the block, Escape and going back close it', async ({ page }) => {
    const { name, link, window } = await opened(page);
    const address = page.url();
    const block = page.locator(`#${name}`);
    const closings = {
        'the button': () => window.locator('.site-window-close').click(),
        'a click beside the block': () => page.mouse.click(3, 3),
        Escape: () => page.keyboard.press('Escape'),
        'going back': () => page.goBack(),
    };

    for (const [way, close] of Object.entries(closings)) {
        await link.click();
        await expect(window, `the link opens the window before ${way}`).toBeVisible();
        await expect.poll(() => window.locator(':is(.site-section, [data-element])').evaluateAll((nodes) => nodes.filter((node) => getComputedStyle(node).opacity === '0').length), 'the content of the window appears').toBe(0);
        const box = await block.boundingBox();
        expect(box.x, 'the block keeps inside the screen').toBeGreaterThanOrEqual(0);
        expect(box.x + box.width).toBeLessThanOrEqual(page.viewportSize().width);
        await close();
        await expect(window, `${way} closes the window`).toBeHidden();
        expect(page.url(), 'the address of the page stays').toBe(address);
    }
});

test('[ACMS-PAGE-0052][ACMS-US-0070] closing the window stops its video', async ({ page }) => {
    await players(page);
    const { link, window } = await opened(page);
    test.skip(await window.locator('iframe').count() === 0, 'the window has no video');
    const player = window.frameLocator('iframe').first().getByRole('button');

    await link.click();
    await player.click();
    await expect(player).toHaveText('playing');
    await window.locator('.site-window-close').click();
    await expect(window).toBeHidden();
    await link.click();
    await expect(player, 'the video stands at its start').toHaveText('play');
});

test('[ACMS-PAGE-0051][ACMS-UI-0206][ACMS-US-0070] an address with the name of the window opens it and takes the name off, a drag out of the block keeps it open', async ({ page }) => {
    const { name, window } = await opened(page);
    await page.goto(`/?from=mail#${name}`);
    await expect(window).toBeVisible();
    await expect(page).toHaveURL(/\/\?from=mail$/);

    const box = await page.locator(`#${name}`).boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + 10);
    await page.mouse.down();
    await page.mouse.move(3, 3, { steps: 3 });
    await page.mouse.up();
    await expect(window).toBeVisible();
});

test('[ACMS-PAGE-0050][ACMS-UI-0206][ACMS-US-0070] a link to a block of the page leads to it under the header and closes the window it stands in', async ({ page }) => {
    const { link, window } = await opened(page);
    const inner = window.locator('a[href^="#"]').first();
    test.skip(await inner.count() === 0, 'the window has no link to a block');
    const target = page.locator(`.site-main > ${await inner.evaluate(({ hash }) => hash)}`);
    test.skip(await target.count() === 0, 'the link of the window leads to no block of the page');

    await link.click();
    await inner.click();
    await expect(window).toBeHidden();
    const above = await page.locator('.site-header').evaluate((header) => header.offsetHeight + (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--pinned-top')) || 0));
    await expect.poll(async () => Math.abs((await target.boundingBox()).y - above), 'the block stands under the header and the pinned block').toBeLessThan(2);
});
