const { test } = require('@playwright/test');
const { impersonate, operated, paths } = require('../crawl');

const shots = process.env.ADZERCMS_SHOTS;
const site = (path) => /^https?:\/\//.test(path);
const operator = (path) => process.env.ADZERCMS_SHOT_AS === 'operator' || operated(path);

const shoot = async (page, info, path) => {
    await page.goto(path, { waitUntil: 'networkidle' });
    const window = page.viewportSize();
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    await page.setViewportSize({ width: window.width, height: Math.max(window.height, height) });
    await page.screenshot({ path: `${shots}/${info.project.name}-${paths.indexOf(path) + 1}.png` });
    await page.setViewportSize(window);

    const opener = page.locator('tbody tr [popovertarget]').first();
    if (await opener.count() > 0) {
        await opener.click();
        await page.screenshot({ path: `${shots}/${info.project.name}-${paths.indexOf(path) + 1}-menu.png` });
    }
};

test.skip(!shots || paths.length === 0, 'ADZERCMS_SHOTS and ADZERCMS_PATHS name the shots');

test.describe('site', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    for (const path of paths.filter(site)) {
        test(`[ACMS-TEST-0133] ${path} is shot as a guest`, async ({ page }, info) => {
            await shoot(page, info, path);
        });
    }
});

for (const path of paths.filter((named) => !site(named) && operator(named))) {
    test(`[ACMS-TEST-0133] ${path} is shot as the operator`, async ({ page }, info) => {
        await shoot(page, info, path);
    });
}

test('[ACMS-TEST-0133] cabinet pages are shot under the impersonated record', async ({ page }, info) => {
    const cabinet = paths.filter((path) => !site(path) && !operator(path));
    test.skip(cabinet.length === 0, 'ADZERCMS_PATHS names no cabinet page');

    const home = await impersonate(page);
    for (const path of cabinet) {
        await shoot(page, info, path);
    }
    await page.goto(home, { waitUntil: 'domcontentloaded' });
    await page.locator('.impersonate-exit').click();
});
