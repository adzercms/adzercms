const { test, expect } = require('@playwright/test');
const { language, card, section, configured, opened, saved, installed, scheduled, shot } = require('../../../../tests/browser/guide');
const { created } = require('../../../shop/tests/browser/goods');

const sample = {
    en: { site: 'Clay House', category: 'Dishes', name: 'Ceramic mug', price: '900', channel: 'https://t.me/clay_house' },
    ru: { site: 'Дом глины', category: 'Посуда', name: 'Кружка керамическая', price: '900', channel: 'https://t.me/clay_house' },
}[language];

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0004] the owner installs the channel', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'shop');
    await installed(page, 'telegram-channel');
    await page.goto('/admin');
    await expect(page.locator('a.nav-item[href="/admin/posts"]')).toBeAttached();
});

test('[ACMS-US-0097] the owner connects the channel', async ({ page }) => {
    for (const [name, module, values] of [
        ['bot', 'telegrambot', { '[bot.telegrambot.enabled]': '1', '[bot.telegrambot.token]': '1:token' }],
        ['channel', 'telegramchannel', { '[post.telegramchannel.enabled]': '1', '[post.telegramchannel.address]': sample.channel }],
    ]) {
        const { form, field } = await configured(page, `modules/${module}`, values);
        await shot(page, name, [page.locator('.subnav-page')], Object.keys(values).map(field));
        await saved(page, form);
    }
});

test('[ACMS-US-0097] the owner publishes a product', async ({ page }) => {
    const form = await created(page, sample);
    const mark = form.locator('input[name="posts[mark]"]');
    await expect(mark).toBeChecked();
    await form.locator('input[name="active"]').check();
    await shot(page, 'mark', [form.locator('#product-sections')], [mark]);
    await saved(page, form);
});

test('[ACMS-US-0097] the owner repeats a refused post', async ({ page }) => {
    scheduled('adzercms:posts');
    await page.goto('/admin/posts', { waitUntil: 'networkidle' });
    const menu = page.locator('a.nav-item[href="/admin/posts"]');
    const repeat = page.locator('.row-actions button.secondary');
    await shot(page, 'refused', [menu, card(page)], [menu.locator('.badge'), repeat]);
});
