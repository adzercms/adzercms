const { test, expect } = require('@playwright/test');

const brand = page => page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--brand').trim());

const painted = (locator, property) => locator.evaluate((element, name) => {
    const canvas = document.createElement('canvas').getContext('2d');
    canvas.fillStyle = getComputedStyle(element)[name];
    canvas.fillRect(0, 0, 1, 1);

    return [...canvas.getImageData(0, 0, 1, 1).data];
}, property);

const ink = async locator => (await painted(locator, 'color')).slice(0, 3).join(',');

const light = ([red, green, blue]) => [red, green, blue]
    .map(channel => channel / 255)
    .map(channel => channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4)
    .reduce((sum, channel, at) => sum + channel * [0.2126, 0.7152, 0.0722][at], 0);

test('[ACMS-UI-0088] a swatch and an own color repaint the page before saving', async ({ page }) => {
    await page.goto('/admin/settings/brand');
    const swatch = page.locator('.palette input.swatch').nth(1);
    await swatch.check();
    await expect.poll(() => brand(page)).toBe(await swatch.getAttribute('data-color'));

    await page.locator('.palette [data-palette-own]').fill('#ffd400');
    await expect.poll(() => brand(page)).toBe('#ffd400');
});

test('[ACMS-UI-0087] the text on the accent is black or white by its lightness', async ({ page }) => {
    await page.goto('/admin/settings/brand');
    await page.evaluate(() => { document.documentElement.dataset.theme = 'light'; });
    const save = page.locator('form:has(.palette) > button[type="submit"]');

    await page.locator('.palette [data-palette-own]').fill('#0066cc');
    await expect.poll(() => ink(save)).toBe('255,255,255');

    await page.locator('.palette [data-palette-own]').fill('#ffd400');
    await expect.poll(() => ink(save)).toBe('0,0,0');
});

test('[ACMS-UI-0292] the header and the side menu stand on the background of the page in both themes, lines part them from the content', async ({ page }, info) => {
    await page.goto('/admin/users');
    const header = page.locator('.panel-header');

    for (const theme of ['light', 'dark']) {
        await page.evaluate((chosen) => { document.documentElement.dataset.theme = chosen; }, theme);
        const ground = await painted(page.locator('body'), 'backgroundColor');

        expect(await painted(header, 'backgroundColor'), theme).toEqual(ground);
        expect(await painted(header, 'borderBottomColor'), theme).not.toEqual(ground);
        if (info.project.name !== 'phone') {
            expect((await painted(page.locator('.panel-sidebar'), 'backgroundColor'))[3], theme).toBe(0);
            expect(await painted(page.locator('.panel-content'), 'borderLeftColor'), theme).not.toEqual(ground);
        }
    }
});

test('[ACMS-UI-0038][ACMS-US-0002] one press on the sign of the header changes light and dark', async ({ page }) => {
    await page.goto('/admin/users');
    const root = page.locator('html');
    const sign = page.locator('.panel-header .theme-switch button').filter({ visible: true });
    const kept = await root.getAttribute('data-theme');
    const next = await sign.getAttribute('value');

    await expect(sign).toHaveCount(1);
    await sign.click();
    await expect(root).toHaveAttribute('data-theme', next);
    await sign.click();
    await expect(root).toHaveAttribute('data-theme', next === 'dark' ? 'light' : 'dark');

    await page.evaluate((theme) => fetch('/profile/theme', { method: 'POST', body: new URLSearchParams({ theme }) }), kept);
});

test('[ACMS-UI-0298] a row under the pointer stands on an opaque fill of the accent, its text is read with any accent of both themes, the sign of a warning keeps its color', async ({ page }, info) => {
    test.skip(info.project.name === 'phone', 'the pointer belongs to the wide screen');

    await page.goto('/admin/users');
    const row = page.locator('tbody tr.clickable-row').first();
    const cell = row.locator('td:not(.row-pick)').first();
    await cell.evaluate(node => node.insertAdjacentHTML('beforeend', '<span class="muted">note</span><span class="glyph warned">!</span>'));
    const note = cell.locator('.muted').last();
    const sign = cell.locator('.glyph.warned');

    for (const theme of ['light', 'dark']) {
        for (const accent of ['#0066cc', '#16a34a', '#dc2626', '#ffd400']) {
            await page.evaluate(([chosen, color]) => {
                document.documentElement.dataset.theme = chosen;
                document.documentElement.style.setProperty('--brand', color);
            }, [theme, accent]);
            await page.mouse.move(0, 0);
            const rest = await painted(row, 'backgroundColor');
            const warned = await ink(sign);
            await cell.hover();
            const fill = await painted(row, 'backgroundColor');
            const [bright, dim] = [light(fill), light(await painted(note, 'color'))].sort((one, other) => other - one);

            expect(fill, `${theme} ${accent}`).not.toEqual(rest);
            expect(fill[3], `${theme} ${accent}`).toBe(255);
            expect(await ink(sign), `${theme} ${accent}`).toBe(warned);
            expect((bright + 0.05) / (dim + 0.05), `${theme} ${accent}`).toBeGreaterThanOrEqual(4.5);
        }
    }
});
