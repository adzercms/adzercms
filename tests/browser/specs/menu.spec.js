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
    await expect(sidebar.locator('.nav-item').first()).toBeInViewport({ ratio: 1 });
    await expect(sidebar.locator('.nav-item.active + .nav-submenu')).toBeVisible();
});

test('[ACMS-UI-0293][ACMS-US-0003] the search of the side menu leaves the items found in all groups, an empty field brings the menu back', async ({ page }, info) => {
    await page.goto('/admin/settings', { waitUntil: 'networkidle' });
    if (info.project.name === 'phone') {
        await page.locator('.menu-toggle').click();
    }
    const search = page.locator('.nav-search');
    test.skip(!await search.isVisible(), 'the menu on top has no search');
    const shown = page.locator('.sidebar-nav .nav-item').filter({ visible: true });
    const profile = page.locator('.sidebar-nav .nav-item[href="/profile"]');
    const label = (await profile.textContent()).trim();
    const all = await shown.count();

    await search.fill(label.toUpperCase());
    await expect(profile).toBeVisible();
    await expect(shown).toHaveCount(1);
    if (process.env.ADZERCMS_SHOTS) {
        await page.screenshot({ path: `${process.env.ADZERCMS_SHOTS}/${info.project.name}-menu-search.png` });
    }

    await search.fill('');
    await expect(shown).toHaveCount(all);

    await search.fill(label);
    await search.press('Enter');
    await expect(page).toHaveURL(/\/profile/);
});

test('[ACMS-UI-0294][ACMS-US-0003] the side menu folds into a column of signs with the label of an item in its hint, stays folded on the next page, unfolds by its button and by the search', async ({ page }, info) => {
    test.skip(info.project.name === 'phone', 'the side menu belongs to the wide screen');

    await page.goto('/admin/users', { waitUntil: 'networkidle' });
    const sidebar = page.locator('.panel-sidebar');
    const fold = sidebar.locator('.nav-fold');
    test.skip(!await fold.isVisible(), 'the menu on top does not fold');
    const width = () => sidebar.evaluate((node) => node.offsetWidth);
    const wide = await width();
    const unsigned = await sidebar.locator('.nav-section[role="group"] .nav-item').evaluateAll((items) => {
        const fallback = document.querySelector('.nav-fold svg').innerHTML;

        return items.filter((item) => (item.querySelector('svg')?.innerHTML ?? fallback) === fallback).map((item) => item.textContent.trim());
    });
    expect(unsigned, 'every item has a sign of the set').toEqual([]);

    const users = sidebar.locator('.nav-item[href="/admin/users"]');
    const told = () => users.locator('.nav-item-label').evaluate((label) => label.matches(':popover-open'));
    await users.hover();
    expect(await told(), 'a label in its place needs no hint').toBe(false);

    await fold.click();
    await expect.poll(width).toBeLessThan(wide / 2);
    await page.goto('/profile', { waitUntil: 'networkidle' });
    expect(await width()).toBeLessThan(wide / 2);
    await expect(users).toHaveAccessibleName(/\S/);
    await users.hover();
    await expect.poll(told).toBe(true);
    if (process.env.ADZERCMS_SHOTS) {
        await page.screenshot({ path: `${process.env.ADZERCMS_SHOTS}/${info.project.name}-menu-folded.png` });
    }

    await sidebar.locator('.nav-seek').click();
    await expect(sidebar.locator('.nav-search')).toBeFocused();
    expect(await width()).toBe(wide);
    await fold.click();
    await sidebar.locator('.nav-unfold').click();
    await page.reload({ waitUntil: 'networkidle' });
    expect(await width()).toBe(wide);
});

