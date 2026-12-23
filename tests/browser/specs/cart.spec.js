const { test, expect } = require('@playwright/test');

const shots = process.env.ADZERCMS_SHOTS;

test.use({ storageState: { cookies: [], origins: [] } });

test('[ACMS-SHOP-0137] a line of the cart changes its variant and keeps its form inside the row', async ({ page }, info) => {
    await page.goto('/shop', { waitUntil: 'networkidle' });
    const varied = page.locator('.offer-actions a').first();
    test.skip(await varied.count() === 0, 'the shop has no product with variants');

    await varied.click();
    const variants = page.locator('input[name="variant"]:enabled');
    test.skip(await variants.count() < 2, 'the product has one variant on sale');
    const next = await variants.nth(1).inputValue();
    await page.locator('form:has(input[name="product"]) button:not([formaction])').click();
    await expect(page.locator('.toast-success')).toBeVisible();
    await page.goto('/shop/cart', { waitUntil: 'networkidle' });

    const row = page.locator('tbody tr').first();
    const change = row.locator('.inline-change-form button');
    const pressed = await change.isVisible();
    await row.locator('select').selectOption(next);
    if (pressed) {
        await change.click();
    }
    await expect(page.locator('.toast-success')).toBeVisible();
    await expect(row.locator('select')).toHaveValue(next);

    for (const cell of await row.locator('td').all()) {
        const { x, width } = await cell.boundingBox();
        for (const control of await cell.locator('select:visible, button:visible').all()) {
            const box = await control.boundingBox();
            expect(box.x + box.width).toBeLessThanOrEqual(x + width + 1);
        }
    }
    if (shots) {
        await page.screenshot({ path: `${shots}/cart-${info.project.name}.png`, fullPage: true });
    }
});
