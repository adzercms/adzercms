const { expect } = require('@playwright/test');
const { configured, installed } = require('../../../../tests/browser/guide');

const receiving = async (page, bank) => {
    await installed(page, 'bank-transfer');
    const { form } = await configured(page, 'modules/banktransfer', {
        '[payment.banktransfer.phone]': '+7 900 000-00-00', '[payment.banktransfer.bank]': bank,
    });

    return form;
};

const credited = async (page, seen = async () => {}) => {
    await page.goto('/admin/transfers', { waitUntil: 'networkidle' });
    const credit = page.locator('.row-actions button:not(.secondary)');
    await seen(credit);
    await credit.click();
    await page.locator('#confirm button[value="yes"]').click();
    await expect(page.locator('.toast-success').first()).toBeVisible();
};

module.exports = { receiving, credited };
