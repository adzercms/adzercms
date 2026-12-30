const path = require('path');
const { test, expect } = require('@playwright/test');
const { language, dialog, configured, opened, saved, installed, guest, shot } = require('../../../../tests/browser/guide');
const { canvas, blocks, element, tool, tile, trait, property, settings, edited, chosen, dropped, placed, filled, uploaded, kept } = require('../../../builder/tests/browser/canvas');

const MUG = path.join(__dirname, '../../../shop/tests/browser/mug.jpg');

const sample = {
    en: {
        site: 'Clay House', home: 'Clay House pottery studio', title: 'Handmade dishes and pottery classes', text: 'We throw dishes on the wheel and teach our guests to do it.', button: 'Book a class', first: 'Home',
        cards: 'What you will make', things: [['A mug', '2 hours, firing included'], ['A plate', '1.5 hours, glaze to choose'], ['A vase', '3 hours on the wheel']],
        lesson: 'Pottery class', about: 'Adults and children from the age of six. The apron, the clay and the tea are ours.', description: 'A pottery class in the center of the city: a mug, a plate or a vase in one evening, firing included.',
        privacy: 'Privacy policy', word: 'Text', policy: '<h2>What data we collect</h2><p>The name and the phone from the request form.</p><ul><li>to call you back</li><li>to book a class</li></ul><table><tr><th>Data</th><th>Kept for</th></tr><tr><td>Name and phone</td><td>A year</td></tr></table>', edition: /Edition in force since/, ending: '— Clay House',
        gift: 'Gift certificate', present: 'Give an evening at the potter’s wheel', terms: 'The rules', rules: 'Rules of the certificate', valid: 'The certificate is valid for a year from the day of purchase.',
    },
    ru: {
        site: 'Дом глины', home: 'Гончарная мастерская «Дом глины»', title: 'Посуда ручной работы и мастер-классы', text: 'Лепим посуду на гончарном круге и учим этому гостей мастерской.', button: 'Записаться', first: 'Главная',
        cards: 'Что вы сделаете', things: [['Кружка', '2 часа, обжиг в цене'], ['Тарелка', '1,5 часа, глазурь на выбор'], ['Ваза', '3 часа на гончарном круге']],
        lesson: 'Мастер-класс', about: 'Для взрослых и детей от шести лет. Фартук, глина и чай — наши.', description: 'Мастер-класс по лепке в центре города: кружка, тарелка или ваза за один вечер, обжиг в цене.',
        privacy: 'Политика обработки данных', word: 'Текст', policy: '<h2>Какие данные мы собираем</h2><p>Имя и телефон из формы заявки.</p><ul><li>чтобы перезвонить</li><li>чтобы записать на занятие</li></ul><table><tr><th>Данные</th><th>Срок хранения</th></tr><tr><td>Имя и телефон</td><td>Год</td></tr></table>', edition: /Действующая редакция от/, ending: '— Дом глины',
        gift: 'Подарочный сертификат', present: 'Подарите вечер за гончарным кругом', terms: 'Правила', rules: 'Правила сертификата', valid: 'Сертификат действует год со дня покупки.',
    },
}[language];

const created = async (page, title, address) => {
    await page.goto('/admin/pages', { waitUntil: 'networkidle' });
    const record = await dialog(page, page.locator('.card-actions button'));
    await record.locator('input[name="title"]').fill(title);
    await record.locator('input[name="path"]').fill(address);
    await record.locator('button[type="submit"]').click();
    await expect(page.locator('input[name="published"]')).toBeVisible();
    await edited(page);
};

test.use({ viewport: { width: 1360, height: 860 } });
test.describe.configure({ mode: 'serial', timeout: 120000 });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test('[ACMS-US-0004] the owner installs the pages and the builder', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'pages');
    await installed(page, 'builder');
    await page.goto('/admin');
    await expect(page.locator('a.nav-item[href="/admin/pages"]')).toBeAttached();
});

