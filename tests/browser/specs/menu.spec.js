const { test, expect } = require('@playwright/test');

test('[ACMS-UI-0156] the narrow-screen menu opens as a window under the header with the section submenu under its item', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'the menu window belongs to the narrow screen');

    await page.goto('/admin/settings', { waitUntil: 'networkidle' });
    await page.locator('.menu-toggle').click();

    const sidebar = page.locator('.panel-sidebar');
    await expect(sidebar).toBeVisible();
    const header = await page.locator('.panel-header').boundingBox();
    const window = await sidebar.boundingBox();
    expect(Math.round(window.y)).toBe(Math.round(header.y + header.height));
    await expect(sidebar.locator('.nav-section-title').first()).toBeInViewport({ ratio: 1 });
    await expect(sidebar.locator('.nav-item.active + .nav-submenu')).toBeVisible();
});

test('[ACMS-UI-0159][ACMS-UI-0206] the narrow-screen site header keeps the brand, the entry and the menu button in one row, the menu opens as a window under it', async ({ page }, info) => {
    test.skip(info.project.name !== 'phone', 'the menu window belongs to the narrow screen');

    await page.goto('/site-menu-probe', { waitUntil: 'networkidle' });
    const toggle = page.locator('.site-header .menu-toggle');
    test.skip(await toggle.count() === 0, 'the site has no menu pages');

    const header = await page.locator('.site-header').boundingBox();
    for (const part of await page.locator('.site-header :is(.header-logo, .site-entry, .menu-toggle)').all()) {
        const box = await part.boundingBox();
        expect(box.y).toBeGreaterThanOrEqual(header.y);
        expect(box.y + box.height).toBeLessThanOrEqual(header.y + header.height);
    }

    const nav = page.locator('.site-nav');
    await expect(nav).toBeHidden();
    await toggle.click();
    await expect(nav).toBeVisible();
    expect(Math.round((await nav.boundingBox()).y)).toBe(Math.round(header.y + header.height));

    await nav.evaluate((node) => node.insertAdjacentHTML('beforeend', '<a href="#place">Place</a>'));
    await nav.getByRole('link', { name: 'Place' }).click();
    await expect(nav, 'a link to a place of the same page closes the menu').toBeHidden();
});
