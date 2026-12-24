const { spawn } = require('child_process');
const { once } = require('events');
const { join } = require('path');
const { test, expect } = require('@playwright/test');
const { language, card, section, configured, opened, saved, installed, scheduled, shot } = require('../../../../tests/browser/guide');

const sample = {
    en: { site: 'Clay House', name: 'Anna', surname: 'Smith', body: 'The studio is closed on Saturday. Your class moves to Sunday, January 17, at the same time.' },
    ru: { site: 'Дом глины', name: 'Анна', surname: 'Смирнова', body: 'В субботу мастерская закрыта. Занятие переносим на воскресенье, 17 января, время прежнее.' },
}[language];

const client = 'anna@example.com';
const owner = 'owner@example.com';

let mailbox = null;

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test.afterAll(() => mailbox?.kill());

test('[ACMS-US-0004] the owner connects the mail server', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'support');
    await installed(page, 'mailing');
    const { form, field } = await configured(page, 'mail', {
        '[mail.host]': 'smtp.example.com', '[mail.port]': '465', '[mail.sender]': 'studio@example.com',
    });
    const server = section(page, '[name="value[mail.host]"]');
    await shot(page, 'mail', [server], [field('[mail.host]'), field('[mail.sender]'), server.locator('.credential button')]);

    const { hostname } = new URL(page.url());
    mailbox = spawn(process.execPath, [join(__dirname, 'mailbox.js'), hostname], { stdio: ['ignore', 'pipe', 'inherit'] });
    const [port] = await once(mailbox.stdout, 'data');
    await field('[mail.host]').fill(hostname);
    await field('[mail.port]').fill(String(port).trim());
    await saved(page, form);
});

test('[ACMS-US-0004] the owner connects Telegram', async ({ page }) => {
    test.setTimeout(600000);
    for (const [name, module, values] of [
        ['telegram', 'telegram', { '[login.telegram.enabled]': '1', '[login.telegram.client_id]': '1234567890', '[login.telegram.client_secret]': 'secret' }],
        ['telegram-bot', 'telegrambot', { '[bot.telegrambot.enabled]': '1', '[bot.telegrambot.token]': '1234567890:token' }],
    ]) {
        await installed(page, name);
        const { form, field } = await configured(page, `modules/${module}`, values);
        await shot(page, name, [page.locator('.subnav-page')], Object.keys(values).map(field));
        await saved(page, form);
    }
});

test('[ACMS-US-0002] the client chooses where the messages come', async ({ page }) => {
    await page.goto('/admin/users');
    await page.locator('.card-actions button').click();
    const user = page.locator('#record');
    for (const [name, value] of Object.entries({ first_name: sample.name, last_name: sample.surname, email: client })) {
        await user.locator(`input[name="${name}"]`).fill(value);
    }
    await user.locator('button[type="submit"]').last().click();
    await page.locator('a[href*="_switch_user"]').click();

    await page.goto('/profile?tab=contacts');
    const connect = page.locator('li', { hasText: 'Telegram' }).locator('a[href="/login/telegram"]').first();
    await shot(page, 'contacts', [page.locator('.section').filter({ has: connect }).first()], [connect]);
    await page.goto('/profile?tab=notices');
    await shot(page, 'channels', [card(page)], [page.locator('.checkbox-list')]);
    await page.locator('.impersonate-exit').click();
});

test('[ACMS-US-0005] the owner sends a broadcast', async ({ page }) => {
    await page.goto('/admin/notices', { waitUntil: 'networkidle' });
    const form = page.locator('form[action$="/broadcast"]');
    const counted = page.waitForResponse(/\/recipients/);
    await form.locator('select[name="channel"]').selectOption('mail');
    await counted;
    await page.waitForLoadState('networkidle');
    await expect(form.locator('.stat-value')).toHaveText('2');
    await form.locator('textarea[name="body"]').fill(sample.body);
    const send = form.locator('button[type="submit"]');
    await shot(page, 'broadcast', [form], [form.locator('.stat-card'), form.locator('textarea[name="body"]'), send]);
    await send.click();
    const queue = page.locator('#queue');
    await expect(queue.locator('tbody tr')).toHaveCount(1);
    await shot(page, 'queue', [queue], [queue.locator('.row-actions button').last()]);

    scheduled('adzercms:mailing');
    await page.goto('/admin/notices?view=journal&tab=mail', { waitUntil: 'networkidle' });
    await expect(page.locator('main .badge-success')).toHaveCount(2);
    await page.evaluate(([from, to]) => {
        const texts = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        while (texts.nextNode()) {
            texts.currentNode.data = texts.currentNode.data.replaceAll(from, to);
        }
    }, [process.env.ADZERCMS_LOGIN, owner]);
    await shot(page, 'journal', [page.locator('main .card').last()], [page.locator('main .badge-success').first()]);
});
