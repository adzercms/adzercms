const { test, expect } = require('@playwright/test');
const { faults } = require('../faults');

test.use({ storageState: { cookies: [], origins: [] } });

let caught = [];

const opened = async (page) => {
    caught = faults(page);
    await page.goto('/');
    const gallery = page.locator('[data-gallery]:has([data-dot])').first();
    test.skip(await gallery.count() === 0, 'the home page has no gallery');
    await gallery.scrollIntoViewIfNeeded();

    return gallery;
};

const stands = (gallery, at) => expect.poll(() => gallery.locator('[data-strip]').evaluate((strip) => strip.scrollLeft / strip.clientWidth), `the picture ${at + 1} stands in the gallery`).toBeCloseTo(at, 1);

test.afterEach(() => {
    expect(caught, 'the page runs without script errors').toEqual([]);
});

test('[ACMS-BLD-0066][ACMS-BLD-0067][ACMS-US-0070] a visitor leafs a gallery by the arrows, the dots and a swipe, the last picture is followed by the first', async ({ page }) => {
    const gallery = await opened(page);
    const dots = gallery.locator('[data-dot]');
    const last = await dots.count() - 1;

    await gallery.locator('[data-step="1"]').click();
    await stands(gallery, 1);
    await expect(dots.nth(1)).toHaveAttribute('aria-current', 'true');
    await gallery.locator('[data-step="-1"]').click();
    await stands(gallery, 0);
    await gallery.locator('[data-step="-1"]').click();
    await stands(gallery, last);
    await gallery.locator('[data-step="1"]').click();
    await stands(gallery, 0);
    await dots.nth(last).click();
    await stands(gallery, last);
    await gallery.locator('[data-strip]').evaluate((strip) => strip.scrollTo({ left: 0, behavior: 'instant' }));
    await expect(dots.first(), 'the dots follow the scrolling of the visitor').toHaveAttribute('aria-current', 'true');
    await expect(dots.nth(last)).toHaveAttribute('aria-current', 'false');
    expect(await page.evaluate(() => document.scrollingElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(0);
});

test('[ACMS-UI-0180][ACMS-UI-0215][ACMS-US-0070] an enlarged picture of a gallery is leafed over the page and takes its full size at the clicked point', async ({ page }) => {
    const gallery = await opened(page);
    const pictures = gallery.locator('a[data-zoom]');
    test.skip(await pictures.count() < 2, 'the gallery enlarges no pictures');
    const last = await pictures.count() - 1;

    await gallery.locator('[data-step="1"]').click();
    await stands(gallery, 1);
    await pictures.nth(1).click();
    const zoom = page.locator('dialog.zoom');
    await stands(zoom, 1);
    await page.keyboard.press('ArrowLeft');
    await stands(zoom, 0);
    await zoom.locator('[data-step="-1"]').click();
    await stands(zoom, last);

    const picture = zoom.locator('img').nth(last);
    const [width, natural] = await picture.evaluate(async (img) => {
        await img.decode();
        return [img.clientWidth, img.naturalWidth];
    });
    await picture.click();
    await expect.poll(() => picture.evaluate((img) => img.clientWidth)).toBe(natural);
    await picture.click();
    await expect.poll(() => picture.evaluate((img) => img.clientWidth)).toBe(width);

    await page.keyboard.press('Escape');
    await expect(zoom).toHaveCount(0);
});

test('[ACMS-BLD-0067][ACMS-US-0070] a gallery leafs itself until the visitor clicks in it, less motion keeps it still', async ({ page }) => {
    const gallery = await opened(page);
    const interval = Number(await gallery.getAttribute('data-interval')) * 1000;
    test.skip(!interval, 'the gallery has no autoplay');

    await page.mouse.move(0, 0);
    await expect(gallery.locator('[data-dot]').nth(1)).toHaveAttribute('aria-current', 'true', { timeout: interval * 2 });
    await gallery.locator('[data-dot]').first().click();
    await stands(gallery, 0);
    await page.mouse.move(0, 0);
    await page.evaluate(() => document.activeElement.blur());
    await page.waitForTimeout(interval * 1.5);
    await stands(gallery, 0);

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.reload();
    await gallery.scrollIntoViewIfNeeded();
    await page.waitForTimeout(interval * 1.5);
    await stands(gallery, 0);
});

test('[ACMS-BLD-0068][ACMS-UI-0049][ACMS-UI-0286][ACMS-US-0070] a hint shows by its icon inside the screen, under the pointer, by a tap and by the keyboard, Escape hides it', async ({ page, isMobile }) => {
    caught = faults(page);
    await page.goto('/');
    const hint = page.locator('.site-free-hint').first();
    test.skip(await hint.count() === 0, 'the home page has no hint');
    const tip = hint.locator('.tip-text');
    await hint.scrollIntoViewIfNeeded();
    await expect(tip).toBeHidden();

    await (isMobile ? hint.tap() : hint.hover());
    await expect(tip).toBeVisible();
    const [box, spot] = [await tip.boundingBox(), await hint.boundingBox()];
    const { width } = page.viewportSize();
    expect(box.x, 'the hint keeps inside the screen').toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(width);
    expect(box.x >= spot.x + spot.width || box.y + box.height <= spot.y || box.y >= spot.y + spot.height, 'the hint leaves its icon open').toBe(true);
    await page.keyboard.press('Escape');
    await expect(tip).toBeHidden();

    await hint.evaluate((node) => node.blur());
    await page.keyboard.press('Tab');
    await hint.focus();
    await expect(tip, 'the keyboard shows the hint').toBeVisible();
});
