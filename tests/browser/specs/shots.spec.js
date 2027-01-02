const { expect, test } = require('@playwright/test');
const { left } = require('../account');
const { impersonate, operated, paths, sited } = require('../crawl');

const shots = process.env.ADZERCMS_SHOTS;
const operator = (path) => process.env.ADZERCMS_SHOT_AS === 'operator' || operated(path);

const taken = async (page, name, theme) => {
    const window = page.viewportSize();
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    await page.setViewportSize({ width: window.width, height: Math.max(window.height, height) });
    await page.screenshot({ path: `${name}-${theme}.png` });
    await page.setViewportSize(window);

    const named = process.env.ADZERCMS_SHOT_CLICK;
    const opener = page.locator(named ?? 'tbody tr [popovertarget]').first();
    if (named || await opener.count() > 0) {
        await opener.click();
        await page.waitForLoadState('networkidle');
        await page.screenshot({ path: `${name}-open-${theme}.png` });
    }
};

const opened = async (page, path) => {
    const answer = await page.goto(path, { waitUntil: 'networkidle' });
    expect(answer.status(), `${path} answers`).toBeLessThan(400);
};

// ACMS-TEST-0215
const shoot = async (page, info, path) => {
    const name = `${shots}/${info.project.name}-${paths.indexOf(path) + 1}`;
    await opened(page, path);
    const kept = await page.locator('html').getAttribute('data-theme');
    const choices = await page.locator('form.theme-switch').evaluateAll((forms) => forms.map((form) => form.action));
    if (choices.length === 0) {
        await taken(page, name, kept);
        return;
    }
    const choose = (theme) => page.request.post(choices[0], { form: { theme }, maxRedirects: 0 });

    try {
        for (const theme of ['light', 'dark']) {
            await choose(theme);
            await opened(page, path);
            await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
            await taken(page, name, theme);
        }
    } finally {
        await choose(kept);
    }
};

test.skip(!shots || paths.length === 0, 'ADZERCMS_SHOTS and ADZERCMS_PATHS name the shots');

test.describe('site', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    for (const path of paths.filter(sited)) {
        test(`[ACMS-TEST-0133] ${path} is shot as a guest`, async ({ page }, info) => {
            await shoot(page, info, path);
        });
    }
});

for (const path of paths.filter((named) => !sited(named) && operator(named))) {
    test(`[ACMS-TEST-0133] ${path} is shot as the operator`, async ({ page }, info) => {
        await shoot(page, info, path);
    });
}

test('[ACMS-TEST-0133] cabinet pages are shot under the impersonated record', async ({ page }, info) => {
    const cabinet = paths.filter((path) => !sited(path) && !operator(path));
    test.skip(cabinet.length === 0, 'ADZERCMS_PATHS names no cabinet page');

    const home = await impersonate(page);
    for (const path of cabinet) {
        await shoot(page, info, path);
    }
    await page.goto(home, { waitUntil: 'domcontentloaded' });
    await left(page);
});
