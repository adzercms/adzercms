const { test, expect } = require('@playwright/test');

const TEXTS = '/admin/references';
const ASKING = `${TEXTS}/asking`;
const LISTED = new RegExp(`${TEXTS}$`);

let start = '';

const depth = (page) => page.evaluate(() => history.state?.adzercmsDialog ?? 0);
const settled = (page, level) => expect.poll(() => depth(page), 'history depth follows the open dialogs').toBe(level);
const record = (page) => page.locator('#record');
const question = (page) => page.locator('#confirm');

const open = async (page) => {
    await page.locator('tr[data-record]').first().click();
    await expect(record(page)).toBeVisible();
    await settled(page, 1);
};

const ask = async (page) => {
    await record(page).evaluate((dialog, action) => dialog.querySelector('.modal-body').insertAdjacentHTML(
        'beforeend',
        `<form method="post" action="${action}" data-confirm="?" id="asking"><button type="submit">?</button></form>`,
    ), ASKING);
    await page.click('#asking button');
    await expect(question(page)).toBeVisible();
};

const leaves = async (page) => {
    await page.goBack();
    await expect(page, 'the next step back leaves the page').toHaveURL(start);
};

test.beforeEach(async ({ page }) => {
    await page.goto('/admin');
    start = page.url();
    await page.goto(TEXTS);
});

test('[ACMS-UI-0076][ACMS-UI-0130] going back closes the dialogs above its entry and stays on the page', async ({ page }) => {
    await page.evaluate(() => history.replaceState({ htmx: true }, ''));
    await open(page);
    await ask(page);
    await settled(page, 2);
    const sent = [];
    page.on('request', (request) => sent.push(request.url()));

    await page.goBack();
    await expect(question(page)).toBeHidden();
    await expect(record(page)).toBeVisible();
    await settled(page, 1);

    await page.goBack();
    await expect(record(page)).toBeHidden();
    await expect(page).toHaveURL(LISTED);
    await settled(page, 0);
    expect(sent, 'the htmx history restore does not see the step').toEqual([]);

    await leaves(page);
});

test('[ACMS-UI-0300] the page under a dialog keeps its scrollbar, its place and its scroll', async ({ page }) => {
    await page.evaluate(() => {
        document.body.style.minHeight = '300vh';
        scrollTo({ top: 40, behavior: 'instant' });
    });
    const place = () => page.evaluate(() => ({
        bar: getComputedStyle(document.documentElement).overflowY,
        logo: document.querySelector('.header-logo').getBoundingClientRect().left,
        top: scrollY,
    }));
    const before = await place();
    expect([before.bar, before.top], 'the page has a scrollbar and a scroll').toEqual(['scroll', 40]);

    await open(page);
    expect(await place(), 'an open dialog does not move the page').toEqual(before);

    await page.mouse.move(2, page.viewportSize().height - 2);
    await page.mouse.wheel(0, 400);
    for (const key of ['PageDown', 'End', 'Space']) {
        await record(page).evaluate((dialog) => dialog.focus());
        await page.keyboard.press(key);
    }
    await page.waitForTimeout(400);
    expect(await place(), 'the wheel over the backdrop and the keys of the dialog do not scroll the page').toEqual(before);
});

test('[ACMS-UI-0227] a dialog whose first field is below its edge opens from the top', async ({ page }) => {
    const { pathname } = new URL(await page.locator('tr[data-record]').first().getAttribute('data-record'), page.url());
    await page.route((url) => url.pathname === pathname, async (route) => {
        const response = await route.fetch();
        await route.fulfill({ response, body: (await response.text()).replace(/<(div|form) class="modal-body"[^>]*>/, (body) => body + '<p>?</p>'.repeat(100)) });
    });
    await open(page);

    await expect(record(page)).toBeFocused();
    expect(await record(page).locator('.modal-body').evaluate((body) => [body.scrollTop, body.scrollHeight > body.clientHeight])).toEqual([0, true]);
});

test('[ACMS-UI-0131] a dialog closed otherwise takes its entry back', async ({ page }) => {
    await open(page);

    await record(page).locator('.modal-close').click();
    await expect(record(page)).toBeHidden();
    await settled(page, 0);

    await leaves(page);
});

test('[ACMS-UI-0132] consent keeps its submission, the page back on the dialog entry returns to the bare one', async ({ page }) => {
    const list = new URL(TEXTS, page.url()).href;
    await page.route((url) => url.pathname === ASKING, async (route) => route.fulfill({
        response: await route.fetch({ url: list, method: 'GET' }),
    }));
    await open(page);
    await ask(page);

    await question(page).locator('button[value="yes"]').click();
    await page.waitForURL(`**${ASKING}`);

    await page.goBack();
    await expect(page).toHaveURL(LISTED);
    await settled(page, 0);

    await leaves(page);
});

test('[ACMS-UI-0197][ACMS-UI-0282] the address of a record opens the dialog of its answer and becomes the address of the list', async ({ page }) => {
    const dialog = await page.locator('tr[data-record]').first().getAttribute('data-record');
    const content = await (await page.request.get(dialog, { headers: { 'HX-Request': 'true' } })).text();
    await page.route((url) => url.pathname === TEXTS && url.searchParams.has('record'), async (route) => {
        const response = await route.fetch();
        const body = (await response.text()).replace(/(<dialog[^>]* id="record"[^>]*)><\/dialog>/, (_, tag) => `${tag} data-open>${content}</dialog>`);
        await route.fulfill({ response, body });
    });
    const asked = [];
    page.on('request', (request) => request.headers()['hx-request'] && asked.push(request.url()));

    await page.goto(`${TEXTS}?record=1`);
    await expect(record(page)).toBeVisible();
    await page.waitForLoadState('networkidle');
    expect(asked, 'the page asks for no dialog of its own').toEqual([]);
    await expect(page).toHaveURL(LISTED);
    await settled(page, 1);

    await record(page).locator('.modal-close').click();
    await expect(record(page)).toBeHidden();
    await expect(page).toHaveURL(LISTED);
    await settled(page, 0);
});

test('[ACMS-UI-0133] leaving from a dialog goes from the bare entry', async ({ page }) => {
    await page.route((url) => url.pathname.startsWith(`${TEXTS}/`), (route) => (route.request().method() === 'POST'
        ? route.fulfill({ status: 204, headers: { 'HX-Redirect': TEXTS } })
        : route.continue()));
    await open(page);

    const loaded = page.waitForEvent('load');
    await record(page).locator('button[type="submit"]:not([name])').click();
    await loaded;
    await expect(record(page)).toBeHidden();
    await expect(page).toHaveURL(LISTED);

    await leaves(page);
});
