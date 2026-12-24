const { test, expect } = require('@playwright/test');
const { language, card, configured, opened, saved, installed, guest, shot } = require('../../../../tests/browser/guide');

const sample = {
    en: {
        site: 'Clay House', departments: 'Orders, Classes', department: 'Classes', name: 'Anna', surname: 'Smith',
        subject: 'Can I reschedule the class?', body: 'I am ill, Friday does not suit me. Can I come next week?', answer: 'Yes, there are free seats on Tuesday at 19:00.',
        category: 'Classes', article: 'How to reschedule a class', about: 'Until when a class can be moved to another day', text: 'Write to support at least a day before the class.\n\n1. Name the day that suits you.\n2. Wait for the answer: we will confirm the seat.',
    },
    ru: {
        site: 'Дом глины', departments: 'Заказы, Мастер-классы', department: 'Мастер-классы', name: 'Анна', surname: 'Смирнова',
        subject: 'Можно перенести мастер-класс?', body: 'Заболела, в пятницу не смогу. Можно прийти на следующей неделе?', answer: 'Да, во вторник в 19:00 есть места.',
        category: 'Мастер-классы', article: 'Как перенести мастер-класс', about: 'До какого времени можно перенести занятие', text: 'Напишите в поддержку не позже чем за день до занятия.\n\n1. Назовите день, который вам подходит.\n2. Дождитесь ответа: мы подтвердим место.',
    },
}[language];
const client = { email: 'anna@example.com', password: 'clay-house-2027' };
const TICKET = '/support/1';

const record = async (page, path) => {
    await page.goto(path, { waitUntil: 'networkidle' });
    await page.locator('main button[hx-get$="/new"]').first().click();
    const dialog = page.locator('#record');
    await expect(dialog.locator('form[hx-post]')).toBeVisible();

    return dialog;
};

const titled = async (page, path, title, slug) => {
    const dialog = await record(page, path);
    const opened = page.url();
    await dialog.locator('input[name="title"]').fill(title);
    await dialog.locator('input[name="slug"]').fill(slug);
    await dialog.locator('button[type="submit"]').click();
    await expect(page).not.toHaveURL(opened);
};

const typed = async (page, scope, text) => {
    await scope.locator('[data-editor] .tiptap').click();
    await page.keyboard.type(text);
};

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0004] the owner installs the support and names the departments', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'support');
    const { form, field } = await configured(page, 'modules/support', { '[support.departments]': sample.departments });
    await shot(page, 'departments', [form], [field('[support.departments]')]);
    await saved(page, form);
});

test('[ACMS-US-0076] the owner writes an article', async ({ page, browser }) => {
    await titled(page, '/admin/help', sample.category, 'classes');
    await titled(page, page.url(), sample.article, 'reschedule');
    const field = (name) => page.locator(`main [name="${name}"]`);
    await field('description').fill(sample.about);
    await field('body').fill(sample.text);
    await field('published').check();
    await shot(page, 'article', [card(page)], [field('body'), field('published')]);
    await saved(page, page.locator('form:has(textarea[name="body"])'));

    const visitor = await guest(browser);
    await visitor.goto('/help', { waitUntil: 'networkidle' });
    await shot(visitor, 'contents', [visitor.locator('header').first(), visitor.locator('#help-contents')]);
});

test('[ACMS-US-0008] the client writes to the support', async ({ page, browser }) => {
    const dialog = await record(page, '/admin/users');
    await dialog.locator('input[name="last_name"]').fill(sample.surname);
    await dialog.locator('input[name="first_name"]').fill(sample.name);
    await dialog.locator('input[name="email"]').fill(client.email);
    await dialog.locator('input[name="password"]').fill(client.password);
    await dialog.locator('form[hx-post] button[type="submit"]').click();
    await expect(page.locator('.toast-success').first()).toBeVisible();

    const writer = await guest(browser);
    await writer.goto('/login');
    await writer.locator('input[name="_username"]').fill(client.email);
    await writer.locator('input[name="_password"]').fill(client.password);
    await writer.locator('form:has(input[name="_password"]) button[type="submit"]').click();
    await expect(writer).not.toHaveURL(/\/login/);

    await writer.goto('/support/new', { waitUntil: 'networkidle' });
    const form = writer.locator('form[enctype="multipart/form-data"]');
    await form.locator('select[name="department"]').selectOption(sample.department);
    await form.locator('input[name="subject"]').fill(sample.subject);
    await typed(writer, form, sample.body);
    await shot(writer, 'new-ticket', [card(writer)]);
    await form.locator('button[type="submit"]').last().click();
    await expect(writer).toHaveURL(new RegExp(`${TICKET}$`));

    await page.goto('/support', { waitUntil: 'networkidle' });
    const menu = page.locator('a.nav-item[href="/support"]').first();
    await shot(page, 'tickets', [menu, card(page)], [menu.locator('.badge')]);
});

test('[ACMS-US-0008] the owner answers with an article', async ({ page }) => {
    await page.goto(TICKET, { waitUntil: 'networkidle' });
    const reply = page.locator('form.chat-reply');
    await typed(page, reply, sample.answer);
    await page.keyboard.press('Enter');
    const article = page.locator('[data-help-insert]').first();
    await article.click();
    const answer = reply.locator('[data-editor] .tiptap');
    await expect(answer).toContainText(sample.article);
    await answer.evaluate((element) => {
        const texts = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
        while (texts.nextNode()) {
            texts.currentNode.data = texts.currentNode.data.replace(window.location.origin, 'https://example.com');
        }
    });
    await expect(answer).toContainText('https://example.com');
    const send = reply.locator('button[type="submit"]').first();
    await shot(page, 'reply', [page.locator('.ticket-layout')], [article, send]);
    await send.click();
    await expect(page.locator('.toast-success').first()).toBeVisible();
});
