const { test, expect } = require('@playwright/test');
const { faults } = require('../faults');

test.use({ storageState: { cookies: [], origins: [] } });

test('[ACMS-CORE-1202][ACMS-UI-0140][ACMS-US-0040] the captcha of the lead window draws on each opening', async ({ page }) => {
    const caught = faults(page);
    await page.goto('/');
    const opener = page.locator('[data-lead], a[href$="#lead"]').filter({ visible: true }).first();
    test.skip(await opener.count() === 0, 'the page has no lead window');
    const window = page.locator('#lead');

    for (const opening of [1, 2]) {
        await opener.click();
        await expect(window.locator('input[name="phone"]'), `the window opens at the opening ${opening}`).toBeVisible();
        const widget = window.locator('[data-captcha]');
        test.skip(await widget.count() === 0, 'the instance has no captcha');
        await expect(widget.locator('iframe').filter({ visible: true }).first(), `the captcha draws at the opening ${opening}`).toBeVisible();
        await window.locator('.modal-close').click();
    }
    expect(caught, 'the captcha runs without script errors').toEqual([]);
});

test('[ACMS-LEAD-0023][ACMS-LEAD-0022][ACMS-US-0040] a form of a page takes its session part on the first touch or on the sending, the outcome comes at its place', async ({ page }) => {
    const caught = faults(page);
    await page.goto('/');
    const holder = page.locator('[data-lead-form]').first();
    test.skip(await holder.count() === 0, 'the page has no form of a request');
    const [phone, guard, send] = ['input[name="phone"]', '[data-lead-guard]', 'button[type="submit"]'].map((part) => holder.locator(part));
    const sent = [];
    const answer = (given) => page.route((url) => url.pathname.endsWith('/lead'), (route) => {
        if (route.request().method() !== 'POST') {
            return route.fallback();
        }
        sent.push(route.request().postData());
        return route.fulfill({ contentType: 'text/html', ...given });
    });
    await answer({ body: '<h2>window</h2><div data-lead-body data-taken>taken</div>' });

    await expect(guard, 'an untouched page asks nothing of the session').toBeEmpty();
    await phone.fill('9990000002');
    await expect(guard.locator('input[name="_token"]')).toHaveCount(1);
    await expect(phone, 'the session part leaves the input').toHaveValue('9990000002');
    await expect(phone).toBeFocused();
    expect(caught, 'the form runs without script errors').toEqual([]);

    await answer({ status: 500 });
    await send.click();
    await expect(holder.locator('[data-failed]')).toBeVisible();
    await expect(phone).toHaveValue('9990000002');

    await page.reload();
    await answer({ body: '<h2>window</h2><div data-lead-body data-taken>taken</div>' });
    await holder.locator('form').evaluate((form) => form.requestSubmit());
    await expect(holder, 'the answer of the window leaves its header out').toHaveText('taken');
    expect(sent.at(-1), 'a sending without a touch waits for the session part').toContain('_token');
    await expect(page.locator('dialog#lead')).toBeHidden();
});

test('[ACMS-LEAD-0022][ACMS-US-0040] a failed send names the reason in the window and keeps the input', async ({ page }) => {
    await page.goto('/');
    const opener = page.locator('[data-lead], a[href$="#lead"]').filter({ visible: true }).first();
    test.skip(await opener.count() === 0, 'the page has no lead window');
    const window = page.locator('#lead');
    await opener.click();
    await window.locator('input[name="phone"]').fill('9990000002');

    await page.route(url => url.pathname.endsWith('/lead'), route => route.fulfill({ status: 500 }));
    await window.locator('button[type="submit"]').click();

    await expect(window.locator('[data-failed]')).toBeVisible();
    await expect(window.locator('input[name="phone"]')).toHaveValue('9990000002');
});
