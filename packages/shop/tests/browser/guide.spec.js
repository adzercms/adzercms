const path = require('path');
const { test, expect } = require('@playwright/test');
const { language, configured, opened, saved, installed, guest, shot } = require('../../../../tests/browser/guide');

const title = (name) => require(`../../../${name}/composer.json`).extra.adzercms.title[language];
const sample = {
    en: {
        site: 'Clay House', category: 'Dishes', name: 'Ceramic mug', description: 'A handmade mug with a saucer. Dishwasher safe.',
        small: '250 ml', large: '400 ml', address: '1 Main Street', hours: 'Mon–Sat 10:00–19:00', buyer: 'Anna Smith',
    },
    ru: {
        site: 'Дом глины', category: 'Посуда', name: 'Кружка керамическая', description: 'Кружка ручной работы с блюдцем. Можно мыть в посудомоечной машине.',
        small: '250 мл', large: '400 мл', address: 'ул. Ленина, 1', hours: 'Пн–Сб 10:00–19:00', buyer: 'Анна Смирнова',
    },
}[language];

const card = (page) => page.locator('main .card');
const section = (page, field) => page.locator('.section').filter({ has: page.locator(field) });
const product = async (page) => {
    await page.goto('/admin/shop/products');
    await page.locator('tr.clickable-row').first().click();
    await expect(page.locator('textarea[name="description"]')).toBeVisible();

    return page.locator('form:has(textarea[name="description"])');
};

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0004] the owner installs the shop', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, title('shop'), (row, button) => shot(page, 'install', [card(page)], [button]));
    await installed(page, title('stock'));
    await page.goto('/admin');
    await expect(page.locator('a.nav-item[href="/admin/shop/products"]')).toBeVisible();
});

test('[ACMS-US-0043] the owner adds a product', async ({ page, browser }) => {
    const record = page.locator('#record');
    await page.goto('/admin/shop/categories');
    await page.locator('.card-actions button').click();
    await record.locator('input[name="name"]').fill(sample.category);
    await record.locator('button[type="submit"]').click();
    await expect(page.locator('tr.clickable-row')).toHaveCount(1);

    await page.goto('/admin/shop/products');
    await page.locator('.card-actions button').click();
    await record.locator('input[name="name"]').fill(sample.name);
    await record.locator('input[name="price"]').fill('900');
    const create = record.locator('button[type="submit"]');
    await shot(page, 'new-product', [record], [create]);
    await create.click();

    const form = page.locator('form:has(textarea[name="description"])');
    await form.locator('textarea[name="description"]').fill(sample.description);
    await form.locator('input[type="file"]').setInputFiles(path.join(__dirname, 'mug.jpg'));
    await page.locator('#crop button[value="done"]').click();
    await expect(form.locator('input[name="_uploads[]"]')).toHaveCount(1);
    const active = form.locator('input[name="active"]');
    await active.check();
    await shot(page, 'product', [page.locator('.card-head'), section(page, 'input[name="active"]')], [active]);
    await saved(page, form);

    const visitor = await guest(browser);
    await visitor.goto('/shop', { waitUntil: 'networkidle' });
    await shot(visitor, 'catalog', [visitor.locator('header').first(), visitor.locator('.offer-card')]);
});

test('[ACMS-US-0043] the owner turns on orders', async ({ page }) => {
    const { form, field } = await configured(page, 'modules/shop', {
        '[shop.pickup]': '1', '[shop.points][0][address]': sample.address, '[shop.points][0][hours]': sample.hours, '[shop.on_receipt]': '1',
    });
    await shot(page, 'settings', [form], [field('[shop.pickup]'), field('[shop.on_receipt]')]);
    await saved(page, form);
});

test('[ACMS-US-0042] the buyer places a test order', async ({ page, browser }) => {
    const buyer = await guest(browser);
    await buyer.goto('/shop');
    await buyer.locator('.offer-card form button').click();
    await buyer.goto('/shop/cart', { waitUntil: 'networkidle' });
    await buyer.locator('input[name="name"]').fill(sample.buyer);
    await buyer.locator('input[name="phone"]').fill('+7 900 000-00-00');
    await buyer.locator('input[name="email"]').fill('anna@example.com');
    const send = buyer.locator('form:has(input[name="phone"]) button[type="submit"]').last();
    await shot(buyer, 'checkout', [buyer.locator('.site-section-inner').filter({ has: send })], [send]);
    await send.click();
    await expect(buyer).toHaveURL(/\/order/);

    await page.goto('/admin/shop/orders', { waitUntil: 'networkidle' });
    const menu = page.locator('a.nav-item[href="/admin/shop/orders"]');
    await shot(page, 'orders', [menu, card(page)], [menu.locator('.badge')]);
});

test('[ACMS-US-0043] the owner fulfils the order', async ({ page }) => {
    await page.goto('/admin/shop/orders');
    await page.locator('tr.clickable-row').first().click();
    const status = page.locator('select[name="status"]');
    await status.waitFor();
    await shot(page, 'order', [card(page)], [status]);
});

test('[ACMS-US-0093] the owner counts the stock', async ({ page }) => {
    const form = await product(page);
    await form.locator('input[name="stock[counted]"]').check();
    await form.locator('input[name^="stock[quantity]"]:visible').fill('5');
    await shot(page, 'stock', [form.locator('#product-sections')]);
});

test('[ACMS-US-0043] the owner sells variants of a product', async ({ page, browser }) => {
    const form = await product(page);
    for (const [at, name, price] of [[0, sample.small, '900'], [1, sample.large, '1200']]) {
        await form.locator(`input[name="variants[${at}][name]"]`).fill(name);
        await form.locator(`input[name="variants[${at}][price]"]`).fill(price);
    }
    const variants = section(page, 'input[name="variants[0][name]"]');
    await shot(page, 'variants', [variants.locator('.section-head'), variants.locator('label:has(input[name="variants[1][name]"])')]);
    await saved(page, form);

    const buyer = await guest(browser);
    await buyer.goto('/shop');
    await buyer.locator('.offer-title a').click();
    await shot(buyer, 'choice', [buyer.locator('form:has(input[name="variant"])')]);
});
