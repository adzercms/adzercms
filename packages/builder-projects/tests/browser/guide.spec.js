const { readFileSync } = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const { language, card, configured, opened, saved, installed, registered, guest, entered, shot } = require('../../../../tests/browser/guide');
const { blocks, ready, dropped, filled, uploaded, kept } = require('../../../builder/tests/browser/canvas');

const MUG = path.join(__dirname, '../../../shop/tests/browser/mug.jpg');

const sample = {
    en: {
        site: 'Clover Web Studio', project: 'Clay House', title: 'Handmade dishes and pottery classes', text: 'We throw dishes on the wheel and teach our guests to do it.', button: 'Book a class',
        contacts: 'Contacts', address: '1 Main Street, every day 10:00–20:00', name: 'Anna', surname: 'Smith', friend: 'Peter',
    },
    ru: {
        site: 'Веб-студия «Клевер»', project: 'Дом глины', title: 'Посуда ручной работы и мастер-классы', text: 'Лепим посуду на гончарном круге и учим этому гостей мастерской.', button: 'Записаться',
        contacts: 'Контакты', address: 'ул. Ленина, 1, каждый день с 10:00 до 20:00', name: 'Анна', surname: 'Смирнова', friend: 'Пётр',
    },
}[language];
const client = { email: 'anna@example.com', password: 'clay-house-2027' };
const friend = { email: 'peter@example.com', password: 'clay-house-2027' };
const PROJECTS = '/builder/projects';
const TEMPLATES = '/admin/builder/templates';
const SUBMIT = 'form:not([method="dialog"]) button[type="submit"]';

const listed = (page) => page.locator('tr.clickable-row');

const asked = async (page, button) => {
    await button.first().click();
    const dialog = page.locator('#record');
    await expect(dialog.locator('.modal-body')).toBeVisible();

    return dialog;
};

const answered = async (page, dialog) => {
    await dialog.locator(SUBMIT).click();
    await expect(dialog).toBeHidden();
};

const project = async (browser) => {
    const page = await entered(browser, client);
    await page.goto(PROJECTS, { waitUntil: 'networkidle' });
    await listed(page).filter({ hasText: sample.project }).last().click();
    await expect(page.locator('a[download]')).toBeVisible();

    return page;
};

const granted = async (page, access) => {
    const dialog = await asked(page, page.locator('button[hx-get$="/access"]'));
    await dialog.locator(`input[value="${access}"]`).check();
    await answered(page, dialog);
};

test.use({ viewport: { width: 1360, height: 860 } });
test.describe.configure({ mode: 'serial', timeout: 120000 });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0004] the owner installs the projects and opens the sign-up', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'builder-projects');
    const { form } = await configured(page, 'general', { '[account.registration]': '1' });
    await saved(page, form);
    await registered(page, { last_name: sample.surname, first_name: sample.name, ...client });
    await registered(page, { first_name: sample.friend, ...friend });
});

test('[ACMS-US-0078] the client builds a site', async ({ browser }) => {
    const page = await entered(browser, client);
    await page.goto(PROJECTS, { waitUntil: 'networkidle' });
    const naming = await asked(page, page.locator('button[hx-get$="/projects/new"]'));
    await naming.locator('input[name="name"]').fill(sample.project);
    await naming.locator(SUBMIT).click();
    await ready(page);
    await dropped(page, 'hero', { x: 0.5, y: 0.4 });
    await page.locator('#record [data-picture-pick]').click();
    await uploaded(page, MUG);
    await filled(page, { '[title]': sample.title, '[text]': sample.text, '[button]': sample.button, '[link]': '/contacts' });
    await expect(blocks(page)).toHaveCount(1);
    await kept(page);
    await page.locator('[data-exit]').click();

    const add = page.locator('button[hx-get$="/pages/new"]');
    const adding = await asked(page, add);
    await adding.locator('input[name="title"]').fill(sample.contacts);
    await adding.locator('input[name="path"]').fill('/contacts');
    await answered(page, adding);
    await listed(page).filter({ hasText: '/contacts' }).click();
    await ready(page);
    await dropped(page, 'text', { x: 0.5, y: 0.4 });
    await filled(page, { '[title]': sample.contacts, '[text]': sample.address });
    await kept(page);
    await page.locator('[data-exit]').click();
    await expect(listed(page)).toHaveCount(2);
    await shot(page, 'project', [card(page)], [add]);
});

