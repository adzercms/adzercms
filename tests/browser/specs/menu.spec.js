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

test('[ACMS-UI-0256] all groups of the side menu fold and unfold at once, the next page keeps them so', async ({ page }, info) => {
    test.skip(info.project.name === 'phone', 'the menu window opens by a button of its own');

    await page.goto('/admin/settings', { waitUntil: 'networkidle' });
    const groups = page.locator('.sidebar-nav details.nav-section');
    const [close, open] = ['close', 'open'].map((fold) => page.locator(`.nav-fold[data-fold="${fold}"]`));
    test.skip(!await close.isVisible() && !await open.isVisible(), 'the menu on top has no groups');
    const others = page.locator('.sidebar-nav details.nav-section[open]:not(.nav-section-current)');
    const all = await groups.count();

    if (await close.isVisible()) {
        await close.click();
    }
    await open.click();
    await expect(page.locator('.sidebar-nav details.nav-section[open]')).toHaveCount(all);
    await expect(close).toBeFocused();
    await page.reload({ waitUntil: 'networkidle' });
    await expect(page.locator('.sidebar-nav details.nav-section[open]')).toHaveCount(all);

    await close.click();
    await expect(page.locator('.sidebar-nav details.nav-section[open]')).toHaveCount(0);
    await expect(open).toBeVisible();
    await page.reload({ waitUntil: 'networkidle' });
    await expect(others).toHaveCount(0);
    await expect(open).toBeVisible();
});

test('[ACMS-UI-0040][ACMS-UI-0257][ACMS-US-0003] the menu of a row opens whole at its button, a click beside it only closes it', async ({ page }, info) => {
    await page.goto('/admin/users', { waitUntil: 'networkidle' });
    const list = page.url();
    const row = page.locator('tbody tr').last();
    const opener = row.locator('[popovertarget]');
    const menu = row.locator('.menu');

    await opener.click();
    await expect(menu).toBeVisible();
    if (process.env.ADZERCMS_SHOTS) {
        await page.screenshot({ path: `${process.env.ADZERCMS_SHOTS}/${new URL(list).hostname}-${info.project.name}-row-menu.png` });
    }
    await menu.locator('a, button').first().click({ trial: true });
    await menu.locator('a, button').last().click({ trial: true });
    const [button, shown] = [await opener.boundingBox(), await menu.boundingBox()];
    expect(Math.abs(shown.x + shown.width - button.x - button.width)).toBeLessThan(2);

    await page.locator('tbody tr').first().locator('td').first().click({ position: { x: 2, y: 2 } });
    await expect(menu).toBeHidden();
    expect(page.url(), 'the row under the click stays closed').toBe(list);

    await opener.click();
    await menu.locator('button[hx-get$="/password"]').click();
    await expect(page.locator('#record')).toBeVisible();
    await expect(menu).toBeHidden();
});

for (const [area, path] of [['admin', '/admin/settings'], ['cabinet', '/profile']]) {
    test(`[ACMS-UI-0120] the header of the ${area} stays on the screen of a scrolled page, the side menu starts under it`, async ({ page }, info) => {
        await page.goto(path, { waitUntil: 'networkidle' });
        const header = page.locator('.panel-header');
        test.skip(await header.count() === 0, 'the design draws a header of its own');
        test.skip(await header.evaluate((node) => getComputedStyle(node).position !== 'sticky'), 'the menu on top scrolls with the page');
        await page.locator('.panel-main').evaluate((node) => { node.style.minHeight = '300vh'; });
        const above = await header.evaluate((node) => parseFloat(getComputedStyle(node).top));

        for (const top of [0, 600]) {
            await page.evaluate((offset) => scrollTo(0, offset), top);
            await expect.poll(() => page.evaluate(() => Math.round(scrollY))).toBe(top);
            const box = await header.boundingBox();
            expect(Math.round(box.y)).toBe(Math.round(above));
            expect(Math.round(box.x + box.width)).toBe(await page.evaluate(() => Math.round(document.body.getBoundingClientRect().right)));
            if (info.project.name !== 'phone') {
                expect(Math.round((await page.locator('.panel-sidebar').boundingBox()).y)).toBe(Math.round(box.y + box.height));
            }
            if (process.env.ADZERCMS_SHOTS) {
                await page.screenshot({ path: `${process.env.ADZERCMS_SHOTS}/${new URL(page.url()).hostname}-${info.project.name}-${area}-${top}.png` });
            }
        }
    });
}

test('[ACMS-UI-0120] a page of the last item opens with the item in sight of a side menu higher than the window', async ({ page }, info) => {
    test.skip(info.project.name === 'phone', 'the side menu belongs to the wide screen');

    await page.setViewportSize({ width: 1280, height: 400 });
    await page.goto('/profile', { waitUntil: 'networkidle' });
    const sidebar = page.locator('.panel-sidebar');
    test.skip(await sidebar.count() === 0 || await sidebar.evaluate((node) => getComputedStyle(node).position !== 'sticky'), 'the menu on top scrolls with the page');

    await expect(sidebar.locator('.nav-item.active')).toBeInViewport({ ratio: 1 });
    expect(await page.evaluate(() => scrollY)).toBe(0);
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
