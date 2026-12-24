const { execFileSync } = require('child_process');
const { existsSync } = require('fs');
const { join } = require('path');
const { expect } = require('@playwright/test');

const language = process.env.ADZERCMS_LANGUAGE;
const FRAME = 12;
const MARK = '3px solid #e5484d';

const OPEN = join(__dirname, '../../packages');
const manifest = (name) => [OPEN, join(process.env.ADZERCMS_SPECS, '../../..')].map((packages) => join(packages, name, 'composer.json')).find(existsSync);
const title = (name) => require(manifest(name)).extra.adzercms.title[language];
const card = (page) => page.locator('main .card');
const section = (page, field) => page.locator('.section').filter({ has: page.locator(field) });
const run = (command) => execFileSync('sh', ['-c', command], { stdio: 'inherit' });
const scheduled = (job) => run(`${process.env.ADZERCMS_JOB} ${job}`);

const saved = async (page, form) => {
    await form.locator('button[type="submit"]').last().click();
    await expect(page.locator('.toast-success').first()).toBeVisible();
};

const dialog = async (page, button) => {
    await button.click();
    const record = page.locator('#record');
    await expect(record.locator('form button[type="submit"]').last()).toBeVisible();

    return record;
};

const sent = async (page, record) => {
    const answered = page.waitForEvent('load');
    await record.locator('form button[type="submit"]').last().click();
    await answered;
    await expect(page.locator('.toast-success').first()).toBeVisible();
    await expect(page.locator('.toast-error')).toHaveCount(0);
};

const configured = async (page, group, values) => {
    await page.goto(`/admin/settings/${group}`);
    const field = (name) => page.locator(`[name="value${name}"]`);
    for (const [name, value] of Object.entries(values)) {
        if (await field(name).evaluate((element) => element.tagName) === 'SELECT') {
            await field(name).selectOption(value);
        } else {
            await field(name).fill(value);
        }
    }
    const form = page.locator('form').filter({ has: field(Object.keys(values)[0]) });

    return { form, field };
};

const opened = async (page, name) => {
    for (const [group, values] of [['general', { '[brand.language]': language }], ['brand', { '[brand.title]': name }]]) {
        const { form } = await configured(page, group, values);
        await saved(page, form);
    }
};

const bought = (name) => manifest(name).startsWith(OPEN) || existsSync(join(process.env.ADZERCMS_TREE, 'vendor/adzercms', name));

const installed = async (page, name, seen = async () => {}) => {
    if (!bought(name)) {
        run(`${process.env.ADZERCMS_BUY} ${name}`);
    }
    await page.goto(`/admin/modules?q=${encodeURIComponent(title(name))}`, { waitUntil: 'networkidle' });
    const row = page.locator('[data-package]').filter({ has: page.getByText(title(name), { exact: true }) });
    const button = row.locator('form:is([action*="/install?"], [action*="/enable?"]) button');
    await seen(row, button);
    await button.click();
    const agreed = page.locator('#confirm button[value="yes"]');
    const filed = page.locator('.toast-success').first();
    await expect(agreed.or(filed).filter({ visible: true }).first()).toBeVisible();
    if (await agreed.isVisible()) {
        await agreed.click();
    }
    await expect(filed).toBeVisible();
    run(process.env.ADZERCMS_OPERATE);
};

const registered = async (page, fields) => {
    await page.goto('/admin/users');
    await page.locator('.card-actions button').click();
    const user = page.locator('#record');
    for (const [name, value] of Object.entries(fields)) {
        await user.locator(`input[name="${name}"]`).fill(value);
    }
    await user.locator('button[type="submit"]').last().click();
    const enter = page.locator('a[href*="_switch_user"]');
    await expect(enter).toBeVisible();

    return enter;
};

const guest = async (browser) => (await browser.newContext({ storageState: { cookies: [], origins: [] } })).newPage();

const entered = async (browser, { email, password }) => {
    const page = await guest(browser);
    await page.goto('/login');
    await page.locator('input[name="_username"]').fill(email);
    await page.locator('input[name="_password"]').fill(password);
    await page.locator('form:has(input[name="_password"]) button[type="submit"]').click();
    await expect(page).not.toHaveURL(/\/login/);

    return page;
};

const marked = (marks, outline) => Promise.all(marks.map((mark) => mark.evaluate((element, line) => {
    element.style.outline = line;
    element.style.outlineOffset = '3px';
}, outline)));

const steadied = (page) => Promise.all(page.frames().map((frame) => frame.evaluate((locale) => {
    const moment = new Date(2027, 0, 15, 12, 0);
    const day = moment.toLocaleDateString(locale, { year: 'numeric', month: '2-digit', day: '2-digit' });
    const time = moment.toLocaleTimeString(locale, { hour: 'numeric', minute: '2-digit' });
    const texts = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (texts.nextNode()) {
        const text = texts.currentNode;
        const steady = text.data
            .replace(/(?<!\d)\d{4}(?=-\d{5}(?!\d))/g, String(moment.getFullYear()))
            .replace(/(?<=©.*)\d{4}(?!\d|–)/, String(moment.getFullYear()))
            .replace(/^\s*\d{1,2}:\d{2}(\s[AP]M)?\s*$/, time)
            .replace(/\d{2}[./]\d{2}[./]\d{4}(?:(,\s)\d{1,2}:\d{2}(?:\s[AP]M)?)?/g, (_, separator) => day + (separator ? separator + time : ''))
            .replaceAll(window.origin, 'https://example.com');
        if (steady !== text.data) {
            text.data = steady;
        }
    }
    if (document.activeElement?.getAttribute('aria-expanded') !== 'true') {
        document.activeElement?.blur();
    }
    window.scrollTo(0, 0);
}, language)));

const shot = async (page, name, parts, marks = []) => {
    await expect(page.locator('.toast')).toHaveCount(0, { timeout: 15000 });
    await steadied(page);
    await marked(marks, MARK);
    const boxes = await Promise.all(parts.map((part) => part.boundingBox()));
    const frame = await parts[0].evaluate((element) => element.closest('[data-builder]') !== null) ? 0 : FRAME;
    const dialog = parts[0].locator('xpath=ancestor-or-self::dialog');
    const held = await dialog.count() ? await dialog.boundingBox() : { x: 0, y: 0, width: Infinity, height: Infinity };
    const near = (side) => Math.max(held[side], Math.min(...boxes.map((box) => box[side])) - frame);
    const far = (side, size) => Math.min(held[side] + held[size], Math.max(...boxes.map((box) => box[side] + box[size])) + frame);
    const [x, y] = [near('x'), near('y')];
    await expect(page).toHaveScreenshot([language, `${name}.png`], {
        fullPage: true,
        clip: { x, y, width: far('x', 'width') - x, height: far('y', 'height') - y },
    });
    await marked(marks, '');
};

module.exports = { language, card, section, dialog, sent, configured, opened, saved, installed, scheduled, registered, guest, entered, shot };
