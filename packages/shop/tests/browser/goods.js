const path = require('path');
const { expect } = require('@playwright/test');
const { dialog } = require('../../../../tests/browser/guide');

const opened = async (page, path) => {
    await page.goto(path);

    return dialog(page, page.locator('.card-actions button'));
};

const added = async (page, { name, price }, seen = async () => {}) => {
    const product = await opened(page, '/admin/shop/products');
    await product.locator('input[name="name"]').fill(name);
    await product.locator('input[name="price"]').fill(price);
    const create = product.locator('button[type="submit"]');
    await seen(product, create);
    await create.click();

    return page.locator('form:has(textarea[name="description"])');
};

const created = async (page, goods, seen) => {
    const section = await opened(page, '/admin/shop/categories');
    await section.locator('input[name="name"]').fill(goods.category);
    await section.locator('button[type="submit"]').click();
    await expect(page.locator('tr.clickable-row')).toHaveCount(1);

    return added(page, goods, seen);
};

const described = async (page, form, description, photo = path.join(__dirname, 'mug.jpg')) => {
    await form.locator('textarea[name="description"]').fill(description);
    await form.locator('[data-crop] input[type="file"]').setInputFiles(photo);
    await page.locator('#crop button[value="done"]').click();
    await expect(form.locator('input[name="_uploads[]"]')).toHaveCount(1);
};

const divided = async (form, variants) => {
    for (const [at, [name, price]] of variants.entries()) {
        await form.locator(`input[name="variants[${at}][name]"]`).fill(name);
        await form.locator(`input[name="variants[${at}][price]"]`).fill(price);
    }
};

const checkout = async (buyer, name) => {
    await buyer.goto('/shop/cart', { waitUntil: 'networkidle' });
    await buyer.locator('input[name="name"]').fill(name);
    await buyer.locator('input[name="phone"]').fill('+7 900 000-00-00');
    await buyer.locator('input[name="email"]').fill('anna@example.com');

    return buyer.locator('form:has(input[name="phone"]) button[type="submit"]').last();
};

module.exports = { created, added, described, divided, checkout };
