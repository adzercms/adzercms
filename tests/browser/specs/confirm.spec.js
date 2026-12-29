const { test, expect } = require('@playwright/test');
const { WALK, crawl } = require('../crawl');

const ASKING = 'form[data-confirm] button[type="submit"], button[type="submit"][data-confirm]';
const CHOOSING = 'form:has(option[data-confirm]:not(:checked))';

const met = async (page, locator) => {
    await crawl(page, '/admin', [], { ...WALK, visit: async () => await locator.count() > 0 });

    return await locator.count() > 0;
};

const refused = async (page, action, question, submit) => {
    const sent = [];

    await page.route((url) => url.pathname === action, (route) => {
        if (route.request().method() !== 'POST') {
            return route.continue();
        }
        sent.push(route.request().url());

        return route.abort();
    });

    const card = page.url();

    await submit();

    const dialog = page.locator('#confirm[open]');
    await expect(dialog, 'the question comes by the frame dialog').toBeVisible();
    await expect(dialog).toContainText(question);

    await dialog.locator('.modal-footer button:not([value="yes"])').click();
    await expect(dialog).toBeHidden();
    await expect(page, 'the refusal leaves the page untouched').toHaveURL(card);
    expect(sent, 'no request leaves without consent').toEqual([]);
};

test('[ACMS-TEST-0016][ACMS-TEST-0018][ACMS-UI-0026] an irreversible action waits for consent in the dialog', async ({ page }) => {
    test.setTimeout(900000);

    const asking = page.locator(ASKING).filter({ visible: true }).first();
    expect(await met(page, asking), 'the admin walk meets no irreversible action').toBe(true);

    const { action, question } = await asking.evaluate((button) => ({
        action: new URL(button.form.action).pathname,
        question: button.dataset.confirm ?? button.form.dataset.confirm,
    }));

    await refused(page, action, question, () => asking.click());
});

test('[ACMS-TEST-0016][ACMS-TEST-0018][ACMS-UI-0026] a list asks the question of its chosen option', async ({ page }) => {
    test.setTimeout(900000);

    const choosing = page.locator(CHOOSING).filter({ visible: true }).first();
    test.skip(!await met(page, choosing), 'the instance has no service with a choice of tariffs');

    const option = choosing.locator('option[data-confirm]:not(:checked)').first();
    const { action, value, question, at } = await option.evaluate((chosen) => ({
        action: new URL(chosen.form.action).pathname,
        value: chosen.value,
        question: chosen.dataset.confirm,
        at: [...document.forms].indexOf(chosen.form),
    }));
    const form = page.locator('form').nth(at);

    await refused(page, action, question, async () => {
        const list = form.locator('select:has(option[data-confirm])');
        await list.selectOption(value);
        if (await list.evaluate((field) => !field.matches('[data-submit]'))) {
            await form.locator('button[type="submit"]').click();
        }
    });
});

test('[ACMS-TEST-0016][ACMS-TEST-0018][ACMS-UI-0026] a form sent by a fragment asks once and goes once', async ({ page }) => {
    const sent = [];

    await page.route((url) => url.pathname === '/asked', (route) => {
        sent.push(route.request().method());

        return route.fulfill({ body: '' });
    });
    await page.route((url) => url.pathname === '/admin', async (route) => {
        const response = await route.fetch();
        const body = await response.text();

        return route.fulfill({
            response,
            body: body.replace('</main>', '<form id="asked" hx-post="/asked" hx-swap="none"><button data-confirm="Sure?">Go</button></form></main>'),
        });
    });
    await page.goto('/admin');

    const dialog = page.locator('#confirm[open]');

    await page.locator('#asked button').click();
    await expect(dialog).toContainText('Sure?');
    expect(sent, 'no request leaves without consent').toEqual([]);

    await dialog.locator('button[value="yes"]').click();
    await expect.poll(() => sent).toEqual(['POST']);
    await expect(dialog, 'the question does not come back').toBeHidden();
});