test('[ACMS-US-0071][ACMS-US-0077] the owner builds the home page', async ({ page, browser }) => {
    await created(page, sample.home, '/');
    await shot(page, 'editor', [page.locator('[data-builder]')], [tile(page, 'hero')]);

    await dropped(page, 'hero', { x: 0.5, y: 0.4 });
    const dialog = page.locator('#record');
    await dialog.locator('[data-picture-pick]').click();
    await uploaded(page, MUG);
    await filled(page, { '[title]': sample.title, '[text]': sample.text, '[button]': sample.button, '[link]': '/class' }, () => shot(page, 'block', [dialog], [dialog.locator('form > button[type="submit"]')]));
    await expect(canvas(page).locator('.site-hero img')).toBeVisible();

    await chosen(page, 0);
    await shot(page, 'add', [page.locator('[data-canvas]')], [tool(page, 'add')]);
    await tool(page, 'add').click();
    await page.locator('[data-library-type="cards"]').click();
    await filled(page, { '[title]': sample.cards, ...Object.fromEntries(sample.things.flatMap(([title, text], at) => [[`[cards][${at}][title]`, title], [`[cards][${at}][text]`, text], [`[cards][${at}][link]`, '/class']])) });
    await expect(blocks(page)).toHaveCount(2);

    await kept(page, { menu_label: sample.first, published: true }, () => shot(page, 'publish', [page.locator('[data-builder]')], [page.locator('[data-save-document]'), settings(page, 'published')]));

    const visitor = await guest(browser);
    await visitor.goto('/', { waitUntil: 'networkidle' });
    await shot(visitor, 'home', [visitor.locator('header').first(), visitor.locator('.site-main .site-section-inner').last()]);
});

test('[ACMS-US-0071] the owner adds a page and the menu', async ({ page, browser }) => {
    await created(page, sample.lesson, '/class');
    await dropped(page, 'text', { x: 0.5, y: 0.4 });
    await filled(page, { '[title]': sample.lesson, '[text]': sample.about });
    await kept(page, { description: sample.description, published: true });

    for (const at of [0, 1]) {
        await page.goto('/admin/pages/menu', { waitUntil: 'networkidle' });
        const record = await dialog(page, page.locator('.card-actions button'));
        await record.locator('select[name="target"]').selectOption({ index: 0 });
        await record.locator('button[type="submit"]').click();
        await expect(page.locator('tr[data-record]')).toHaveCount(at + 1);
    }

    const visitor = await guest(browser);
    await visitor.goto('/class', { waitUntil: 'networkidle' });
    await shot(visitor, 'menu', [visitor.locator('header').first()]);
});

test('[ACMS-US-0071] the owner publishes a document', async ({ page, browser }) => {
    await created(page, sample.privacy, '/privacy');
    await dropped(page, 'text', { x: 0.5, y: 0.4 });
    await filled(page, { '[text]': sample.word });
    const text = canvas(page).locator('[data-field="text"]');
    await text.dblclick();
    await expect(text).toHaveAttribute('contenteditable', 'true');
    await page.keyboard.press('ControlOrMeta+A');
    await text.evaluate((node, html) => {
        const clipboardData = new DataTransfer();
        clipboardData.setData('text/html', html);
        node.dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }));
    }, sample.policy);
    await expect(text.locator('li')).toHaveCount(2);
    await shot(page, 'document', [page.locator('.builder-bar'), page.locator('[data-canvas]')], [page.locator('[data-marks]')]);
    await kept(page, { published: true });

    for (const [group, values] of [
        ['general/documents', { '[legal.privacy_url]': '/privacy' }],
        ['general', { '[seo.indexing]': '1' }],
        ['brand', { '[brand.footer]': `[${sample.privacy}](/privacy)`, '[brand.title_ending]': sample.ending }],
    ]) {
        const { form } = await configured(page, group, values);
        await saved(page, form);
    }

    const visitor = await guest(browser);
    await visitor.goto('/class', { waitUntil: 'networkidle' });
    await expect(visitor).toHaveTitle(`${sample.lesson} ${sample.ending}`);
    await visitor.locator('footer a[href="/privacy"]').click();
    await expect(visitor.locator('.site-main :is(h2, li, th)'), 'the document keeps its headings, lists and tables').toHaveCount(5);
    expect((await visitor.request.get('/sitemap.xml')).ok(), 'search engines get the list of the pages').toBe(true);
});

