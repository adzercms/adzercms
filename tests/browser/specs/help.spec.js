const { test, expect } = require('@playwright/test');

test('[ACMS-US-0009][ACMS-UI-0282][ACMS-SUP-0014] the help window comes with its articles', async ({ page }) => {
    await page.goto('/support', { waitUntil: 'networkidle' });
    const opener = page.locator('[data-record="/support/help/window"]').first();
    test.skip(!(await opener.count()), 'the instance has no published article');
    const asked = [];
    page.on('request', (request) => request.headers()['hx-request'] && asked.push(new URL(request.url()).pathname));

    await opener.evaluate((button) => button.click());
    await expect(page.locator('#record[open] .help-results')).not.toBeEmpty();
    await page.waitForLoadState('networkidle');
    expect(asked).toEqual(['/support/help/window']);
});
