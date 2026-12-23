const { test, expect } = require('@playwright/test');
const { faults } = require('../faults');

test.use({ storageState: { cookies: [], origins: [] } });

test('[ACMS-CORE-1202][ACMS-UI-0140][ACMS-US-0040] the captcha of the lead window draws on each opening', async ({ page }) => {
    const caught = faults(page);
    await page.goto('/');
    const opener = page.locator('[data-lead], a[href$="#lead"]').filter({ visible: true }).first();
    test.skip(await opener.count() === 0, 'the page has no lead window');
    const window = page.locator('#lead');

    for (const opening of [1, 2]) {
        await opener.click();
        await expect(window.locator('input[name="phone"]'), `the window opens at the opening ${opening}`).toBeVisible();
        const widget = window.locator('[data-captcha]');
        test.skip(await widget.count() === 0, 'the instance has no captcha');
        await expect(widget.locator('iframe').filter({ visible: true }).first(), `the captcha draws at the opening ${opening}`).toBeVisible();
        await window.locator('.modal-close').click();
    }
    expect(caught, 'the captcha runs without script errors').toEqual([]);
});

test('[ACMS-LEAD-0022][ACMS-US-0040] a failed send names the reason in the window and keeps the input', async ({ page }) => {
    await page.goto('/');
    const opener = page.locator('[data-lead], a[href$="#lead"]').filter({ visible: true }).first();
    test.skip(await opener.count() === 0, 'the page has no lead window');
    const window = page.locator('#lead');
    await opener.click();
    await window.locator('input[name="phone"]').fill('9990000002');

    await page.route(url => url.pathname.endsWith('/lead'), route => route.fulfill({ status: 500 }));
    await window.locator('button[type="submit"]').click();

    await expect(window.locator('[data-failed]')).toBeVisible();
    await expect(window.locator('input[name="phone"]')).toHaveValue('9990000002');
});
