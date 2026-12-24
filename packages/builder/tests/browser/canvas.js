const { expect } = require('@playwright/test');

const canvas = (page) => page.frameLocator('iframe.gjs-frame');
const blocks = (page) => canvas(page).locator('[data-gjs-type="ready-block"]');
const DRAWN = { text: '.prose', button: 'a', picture: 'img' };
const element = (page, kind) => canvas(page).locator(`.site-free-body > ${DRAWN[kind]}[data-element]`);
const tool = (page, action) => page.locator(`.gjs-toolbar-item[data-action="${action}"]`);
const tile = (page, type) => page.locator(`[data-palette] [data-type="${type}"]`);
const piece = (page, kind) => page.locator(`[data-palette] [data-element-kind="${kind}"]`);
const trait = (page, name) => page.locator(`[data-traits-panel] .gjs-trt-trait__wrp-${name}`);
const property = (page, name) => page.locator(`[data-style-panel] .gjs-sm-property__${name}`).first();
const settings = (page, name) => page.locator(`[data-settings] label:has([name="${name}"])`);

const ready = async (page) => {
    await expect(tile(page, 'text')).toBeVisible();
    await expect(canvas(page).locator('header').first()).toBeVisible();
};

const edited = async (page) => {
    await page.locator('.card-actions a[href$="/builder"]').click();
    await ready(page);
};

const chosen = (page, at) => blocks(page).nth(at).click({ position: { x: 5, y: 5 } });

const held = async (page, taken, within, { x, y }) => {
    await taken.hover();
    await page.mouse.down();
    const place = await within.boundingBox();
    await page.mouse.move(place.x + x * place.width, place.y + y * place.height, { steps: 10 });
    await page.mouse.move(place.x + x * place.width, place.y + y * place.height + 1);
    await expect.poll(() => page.locator('.gjs-placeholder').evaluateAll((nodes) => nodes.some((node) => node.style.display === 'block')), 'the canvas shows the place before the release').toBe(true);
};

const dropped = async (page, type, at) => {
    await held(page, tile(page, type), page.locator('[data-canvas]'), at);
    await page.mouse.up();
};

const placed = async (page, kind, at) => {
    await held(page, piece(page, kind), blocks(page).last(), at);
    await page.mouse.up();
    await expect(element(page, kind).last()).toBeVisible();
};

const filled = async (page, values, seen = async () => {}) => {
    const dialog = page.locator('#record');
    for (const [name, value] of Object.entries(values)) {
        await dialog.locator(`[name="value${name}"]`).fill(value);
    }
    await seen(dialog);
    await dialog.locator('form > button[type="submit"]').click();
    await expect(dialog).toBeHidden();
};

const uploaded = async (page, file) => {
    const panel = page.locator('[data-pictures-panel]');
    await panel.locator('input[type="file"]').setInputFiles(file);
    await panel.locator('.gjs-am-asset').first().click();
    await expect(panel).toBeHidden();
};

const kept = async (page, values = {}, seen = async () => {}) => {
    const entered = Object.entries(values);
    if (entered.length > 0) {
        await page.locator('[data-settings-open]').click();
    }
    for (const [name, value] of entered) {
        const field = settings(page, name).locator(`[name="${name}"]`);
        await (value === true ? field.check() : field.fill(value));
    }
    await seen();
    const address = await page.locator('[data-builder]').getAttribute('data-save');
    const answer = page.waitForResponse((response) => new URL(response.url()).pathname === address && response.request().method() === 'POST');
    const reopened = entered.length > 0 ? page.waitForEvent('load') : null;
    await page.locator('[data-save-document]').click();
    expect((await answer).ok(), 'the page is saved').toBe(true);
    await reopened;
    await ready(page);
};

module.exports = { canvas, blocks, element, tool, tile, trait, property, settings, ready, edited, chosen, dropped, placed, filled, uploaded, kept };