test('[ACMS-UI-0295][ACMS-UI-0307][ACMS-US-0004] an item of the menu page opens its dialog, the icon picked from the drawn list goes to the menu', async ({ page }, info) => {
    const path = '/admin/settings/menu';
    await page.goto(path, { waitUntil: 'networkidle' });
    const shoot = (name) => process.env.ADZERCMS_SHOTS && page.screenshot({ path: `${process.env.ADZERCMS_SHOTS}/${new URL(page.url()).hostname}-${info.project.name}-${name}.png` });
    await shoot('menu-items');
    const sign = () => page.locator('.sidebar-nav .nav-item[href="/admin/journal"] svg').evaluate((node) => node.innerHTML);
    const own = await sign();
    const dialog = page.locator('#record');
    const icon = dialog.locator('select[name="icon"]');
    const pick = async (value) => {
        await page.locator('tr[data-record$="/menu/admin/admin_journal"] td').first().click();
        await expect(icon.locator('selectedcontent svg')).toBeVisible();
        await shoot('menu-item');
        await icon.click();
        const option = icon.locator(`option[value="${value}"]`);
        await expect(option.locator('svg')).toBeVisible();
        await shoot('menu-icons');
        await option.click();
        await expect(icon).toHaveValue(value);
        await Promise.all([page.waitForResponse((response) => new URL(response.url()).pathname === path), dialog.locator('button[type="submit"]').click()]);
        await expect(dialog).toBeHidden();
    };

    await pick('star');
    await expect.poll(sign).not.toBe(own);
    await pick('');
    await expect.poll(sign).toBe(own);
});

test('[ACMS-UI-0040][ACMS-UI-0257][ACMS-US-0003] the menu of a row opens whole at its button, a click beside it only closes it', async ({ page }, info) => {
    await page.goto('/admin/users', { waitUntil: 'networkidle' });
    const list = page.url();
    const row = page.locator('tbody tr').first();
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

    await page.locator('tbody tr').last().locator('td').first().click({ position: { x: 2, y: 2 } });
    await expect(menu).toBeHidden();
    expect(page.url(), 'the row under the click stays closed').toBe(list);

    await opener.click();
    await menu.locator('button[hx-get$="/password"]').click();
    await expect(page.locator('#record')).toBeVisible();
    await expect(menu).toBeHidden();
});

test('[ACMS-UI-0297][ACMS-UI-0303][ACMS-US-0109] the signs of the header stand in one row, the bell opens the latest notices by a press, the login opens the menu of signed items', async ({ page }, info) => {
    await page.goto('/profile', { waitUntil: 'networkidle' });
    const side = page.locator('.header-right');
    test.skip(await side.count() === 0, 'the design draws a header of its own');
    const shoot = (name) => process.env.ADZERCMS_SHOTS && page.screenshot({ path: `${process.env.ADZERCMS_SHOTS}/${new URL(page.url()).hostname}-${info.project.name}-${name}.png` });
    const header = await page.locator('.panel-header').boundingBox();
    const acts = side.locator('.header-act').filter({ visible: true });
    await expect(acts).toHaveCount(3);
    for (const act of await acts.all()) {
        const box = await act.boundingBox();
        expect(box.y).toBeGreaterThanOrEqual(header.y);
        expect(box.y + box.height).toBeLessThanOrEqual(header.y + header.height);
    }

    const latest = page.locator('#bell-menu .bell-list');
    await expect(latest).toBeEmpty();
    await side.locator('[popovertarget="bell-menu"]').click();
    await expect(latest.locator('.bell-head')).toBeVisible();
    await expect(page.locator('#bell-menu')).toBeInViewport({ ratio: 1 });
    await shoot('bell');

    const account = side.locator('[popovertarget="account-menu"]');
    await account.click();
    const menu = page.locator('#account-menu');
    await expect(menu).toBeInViewport({ ratio: 1 });
    await expect(page.locator('#bell-menu')).toBeHidden();
    expect(await menu.locator('a').count()).toBe(await menu.locator('a > svg').count());
    await expect(info.project.name === 'phone' ? menu.locator('.account-head') : account.locator('.account-login')).toBeVisible();
    await shoot('account');
});

test('[ACMS-UI-0304][ACMS-UI-0305][ACMS-US-0003] a row of a list is dense, its name is of the usual weight', async ({ page }, info) => {
    test.skip(info.project.name === 'phone', 'the narrow screen wraps the cells');

    await page.goto('/admin/modules', { waitUntil: 'networkidle' });
    const name = page.locator('tbody td strong').first();
    expect(await name.evaluate((node) => getComputedStyle(node).fontWeight)).toBe('400');
    expect(await page.locator('.table-responsive').first().evaluate((node) => getComputedStyle(node).borderRadius)).toBe('5px');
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
