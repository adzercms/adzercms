const { test, expect } = require('@playwright/test');

for (const [path, way] of [['/profile?tab=contacts', 'main a[href^="/login/"]'], ['/admin/settings/extensions', 'main a[href="/admin/opotopo/connect"]']]) {
    test(`[ACMS-CORE-1354][ACMS-US-0002] the button of a service opens the page of the service: ${path}`, async ({ page }) => {
        await page.goto(path);
        const ways = page.locator(way);
        const count = await ways.count();
        test.skip(count === 0, 'the page offers no service to connect');
        const { origin } = new URL(page.url());

        for (let at = 0; at < count; at += 1) {
            await page.goto(path);
            await ways.nth(at).click();
            await expect.poll(() => new URL(page.url()).origin, `the button ${at + 1} leads out of the site`).not.toBe(origin);
        }
    });
}
