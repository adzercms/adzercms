const { test, expect } = require('@playwright/test');
const { language, card, configured, opened, saved, installed, scheduled, shot } = require('../../../../tests/browser/guide');

const sample = {
    en: {
        site: 'Clay House', own: 'Clay House LLC', address: '1 Lesnaya St, Moscow, 125047', director: 'Smirnov Ivan Petrovich', post: 'Director', bank: 'T-Bank',
        name: 'Anna', surname: 'Smith', client: 'Lathe LLC', place: '5 Sadovaya St, Moscow, 125009', service: 'Pottery class for the staff, 10 people', transfer: 'Payment for the class',
    },
    ru: {
        site: 'Дом глины', own: 'ООО «Дом глины»', address: '125047, г. Москва, ул. Лесная, д. 1', director: 'Смирнов Иван Петрович', post: 'Генеральный директор', bank: 'АО «ТБанк»',
        name: 'Анна', surname: 'Смирнова', client: 'ООО «Станок»', place: '125009, г. Москва, ул. Садовая, д. 5', service: 'Мастер-класс для сотрудников, 10 человек', transfer: 'Оплата за мастер-класс',
    },
}[language];

const email = 'anna@example.com';
const account = '40702810000000000001';
const inn = '7712345678';

const filled = async (form, values) => {
    for (const [name, value] of Object.entries(values)) {
        await form.locator(`input[name="${name}"]`).fill(value);
    }
};

const added = async (page, values) => {
    await page.locator('[hx-get^="/organizations/"][hx-get$="/new"]').click();
    const dialog = page.locator('#record');
    await filled(dialog, values);

    return dialog;
};

const client = async (page, tab) => {
    await page.goto('/admin/users');
    await page.locator('tr.clickable-row').filter({ hasText: email }).click();
    await page.locator(`a[href$="tab=${tab}"]`).click();
};

const settled = async (page) => {
    await expect(page.locator('.toast')).toHaveCount(0, { timeout: 15000 });
    await page.waitForLoadState('networkidle');
};

const documented = async (page, name, part = card(page)) => {
    await expect(page.locator('iframe#document')).toBeVisible();
    await settled(page);
    await shot(page, name, [part]);
};

const drawn = (page, kind) => page.evaluate((drawing) => {
    const canvas = Object.assign(document.createElement('canvas'), { width: 400, height: drawing === 'stamp' ? 400 : 200 });
    const pen = canvas.getContext('2d');
    pen.strokeStyle = '#2b4acb';
    pen.lineWidth = 8;
    pen.beginPath();
    if (drawing === 'stamp') {
        pen.arc(200, 200, 185, 0, 2 * Math.PI);
        pen.moveTo(320, 200);
        pen.arc(200, 200, 120, 0, 2 * Math.PI);
    } else {
        pen.moveTo(30, 130);
        pen.bezierCurveTo(90, -40, 130, 260, 190, 90);
        pen.bezierCurveTo(230, -10, 250, 190, 370, 70);
    }
    pen.stroke();

    return canvas.toDataURL('image/png').split(',')[1];
}, kind);

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0007] the owner fills in the requisites', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'invoices');

    await page.goto('/admin/settings/modules/organizations', { waitUntil: 'networkidle' });
    const dialog = await added(page, {
        inn: '7701234567', kpp: '770101001', ogrn: '1027700000001', name: sample.own, address: sample.address, director: sample.director, director_post: sample.post, accountant: sample.director,
        bank_bik: '044525974', bank_name: sample.bank, bank_account: account, bank_correspondent: '30101810145250000974',
    });
    await dialog.locator('button[type="submit"]').first().click();
    await page.locator('tr.clickable-row').filter({ hasText: sample.own }).click();
    for (const kind of ['signature', 'stamp']) {
        const upload = page.locator(`form[action$="/facsimile/${kind}"]`).first();
        await upload.locator('input[type="file"]').setInputFiles({ name: `${kind}.png`, mimeType: 'image/png', buffer: Buffer.from(await drawn(page, kind), 'base64') });
        await saved(page, upload);
        await settled(page);
    }
    const field = (name) => page.locator('label').filter({ has: page.locator(`input[name="${name}"]`) });
    const uploads = page.locator('#organization > .fields');
    await shot(page, 'requisites', [card(page)], [field('bank_bik'), field('bank_account'), uploads]);

    const { form } = await configured(page, 'modules/invoices', { '[invoices.vat_percent]': '5', '[invoices.due_days]': '10' });
    await shot(page, 'settings', [form]);
    await saved(page, form);
});