test('[ACMS-US-0071] the owner dates the document', async ({ page, browser }) => {
    const { form } = await configured(page, 'general/documents', { '[legal.editions][0][effective]': '2026-01-15' });
    await saved(page, form);
    await page.goto('/privacy');
    await page.locator('#site-panel [data-edit]').click();
    await edited(page);
    await chosen(page, 0);
    await tool(page, 'edit').click();
    const text = page.locator('#record textarea[name="value[text]"]');
    await text.fill(`{{core.edition}}\n\n${await text.inputValue()}`);
    await filled(page, {});
    await kept(page);

    const visitor = await guest(browser);
    await visitor.goto('/privacy');
    await expect(visitor.locator('.site-main')).toContainText(sample.edition);
});

test('[ACMS-US-0071][ACMS-US-0077] the owner changes a page and its look', async ({ page }) => {
    await page.goto('/', { waitUntil: 'networkidle' });
    const change = page.locator('#site-panel [data-edit]');
    await shot(page, 'panel', [page.locator('#site-panel'), page.locator('header').first()], [change]);
    await change.click();
    await edited(page);
    await chosen(page, 1);
    const color = property(page, 'background-color').locator('input').first();
    await color.fill('#f3ece4');
    await color.press('Enter');
    await expect(blocks(page).nth(1)).toHaveCSS('background-color', 'rgb(243, 236, 228)');
    await shot(page, 'style', [page.locator('[data-builder]')], [property(page, 'background-color')]);
    await kept(page);
});

test('[ACMS-US-0077] the owner makes a block of elements', async ({ page, browser }) => {
    await created(page, sample.gift, '/gift');
    await dropped(page, 'free', { x: 0.5, y: 0.4 });
    await expect(blocks(page)).toHaveCount(1);
    await placed(page, 'text', { x: 0.1, y: 0.2 });
    await placed(page, 'button', { x: 0.1, y: 0.5 });
    await placed(page, 'picture', { x: 0.75, y: 0.3 });
    await uploaded(page, MUG);
    for (const [kind, words] of [['text', sample.present], ['button', sample.terms]]) {
        await element(page, kind).dblclick();
        await expect(element(page, kind)).toBeFocused();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type(words);
        await page.locator('.builder-side .builder-heading').first().click();
        await expect(element(page, kind)).toHaveText(words);
    }
    await element(page, 'button').click();
    const link = trait(page, 'href').locator('input');
    await link.fill('#rules');
    await link.press('Tab');
    await shot(page, 'free', [page.locator('[data-builder]')], [link]);

    await page.locator('[data-screen="phone-narrow"]').click();
    await page.locator('.gjs-sm-sector__place .gjs-sm-sector-title').click();
    for (const kind of ['text', 'picture', 'button']) {
        await element(page, kind).click();
        await property(page, 'position').locator('select').selectOption('static');
    }
    await shot(page, 'phone', [page.locator('[data-builder]')], [page.locator('[data-screen="phone-narrow"]'), property(page, 'position')]);
    await page.locator('[data-screen="desktop"]').click();

    await chosen(page, 0);
    await tool(page, 'add').click();
    await page.locator('[data-library-type="text"]').click();
    await filled(page, { '[title]': sample.rules, '[text]': sample.valid });
    await chosen(page, 1);
    const name = trait(page, 'data-name').locator('input');
    await name.fill('rules');
    await name.press('Tab');
    await trait(page, 'data-framed').locator('input').check();
    await shot(page, 'window', [page.locator('[data-canvas]'), page.locator('.builder-style')], [name, trait(page, 'data-framed').locator('.builder-flag')]);
    await kept(page, { published: true });

    const visitor = await guest(browser);
    await visitor.goto('/gift', { waitUntil: 'networkidle' });
    await visitor.locator('a[href="#rules"]').click();
    await expect(visitor.locator('dialog.site-window')).toBeVisible();

    await kept(page, { path: '/certificate' });
    await visitor.goto('/gift');
    await expect(visitor, 'the former address leads to the page').toHaveURL(/\/certificate$/);
});
