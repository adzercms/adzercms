const { test, expect } = require('@playwright/test');

test('[ACMS-UI-0238][ACMS-CORE-1096] the last row of a group brings the next empty one as soon as it is filled in', async ({ page }) => {
    await page.goto('/admin/settings/general/documents');
    const days = page.locator('input[name^="value[legal.editions]"][name$="[effective]"]');
    const count = await days.count();
    const cell = (at) => page.locator(`input[name="value[legal.editions][${at}][effective]"]`);

    await cell(count - 2).fill('2027-01-15');
    await expect(days, 'a row before the last one adds nothing').toHaveCount(count);
    await cell(count - 1).fill('2027-02-15');
    await expect(days).toHaveCount(count + 1);
    await expect(cell(count), 'the new row is empty').toHaveValue('');
    await expect(cell(count)).toHaveAttribute('id', (await cell(count - 1).getAttribute('id')).replace(`-${count - 1}-`, `-${count}-`));
    await cell(count).fill('2027-03-15');
    await expect(days, 'the new row grows the group too').toHaveCount(count + 2);
});
