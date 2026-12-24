const { test, expect } = require('@playwright/test');
const { faults } = require('../faults');

test.use({ storageState: { cookies: [], origins: [] } });

test('[ACMS-BLD-0015][ACMS-BLD-0017][ACMS-UI-0176][ACMS-US-0079] a card of the catalog keeps a column of its grid, the copy action of the show opens the sign-in window to a guest', async ({ page }) => {
    const caught = faults(page);

    const listing = await page.goto('/templates');
    test.skip(!listing?.ok(), 'the instance has no builder projects module');
    const card = page.locator('[data-template]').first();
    test.skip(await card.count() === 0, 'the catalog has no template');

    const grid = card.locator('xpath=..');
    const columns = await grid.evaluate((node) => getComputedStyle(node).gridTemplateColumns.split(' ').length);
    expect((await card.boundingBox()).width, 'a single card takes one column, not the whole row').toBeLessThanOrEqual((await grid.boundingBox()).width / columns + 1);

    await card.locator('a').click();
    await expect(page).toHaveURL(/\/templates\/[0-9a-f]+/);
    const show = page.url();
    await page.locator('[data-template-copy] button[type="submit"]').click();
    await expect(page.locator('#record[open] input[name="_username"]'), 'a guest signs in by a window before the copy').toBeVisible();
    expect(page.url(), 'the window leaves the show in place').toBe(show);
    expect(caught, 'the catalog and the show run without script errors').toEqual([]);
});
