const { test, expect } = require('@playwright/test');
const { arrive, whole } = require('../whole');

test('[ACMS-US-0005][ACMS-UI-0282][ACMS-CORE-1398] the recipients of a broadcast come with the page, the button counts them anew', async ({ page }) => {
    const { asked, answer } = await arrive(page, '/admin/notices');
    test.skip(!answer.ok(), 'the instance has no broadcasts');
    await whole(page, asked, '#scope');

    const answered = page.waitForResponse((response) => response.request().headers()['x-rescan'] === '1');
    await page.locator('#scope button[hx-headers]').click();
    expect((await answered).ok()).toBe(true);
    await expect(page.locator('#scope .stat-value')).toHaveText(/^\d+$/);
});

test('[ACMS-US-0008][ACMS-UI-0282][ACMS-SUP-0016] the articles for an answer come with the page of the ticket', async ({ page }) => {
    await page.goto('/support');
    const rows = await page.locator('tbody tr[data-href^="/support/"]').evaluateAll((found) => found.map((row) => row.dataset.href));
    test.skip(!rows.length, 'no open ticket');
    const { asked } = await arrive(page, rows[0]);
    test.skip(!(await page.locator('.help-insert').count()), 'the instance has no published article');

    await whole(page, asked, '.help-results');
});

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
