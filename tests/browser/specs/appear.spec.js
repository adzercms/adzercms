const { test, expect } = require('@playwright/test');

test.use({ storageState: { cookies: [], origins: [] } });

const TARGETS = ':is(.site-section, [data-element]):not(dialog *)';

const targets = (page) => page.locator(TARGETS).evaluateAll((nodes) => nodes
    .filter((node) => getComputedStyle(node).getPropertyValue('--appear').trim().startsWith('appear-'))
    .map((node, at) => {
        node.dataset.target = at;
        return { at, below: node.getBoundingClientRect().top >= innerHeight };
    }));

const opened = async (page) => {
    await page.goto('/');
    test.skip(await page.locator('head script[src*="/pages/appear"]').count() === 0, 'the home page has no appearing block');

    return targets(page);
};

test('[ACMS-PAGE-0048][ACMS-US-0070] a block and an element wait for the screen and appear on it, the page does not move sideways', async ({ page }) => {
    const found = await opened(page);

    expect(found.some(({ below }) => below), 'the page has a target below its first screen').toBe(true);
    for (const { at } of found.filter(({ below }) => below)) {
        await expect(page.locator(`[data-target="${at}"]`), 'a target below the screen waits').toHaveCSS('opacity', '0');
    }
    for (const { at } of found) {
        const target = page.locator(`[data-target="${at}"]`);
        await target.scrollIntoViewIfNeeded();
        await expect(target).toHaveAttribute('data-appearing', '');
        await expect.poll(() => target.evaluate((node) => node.getAnimations().length), 'the appearance ends').toBe(0);
        await expect(target).not.toHaveCSS('opacity', '0');
    }
    expect(await page.evaluate(() => document.scrollingElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(0);
});

for (const [name, media] of [['with less motion', { reducedMotion: 'reduce' }], ['on paper', { media: 'print' }]]) {
    test(`[ACMS-PAGE-0048][ACMS-US-0070] every target stands at once ${name}`, async ({ page }) => {
        await page.emulateMedia(media);
        for (const { at } of await opened(page)) {
            await expect(page.locator(`[data-target="${at}"]`)).not.toHaveCSS('opacity', '0');
        }
    });
}
