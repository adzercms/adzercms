const { test, expect } = require('@playwright/test');

test('[ACMS-UI-0085] the file field names the picked file', async ({ page }) => {
    await page.goto('/admin/settings/brand');
    const field = page.locator('.file-field').first();
    await field.locator('input[type="file"]').setInputFiles({ name: 'mark.png', mimeType: 'image/png', buffer: Buffer.from('') });
    await expect(field.locator('.file-names')).toHaveText('mark.png');
});

test('[ACMS-UI-0106] the picked file goes to the server at once and the form carries its key', async ({ page }) => {
    await page.goto('/admin/settings/brand');
    const field = page.locator('.file-field').first();
    await field.locator('input[type="file"]').setInputFiles({ name: 'mark.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64') });
    await expect(field.locator('input[name="_uploads[]"]')).toHaveCount(1);
    await expect(field.locator('.file-progress')).toBeHidden();
    await expect(field.locator('input[type="file"]')).not.toHaveAttribute('name');
});

for (const [outcome, answer] of [['the prepared file is uploaded', 'ready'], ['the refusal is shown at the field', 'refused']]) {
    test(`[ACMS-UI-0218] a module prepares the picked file before the upload: ${outcome}`, async ({ page }) => {
        await page.goto('/admin/settings/brand');
        await page.evaluate((result) => document.addEventListener('file:prepare', (event) => {
            event.detail.task = ([file]) => new Promise((resolve, reject) => {
                window.finish = () => (result === 'ready' ? resolve([new File([file], 'prepared.png', { type: 'image/png' })]) : reject(new Error('no way')));
            });
        }), answer);
        const field = page.locator('.file-field').first();
        const input = field.locator('input[type="file"]');
        await input.setInputFiles({ name: 'mark.png', mimeType: 'image/png', buffer: Buffer.from('mark') });
        await expect(field.locator('.file-names')).toHaveText('mark.png');
        await expect(field.locator('.file-progress')).toBeVisible();
        await expect(field.locator('input[name="_uploads[]"]')).toHaveCount(0);

        await page.evaluate(() => window.finish());
        await expect(field.locator('.file-progress')).toBeHidden();
        await expect(field.locator('.file-names')).toHaveText(answer === 'ready' ? 'prepared.png' : 'mark.png');
        await expect(field.locator('input[name="_uploads[]"]')).toHaveCount(answer === 'ready' ? 1 : 0);
        expect(await input.evaluate((element) => element.validationMessage)).toBe(answer === 'ready' ? '' : 'no way');
    });
}

const picture = async (page, width, height) => Buffer.from((await page.evaluate(([w, h]) => {
    const canvas = Object.assign(document.createElement('canvas'), { width: w, height: h });
    const context = canvas.getContext('2d');
    context.fillStyle = '#c84';
    context.fillRect(0, 0, w, h);

    return canvas.toDataURL('image/png');
}, [width, height])).split(',')[1], 'base64');

for (const [answer, narrowed, width] of [['done', true, 200], ['keep', true, 400], ['done', false, 400]]) {
    test(`[ACMS-UI-0195] a picked photo opens the crop window: ${answer}${narrowed ? ' after narrowing the frame' : ''} uploads ${width} pixels wide`, async ({ page }) => {
        await page.goto('/profile');
        const sent = new Promise((resolve) => page.route('**/upload', (route) => {
            const body = route.request().postDataBuffer();
            const at = body.indexOf(Buffer.from([0x89, 0x50, 0x4e, 0x47]));
            resolve([body.readUInt32BE(at + 16), body.readUInt32BE(at + 20)]);
            return route.fulfill({ status: 422 });
        }));
        await page.locator('.file-field[data-crop] input[type="file"]').setInputFiles({ name: 'photo.png', mimeType: 'image/png', buffer: await picture(page, 400, 200) });
        const dialog = page.locator('#crop');
        await expect(dialog).toBeVisible();
        await expect.poll(() => dialog.locator('cropper-selection').evaluate(({ width, height }) => width > 0 && Math.abs(width - 2 * height) <= 2), { message: 'the frame covers the photo' }).toBe(true);
        if (narrowed) {
            const handle = await dialog.locator('cropper-handle[action="e-resize"]').boundingBox();
            const frame = await dialog.locator('cropper-selection').boundingBox();
            await page.mouse.move(handle.x + handle.width / 2, handle.y + handle.height / 2);
            await page.mouse.down();
            await page.mouse.move(handle.x + handle.width / 2 - frame.width / 2, handle.y + handle.height / 2, { steps: 10 });
            await page.mouse.up();
        }
        await dialog.locator(answer === 'done' ? 'button[value="done"]' : '.modal-footer button.secondary').click();
        const [wide, high] = await sent;
        expect(Math.abs(wide - width), 'the uploaded width').toBeLessThanOrEqual(2);
        expect(Math.abs(high - 200), 'the uploaded height').toBeLessThanOrEqual(2);
    });
}
