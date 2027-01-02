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

const planted = async (page, markup) => {
    // ACMS-TEST-0223
    await page.goto('/admin');
    await page.route((url) => url.pathname === '/admin', async (route) => {
        const response = await route.fetch();
        const body = await response.text();

        return route.fulfill({ response, body: body.replace(/<main[^>]*>/, (main) => main + markup) });
    });
    await page.goto('/admin');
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

test('[ACMS-TEST-0016][ACMS-UI-0311] an action over records asks in parts and names them', async ({ page }) => {
    const asking = 'data-confirm="Lost for good" data-confirm-title="Removal" data-confirm-act="You remove:" data-confirm-agree="Remove"';
    const row = (name) => `<tr><td><input type="checkbox" data-pick data-name="${name}"></td>
        <td><form method="post" action="/asked"><button data-act="remove" ${asking}>Remove ${name}</button></form></td></tr>`;

    await planted(page, `<div id="asked" data-tools><form class="table-tools" method="post" action="/asked">
        <button data-tool="remove" data-many name="op" value="remove" ${asking}>Remove all</button></form>
        <table><tbody>${['alpha', 'beta', 'gamma'].map(row).join('')}</tbody></table></div>
        <form id="plain" method="post" action="/asked"><button data-confirm="Sure?">Go</button></form>`);

    const dialog = page.locator('#confirm[open]');
    const list = page.locator('#asked');
    const agree = dialog.locator('button[value="yes"]');
    const close = () => dialog.locator('.modal-footer button:not([value="yes"])').click();

    await list.getByRole('button', { name: 'Remove beta' }).click();
    await expect(dialog.locator('h2')).toHaveText('Removal');
    await expect(dialog).toContainText('You remove: beta');
    await expect(dialog).toContainText('Lost for good');
    await expect(agree).toHaveText('Remove');
    await close();

    await list.locator('[data-name="alpha"]').check();
    await list.locator('[data-name="gamma"]').check();
    await list.getByRole('button', { name: 'Remove all' }).click();
    await expect(dialog, 'the bar names the picked rows').toContainText('You remove: alpha, gamma');
    await close();

    await page.locator('#plain button').click();
    await expect(dialog, 'a question of one line keeps nothing of the previous one').not.toContainText('remove', { ignoreCase: true });
    await expect(dialog).toContainText('Sure?');
});

test('[ACMS-TEST-0016][ACMS-UI-0312] a page that lost its script sends nothing that asks', async ({ page }) => {
    const lost = [];
    const sent = [];

    await page.route(/\/theme\/app[^/]*\.js$/, (route) => {
        lost.push(route.request().url());

        return route.abort();
    });
    await page.route((url) => url.pathname.startsWith('/asked/'), (route) => {
        sent.push(new URL(route.request().url()).pathname);

        return route.fulfill({ status: 204 });
    });
    await planted(page, `<div id="asked">
        <form method="post" action="/asked/button"><button data-confirm="Sure?">Go</button></form>
        <form method="post" action="/asked/form" data-confirm="Sure?"><button>Go</button></form>
        <form method="post" action="/asked/option"><select name="plan"><option data-confirm="Sure?">Plan</option></select><button>Go</button></form>
        <form hx-post="/asked/fragment"><button data-confirm="Sure?">Go</button></form>
        <button type="button" hx-post="/asked/element" data-confirm="Sure?">Go</button>
        <form method="post" action="/asked/plain"><button>Go</button></form></div>`);
    expect(lost, 'the script of the frame is cut off').not.toEqual([]);
    await page.evaluate(async () => (await import('htmx.org')).default.process(document.getElementById('asked')));

    for (const button of await page.locator('#asked button').all()) {
        await button.click();
    }

    await expect.poll(() => sent, 'only the form without a question leaves').toEqual(['/asked/plain']);
});

test('[ACMS-TEST-0016][ACMS-TEST-0018][ACMS-UI-0026] a form sent by a fragment asks once and goes once', async ({ page }) => {
    const sent = [];

    await page.route((url) => url.pathname === '/asked', (route) => {
        sent.push(route.request().method());

        return route.fulfill({ body: '' });
    });
    await planted(page, '<form id="asked" hx-post="/asked" hx-swap="none"><button data-confirm="Sure?">Go</button></form>');

    const dialog = page.locator('#confirm[open]');

    await page.locator('#asked button').click();
    await expect(dialog).toContainText('Sure?');
    expect(sent, 'no request leaves without consent').toEqual([]);

    await dialog.locator('button[value="yes"]').click();
    await expect.poll(() => sent).toEqual(['POST']);
    await expect(dialog, 'the question does not come back').toBeHidden();
});
