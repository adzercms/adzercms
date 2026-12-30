const { test, expect } = require('@playwright/test');
const { language, card, section, configured, opened, saved, installed, guest, shot } = require('../../../../tests/browser/guide');

const sample = {
    en: {
        site: 'Clay House', page: 'Pottery class', title: 'Book a class', text: 'We will call you back within a day and choose the time together.', topic: 'Pottery class', button: 'Leave a request',
        client: 'Anna Smith', message: 'Two adults, any evening next week', note: 'Called back, Friday at 19:00 suits', stage: 'Awaiting prepayment', reasons: 'Too expensive; No free time',
    },
    ru: {
        site: 'Дом глины', page: 'Мастер-класс', title: 'Записаться на мастер-класс', text: 'Перезвоним в течение дня и вместе выберем время.', topic: 'Мастер-класс', button: 'Оставить заявку',
        client: 'Анна Смирнова', message: 'Двое взрослых, любой вечер на следующей неделе', note: 'Перезвонили, удобно в пятницу в 19:00', stage: 'Ждём предоплату', reasons: 'Дорого; Нет свободного времени',
    },
}[language];

const record = async (page, path, create = '.card-actions button') => {
    await page.goto(path, { waitUntil: 'networkidle' });
    await page.locator(create).first().click();
    const dialog = page.locator('#record');
    await expect(dialog.locator('form[hx-post]')).toBeVisible();

    return dialog;
};

const LEAD = '/admin/leads/1';

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0004] the owner installs the leads', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'pages');
    await installed(page, 'leads');
    await page.goto('/admin');
    await expect(page.locator('a.nav-item[href="/admin/leads"]')).toBeAttached();
});

test('[ACMS-US-0040] the owner puts the form on a page', async ({ page, browser }) => {
    const dialog = await record(page, '/admin/pages');
    await dialog.locator('input[name="title"]').fill(sample.page);
    await dialog.locator('input[name="path"]').fill('/class');
    await dialog.locator('button[type="submit"]').click();
    const published = page.locator('input[name="published"]');
    await published.check();
    await saved(page, page.locator('form').filter({ has: published }));

    await page.locator('[hx-get$="/blocks/new"]').first().click();
    await dialog.locator('select[name="type"]').selectOption('lead');
    const topic = dialog.locator('input[name="value[topic]"]');
    await topic.waitFor();
    await dialog.locator('input[name="value[title]"]').fill(sample.title);
    await dialog.locator('textarea[name="value[text]"]').fill(sample.text);
    await topic.fill(sample.topic);
    await shot(page, 'block', [dialog], [dialog.locator('select[name="type"]'), topic]);
    await dialog.locator('button[type="submit"]').click();
    await expect(page.locator('tr[data-record]')).toHaveCount(1);

    const visitor = await guest(browser);
    await visitor.goto('/class', { waitUntil: 'networkidle' });
    await shot(visitor, 'form', [visitor.locator('.site-section-inner').filter({ has: visitor.locator('[data-lead-form]') })]);
});

test('[ACMS-US-0040] the owner puts the button in the menu', async ({ page, browser }) => {
    const dialog = await record(page, '/admin/pages/menu');
    await dialog.locator('select[name="target"]').selectOption('link');
    await dialog.locator('input[name="label"]').fill(sample.button);
    const address = dialog.locator('input[name="address"]');
    await address.fill('#lead');
    await shot(page, 'menu', [dialog], [dialog.locator('select[name="target"]'), address]);
    await dialog.locator('button[type="submit"]').click();
    await expect(page.locator('.toast-success').first()).toBeVisible();

    const visitor = await guest(browser);
    await visitor.goto('/class', { waitUntil: 'networkidle' });
    await visitor.locator('header a[href$="#lead"]').first().click();
    const form = visitor.locator('dialog#lead');
    await form.locator('input[name="name"]').fill(sample.client);
    await form.locator('input[name="phone"]').fill('+7 900 000-00-00');
    await form.locator('textarea[name="message"]').fill(sample.message);
    await shot(visitor, 'window', [form]);
    await form.locator('button[type="submit"]').last().click();
    await expect(form.locator('[data-taken]')).toBeVisible();

    await page.goto('/admin/leads', { waitUntil: 'networkidle' });
    const menu = page.locator('a.nav-item[href="/admin/leads"]');
    await shot(page, 'leads', [menu, card(page)], [menu.locator('.badge')]);
});

test('[ACMS-US-0041] the owner adds a stage and the reasons', async ({ page }) => {
    const { form } = await configured(page, 'modules/leads', { '[leads.refusal_reasons]': sample.reasons });
    await saved(page, form);
    const dialog = await record(page, '/admin/references?tab=lead-stages', '[hx-get$="/stages/new"]');
    await dialog.locator('input[name="label"]').fill(sample.stage);
    await dialog.locator('select[name="group"]').selectOption('work');
    await dialog.locator('button[type="submit"]').click();
    await expect(page.locator('.toast-success').first()).toBeVisible();
    await shot(page, 'stages', [card(page)]);
});

test('[ACMS-US-0041] the owner handles the lead', async ({ page }) => {
    await page.goto(LEAD);
    const field = (name) => page.locator(`#live-lead-handling [name="${name}"]`);
    await field('stage').selectOption({ label: sample.stage });
    await field('manager').selectOption({ index: 1 });
    await field('due').fill('2027-01-15T12:00');
    await field('amount').fill('4000');
    await saved(page, page.locator('#live-lead-handling form'));
    await page.locator('textarea[name="note"]').fill(sample.note);
    await saved(page, page.locator('form.chat-reply'));
    await shot(page, 'handling', [section(page, 'select[name="manager"]'), section(page, 'textarea[name="note"]')], [field('stage'), field('due')]);
});

test('[ACMS-US-0041] the owner closes the lead', async ({ page }) => {
    await page.goto(LEAD);
    await page.locator('.card-actions button[hx-get$="/close"]').click();
    const dialog = page.locator('#record');
    await dialog.locator('select[name="stage"]').selectOption({ index: 2 });
    await dialog.locator('input[name="reason"]').fill(sample.reasons.split(';')[0]);
    await shot(page, 'close', [dialog]);
});
