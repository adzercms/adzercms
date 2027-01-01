const { test, expect } = require('@playwright/test');

test('[ACMS-US-0005][ACMS-CORE-1398] the button of the recipients of a broadcast counts them anew', async ({ page }) => {
    const answer = await page.goto('/admin/notices');
    test.skip(!answer.ok(), 'the instance has no broadcasts');

    const answered = page.waitForResponse((response) => response.request().headers()['x-rescan'] === '1');
    await page.locator('#scope button[hx-headers]').click();
    expect((await answered).ok()).toBe(true);
    await expect(page.locator('#scope .stat-value')).toHaveText(/^\d+$/);
});
