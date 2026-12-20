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
