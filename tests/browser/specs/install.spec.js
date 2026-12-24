const { test, expect } = require('@playwright/test');

test.use({ storageState: { cookies: [], origins: [] } });

test('[ACMS-CORE-1293][ACMS-US-0070] the browser takes the manifest of the site with its icons', async ({ page, context }) => {
    await page.goto('/');
    test.skip(await page.locator('link[rel="manifest"]').count() === 0, 'the root of the instance is no site page');

    const { url, errors, data } = await (await context.newCDPSession(page)).send('Page.getAppManifest');
    expect(errors).toEqual([]);
    const { icons = [] } = JSON.parse(data);
    test.skip(icons.length === 0, 'the brand of the instance has no icon');

    const sides = await page.evaluate(addresses => Promise.all(addresses.map(async address => {
        const image = new Image();
        image.src = address;
        await image.decode();

        return `${image.naturalWidth}x${image.naturalHeight}`;
    })), icons.map(({ src }) => new URL(src, url).href));
    expect(sides).toEqual(icons.map(({ sizes }) => sizes));
});
