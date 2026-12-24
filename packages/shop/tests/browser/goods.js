const path = require('path');
const { expect } = require('@playwright/test');

const opened = async (page, path) => {
    await page.goto(path);
    await page.locator('.card-actions button').click();

    return page.locator('#record');
};

const created = async (page, { category, name, price }, seen = async () => {}) => {
    const section = await opened(page, '/admin/shop/categories');
    await section.locator('input[name="name"]').fill(category);
    await section.locator('button[type="submit"]').click();
    await expect(page.locator('tr.clickable-row')).toHaveCount(1);

    const product = await opened(page, '/admin/shop/products');
    await product.locator('input[name="name"]').fill(name);
    await product.locator('input[name="price"]').fill(price);
    const create = product.locator('button[type="submit"]');
    await seen(product, create);
    await create.click();

    return page.locator('form:has(textarea[name="description"])');
};

const described = async (page, form, description) => {
    await form.locator('textarea[name="description"]').fill(description);
    await form.locator('input[type="file"]').setInputFiles(path.join(__dirname, 'mug.jpg'));
    await page.locator('#crop button[value="done"]').click();
    await expect(form.locator('input[name="_uploads[]"]')).toHaveCount(1);
};

module.exports = { created, described };
