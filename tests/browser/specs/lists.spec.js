const { test, expect } = require('@playwright/test');
const { walk } = require('../crawl');

const SEARCH = 'a';

const variants = ({ today, search }) => {
    const local = (url) => url.pathname + url.search;
    const flipped = (href) => {
        const url = new URL(href, location.origin);
        for (const [key, value] of [...url.searchParams]) {
            if (/(^|_)order$/.test(key)) {
                url.searchParams.set(key, value === 'asc' ? 'desc' : 'asc');
            }
        }

        return local(url);
    };
    const values = (field) => {
        if (field.type === 'search') {
            return [search];
        }
        if (field.type === 'date') {
            return [today];
        }

        return [...field.options].map((option) => option.value).filter(Boolean);
    };
    const sorts = [...document.querySelectorAll('th.sortable-header a[href^="/"]')]
        .map((link) => link.getAttribute('href'))
        .flatMap((href) => [href, flipped(href)]);
    const filters = [...document.querySelectorAll(':is(form.table-filters [name], .card-search)[hx-get^="/"]')]
        .flatMap((field) => values(field).map((value) => {
            const url = new URL(field.getAttribute('hx-get'), location.origin);
            url.searchParams.set(field.name, value);

            return local(url);
        }));

    return [...sorts, ...filters];
};

test('[ACMS-TEST-0113][ACMS-FLOW-0001] every column of a list sorts both ways and every filter value narrows it', async ({ page, isMobile }) => {
    test.skip(isMobile, 'one window width walks the lists');
    test.setTimeout(1800000);

    const faults = [];
    const asked = new Set();
    const probe = { today: new Date().toISOString().slice(0, 10), search: SEARCH };

    await walk(page, faults, async (page, path) => {
        for (const href of await page.evaluate(variants, probe)) {
            if (asked.has(href)) {
                continue;
            }
            asked.add(href);
            const status = (await page.request.get(href)).status();

            if (status >= 400) {
                faults.push(`${path}: ${href} — status ${status}`);
            }
        }

        return false;
    });

    expect.soft(asked.size, 'the walk meets no list').toBeGreaterThan(0);
    expect(faults, 'list defects').toEqual([]);
});

test('[ACMS-UI-0242][ACMS-CORE-1241][ACMS-FLOW-0001] the way back to a sorted list brings its page whole', async ({ page }) => {
    const sort = page.locator('th.sortable-header a[hx-get]').first();
    const frame = page.locator('.panel-sidebar');
    await page.goto('/admin/users');
    await sort.click();
    await expect(page).toHaveURL(/[?&]order=/);
    const sorted = page.url();
    const next = await sort.getAttribute('href');

    await page.locator('tbody tr[data-href] td').first().click();
    await page.waitForURL(/\/admin\/users\/\d+/);
    await page.goBack();
    await expect(page).toHaveURL(sorted);
    await expect(sort).toHaveAttribute('href', next);
    await expect(frame, 'the browser takes the page from its cache').toBeAttached();

    await sort.click();
    await expect(sort).not.toHaveAttribute('href', next);
    await page.evaluate(() => sessionStorage.removeItem('htmx-history-cache'));
    await page.goBack();
    await expect(sort).toHaveAttribute('href', next);
    await expect(frame, 'the library asks for the page it has not kept').toBeAttached();
});

test('[ACMS-UI-0306][ACMS-UI-0019] the note of a record takes one line and is told whole only when cut', async ({ page, isMobile }) => {
    await page.goto('/admin/users');
    const note = (text) => `<span class="line muted"><span class="line-text">${text}</span></span>`;
    await page.locator('.panel-content').evaluate((content, [long, short]) => {
        content.insertAdjacentHTML('afterbegin', `<table id="noted"><tbody><tr><td><strong>d000077</strong>${long}</td><td><strong>d000078</strong>${short}</td></tr></tbody></table>`);
    }, [note('the router of the far house on the hill, its second floor'), note('home')]);

    const [long, short] = await page.locator('#noted .line').all();
    expect((await long.boundingBox()).height, 'a long note takes the height of a short one').toBe((await short.boundingBox()).height);
    await expect(page.locator('#noted .tip-text')).toHaveCount(0);

    if (!isMobile) {
        await short.hover();
        await expect(short.locator('.tip-text')).toHaveCount(0);
        await long.hover();
        await expect(long.locator('.tip-text')).toBeVisible();
        await expect(long.locator('.tip-text')).toHaveText('the router of the far house on the hill, its second floor');
    }
});

test('[ACMS-UI-0118][ACMS-FLOW-0001] the text typed while the list reloads stays and narrows it', async ({ page }) => {
    await page.goto('/admin/users');
    const search = page.locator('form.table-filters input[type="search"]');
    let release;
    const held = new Promise((resolve) => { release = resolve; });
    await page.route('**/admin/users?*', async (route) => {
        await held;
        await route.continue();
    }, { times: 1 });

    await page.locator('form.table-filters select').first().selectOption({ index: 1 });
    await search.fill(SEARCH);
    release();

    await expect(page).toHaveURL(new RegExp(`[?&]q=${SEARCH}(&|$)`));
    await expect(search).toHaveValue(SEARCH);
});