test('[ACMS-US-0007] the owner issues an invoice', async ({ page }) => {
    await page.goto('/admin/users');
    await page.locator('.card-actions button').click();
    const user = page.locator('#record');
    await filled(user, { first_name: sample.name, last_name: sample.surname, email });
    await user.locator('button[type="submit"]').last().click();
    await page.locator('a[href$="tab=organizations"]').click();
    const organization = await added(page, { inn, kpp: '771201001', name: sample.client, address: sample.place });
    await organization.locator('button[type="submit"]').first().click();
    await expect(page.locator('.toast-success').first()).toBeVisible();

    await client(page, 'invoices');
    await page.locator('[hx-get$="/invoice"]').click();
    const dialog = page.locator('#record');
    await filled(dialog, { purpose: sample.service, amount: '30000' });
    await shot(page, 'issue', [dialog], [dialog.locator('input[name="purpose"]')]);
    await dialog.locator('button[type="submit"]').last().click();
    await documented(page, 'invoice');
});

test('[ACMS-US-0006] the customer sees the invoice', async ({ page }) => {
    await client(page, 'invoices');
    await page.locator('a[href*="_switch_user"]').click();
    await page.goto('/invoices', { waitUntil: 'networkidle' });
    await shot(page, 'cabinet', [page.locator('.sidebar-nav'), card(page)], [page.locator('a.nav-item[href="/invoices"]'), page.locator('[hx-get="/invoices/new"]')]);
    await page.locator('.impersonate-exit').click();
});

test('[ACMS-US-0007] the owner marks the invoice paid', async ({ page }) => {
    await page.goto('/admin/invoices', { waitUntil: 'networkidle' });
    const pay = page.locator('form[action$="/pay"] button');
    await shot(page, 'invoices', [card(page)], [pay]);
    await pay.click();
    await page.locator('#confirm button[value="yes"]').click();
    await expect(page.locator('.toast-success').first()).toBeVisible();
    await page.locator('main table a[href^="/invoices/"]').first().click();
    await page.locator('a[href$="/act"]').click();
    await documented(page, 'act');
});

test('[ACMS-US-0007] the owner resolves an inflow', async ({ page }) => {
    test.setTimeout(600000);
    await installed(page, 'tbank-business');
    await client(page, 'invoices');
    await page.locator('[hx-get$="/invoice"]').click();
    const issue = page.locator('#record');
    await filled(issue, { purpose: sample.service, amount: '15000' });
    await issue.locator('button[type="submit"]').last().click();
    await expect(page.locator('iframe#document')).toBeVisible();
    scheduled(`dbal:run-sql "INSERT INTO inflow (uid, account, day, amount, payer_inn, payer_name, purpose, state, created_at) VALUES ('1', '${account}', CURRENT_DATE, 15000, '${inn}', '${sample.client}', '${sample.transfer}', 'waiting', CURRENT_TIMESTAMP)"`);

    await page.goto('/admin/bank', { waitUntil: 'networkidle' });
    await page.locator('tr.clickable-row').click();
    const dialog = page.locator('#record');
    await expect(dialog.locator('select[name="invoice"]')).toBeVisible();
    await shot(page, 'inflow', [dialog], [dialog.locator('select[name="invoice"]')]);
    await dialog.locator('form[action$="/bind"] button').click();
    await page.locator('#confirm button[value="yes"]').click();
    await expect(page.locator('.toast-success').first()).toBeVisible();
});

test('[ACMS-US-0007] the owner opens the statement', async ({ page }) => {
    await client(page, 'organizations');
    await page.locator('tr.clickable-row').filter({ hasText: sample.client }).click();
    await page.locator('a[href*="/invoices/statement"]').click();
    await documented(page, 'statement', page.locator('.doc-sheet'));
});
