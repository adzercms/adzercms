const { test, expect } = require('@playwright/test');

const FORM = `<form id="mirrored">
    <input name="name">
    <input name="aliases" data-mirror="name" data-mirror-as="www.{}" data-mirror-only="[^.]+\\.[^.]+">
</form>`;

test('[ACMS-UI-0028] a field follows its neighbour by its pattern, a value out of its condition empties it, an edited one stays', async ({ page }) => {
    await page.goto('/admin/references');
    await page.locator('.panel-content').evaluate((content, form) => content.insertAdjacentHTML('afterbegin', form), FORM);
    const name = page.locator('#mirrored [name="name"]');
    const aliases = page.locator('#mirrored [name="aliases"]');

    await name.fill('shop.example');
    await expect(aliases).toHaveValue('www.shop.example');
    await name.fill('blog.shop.example');
    await expect(aliases).toHaveValue('');
    await name.fill('shop.example');
    await expect(aliases).toHaveValue('www.shop.example');

    await aliases.fill('wiki.shop.example');
    await name.fill('store.example');
    await expect(aliases).toHaveValue('wiki.shop.example');

    await aliases.fill('');
    await name.fill('shop.example');
    await expect(aliases, 'an emptied field stays empty').toHaveValue('');
});
