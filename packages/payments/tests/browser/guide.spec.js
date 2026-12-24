const { test, expect } = require('@playwright/test');
const { language, card, configured, opened, saved, installed, shot } = require('../../../../tests/browser/guide');

const sample = {
    en: { site: 'Clay House', bank: 'T-Bank', name: 'Anna', surname: 'Smith', comment: 'Discount for the second class', done: 'Transfer' },
    ru: { site: 'Дом глины', bank: 'Т-Банк', name: 'Анна', surname: 'Смирнова', comment: 'Скидка за второе занятие', done: 'Перевод' },
}[language];

const email = 'anna@example.com';

const balance = async (page) => {
    await page.goto('/admin/users');
    await page.locator('tr.clickable-row').filter({ hasText: email }).click();
    await page.locator('a[href$="tab=balance"]').click();
    await expect(page.locator('#live-funding')).toBeVisible();
};

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0004] the owner connects YooKassa', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'yookassa', (row, button) => shot(page, 'install', [card(page)], [button]));

    await page.goto('/admin/settings/modules/yookassa');
    const change = page.locator('.credential button');
    await change.click();
    const dialog = page.locator('#record');
    await dialog.locator('[name="value[payment.yookassa.shop_id]"]').fill('123456');
    await dialog.locator('[name="value[payment.yookassa.secret_key]"]').fill('live_key');
    await saved(page, dialog.locator('form').last());

    const { form, field } = await configured(page, 'modules/yookassa', {
        '[payment.yookassa.taxation]': '2', '[payment.yookassa.vat]': '1', '[payment.yookassa.payment_mode]': 'full_prepayment',
        '[payment.yookassa.payment_subject]': 'service', '[payment.yookassa.closing_subject]': 'service',
    });
    await shot(page, 'settings', [form], [change, field('[payment.yookassa.taxation]')]);
    await saved(page, form);
});

test('[ACMS-US-0004] the owner takes transfers', async ({ page }) => {
    test.setTimeout(600000);
    await installed(page, 'balance');
    await installed(page, 'bank-transfer');
    const { form } = await configured(page, 'modules/banktransfer', {
        '[payment.banktransfer.phone]': '+7 900 000-00-00', '[payment.banktransfer.bank]': sample.bank,
    });
    await shot(page, 'transfer-settings', [form]);
    await saved(page, form);
});

test('[ACMS-US-0081] the customer tops up the balance', async ({ page }) => {
    const settings = await configured(page, 'modules/balance', { '[balance.min_amount]': '100', '[balance.presets]': '500, 1000, 3000' });
    await saved(page, settings.form);

    await page.goto('/admin/users');
    await page.locator('.card-actions button').click();
    const user = page.locator('#record');
    for (const [name, value] of Object.entries({ first_name: sample.name, last_name: sample.surname, email })) {
        await user.locator(`input[name="${name}"]`).fill(value);
    }
    await user.locator('button[type="submit"]').last().click();
    await page.locator('a[href*="_switch_user"]').click();

    await page.goto('/payment', { waitUntil: 'networkidle' });
    await page.locator('[data-amount="1000"]').click();
    const pay = page.locator('.pay-methods button');
    await shot(page, 'top-up', [card(page)], [pay]);
    await pay.click();
    await expect(page.locator('#transfer-comment')).toBeVisible();
    await shot(page, 'transfer', [card(page)], [page.locator('.info-item').filter({ has: page.locator('#transfer-comment') })]);
    await page.locator('.impersonate-exit').click();
});

test('[ACMS-US-0082] the owner confirms the transfer', async ({ page }) => {
    await page.goto('/admin/transfers', { waitUntil: 'networkidle' });
    const menu = page.locator('a.nav-item[href="/admin/transfers"]');
    const credit = page.locator('.row-actions button');
    await shot(page, 'transfers', [menu, card(page)], [menu.locator('.badge'), credit]);
    await credit.click();
    await page.locator('#confirm button[value="yes"]').click();
    await expect(page.locator('.toast-success').first()).toContainText(sample.done);
});

test('[ACMS-US-0082] the owner changes the balance', async ({ page }) => {
    await balance(page);
    await page.locator('[hx-get$="/entry"]').click();
    const dialog = page.locator('#record');
    await dialog.locator('select[name="kind"]').selectOption({ index: 1 });
    await dialog.locator('input[name="amount"]').fill('-200');
    await dialog.locator('input[name="at"]').fill('2027-01-15T12:00');
    await dialog.locator('input[name="comment"]').fill(sample.comment);
    await shot(page, 'entry', [dialog], [dialog.locator('select[name="kind"]'), dialog.locator('input[name="amount"]')]);
    await saved(page, dialog.locator('form').last());
    await balance(page);
    await shot(page, 'balance', [card(page)]);
});