test('[ACMS-US-0078] the client sends the site for approval', async ({ browser }) => {
    const page = await project(browser);
    await granted(page, 'link');
    const dialog = await asked(page, page.locator('button[hx-get$="/version"]'));
    await dialog.locator('input[type="file"]').setInputFiles(MUG);
    await page.locator('#crop button[value="done"]').click();
    await answered(page, dialog);
    await expect(page.locator('[data-version]')).toBeVisible();
});

test('[ACMS-US-0080] the owner approves the site', async ({ page, browser }) => {
    await page.goto(TEMPLATES, { waitUntil: 'networkidle' });
    const menu = page.locator(`a.nav-item[href="${TEMPLATES}"]`);
    await shot(page, 'templates', [menu, card(page)], [menu.locator('.count')]);
    const dialog = await asked(page, listed(page).getByText(sample.project, { exact: true }));
    const publish = dialog.locator('button[value="published"]');
    await shot(page, 'decision', [dialog], [dialog.locator('[data-pages]'), publish]);
    await publish.click();
    await expect(page.locator('.toast-success').first()).toBeVisible();

    const address = await (await project(browser)).locator('[data-show]').getAttribute('href');
    const visitor = await guest(browser);
    await visitor.goto(address, { waitUntil: 'networkidle' });
    const copy = visitor.locator('[data-template-copy]');
    await shot(visitor, 'show', [visitor.locator('header').first(), visitor.locator('.site-main'), copy], [copy.locator('button')]);
});

test('[ACMS-US-0079][ACMS-US-0078] a visitor starts from a template and hands the copy over', async ({ browser }) => {
    const author = await project(browser);
    await granted(author, 'open');

    const visitor = await entered(browser, friend);
    await visitor.goto('/templates', { waitUntil: 'networkidle' });
    await shot(visitor, 'catalog', [visitor.locator('header').first(), visitor.locator('.site-main .site-section-inner').last()]);
    await visitor.locator('[data-template] a').click();
    await visitor.locator('[data-template-copy] button').click();
    await expect(visitor, 'the copy opens in the account').toHaveURL(new RegExp(`${PROJECTS}/\\d+$`));
    await expect(listed(visitor)).toHaveCount(2);

    const dialog = await asked(visitor, visitor.locator('button[hx-get$="/transfer"]'));
    await dialog.locator('input[name="email"]').fill(client.email);
    await answered(visitor, dialog);
    await author.goto(PROJECTS, { waitUntil: 'networkidle' });
    await author.locator('[data-offer] button').click();
    await expect(listed(author), 'the accepted project opens with its pages').toHaveCount(2);
});

test('[ACMS-US-0078][ACMS-US-0071] the owner turns the project into a site', async ({ page, browser }) => {
    const author = await project(browser);
    const [file] = await Promise.all([author.waitForEvent('download'), author.locator('a[download]').click()]);
    const archive = { name: file.suggestedFilename(), mimeType: 'application/zip', buffer: readFileSync(await file.path()) };

    await page.goto('/admin/pages', { waitUntil: 'networkidle' });
    const load = page.locator('button[hx-get*="/admin/pages/upload"]');
    await shot(page, 'upload', [card(page)], [load]);
    const dialog = await asked(page, load);
    await dialog.locator('input[type="file"]').setInputFiles(archive);
    await dialog.locator(SUBMIT).click();
    await expect(listed(page)).toHaveCount(2);
    for (const address of ['/', '/contacts']) {
        await page.goto('/admin/pages', { waitUntil: 'networkidle' });
        await listed(page).filter({ has: page.getByText(address, { exact: true }) }).click();
        const published = page.locator('input[name="published"]');
        await published.check();
        await saved(page, page.locator('form').filter({ has: published }));
    }

    const visitor = await guest(browser);
    await visitor.goto('/');
    await visitor.locator('.site-main a[href="/contacts"]').click();
    await expect(visitor.locator('.site-main')).toContainText(sample.address);
});
