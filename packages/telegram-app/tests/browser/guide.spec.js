const { test } = require('@playwright/test');
const { language, configured, opened, saved, installed, shot } = require('../../../../tests/browser/guide');

const site = { en: 'Clay House', ru: 'Дом глины' }[language];

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0083] the owner connects the bot', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, site);
    await installed(page, 'telegram-app');
    const values = { '[telegramapp.enabled]': '1', '[telegramapp.bot]': '1234567890' };
    const { form, field } = await configured(page, 'modules/telegramapp', values);
    await shot(page, 'settings', [page.locator('.subnav-page')], Object.keys(values).map(field));
    await saved(page, form);
});
