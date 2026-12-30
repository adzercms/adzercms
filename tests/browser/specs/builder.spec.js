const { test, expect } = require('@playwright/test');
const { faults } = require('../faults');
const { players } = require('../players');

const PAGES = '/admin/pages';
const PROJECTS = '/builder/projects';
const READY = '[data-gjs-type="ready-block"]';

let caught = [];

const canvas = (page) => page.frameLocator('iframe.gjs-frame');

const saving = async (page) => {
    const save = await page.locator('[data-builder]').getAttribute('data-save');
    const sent = [];
    await page.route((url) => url.pathname === save, (route) => {
        const document = JSON.parse(/name="document"\r\n\r\n(.*)\r\n/.exec(route.request().postData())[1]);
        const blocks = document.blocks.map((block, at) => ({ id: block.id ?? 900 + at, anchor: `block-${block.id ?? 900 + at}` }));
        sent.push(document);
        return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ message: 'saved', version: 'saved', blocks }) });
    });

    return sent;
};

const entered = (page) => page.locator('[data-settings] form').evaluate((form) => Object.fromEntries(new FormData(form)));

const carry = async (page, from, to, below = false) => {
    await from.hover();
    await page.mouse.down();
    const place = await to.boundingBox();
    const [x, y] = [place.x + place.width / 2, below ? place.y + place.height - 4 : place.y + place.height / 4];
    await page.mouse.move(x, y, { steps: 10 });
    await page.mouse.move(x, y + 1);

    return place;
};

const hold = (page, line) => expect.poll(
    () => page.locator('.gjs-placeholder').evaluateAll((nodes, top) => Math.min(...nodes.filter((node) => node.style.display === 'block').map((node) => Math.abs(node.getBoundingClientRect().top - top))), line),
    'the placeholder shows the place before the release',
).toBeLessThan(5);

const drop = async (page, from, { x, y }) => {
    await page.locator(`[data-palette] ${from}`).hover();
    await page.mouse.down();
    await page.mouse.move(x, y, { steps: 10 });
    await page.mouse.move(x, y);
    await expect.poll(() => page.locator('.gjs-placeholder').evaluateAll((nodes) => nodes.some((node) => node.style.display === 'block')), 'the block takes the element').toBe(true);
    await page.mouse.up();
};

const pull = async (page, { x, y }, by) => {
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x + by.x, y + by.y, { steps: 10 });
    await page.mouse.up();
};

const still = async (element) => {
    let last = '';
    await expect.poll(async () => {
        const before = last;
        last = JSON.stringify(await element.boundingBox());
        return last === before;
    }, 'the canvas takes its width').toBe(true);

    return element.boundingBox();
};

const stands = (element, { x, y }, message) => expect.poll(async () => {
    const place = await element.boundingBox();
    return Math.max(Math.abs(place.x - x), Math.abs(place.y - y));
}, message).toBeLessThan(6);

const used = (element) => element.evaluate((node) => {
    const { left, top } = node.ownerDocument.defaultView.getComputedStyle(node);
    return { left: parseFloat(left), top: parseFloat(top) };
});

const served = async (page, address, absent) => {
    test.skip(!(await page.request.get(address)).ok(), absent);
    await page.goto(address);
};

test.beforeEach(async ({ page, isMobile }) => {
    test.skip(isMobile, 'the editor works on a computer screen');
    caught = faults(page);
    await players(page);
});

test.afterEach(() => {
    expect(caught, 'the editor runs without script errors').toEqual([]);
});

test.describe('a page of the site', () => {
    test.beforeEach(async ({ page }) => {
        await served(page, PAGES, 'the instance has no pages module');
        const record = page.locator('tr[data-href]').first();
        await record.or(page.locator('.empty-state')).first().waitFor();
        test.skip(await record.count() === 0, 'the instance has no page');
        await page.goto(await record.getAttribute('data-href'));
        const editor = page.locator('.card-actions a[href$="/builder"]');
        test.skip(await editor.count() === 0, 'the instance has no builder module');
        await page.goto(await editor.getAttribute('href'));
    });

    test('[ACMS-BLD-0001][ACMS-US-0077] the editor shows the page on the site frame with its blocks in order', async ({ page }) => {
        const blocks = JSON.parse(await page.locator('[data-builder]').getAttribute('data-blocks'));

        await expect(canvas(page).locator(READY)).toHaveCount(blocks.length);
        expect(await canvas(page).locator(READY).evaluateAll((nodes) => nodes.map((node) => node.id))).toEqual(blocks.map((block) => block.anchor));
        const visitor = await page.context().newPage();
        await visitor.goto((await entered(page)).path);
        const header = (shown) => shown.locator('header').first();
        const theme = (node) => ({ ...node.dataset });
        const look = (node) => {
            const { position, fontFamily, color } = node.ownerDocument.defaultView.getComputedStyle(node);
            return { position, fontFamily, color };
        };
        const ground = (node) => {
            node.removeAttribute('class');
            return node.ownerDocument.defaultView.getComputedStyle(node).backgroundColor;
        };
        await expect(header(canvas(page)), 'the canvas carries the site frame').toBeVisible();
        expect(await canvas(page).locator('html').evaluate(theme), 'the canvas takes the theme of the site').toEqual(await visitor.locator('html').evaluate(theme));
        expect(await header(canvas(page)).evaluate(look), 'the canvas carries the styles of the site').toEqual(await header(visitor).evaluate(look));
        expect(await canvas(page).locator('body').evaluate(ground), 'the canvas lies on the background of the site').toBe(await visitor.locator('body').evaluate(ground));
        await visitor.close();
        await page.locator('[data-layers] .gjs-layer-caret').first().click();
        await expect(page.locator('[data-layers] .gjs-layer-name:visible'), 'the layers are the page and its blocks').toHaveText([/./, ...blocks.map((block) => block.label)]);
    });

    test('[ACMS-BLD-0001][ACMS-UI-0045][ACMS-FLOW-0022] the editor fits the screen of a phone: the canvas over the panels', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await canvas(page).locator(READY).first().click();
        const [shown, blocks, design] = await Promise.all(['[data-canvas]', '.builder-side', '.builder-style'].map((part) => page.locator(part).boundingBox()));

        expect([shown.x, shown.width], 'the canvas takes the width of the screen').toEqual([0, 390]);
        expect([blocks.y, design.y], 'the panels stand side by side under the canvas').toEqual([shown.y + shown.height, shown.y + shown.height]);
        expect(design.x + design.width).toBeLessThanOrEqual(390);
        expect(design.y + design.height).toBeLessThanOrEqual(844);
        await expect(page.locator('[data-style-panel]')).toBeVisible();
    });

    test('[ACMS-BLD-0039][ACMS-PAGE-0032][ACMS-FLOW-0022] a screen width of the bar gives the canvas a page of that width, one wider than the canvas is shown whole', async ({ page }) => {
        const frame = page.locator('iframe.gjs-frame');
        const screens = JSON.parse(await page.locator('[data-builder]').getAttribute('data-screens'));
        const room = await page.locator('[data-canvas]').boundingBox();
        await canvas(page).locator(READY).first().waitFor();

        await page.evaluate(() => {
            document.body.append(Object.assign(document.createElement('div'), { style: 'width: 200vw; height: 200vh' }));
            window.scrollTo(200, 200);
        });
        expect(await page.locator('[data-builder]').boundingBox(), 'the editor takes the whole window and stays in it').toEqual({ x: 0, y: 0, ...page.viewportSize() });

        expect(screens.map((screen) => screen.id)).toEqual(['desktop', 'tablet-wide', 'tablet', 'phone', 'phone-narrow']);
        for (const [at, { id, media }] of [...screens.entries()].reverse()) {
            const button = page.locator(`[data-screen="${id}"]`);
            await button.click();
            await expect(button).toHaveAttribute('aria-pressed', 'true');
            await expect.poll(() => canvas(page).locator('body').evaluate((body, [from, to]) => {
                const { innerWidth } = body.ownerDocument.defaultView;
                return innerWidth >= from && innerWidth <= to;
            }, [(screens[at + 1]?.media ?? 0) + 1, media ?? 10000]), `the page takes the width ${id}`).toBe(true);
            await expect.poll(async () => {
                const shown = await frame.boundingBox();
                return [shown.x >= room.x - 1, shown.x + shown.width <= room.x + room.width + 1, Math.abs(shown.y - room.y) <= 1, Math.abs(shown.height - room.height) <= 1];
            }, `the page of the width ${id} fits the canvas`).toEqual([true, true, true, true]);
        }
    });

    test('[ACMS-BLD-0002][ACMS-FLOW-0022] a block leaves after a question, the document goes whole on saving, leaving with unsaved changes asks', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const version = await root.getAttribute('data-version');
        const settings = await entered(page);
        const question = page.locator('#confirm');
        const drop = async (answer) => {
            await canvas(page).locator(READY).first().click();
            await page.locator('.gjs-toolbar-item').last().click();
            await expect(question).toBeVisible();
            await expect(question.locator('[data-confirm-text]')).toHaveText(blocks[0].question);
            await question.locator(answer).click();
        };

        await drop('button.secondary');
        await expect(canvas(page).locator(READY), 'a declined question keeps the block').toHaveCount(blocks.length);
        await drop('button.danger');
        await expect(canvas(page).locator(READY)).toHaveCount(blocks.length - 1);

        await page.click('[data-exit]');
        await expect(question, 'leaving with unsaved changes asks').toBeVisible();
        await question.locator('button.secondary').click();
        await expect(page).toHaveURL(/\/builder$/);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent).toHaveLength(1);
        expect(sent[0], 'the whole document goes: the version it opened, the settings of the page and the blocks it keeps in order with their values and style').toEqual({ version, settings, blocks: blocks.slice(1).map((block) => ({ id: block.id, type: block.type, values: block.values, style: block.style, name: block.name, window: block.window })) });

        await page.click('[data-exit]');
        await expect(page, 'leaving after saving goes without a question').toHaveURL(/\/admin\/pages\/\d+$/);
    });

    test('[ACMS-BLD-0002][ACMS-FLOW-0022] a block moves by dragging its layer', async ({ page }) => {
        const blocks = JSON.parse(await page.locator('[data-builder]').getAttribute('data-blocks'));
        const layers = page.locator('[data-layers] .gjs-layer-name:visible');
        await page.locator('[data-layers] .gjs-layer-caret').first().click();
        await expect(layers).toHaveCount(blocks.length + 1);

        const to = await carry(page, page.locator('[data-layers] [data-toggle-move]:visible').last(), page.locator('[data-layers] .gjs-layer:visible').nth(1));
        await hold(page, to.y);
        await page.mouse.up();

        const order = blocks.map((block) => block.anchor);
        await expect.poll(() => canvas(page).locator(READY).evaluateAll((nodes) => nodes.map((node) => node.id))).toEqual([order.at(-1), ...order.slice(0, -1)]);
    });

    test('[ACMS-BLD-0025][ACMS-FLOW-0022] a selected block goes down and up, duplicates under itself and takes a block of the library under itself', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const kinds = JSON.parse(await root.getAttribute('data-types'));
        const kind = kinds.find((one) => one.type === 'text') ?? kinds[0];
        const ready = canvas(page).locator(READY);
        const order = () => ready.evaluateAll((nodes) => nodes.map((node) => node.id));
        const act = (action) => page.locator(`.gjs-toolbar-item[data-action="${action}"]`).click();
        const anchors = blocks.map((block) => block.anchor);
        const library = page.locator('[data-library]');
        const dialog = page.locator('#record');

        await ready.first().click();
        await act('down');
        await expect.poll(order, 'down puts the block after the next one').toEqual([anchors[1], anchors[0], ...anchors.slice(2)]);
        await act('up');
        await expect.poll(order, 'up puts it back').toEqual(anchors);

        await act('copy');
        await expect(ready, 'the copy goes under the block').toHaveCount(blocks.length + 1);
        await act('add');
        await expect(library, 'adding opens the library of blocks').toBeVisible();
        await library.locator(`[data-library-type="${kind.type}"]`).click();
        await expect(dialog).toBeVisible();
        await dialog.locator('input[name="value[title]"]').fill('Fiber to every flat');
        await dialog.locator('form > button[type="submit"]').click();
        await expect(dialog).toBeHidden();
        await expect(ready.nth(2).locator('h1, h2').first(), 'the block of the library goes under the selected copy').toHaveText('Fiber to every flat');

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks.slice(0, 3), 'the copy is a new block with the values and the style of the block').toEqual([
            { id: blocks[0].id, type: blocks[0].type, values: blocks[0].values, style: blocks[0].style, name: blocks[0].name, window: blocks[0].window },
            { id: null, type: blocks[0].type, values: blocks[0].values, style: blocks[0].style, name: '', window: blocks[0].window },
            { id: null, type: kind.type, values: { title: 'Fiber to every flat' }, style: {}, name: '', window: false },
        ]);
    });

    test('[ACMS-BLD-0054][ACMS-BLD-0055][ACMS-FLOW-0022] the panel and the library show the blocks by category, a tile of the library is the block in the design of the site', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const kinds = JSON.parse(await root.getAttribute('data-types'));
        const free = await root.getAttribute('data-free');
        const categories = [...new Map(kinds.map(({ category }) => [category.id, category.label]))];
        const library = page.locator('[data-library]');
        const tiles = library.locator('[data-library-type]');
        const listed = (some) => some.map(({ type }) => type);
        const shown = () => library.locator('[data-library-type]:visible').evaluateAll((nodes) => nodes.map((node) => node.dataset.libraryType));

        for (const [at, [id, label]] of categories.entries()) {
            const group = page.locator('[data-palette] .gjs-block-category').nth(at);
            await expect(group.locator('.gjs-title')).toHaveText(label);
            await expect(group.locator('.gjs-block svg'), 'a tile of the panel carries an icon').toHaveCount(kinds.filter(({ category }) => category.id === id).length);
        }

        await canvas(page).locator(READY).first().click();
        await page.locator('.gjs-toolbar-item[data-action="add"]').click();
        await expect.poll(shown).toEqual(listed(kinds));
        const drawn = kinds.find(({ type }) => type === 'text') ?? kinds.find(({ type }) => type !== free);
        const preview = library.locator(`[data-library-type="${drawn.type}"]`).frameLocator('iframe');
        await expect(preview.locator('main .site-heading'), 'the block stands on the site frame').toBeVisible();
        const look = (node) => {
            const { fontFamily } = node.ownerDocument.defaultView.getComputedStyle(node);
            return [fontFamily, node.ownerDocument.defaultView.getComputedStyle(node.ownerDocument.documentElement).getPropertyValue('--primary')];
        };
        expect(await preview.locator('.site-heading').evaluate(look), 'the preview takes the styles and the brand colour of the site').toEqual(await canvas(page).locator('.site-heading').first().evaluate(look));
        await expect(library.locator(`[data-library-type="${free}"] iframe`), 'a block that draws nothing keeps its icon').toHaveCount(0);

        const [id, label] = categories.at(-1);
        await library.locator('.tab', { hasText: label }).click();
        await expect.poll(shown, 'a tab leaves the blocks of its category').toEqual(listed(kinds.filter(({ category }) => category.id === id)));
        await library.locator('.modal-close').click();
        await page.locator('.gjs-toolbar-item[data-action="add"]').click();
        await expect.poll(shown, 'the window opens with all the blocks').toEqual(listed(kinds));
        await expect(tiles.first()).toBeVisible();
    });

    test('[ACMS-BLD-0003][ACMS-FLOW-0022] a ready block takes its values from the dialog, the canvas shows the block the server draws, saving sends them', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const at = blocks.findIndex((block) => block.dialog && block.values.title);
        test.skip(at < 0, 'the page has no ready block with a title');
        const target = blocks[at];
        const heading = canvas(page).locator(`#${target.anchor}`).locator('h1, h2').first();
        const dialog = page.locator('#record');

        await canvas(page).locator(`#${target.anchor}`).click();
        await page.locator('.gjs-toolbar-item[data-action="edit"]').click();
        await expect(dialog).toBeVisible();
        await expect(dialog.locator('input[name="value[title]"]'), 'the dialog shows the values of the block').toHaveValue(target.values.title);
        await dialog.locator('input[name="value[title]"]').fill('Fiber to every flat');
        await dialog.locator('form > button[type="submit"]').click();
        await expect(dialog).toBeHidden();
        await expect(heading, 'the canvas shows the block with the new values').toHaveText('Fiber to every flat');

        await page.click('[data-undo]');
        await expect(heading, 'undo brings the values back').toHaveText(target.values.title);
        await page.click('[data-redo]');
        await expect(heading).toHaveText('Fiber to every flat');

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[at].values.title, 'saving sends the values of the dialog').toBe('Fiber to every flat');
    });

    test('[ACMS-BLD-0053][ACMS-PAGE-0042][ACMS-FLOW-0022] a text of a ready block changes on the canvas, a refused one stays typed, undo returns the one before', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const at = blocks.findIndex((block) => block.type === 'text' && block.values.title && block.values.text);
        test.skip(at < 0, 'the page has no text block with a title');
        const target = blocks[at];
        const block = canvas(page).locator(`#${target.anchor}`);
        const field = (path) => block.locator(`[data-field="${path}"]`);
        const bar = page.locator('[data-marks]');
        const heading = canvas(page).locator('.site-section', { hasText: 'Fiber to every flat' });
        const away = () => page.locator('.builder-side .builder-heading').first().click();

        await field('title').dblclick();
        await expect(field('title')).toHaveAttribute('contenteditable', 'plaintext-only');
        await expect(bar, 'a plain text takes no marks').toBeHidden();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('Fiber to every flat');
        await page.keyboard.press('Enter');
        await expect(field('title'), 'Enter ends the change of a line').not.toHaveAttribute('contenteditable');
        await expect(heading).toHaveCount(1);

        await field('text').dblclick();
        await expect(bar).toBeVisible();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('Call {{core.none_such}} now');
        await away();
        await expect(bar).toBeHidden();
        await expect(page.locator('[data-status]'), 'an unknown value is refused with its reason').toContainText('{{core.none_such}}');
        await expect(field('text'), 'the refused text stays on the canvas').toHaveText('Call {{core.none_such}} now');
        caught = caught.filter((fault) => !/status of 422|^\{"message":/.test(fault));

        await field('text').dblclick();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('Call us');
        await page.keyboard.press('ControlOrMeta+A');
        await bar.locator('[data-editor-mark="bold"]').click();
        await bar.locator('[data-marks-link]').fill('/tariffs');
        await away();
        await expect(field('text').locator('strong'), 'the canvas shows the text the server draws').toHaveText('Call us');
        await expect(field('text').locator('a[href="/tariffs"]')).toHaveText('Call us');
        await expect(page.locator('[data-status]')).toBeHidden();

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[at].values.title).toBe('Fiber to every flat');
        expect(sent[0].blocks[at].values.text, 'saving sends the markup of the text').toMatch(/^(\*\*\[Call us\]\(\/tariffs\)\*\*|\[\*\*Call us\*\*\]\(\/tariffs\))$/);

        await field('title').dblclick();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('Another title');
        await away();
        await expect(field('title')).toHaveText('Another title');
        await page.click('[data-undo]');
        await expect(field('title'), 'undo returns the text before').toHaveText('Fiber to every flat');
        await page.click('[data-redo]');
        await expect(field('title')).toHaveText('Another title');
    });

    test('[ACMS-BLD-0053][ACMS-FLOW-0022] a cell of a list changes on the canvas in its own row, an answer stands open', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const kinds = JSON.parse(await root.getAttribute('data-types'));
        test.skip(!kinds.some(({ type }) => type === 'questions'), 'the instance has no block of questions');
        const dialog = page.locator('#record');
        const ready = canvas(page).locator(READY);
        const { length: count } = JSON.parse(await root.getAttribute('data-blocks'));

        await ready.first().click();
        await page.locator('.gjs-toolbar-item[data-action="add"]').click();
        await page.locator('[data-library] [data-library-type="questions"]').click();
        await expect(dialog).toBeVisible();
        for (const [row, [question, answer]] of [['How fast?', 'A day'], ['How much?', 'Free']].entries()) {
            await dialog.locator(`[name="value[pairs][${row}][question]"]`).fill(question);
            await dialog.locator(`[name="value[pairs][${row}][answer]"]`).fill(answer);
        }
        await dialog.locator('form > button[type="submit"]').click();
        await expect(ready).toHaveCount(count + 1);
        const question = ready.nth(1).locator('[data-field="pairs.1.question"]');
        const answer = ready.nth(1).locator('[data-field="pairs.1.answer"]');

        await expect(answer, 'the canvas shows the answer without opening the question').toBeVisible();
        await question.dblclick();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('What is the price?');
        await answer.dblclick();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('Nothing at all');
        await page.locator('.builder-side .builder-heading').first().click();
        await expect(question).toHaveText('What is the price?');
        await expect(answer).toHaveText('Nothing at all');

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[1].values.pairs)).toEqual([{ question: 'How fast?', answer: 'A day' }, { question: 'What is the price?', answer: 'Nothing at all' }]);
    });

    test('[ACMS-BLD-0008][ACMS-FLOW-0022] the picture of a block comes from the panel of pictures: an upload goes first, a click puts it into the field', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const at = blocks.findIndex((block) => block.type === 'hero');
        test.skip(at < 0, 'the page has no hero block');
        const target = blocks[at];
        const dialog = page.locator('#record');
        const panel = page.locator('[data-pictures-panel]');
        const refusal = panel.locator('[data-pictures-refusal]');
        const assets = panel.locator('.gjs-am-asset');
        const upload = (name, buffer) => panel.locator('input[type="file"]').setInputFiles({ name, mimeType: 'image/png', buffer });

        await canvas(page).locator(`#${target.anchor}`).click();
        await page.locator('.gjs-toolbar-item[data-action="edit"]').click();
        await expect(dialog).toBeVisible();
        await dialog.locator('[data-picture-pick]').click();
        await expect(panel, 'the panel opens over the dialog').toBeVisible();
        const listed = await assets.count();

        await upload('fake.png', Buffer.from('not a picture'));
        await expect(refusal, 'a file other than a photo is refused with its reason').toBeVisible();
        caught = caught.filter((fault) => !/status of 422|^\{"message":/.test(fault));
        await upload('fiber.png', Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64'));
        await expect(assets, 'the upload goes first').toHaveCount(listed + 1);
        await expect(refusal).toBeHidden();

        await assets.first().click();
        await expect(panel).toBeHidden();
        await expect(dialog, 'the choice goes back to the dialog').toBeVisible();
        const name = await dialog.locator('input[type="hidden"][name="value[picture]"]').inputValue();
        expect(name).toMatch(/^[0-9a-f]{32}\.webp$/);
        await expect(dialog.locator('[data-picture] .picture-preview img')).toBeVisible();
        await dialog.locator('[data-picture-drop]').click();
        await expect(dialog.locator('input[type="hidden"][name="value[picture]"]'), 'the field lets the picture go without closing the dialog').toHaveValue('');
        await expect(dialog.locator('[data-picture] .picture-preview')).toBeHidden();
        await dialog.locator('[data-picture-pick]').click();
        await assets.first().click();
        await expect(panel).toBeHidden();
        await dialog.locator('form > button[type="submit"]').click();
        await expect(dialog).toBeHidden();
        await expect(canvas(page).locator(`#${target.anchor} img`), 'the canvas shows the chosen picture').toHaveAttribute('src', new RegExp(`${name}$`));

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[at].values.picture, 'saving sends the name of the chosen picture').toBe(name);

        const settings = page.locator('[data-settings]');
        await page.click('[data-settings-open]');
        await settings.locator('[data-picture-pick]').click();
        await assets.first().click();
        await expect(settings.locator('.picture-preview img'), 'the picture of the page comes from the same panel').toBeVisible();
        await settings.locator('[name="title"]').press('Enter');
        await page.click('[data-save-document]');
        await expect.poll(() => sent.length).toBe(2);
        expect(sent[1].settings.card, 'the settings keep the picture after Enter in a field').toBe(name);
        await settings.locator('[data-picture-drop]').click();
        expect((await entered(page)).card).toBe('');
    });

    test('[ACMS-BLD-0003][ACMS-FLOW-0022] a block of the panel takes its place by dragging after its dialog, saving numbers it', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const kinds = JSON.parse(await root.getAttribute('data-types'));
        const kind = kinds.find((one) => one.type === 'text') ?? kinds[0];
        const dialog = page.locator('#record');
        const ready = canvas(page).locator(READY);
        const drag = async () => {
            const place = await carry(page, page.locator(`[data-palette] [data-type="${kind.type}"]`), ready.first());
            await hold(page, place.y);
            await page.mouse.up();
            await expect(dialog, 'a dropped block asks for its values').toBeVisible();
        };

        await drag();
        await dialog.locator('.modal-close').click();
        await expect(ready, 'a closed dialog places no block').toHaveCount(blocks.length);

        await drag();
        await dialog.locator('input[name="value[title]"]').fill('Fiber to every flat');
        await dialog.locator('form > button[type="submit"]').click();
        await expect(dialog).toBeHidden();
        await expect(ready).toHaveCount(blocks.length + 1);
        await expect(ready.first().locator('h1, h2').first(), 'the block takes the place it was dropped at').toHaveText('Fiber to every flat');

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0], 'saving sends the new block with its type').toMatchObject({ id: null, type: kind.type, values: { title: 'Fiber to every flat' } });
        await expect(ready.first(), 'the saved block takes its number').toHaveAttribute('id', 'block-900');

        await page.click('[data-undo]');
        await expect(ready, 'saving starts the history anew').toHaveCount(blocks.length + 1);
    });

    test('[ACMS-BLD-0006][ACMS-FLOW-0022] a block takes its style from the panel, the computer rules go for every width, a phone rule goes over them', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const plain = (block) => Object.entries(block.style['']?.desktop ?? {}).find(([name]) => !name.startsWith('--'));
        const styled = blocks.findIndex(plain);
        const block = canvas(page).locator(READY).first();
        const property = (name) => page.locator(`[data-style-panel] .gjs-sm-property__${name} input`);
        const set = async (sector, name, value) => {
            if (!(await property(name).isVisible())) {
                await page.locator(`[data-style-panel] .gjs-sm-sector__${sector} .gjs-sm-sector-title`).click();
            }
            await property(name).fill(value);
            await property(name).press('Enter');
        };

        if (styled >= 0) {
            const stored = canvas(page).locator(`#${blocks[styled].anchor}`);
            const [name, value] = plain(blocks[styled]);
            const declared = await stored.evaluate((node, [one, given]) => {
                const probe = node.ownerDocument.createElement(node.localName);
                probe.style.setProperty(one, given);
                node.parentElement.append(probe);
                const shown = getComputedStyle(probe).getPropertyValue(one);
                probe.remove();
                return shown;
            }, [name, value]);
            await expect(stored, 'the canvas shows the stored style of a block').toHaveCSS(name, declared);
        }

        await block.click();
        await set('text', 'color', '#112233');
        await expect(block, 'the canvas shows the style of the panel').toHaveCSS('color', 'rgb(17, 34, 51)');

        const before = await block.evaluate((node) => getComputedStyle(node).paddingTop);
        await page.click('[data-screen="phone"]');
        await set('spacing', 'padding-top', '48');
        await expect(block, 'a phone rule goes over the computer rules').toHaveCSS('padding-top', '48px');
        await expect(block).toHaveCSS('color', 'rgb(17, 34, 51)');
        await page.click('[data-screen="desktop"]');
        await expect(block, 'a phone rule stays on its width').toHaveCSS('padding-top', before);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0].style, 'saving sends the rules of every width').toEqual({ ...blocks[0].style, '': { ...blocks[0].style[''], desktop: { ...blocks[0].style['']?.desktop, color: '#112233' }, phone: { ...blocks[0].style['']?.phone, 'padding-top': '48px' } } });
        if (styled > 0) {
            expect(sent[0].blocks[styled].style, 'saving keeps the style of other blocks').toEqual(blocks[styled].style);
        }
    });

    test('[ACMS-PAGE-0045][ACMS-UI-0205][ACMS-BLD-0006][ACMS-FLOW-0022] a block takes a font of the panel with the faces of its design, the canvas shows it at once, saving sends its word, clearing returns the font of the site', async ({ page }) => {
        const blocks = JSON.parse(await page.locator('[data-builder]').getAttribute('data-blocks'));
        const block = canvas(page).locator(READY).first();
        const sector = page.locator('[data-style-panel] .gjs-sm-sector__text');
        const font = sector.locator('.gjs-sm-property__font-family');
        const face = () => block.evaluate((node) => {
            const style = getComputedStyle(node);
            return ['font-family', '--font', '--font-display'].map((name) => style.getPropertyValue(name).trim().replaceAll(/["']/g, '').split(',')[0]);
        });
        const loaded = () => block.evaluate((node) => [...node.ownerDocument.fonts].some(({ family, status }) => family.replaceAll(/["']/g, '') === 'Oswald' && status === 'loaded'));

        await block.click();
        const before = await face();
        if (!(await font.isVisible())) {
            await sector.locator('.gjs-sm-sector-title').click();
        }
        expect(await loaded(), 'a font nobody chose stays on the server').toBe(false);
        await font.locator('select').selectOption({ label: 'Oswald' });
        await expect.poll(face, 'the font goes to the texts and the headings of the design').toEqual(['Oswald', 'Oswald', 'Oswald']);
        await expect.poll(loaded, 'the canvas loads the file of the font').toBe(true);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0].style[''].desktop, 'saving sends the word of the font alone').toEqual({ ...blocks[0].style['']?.desktop, 'font-family': 'oswald' });

        await font.locator('.gjs-sm-clear').first().click();
        await expect.poll(face, 'clearing returns the faces of the design').toEqual(before);
    });

    test('[ACMS-PAGE-0045][ACMS-BLD-0043][ACMS-FLOW-0022] a free block grows down to its text when the wide font of the text loads', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const text = body.locator('> [data-element]');
        const sector = page.locator('[data-style-panel] .gjs-sm-sector__text');
        let release;
        const held = new Promise((resolve) => { release = resolve; });
        await page.route(/\/unbounded-[^/]+\.woff2$/, async (route) => {
            await held;
            await route.continue();
        });

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="text"]', { x: room.x + room.width / 2, y: room.y + room.height / 2 });
        await text.dblclick();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('Fiber to every flat of the house and the village behind the river. '.repeat(12));
        await ready.last().click();
        await text.click();
        if (!(await sector.locator('.gjs-sm-property__font-family').isVisible())) {
            await sector.locator('.gjs-sm-sector-title').click();
        }
        await sector.locator('.gjs-sm-property__font-family select').selectOption({ label: 'Unbounded' });
        const narrow = await still(text);
        release();
        await expect.poll(async () => (await text.boundingBox()).height, 'the wide font takes more lines').toBeGreaterThan(narrow.height);
        await expect.poll(async () => {
            const [shown, block] = [await text.boundingBox(), await ready.first().boundingBox()];
            return shown.y + shown.height - block.y - block.height;
        }, 'the block ends under the text').toBeLessThanOrEqual(1);
    });

    test('[ACMS-PAGE-0027][ACMS-BLD-0006][ACMS-FLOW-0022] a block takes a background picture of the panel under its shade, saving sends the name of the picture', async ({ page }) => {
        const block = canvas(page).locator(READY).first();
        const sector = page.locator('[data-style-panel] .gjs-sm-sector__background');
        const panel = page.locator('[data-pictures-panel]');
        const shade = sector.locator('.gjs-sm-property__--overlay input').first();

        await block.click();
        if (!(await shade.isVisible())) {
            await sector.locator('.gjs-sm-sector-title').click();
        }
        await sector.locator('.gjs-sm-property__--picture-src button').click();
        await expect(panel, 'the picture field opens the panel of pictures').toBeVisible();
        await panel.locator('input[type="file"]').setInputFiles({ name: 'fiber.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64') });
        await panel.locator('.gjs-am-asset').first().click();
        await expect(panel, 'a click on a picture takes it').toBeHidden();
        await expect.poll(() => block.evaluate((node) => getComputedStyle(node).backgroundImage), 'the canvas shows the picture').toMatch(/url\(".+\.webp"\)/);
        await expect(block, 'the picture fills the block').toHaveCSS('background-size', /^cover\b/);

        await shade.fill('rgba(0, 0, 0, 0.5)');
        await shade.press('Enter');
        await expect.poll(() => block.evaluate((node) => getComputedStyle(node).backgroundImage), 'the shade goes over the picture').toMatch(/^none, linear-gradient\(rgba\(0, 0, 0, 0\.5\), rgba\(0, 0, 0, 0\.5\)\), url\(/);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0].style[''].desktop, 'saving sends the name of the picture with its shade and fill').toMatchObject({
            'background-image': expect.stringMatching(/^[0-9a-f]{32}\.webp$/),
            '--overlay': 'rgba(0,0,0,0.5)',
            'background-size': 'cover',
            'background-position': 'center',
            'background-repeat': 'no-repeat',
        });
    });

    test('[ACMS-PAGE-0039][ACMS-BLD-0049][ACMS-FLOW-0022] a block takes a gradient of the panel with its colors, a phone turns it, clearing returns the background of the block', async ({ page }) => {
        const blocks = JSON.parse(await page.locator('[data-builder]').getAttribute('data-blocks'));
        const block = canvas(page).locator(READY).first();
        const sector = page.locator('[data-style-panel] .gjs-sm-sector__background');
        const shape = sector.locator('.gjs-sm-property__--gradient select');
        const angle = sector.locator('.gjs-sm-property__--gradient-angle input');
        const stops = sector.locator('.gjs-sm-property__--gradient-stops');
        const layer = stops.locator('.gjs-sm-layer');
        const image = () => block.evaluate((node) => getComputedStyle(node).backgroundImage);
        const set = async (input, value) => {
            await input.fill(value);
            await input.press('Enter');
        };

        await block.click();
        if (!(await shape.isVisible())) {
            await sector.locator('.gjs-sm-sector-title').click();
        }
        const before = await image();
        await expect(stops, 'the colors wait for a gradient').toBeHidden();
        await expect(angle).toBeHidden();

        await shape.selectOption({ index: 2 });
        await expect.poll(image, 'a gradient shows at once').toMatch(/^linear-gradient\((180deg, )?rgba\(0, 0, 0, 0\), rgba\(0, 0, 0, 0\.5\)\)/);
        await expect(layer, 'the colors of the gradient stand in the panel').toHaveCount(2);
        await set(angle, '45');
        await layer.nth(1).locator('[data-label]').click();
        await set(layer.nth(1).locator('.gjs-sm-property__--gradient-stops-color input').first(), '#112233');
        await set(layer.nth(1).locator('.gjs-sm-property__--gradient-stops-at input').first(), '80');
        await expect.poll(image).toMatch(/^linear-gradient\(45deg, rgba\(0, 0, 0, 0\), rgb\(17, 34, 51\) 80%\)/);

        await page.click('[data-screen="phone"]');
        await set(angle, '90');
        await expect.poll(image, 'a phone turns the gradient and keeps its colors').toMatch(/^linear-gradient\(90deg, rgba\(0, 0, 0, 0\), rgb\(17, 34, 51\) 80%\)/);
        await page.click('[data-screen="desktop"]');
        await expect.poll(image).toMatch(/^linear-gradient\(45deg/);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0].style[''], 'saving sends the kind of the gradient by its word').toEqual({
            ...blocks[0].style[''],
            desktop: { ...blocks[0].style['']?.desktop, '--gradient': 'linear', '--gradient-angle': '45deg', '--gradient-stops': 'rgba(0,0,0,0), #112233 80%' },
            phone: { ...blocks[0].style['']?.phone, '--gradient-angle': '90deg' },
        });

        await shape.selectOption({ index: 3 });
        await expect.poll(image).toMatch(/^radial-gradient\(rgba\(0, 0, 0, 0\), rgb\(17, 34, 51\) 80%\)/);
        await expect(angle, 'a radial gradient has no angle').toBeHidden();
        await sector.locator('.gjs-sm-property__--gradient > .gjs-sm-label [data-clear-style]').click();
        await expect.poll(image, 'clearing returns the background of the block').toBe(before);
    });

    test('[ACMS-BLD-0004][ACMS-FLOW-0022] a free block takes its elements by dragging, its text changes in place, an element takes its link and style, saving sends the tree', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = canvas(page).locator('.site-free-body').first();
        const property = (name) => page.locator(`[data-style-panel] .gjs-sm-property__${name} input`);
        const drag = async (from, to, below = false) => {
            await carry(page, page.locator(`[data-palette] ${from}`), to, below);
            await expect.poll(() => page.locator('.gjs-placeholder').evaluateAll((nodes) => nodes.some((node) => node.style.display === 'block')), 'the placeholder shows the place before the release').toBe(true);
            await page.mouse.up();
        };

        const stored = blocks.findIndex((block) => block.type === free && block.values.elements);
        if (stored >= 0) {
            const tree = JSON.parse(blocks[stored].values.elements);
            await expect(canvas(page).locator(`#${blocks[stored].anchor} [data-element]`), 'the canvas shows the elements of a stored free block').toHaveCount(JSON.stringify(tree).match(/"key":/g).length);
            const sent = await saving(page);
            await page.click('[data-save-document]');
            await expect(page.locator('[data-status]')).toHaveText('saved');
            expect(JSON.parse(sent[0].blocks[stored].values.elements), 'an untouched free block goes back with its tree').toEqual(tree);
            expect(sent[0].blocks[stored].style).toEqual(blocks[stored].style);
        }

        await drag(`[data-type="${free}"]`, ready.first());
        await expect(ready, 'a free block takes its place without a dialog').toHaveCount(blocks.length + 1);
        await expect(page.locator('#record')).toBeHidden();
        await expect(ready.first()).toHaveClass(/site-free/);

        await drag('[data-element-kind="text"]', body);
        await expect(body.locator('[data-element]')).toHaveCount(1);
        const room = await body.boundingBox();
        await drop(page, '[data-element-kind="button"]', { x: room.x + room.width / 4, y: room.y + room.height * 3 / 4 });
        await expect(body.locator('[data-element]'), 'the elements go into the free block').toHaveCount(2);

        const text = body.locator('.prose[data-element]');
        await text.dblclick();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('Fiber to every flat');
        await page.keyboard.press('ControlOrMeta+A');
        await page.locator('.gjs-rte-action').first().click();
        await expect(text.locator('b, strong'), 'the text takes the bold of the editor in place').toHaveText('Fiber to every flat');

        await body.locator('a.button').dblclick();
        await page.keyboard.press('ControlOrMeta+A');
        await page.keyboard.type('Ask a question');
        await text.click();
        await expect(body.locator('a.button'), 'the label takes the words with their spaces').toHaveText('Ask a question');
        await body.locator('a.button').click();
        await page.locator('[data-traits-panel] input').first().fill('https://t.me/fiber');
        await page.locator('[data-traits-panel] input').first().press('Tab');
        await expect(body.locator('a.button')).toHaveAttribute('href', 'https://t.me/fiber');

        await text.click();
        if (!(await property('color').isVisible())) {
            await page.locator('[data-style-panel] .gjs-sm-sector__text .gjs-sm-sector-title').click();
        }
        await property('color').fill('#112233');
        await property('color').press('Enter');
        await expect(text, 'an element takes the style of the panel').toHaveCSS('color', 'rgb(17, 34, 51)');

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        const [placed] = sent[0].blocks;
        expect(placed, 'saving sends the free block with the style of its elements by their keys').toMatchObject({ id: null, type: free, style: { e1: { desktop: { color: '#112233' } } } });
        expect(JSON.parse(placed.values.elements), 'saving sends the tree of the elements').toEqual([
            { kind: 'text', key: 'e1', paragraphs: [[{ text: 'Fiber to every flat', bold: true }]] },
            { kind: 'button', key: 'e2', label: 'Ask a question', link: 'https://t.me/fiber' },
        ]);
    });

    test('[ACMS-BLD-0004][ACMS-FLOW-0022] an element of the panel dropped between the blocks takes a new free block at its place', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const labels = Object.fromEntries(JSON.parse(await root.getAttribute('data-elements')).map(({ kind, label }) => [kind, label]));
        const ready = canvas(page).locator(READY);

        const place = await carry(page, page.locator('[data-palette] [data-element-kind="text"]'), ready.first());
        await hold(page, place.y);
        await page.mouse.up();
        await expect(ready, 'the element takes a free block').toHaveCount(blocks.length + 1);
        await expect(page.locator('#record')).toBeHidden();
        await expect(ready.first()).toHaveClass(/site-free/);
        await expect(ready.first().locator('.site-free-body > [data-element]')).toHaveText(labels.text);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0], 'saving sends the free block in the place of the drop').toMatchObject({ id: null, type: free });
        expect(JSON.parse(sent[0].blocks[0].values.elements)).toEqual([{ kind: 'text', key: 'e1', paragraphs: [[{ text: labels.text }]] }]);

        const below = await carry(page, page.locator('[data-palette] [data-element-kind="picture"]'), ready.nth(1));
        await hold(page, below.y);
        await page.mouse.up();
        await expect(page.locator('[data-pictures-panel]'), 'a dropped picture opens the panel of pictures').toBeVisible();
        await expect(ready.nth(1).locator('.site-free-body > img[data-element]')).toHaveCount(1);
    });

    test('[ACMS-BLD-0040][ACMS-BLD-0042][ACMS-BLD-0043][ACMS-PAGE-0033][ACMS-FLOW-0022] an element of a free block stands where it is dropped, goes by the mouse and the arrows, takes its size by the edges, a phone keeps a place of its own', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const text = body.locator('.prose[data-element]');

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);

        const room = await still(body);
        await drop(page, '[data-element-kind="text"]', { x: room.x + room.width / 4, y: room.y + room.height / 3 });
        await expect(text).toHaveCSS('position', 'absolute');
        await stands(text, { x: room.x + room.width / 4, y: room.y + room.height / 3 }, 'the element stands at the pointer of the drop');
        expect((await body.boundingBox()).height, 'the block keeps the height it was shown with').toBeCloseTo(room.height, -1);

        const before = await text.boundingBox();
        await pull(page, { x: before.x + before.width / 2, y: before.y + before.height / 2 }, { x: 60, y: 70 });
        await stands(text, { x: before.x + 60, y: before.y + 70 }, 'the element goes with the mouse');

        const set = await used(text);
        await page.keyboard.press('ArrowRight');
        await page.keyboard.press('Shift+ArrowUp');
        await expect.poll(async () => Math.round((await used(text)).left - set.left), 'an arrow moves the element by a pixel').toBe(1);
        expect(Math.round((await used(text)).top - set.top), 'an arrow with Shift moves it by ten').toBe(-10);

        const edge = await page.locator('.gjs-resizer-h-cr').boundingBox();
        await pull(page, { x: edge.x + edge.width / 2, y: edge.y + edge.height / 2 }, { x: -40, y: 0 });
        await expect.poll(async () => Math.round((await text.boundingBox()).width - before.width), 'the edge takes the width of the element').toBeLessThan(-30);

        const place = await used(text);
        await page.click('[data-screen="phone"]');
        await expect.poll(async () => (await used(text)).left, 'the place is a share of the width').toBeLessThan(place.left);
        const narrow = await still(text);
        const floor = await ready.first().boundingBox();
        await pull(page, { x: narrow.x + narrow.width / 2, y: narrow.y + 8 }, { x: 0, y: floor.y + floor.height - narrow.y });
        await expect.poll(async () => (await ready.first().boundingBox()).height, 'the block grows down to the element').toBeGreaterThan(floor.height + 10);
        await page.click('[data-screen="desktop"]');
        await expect.poll(async () => Object.values(await used(text)).map(Math.round), 'the place of a phone stays on its width').toEqual(Object.values(place).map(Math.round));

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        const share = expect.stringMatching(/^\d+(\.\d+)?%$/);
        const pixels = expect.stringMatching(/^\d+px$/);
        expect(sent[0].blocks[0].style, 'saving sends the places of every width and the height of the block').toEqual({
            '': { desktop: { 'min-height': pixels }, phone: { 'min-height': pixels } },
            e1: { desktop: { position: 'absolute', left: share, top: pixels, width: share }, phone: { position: 'absolute', left: share, top: pixels } },
        });
    });

    test('[ACMS-BLD-0043][ACMS-FLOW-0022] a free block grows down to the picture of its element when it loads, on every width', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const picture = ready.first().locator('.site-free-body > img[data-element]');
        const panel = page.locator('[data-pictures-panel]');
        const tall = await page.evaluate(() => Object.assign(document.createElement('canvas'), { width: 100, height: 400 }).toDataURL('image/png').split(',')[1]);

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(ready.first().locator('.site-free-body'));
        await drop(page, '[data-element-kind="picture"]', { x: room.x + room.width / 4, y: room.y + room.height / 2 });
        await expect(panel).toBeVisible();
        const listed = await panel.locator('.gjs-am-asset').count();
        await panel.locator('input[type="file"]').setInputFiles({ name: 'tall.png', mimeType: 'image/png', buffer: Buffer.from(tall, 'base64') });
        await expect(panel.locator('.gjs-am-asset')).toHaveCount(listed + 1);
        await panel.locator('.gjs-am-asset').first().click();
        await expect(panel).toBeHidden();

        await expect.poll(() => picture.evaluate((node) => node.offsetHeight / node.offsetWidth), 'the element shows the chosen picture').toBeCloseTo(4, 0);
        for (const screen of ['desktop', 'phone']) {
            await page.click(`[data-screen="${screen}"]`);
            await still(picture);
            await expect.poll(async () => {
                const [shown, block] = [await picture.boundingBox(), await ready.first().boundingBox()];
                return shown.y + shown.height - block.y - block.height;
            }, `the block ends under the picture on the width ${screen}`).toBeLessThanOrEqual(1);
        }
    });

    test('[ACMS-PAGE-0030][ACMS-PAGE-0033][ACMS-BLD-0043][ACMS-BLD-0057][ACMS-FLOW-0022] an element turned by the panel takes its size along its own sides, the block grows down to it, a shadow fills in what the owner left out', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const figure = body.locator('> [data-element]');
        const property = (name) => page.locator(`[data-style-panel] .gjs-sm-property__${name}`).first();
        const set = async (sector, name, value) => {
            const input = property(name).locator('input').first();
            if (!(await input.isVisible())) {
                await page.locator(`[data-style-panel] .gjs-sm-sector__${sector} .gjs-sm-sector-title`).click();
            }
            await input.fill(value);
            await input.press('Enter');
        };

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="rectangle"]', { x: room.x + room.width / 2, y: room.y + room.height / 2 });
        const flat = await still(figure);
        const middle = { x: flat.x + flat.width / 2, y: flat.y + flat.height / 2 };
        await figure.click();

        await set('place', 'rotate', '90');
        await expect(figure).toHaveCSS('rotate', '90deg');
        const upended = await still(figure);
        expect([upended.width, upended.height].map(Math.round), 'the element turns around its middle').toEqual([flat.height, flat.width].map(Math.round));
        expect(Math.abs(upended.y + upended.height / 2 - middle.y)).toBeLessThan(2);

        await figure.click();
        await expect(page.locator('.gjs-resizer-h-cr')).toBeVisible();
        const edge = await page.locator('.gjs-resizer-h-cr').boundingBox();
        expect(Math.abs(edge.y + edge.height / 2 - upended.y - upended.height), 'the edges of the size turn with the element').toBeLessThan(8);
        await pull(page, { x: edge.x + edge.width / 2, y: edge.y + edge.height / 2 }, { x: 0, y: 60 });
        await expect.poll(async () => Math.round((await figure.boundingBox()).height - upended.height), 'the edge takes the size along the side of the element').toBeGreaterThan(50);
        const long = await still(figure);
        expect(Math.abs(long.y - upended.y), 'the opposite side stays').toBeLessThan(3);
        expect(Math.abs(long.x - upended.x)).toBeLessThan(3);

        await set('place', 'top', String(Math.round((await still(body)).height - 40)));
        await expect.poll(async () => {
            const [shown, block] = [await figure.boundingBox(), await ready.first().boundingBox()];
            return shown.y + shown.height - block.y - block.height;
        }, 'the block ends under the turned element').toBeLessThanOrEqual(1);

        await set('decoration', 'box-shadow-blur', '30');
        await expect(figure).toHaveCSS('box-shadow', 'rgba(0, 0, 0, 0.2) 0px 4px 30px 0px');
        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0].style.e1.desktop).toMatchObject({ rotate: '90deg', 'box-shadow': '0px 4px 30px 0px rgba(0,0,0,0.2)' });
        await property('box-shadow').locator('> .gjs-sm-label [data-clear-style]').click();
        await expect(figure).toHaveCSS('box-shadow', 'none');
    });

    test('[ACMS-BLD-0059][ACMS-PAGE-0006][ACMS-FLOW-0022] a text of a free block becomes a heading that takes its style, one of the first level stands in place of the page title, undo returns the text', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const text = body.locator('> [data-element]');
        const title = canvas(page).locator('.site-title .site-heading');
        const role = page.locator('[data-traits-panel] select');
        const size = page.locator('[data-style-panel] .gjs-sm-property__font-size input').first();
        const look = (element) => element.evaluate((node) => {
            const { fontSize, fontWeight } = getComputedStyle(node);
            return { fontSize, fontWeight };
        });

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        await expect(title, 'the page title stands over a block without a heading').toBeVisible();
        const main = await look(title);
        const room = await still(body);
        await drop(page, '[data-element-kind="text"]', { x: room.x + room.width / 2, y: room.y + room.height / 2 });
        await still(text);
        await text.click();
        const plain = await look(text);

        await role.selectOption('1');
        expect(await look(text), 'the heading takes the look of the site').toEqual(main);
        await expect(title, 'the heading stands in place of the page title').toBeHidden();
        await page.click('[data-undo]');
        await expect.poll(() => look(text), 'undo returns the text').toEqual(plain);
        await expect(title).toBeVisible();
        await page.click('[data-redo]');
        await expect(title).toBeHidden();
        await text.click();
        await expect(role).toHaveValue('1');

        await page.locator('[data-style-panel] .gjs-sm-sector__text .gjs-sm-sector-title').click();
        await size.fill('48');
        await size.press('Enter');
        await expect(text, 'the style of the element goes over the look of the heading').toHaveCSS('font-size', '48px');

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[0].values.elements)[0]).toMatchObject({ kind: 'text', level: 1 });
        await role.selectOption('');
        await expect(title, 'a plain text gives the title back').toBeVisible();
    });

    test('[ACMS-PAGE-0044][ACMS-BLD-0058][ACMS-BLD-0043][ACMS-FLOW-0022] an element hidden by the panel and a block hidden by the eye of its layer stay on the canvas see-through, a narrower width shows the block again', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const figure = body.locator('> [data-element]');
        const sector = (name) => page.locator(`[data-style-panel] .gjs-sm-sector__${name}`);
        const visibility = sector('visibility').locator('select');
        const top = sector('place').locator('.gjs-sm-property__top input').first();
        const eye = page.locator('[data-layers] [data-toggle-visible]:visible');
        const hidden = (element, message) => expect(element, message).not.toHaveCSS('mask-image', 'none');
        const shown = (element, message) => expect(element, message).toHaveCSS('mask-image', 'none');
        const height = async (element) => (await still(element)).height;

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="rectangle"]', { x: room.x + room.width / 2, y: room.y + room.height / 2 });
        await still(figure);

        await page.click('[data-screen="phone"]');
        await figure.click();
        await sector('visibility').locator('.gjs-sm-sector-title').click();
        await visibility.selectOption({ index: 1 });
        await hidden(figure, 'a hidden element stays on the canvas see-through');
        const low = await height(ready.first());
        await sector('place').locator('.gjs-sm-sector-title').click();
        await top.fill('900');
        await top.press('Enter');
        await expect(figure).toHaveCSS('top', '900px');
        expect(Math.abs(await height(ready.first()) - low), 'the block does not grow down to a hidden element').toBeLessThan(2);
        await visibility.selectOption({ index: 2 });
        await shown(figure, 'the element is back');
        await expect.poll(() => height(ready.first()), 'the block grows down to the element it shows').toBeGreaterThan(900);
        await visibility.selectOption({ index: 1 });
        await hidden(figure);
        await page.click('[data-screen="desktop"]');
        await shown(figure, 'the element stays seen on the wider width');

        await expect(eye, 'the eye stands at the blocks only').toHaveCount(blocks.length + 1);
        await ready.first().click({ position: { x: 5, y: 5 } });
        await eye.first().click();
        await hidden(ready.first(), 'the eye hides the block');
        await expect(eye.first()).toHaveClass(/gjs-layer-off/);
        await expect(visibility.locator('option:checked'), 'the panel shows what the eye sets').toHaveText(await visibility.locator('option').nth(1).textContent());
        await page.click('[data-screen="phone"]');
        await hidden(ready.first(), 'the block is hidden on the narrower widths too');
        await eye.first().click();
        await shown(ready.first(), 'the narrower width shows the block again');
        await expect(eye.first()).not.toHaveClass(/gjs-layer-off/);
        await page.click('[data-undo]');
        await hidden(ready.first(), 'undo takes the eye back');
        await expect(eye.first()).toHaveClass(/gjs-layer-off/);
        await page.click('[data-redo]');
        await shown(ready.first());
        await page.click('[data-screen="desktop"]');
        await hidden(ready.first());
        await expect(eye.first(), 'the eye follows the width').toHaveClass(/gjs-layer-off/);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0].style).toMatchObject({ '': { desktop: { '--visibility': 'hidden' }, phone: { '--visibility': 'shown' } }, e1: { phone: { '--visibility': 'hidden', top: '900px' } } });
    });

    test('[ACMS-PAGE-0047][ACMS-BLD-0065][ACMS-FLOW-0022] a block takes its appearance from the panel, the canvas plays it once, the delay goes with a chosen one only', async ({ page }) => {
        const block = canvas(page).locator(READY).first();
        const sector = page.locator('[data-style-panel] .gjs-sm-sector__appearance');
        const look = sector.locator('.gjs-sm-property__--appear select');
        const delay = sector.locator('.gjs-sm-property__animation-delay input');
        const played = () => block.evaluate((node) => {
            node.ownerDocument.plays = [];
            node.addEventListener('animationstart', ({ animationName }) => node.ownerDocument.plays.push(animationName));
        });
        const plays = () => block.evaluate((node) => node.ownerDocument.plays);

        await block.click();
        await sector.locator('.gjs-sm-sector-title').click();
        await look.selectOption('none');
        await expect(delay).toBeHidden();
        await expect(block, 'a block without an appearance plays nothing').not.toHaveAttribute('data-appearing');
        await played();
        await look.selectOption('appear-rise');
        await expect.poll(plays, 'the canvas plays the chosen appearance').toEqual(['appear-rise']);
        await expect(block, 'the block stands as before after it').not.toHaveAttribute('data-appearing');
        await expect(block).toHaveCSS('animation-name', 'none');
        await delay.fill('0.3');
        await delay.press('Enter');
        await expect.poll(plays).toEqual(['appear-rise', 'appear-rise']);
        await canvas(page).locator(READY).nth(1).click();
        await expect(look).not.toHaveValue('appear-rise');
        await block.click();
        await expect(look).toHaveValue('appear-rise');

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(await plays(), 'selecting the block plays nothing').toHaveLength(2);
        expect(sent[0].blocks[0].style).toMatchObject({ '': { desktop: { '--appear': 'rise', 'animation-delay': '0.3s' } } });
    });

    test('[ACMS-PAGE-0054][ACMS-BLD-0071][ACMS-FLOW-0022] a block takes its edge and the scroll before its show from the panel, the canvas keeps it at its place, a window and an element take none', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const count = JSON.parse(await root.getAttribute('data-blocks')).length;
        const body = ready.first().locator('.site-free-body');
        const block = ready.nth(1);
        const sector = page.locator('[data-style-panel] .gjs-sm-sector__pin');
        const edge = sector.locator('.gjs-sm-property__--pin select');
        const after = sector.locator('.gjs-sm-property__--pin-after input');
        const framed = page.locator('[data-traits-panel] .gjs-trt-trait__wrp-data-framed input');

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(count + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="rectangle"]', { x: room.x + room.width / 2, y: room.y + room.height / 2 });
        await still(body.locator('> [data-element]'));

        await block.click();
        const place = await still(block);
        await sector.locator('.gjs-sm-sector-title').click();
        await expect(after, 'the scroll goes with a chosen edge only').toBeHidden();
        await edge.selectOption('bottom');
        await after.fill('400');
        await after.press('Enter');
        await expect(block, 'the canvas keeps the block at its place').not.toHaveCSS('position', 'fixed');
        await stands(block, place, 'the block stands where it stood');

        await framed.check();
        await expect(sector, 'a window is not pinned').toBeHidden();
        await framed.uncheck();
        await expect(edge).toHaveValue('bottom');
        await body.locator('> [data-element]').click();
        await expect(sector, 'an element is not pinned').toBeHidden();

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[1].style).toMatchObject({ '': { desktop: { '--pin': 'bottom', '--pin-after': '400px' } } });
    });

    test('[ACMS-BLD-0070][ACMS-PAGE-0049][ACMS-PAGE-0051][ACMS-PAGE-0053][ACMS-FLOW-0022] a block takes a name and becomes a window with its shade, a link offers the names of the page, a copy takes a name of its own', async ({ page }) => {
        const ready = canvas(page).locator(READY);
        const block = ready.first();
        const traits = page.locator('[data-traits-panel]');
        const name = traits.locator('.gjs-trt-trait__wrp-data-name input');
        const framed = traits.locator('.gjs-trt-trait__wrp-data-framed input');
        const sector = page.locator('[data-style-panel] .gjs-sm-sector__window');
        const shade = sector.locator('.gjs-sm-property__--backdrop input').first();
        const act = (action) => page.locator(`.gjs-toolbar-item[data-action="${action}"]`).click();

        await block.click();
        const count = await ready.count();
        await expect(name).toHaveValue('');
        await expect(sector, 'a block of the page takes no shade').toBeHidden();
        await framed.check();
        await expect(name, 'a window takes a free name at once').toHaveValue('window-1');
        await expect(block).toHaveCSS('max-width', '640px');
        await sector.locator('.gjs-sm-sector-title').click();
        await shade.fill('#11223380');
        await shade.press('Enter');
        await expect(block, 'the canvas shows the shade around the window').toHaveCSS('box-shadow', /rgba\(17, 34, 51, 0\.5\d*\)/);

        await page.click('[data-undo]');
        await page.click('[data-undo]');
        await expect(framed, 'undo returns the block to the page').not.toBeChecked();
        await expect(sector).toBeHidden();
        await page.click('[data-redo]');
        await page.click('[data-redo]');
        await expect(framed).toBeChecked();

        await act('copy');
        await expect(ready).toHaveCount(count + 1);
        await expect(name, 'a copy takes a free name of its own').toHaveValue('window-2');
        await framed.uncheck();
        await name.fill('prices');
        await name.press('Enter');
        await block.click();
        await expect(page.locator('#builder-anchors option[value="#window-1"]')).toHaveCount(1);
        await expect(page.locator('#builder-anchors option[value="#prices"]')).toHaveCount(1);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks.slice(0, 2).map((one) => [one.name, one.window])).toEqual([['window-1', true], ['prices', false]]);
        expect(sent[0].blocks[0].style).toMatchObject({ '': { desktop: { '--backdrop': 'rgba(17,34,51,0.5)' } } });
    });

    test('[ACMS-BLD-0041][ACMS-FLOW-0022] an element dropped on the width of a phone takes a place on the computer width too', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const text = body.locator('.prose[data-element]');

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        await page.click('[data-screen="phone"]');
        const room = await still(body);
        await drop(page, '[data-element-kind="text"]', { x: room.x + 4, y: room.y + room.height / 2 });
        await stands(text, { x: room.x + 4, y: room.y + room.height / 2 }, 'the element stands at the pointer of the drop');
        await drop(page, '[data-element-kind="line"]', { x: room.x + 4, y: room.y + room.height / 4 });

        await page.click('[data-screen="desktop"]');
        const wide = await still(body);
        const line = await body.locator('hr[data-element]').boundingBox();
        const above = await text.boundingBox();
        expect((await used(text)).top, 'the first element keeps its height in the block').toBeCloseTo(room.height / 2, -1);
        expect(line.y, 'the next one goes under the elements the computer width has').toBeGreaterThanOrEqual(above.y + above.height);
        expect(wide.y + wide.height, 'the block is tall enough for both').toBeGreaterThanOrEqual(line.y + line.height - 1);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        const place = { position: 'absolute', left: expect.stringMatching(/%$/), top: expect.stringMatching(/^\d+px$/), width: expect.stringMatching(/%$/) };
        expect(sent[0].blocks[0].style, 'saving sends both places of an element').toMatchObject({ e1: { desktop: place, phone: place }, e2: { desktop: place, phone: place } });
    });

    test('[ACMS-BLD-0044][ACMS-PAGE-0033][ACMS-FLOW-0022] a free element goes over and under its neighbours by the actions of its panel, a new one stands over them', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const elements = body.locator('> [data-element]');
        const action = (name) => page.locator(`.gjs-toolbar-item[data-action="${name}"]`);
        const order = () => elements.evaluateAll((nodes) => nodes
            .map((node, at) => [Number(getComputedStyle(node).zIndex) || 0, at, node.dataset.element])
            .sort(([one, before], [other, after]) => one - other || before - after).map(([, , key]) => key));

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        for (const [at, kind] of ['text', 'button', 'box'].entries()) {
            await drop(page, `[data-element-kind="${kind}"]`, { x: room.x + room.width / 4, y: room.y + 20 + at * 90 });
            await expect(elements).toHaveCount(at + 1);
        }
        expect(await order(), 'a new element stands over the others').toEqual(['e1', 'e2', 'e3']);

        await elements.first().click();
        for (const [name, layers] of [['raise', ['e2', 'e1', 'e3']], ['front', ['e2', 'e3', 'e1']], ['lower', ['e2', 'e1', 'e3']], ['back', ['e1', 'e2', 'e3']], ['front', ['e2', 'e3', 'e1']]]) {
            await action(name).click();
            await expect.poll(order, `the action "${name}" moves the element`).toEqual(layers);
        }
        await drop(page, '[data-element-kind="line"]', { x: room.x + room.width / 4, y: room.y + room.height - 20 });
        await expect.poll(order, 'the next element stands over the layers').toEqual(['e2', 'e3', 'e1', 'e4']);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(sent[0].blocks[0].style, 'saving sends the layers').toMatchObject({ e3: { desktop: { 'z-index': '1' } }, e1: { desktop: { 'z-index': '2' } }, e4: { desktop: { 'z-index': '2' } } });
    });

    test('[ACMS-BLD-0045][ACMS-PAGE-0037][ACMS-FLOW-0022] an element takes a look of its own under the pointer, the canvas shows it on the selected one, the look without the pointer stays', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const elements = body.locator('> [data-element]');
        const states = page.locator('[data-states] button:visible');
        const property = (name) => page.locator(`[data-style-panel] .gjs-sm-property__${name} input`).first();
        const set = async (sector, name, value) => {
            if (!(await property(name).isVisible())) {
                await page.locator(`[data-style-panel] .gjs-sm-sector__${sector} .gjs-sm-sector-title`).click();
            }
            await property(name).fill(value);
            await property(name).press('Enter');
        };

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        for (const [at, kind] of ['button', 'text', 'line'].entries()) {
            await drop(page, `[data-element-kind="${kind}"]`, { x: room.x + room.width / 4, y: room.y + 20 + at * 90 });
            await expect(elements).toHaveCount(at + 1);
        }

        const button = elements.first();
        await button.click();
        await expect(states).toHaveCount(2);
        await set('text', 'color', '#112233');
        await expect(property('transition-duration'), 'the look without the pointer has no transition').toBeHidden();
        await page.click('[data-state="hover"]');
        await expect(property('font-size'), 'the look under the pointer has its own list').toBeHidden();
        await set('text', 'color', '#445566');
        await set('decoration', 'transition-duration', '0.3');
        await expect(button, 'the canvas shows the look under the pointer').toHaveCSS('color', 'rgb(68, 85, 102)');
        await page.click('[data-state=""]');
        await page.mouse.move(0, 0);
        await expect(button, 'the look without the pointer stays').toHaveCSS('color', 'rgb(17, 34, 51)');

        await page.click('[data-state="hover"]');
        await button.click();
        await expect(page.locator('[data-state="hover"]'), 'the selected element keeps its look').toHaveAttribute('aria-pressed', 'true');
        await expect(page.locator('.gjs-resizer-h-cr')).toBeVisible();
        const edge = await page.locator('.gjs-resizer-h-cr').boundingBox();
        await pull(page, { x: edge.x + edge.width / 2, y: edge.y + edge.height / 2 }, { x: 40, y: 0 });
        await expect(page.locator('[data-state=""]'), 'a new size goes to the look without the pointer').toHaveAttribute('aria-pressed', 'true');

        await elements.nth(1).click();
        await expect(page.locator('[data-state="hover"]')).toBeHidden();
        await page.click('[data-state="link-hover"]');
        await set('text', 'color', '#778899');
        await elements.nth(2).click({ force: true });
        await expect(states, 'a line has no look under the pointer').toHaveCount(0);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        const { style } = sent[0].blocks[0];
        expect(style['e1:hover'], 'saving sends the look under the pointer').toEqual({ desktop: { color: '#445566', 'transition-duration': '0.3s' } });
        expect(style['e2:link-hover']).toEqual({ desktop: { color: '#778899' } });
        expect(style.e1.desktop).toMatchObject({ color: '#112233', width: expect.stringMatching(/%$/) });
    });

    test('[ACMS-BLD-0046][ACMS-BLD-0048][ACMS-FLOW-0022] a button, a container, a passage of text and a picture take a link and its tab, a picture without a link is enlarged, saving sends them with the tree', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const elements = body.locator('> [data-element]');
        const trait = (name) => page.locator(`[data-traits-panel] .gjs-trt-trait__wrp-${name} input`);
        const link = async (address) => {
            await trait('href').fill(address);
            await trait('href').press('Tab');
        };

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        for (const [at, kind] of ['button', 'box', 'text', 'picture'].entries()) {
            await drop(page, `[data-element-kind="${kind}"]`, { x: room.x + room.width / 4, y: room.y + 20 + at * 60 });
            await expect(elements).toHaveCount(at + 1);
        }
        await page.keyboard.press('Escape');
        await expect(page.locator('[data-pictures-panel]')).toBeHidden();

        await elements.first().click();
        await expect(trait('target'), 'a page of the site opens in the same tab').not.toBeChecked();
        await link('https://t.me/fiber');
        await expect(trait('target'), 'another site opens in a new tab').toBeChecked();
        await trait('target').uncheck();

        await elements.nth(1).click();
        await expect(trait('target'), 'an element without a link has no tab').toBeHidden();
        await link('/tariffs');
        await trait('target').check();

        const passage = elements.nth(2).locator('a');
        await elements.nth(2).dblclick();
        await page.keyboard.press('ControlOrMeta+A');
        await page.locator('.gjs-rte-action').last().click();
        await link('/tariffs');
        await elements.first().click();
        await passage.click();
        await expect(trait('href'), 'a link of the text opens its address by a click').toHaveValue('/tariffs');
        await link('mailto:hi@example.com');

        await elements.nth(3).click();
        await trait('data-zoom').check();
        await link('tel:+79001112233');
        await expect(trait('data-zoom'), 'a picture with a link is not enlarged').toBeHidden();
        await link('');
        await expect(trait('data-zoom')).toBeChecked();

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[0].values.elements)).toMatchObject([
            { kind: 'button', link: 'https://t.me/fiber', tab: false },
            { kind: 'box', link: '/tariffs', tab: true },
            { kind: 'text', paragraphs: [[{ link: 'mailto:hi@example.com' }]] },
            { kind: 'picture', zoom: true },
        ]);
    });

    test('[ACMS-BLD-0050][ACMS-BLD-0046][ACMS-FLOW-0022] a rectangle and a circle stand filled where they are dropped, the edges size them, a circle stays round on every width, saving sends them with a link', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const elements = body.locator('> [data-element]');
        const [rectangle, circle] = [elements.first(), elements.nth(1)];
        const size = page.locator('[data-style-panel] .gjs-sm-sector__size');
        const edge = async (side, by) => {
            const place = await page.locator(`.gjs-resizer-h-${side}`).boundingBox();
            await pull(page, { x: place.x + place.width / 2, y: place.y + place.height / 2 }, by);
        };
        const round = async (message) => {
            const { width, height } = await still(circle);
            expect(Math.abs(width - height), message).toBeLessThan(1);
            return width;
        };

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="rectangle"]', { x: room.x + 20, y: room.y + 20 });
        await expect(elements).toHaveCount(1);
        await drop(page, '[data-element-kind="circle"]', { x: room.x + room.width / 2, y: room.y + 20 });
        await expect(elements).toHaveCount(2);
        await stands(circle, { x: room.x + room.width / 2, y: room.y + 20 }, 'the figure stands at the pointer of the drop');
        for (const figure of [rectangle, circle]) {
            await expect(figure, 'a new figure is filled').not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
        }

        await rectangle.click();
        const before = await still(rectangle);
        await edge('bc', { x: 0, y: 40 });
        await expect.poll(async () => (await rectangle.boundingBox()).height - before.height, 'the lower edge takes the height of a rectangle').toBeGreaterThan(30);

        await circle.click();
        const taken = await round('a new circle is round');
        await expect(page.locator('.gjs-resizer-h-cr')).toBeVisible();
        await expect(page.locator('.gjs-resizer-h-bc'), 'a circle has no height of its own').toBeHidden();
        await edge('cr', { x: 60, y: 0 });
        expect(await round('a new width keeps the circle round')).toBeGreaterThan(taken + 50);
        if (!(await size.locator('.gjs-sm-property__width').isVisible())) {
            await size.locator('.gjs-sm-sector-title').click();
        }
        await expect(size.locator('.gjs-sm-property__width')).toBeVisible();
        await expect(size.locator('.gjs-sm-property__height')).toBeHidden();
        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-href input').fill('/tariffs');
        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-href input').press('Tab');
        await page.click('[data-screen="phone"]');
        await round('a phone keeps the circle round');

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[0].values.elements)).toEqual([{ kind: 'rectangle', key: 'e1' }, { kind: 'circle', key: 'e2', link: '/tariffs' }]);
        const [share, pixels] = [expect.stringMatching(/%$/), expect.stringMatching(/^\d+px$/)];
        const place = { position: 'absolute', left: share, top: pixels, width: share };
        expect(sent[0].blocks[0].style, 'saving sends the size of the figures').toMatchObject({ e1: { desktop: { ...place, height: pixels } }, e2: { desktop: place } });
        expect(sent[0].blocks[0].style.e2.desktop).not.toHaveProperty('height');
    });

    test('[ACMS-BLD-0060][ACMS-BLD-0061][ACMS-BLD-0043][ACMS-FLOW-0022] a video waits for its link, the canvas shows the player of a link and of an embed code, the edges size it, undo returns the link before, saving sends the address', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const video = body.locator('> [data-element]');
        const player = video.locator('iframe');
        const address = page.locator('[data-traits-panel] .gjs-trt-trait__wrp-address input');
        const clip = '9b7eeb01'.repeat(4);

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="video"]', { x: room.x + 20, y: room.y + 20 });
        await expect(video).toHaveCount(1);
        await expect(address, 'a new video waits for its link').toBeFocused();
        await expect(player, 'a video without a link has no player').toHaveCount(0);

        await page.keyboard.type('https://vk.com/video-22822305_456241864?list=ln-ab');
        await page.keyboard.press('Enter');
        await expect(player).toHaveAttribute('src', 'https://vkvideo.ru/video_ext.php?oid=-22822305&id=456241864');
        const { width, height } = await still(video);
        expect(Math.abs(width / height - 16 / 9), 'a new video keeps the frame of a clip').toBeLessThan(0.02);

        await address.fill(`<iframe width="720" height="405" src="https://rutube.ru/play/embed/${clip}/?t=5&amp;p=Kq" allowFullScreen></iframe>`);
        await address.press('Tab');
        await expect(address, 'an embed code leaves the address of its player').toHaveValue(`https://rutube.ru/play/embed/${clip}/?t=5&p=Kq`);
        await expect(player).toHaveAttribute('src', `https://rutube.ru/play/embed/${clip}/?p=Kq`);
        await page.click('[data-undo]');
        await expect(player, 'undo returns the video before').toHaveAttribute('src', /^https:\/\/vkvideo\.ru\//);
        await page.click('[data-redo]');

        await video.click();
        const edge = await page.locator('.gjs-resizer-h-bc').boundingBox();
        await pull(page, { x: edge.x + edge.width / 2, y: edge.y + edge.height / 2 }, { x: 0, y: 40 });
        await expect.poll(async () => (await video.boundingBox()).height - height, 'the lower edge takes the height of a video').toBeGreaterThan(30);
        const [frame, inside] = [await still(video), await player.boundingBox()];
        expect(Math.max(Math.abs(frame.width - inside.width), Math.abs(frame.height - inside.height)), 'the player fills the video').toBeLessThan(1);

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[0].values.elements)).toEqual([{ kind: 'video', key: 'e1', address: `https://rutube.ru/play/embed/${clip}/?t=5&p=Kq` }]);
    });

    test('[ACMS-BLD-0062][ACMS-BLD-0046][ACMS-BLD-0045][ACMS-FLOW-0022] a new icon opens the list of icons, the chosen one stands on the canvas, another one takes its place by the properties, a width keeps it even, saving sends it with its link', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const icon = body.locator('> [data-element]');
        const list = page.locator('[data-emblems]');
        const drawn = async (name, message) => expect(await icon.innerHTML(), message).toBe((await list.locator(`[data-emblem="${name}"]`).innerHTML()).trim());

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="icon"]', { x: room.x + 20, y: room.y + 20 });
        await expect(list, 'a new icon opens the list').toBeVisible();
        await list.locator('[data-emblem="phone"]').click();
        await expect(list).toBeHidden();
        await expect(icon).toHaveCount(1);
        await drawn('phone', 'the canvas shows the chosen icon');

        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-icon button').click();
        await list.locator('[data-emblem="mail"]').click();
        await drawn('mail', 'another icon takes the place of the first');
        await page.click('[data-undo]');
        await drawn('phone', 'undo returns the icon before');
        await page.click('[data-redo]');

        const { width } = await still(icon);
        await expect(page.locator('.gjs-resizer-h-bc'), 'an icon has no height of its own').toBeHidden();
        const edge = await page.locator('.gjs-resizer-h-cr').boundingBox();
        await pull(page, { x: edge.x + edge.width / 2, y: edge.y + edge.height / 2 }, { x: 60, y: 0 });
        await expect.poll(async () => (await icon.boundingBox()).width - width, 'the edge takes the width').toBeGreaterThan(50);
        const wide = await still(icon);
        expect(Math.abs(wide.width - wide.height), 'a new width keeps the icon even').toBeLessThan(1);

        await expect(page.locator('[data-state="hover"]'), 'an icon has a look under the pointer').toBeVisible();
        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-href input').fill('mailto:hi@example.com');
        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-href input').press('Tab');
        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[0].values.elements)).toEqual([{ kind: 'icon', key: 'e1', icon: 'mail', link: 'mailto:hi@example.com' }]);
    });

    test('[ACMS-BLD-0066][ACMS-BLD-0069][ACMS-FLOW-0022] a new gallery takes uploaded pictures at once and a chosen one, their order and captions go in its window, the canvas shows the server drawing, saving sends them with the autoplay and the enlarging', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        const types = JSON.parse(await root.getAttribute('data-types'));
        test.skip(!types.some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const gallery = body.locator('> [data-element]');
        const hanging = page.locator('[data-hanging]');
        const slides = hanging.locator('[data-photos] > li');
        const upload = await root.getAttribute('data-upload');
        const dot = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
        await page.route((url) => url.pathname === upload, (route) => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ data: ['one.webp', 'two.webp'].map((name) => ({ src: `${dot}#${name}`, name })) }) }));
        const drawings = [];
        await page.route((url) => url.pathname === types.find((one) => one.type === free).draw, (route) => {
            const stored = JSON.parse(/name="stored"\r\n\r\n(.*)\r\n/.exec(route.request().postData())?.[1] ?? '{}');
            if (!stored.elements) {
                return route.continue();
            }
            const [{ key, pictures }] = JSON.parse(stored.elements);
            drawings.push(pictures);
            return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ html: `<section><div data-element="${key}"><ul class="gallery-strip" data-strip>${pictures.map(({ name }) => `<li><img src="${dot}" alt=""><p>${name}</p></li>`).join('')}</ul></div></section>` }) });
        });

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="gallery"]', { x: room.x + 20, y: room.y + 20 });
        const panel = page.locator('[data-pictures-panel]');
        await expect(panel, 'a new gallery opens the pictures').toBeVisible();
        await panel.locator('input[type="file"]').setInputFiles(['one.png', 'two.png'].map((name) => ({ name, mimeType: 'image/png', buffer: Buffer.from('picture') })));
        await expect(panel).toBeHidden();
        await expect(slides, 'every uploaded picture goes to the gallery').toHaveCount(2);
        await hanging.locator('[data-gather]').click();
        await panel.locator('.gjs-am-asset').filter({ has: page.locator('[style*="one.webp"]') }).first().click();
        await expect(slides).toHaveCount(3);
        await slides.nth(2).locator('[data-photo-drop]').click();
        await expect(slides).toHaveCount(2);
        await slides.nth(1).locator('input').fill('The yard');
        const [from, to] = [await slides.nth(1).locator('img').boundingBox(), await slides.nth(0).locator('img').boundingBox()];
        await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
        await page.mouse.down();
        await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 10 });
        await page.mouse.move(to.x + 4, to.y + to.height / 2, { steps: 5 });
        await page.mouse.up();
        await expect(slides.first(), 'dragging changes the order').toHaveAttribute('data-name', 'two.webp');
        await hanging.locator('[data-hang] button[type="submit"]').click();
        await expect(hanging).toBeHidden();
        await expect(gallery.locator('[data-strip] > li')).toHaveText(['two.webp', 'one.webp']);
        await expect.poll(() => gallery.locator('[data-strip] img').first().evaluate(({ clientWidth, clientHeight }) => Math.abs(clientWidth / clientHeight - 1.5)), 'a picture of a gallery keeps its shape').toBeLessThan(0.02);
        await expect.poll(async () => {
            const [placed, block] = [await gallery.boundingBox(), await ready.first().boundingBox()];
            return block.y + block.height - placed.y - placed.height;
        }, 'the block grows down to the captions').toBeGreaterThanOrEqual(-1);

        await page.click('[data-undo]');
        await expect(gallery.locator('[data-strip]'), 'undo returns the gallery before its window').toHaveCount(0);
        await page.click('[data-redo]');
        await expect(gallery.locator('[data-strip] > li')).toHaveCount(2);
        expect(drawings, 'one state is drawn once').toHaveLength(1);

        await gallery.click({ position: { x: 5, y: 5 } });
        const { height } = await still(gallery);
        const edge = await page.locator('.gjs-resizer-h-bc').boundingBox();
        await pull(page, { x: edge.x + edge.width / 2, y: edge.y + edge.height / 2 }, { x: 0, y: -60 });
        await expect.poll(async () => height - (await gallery.boundingBox()).height, 'the edge takes the height').toBeGreaterThan(50);
        expect(await gallery.evaluate((node) => node.scrollHeight - node.clientHeight), 'a lower gallery keeps its captions inside').toBeLessThan(2);
        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-interval select').selectOption('5');
        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-zoom input').check();
        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[0].values.elements)).toEqual([{ kind: 'gallery', key: 'e1', pictures: [{ name: 'two.webp', caption: 'The yard' }, { name: 'one.webp' }], interval: 5, zoom: true }]);
    });

    test('[ACMS-BLD-0068][ACMS-FLOW-0022] a new hint waits for its text, takes an icon and a picture of the panel, saving sends them', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const hint = body.locator('> [data-element]');
        const upload = await root.getAttribute('data-upload');
        await page.route((url) => url.pathname === upload, (route) => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ data: [{ src: 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7#plan', name: 'plan.webp' }] }) }));

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="hint"]', { x: room.x + 20, y: room.y + 20 });
        await expect(hint.locator('svg')).toHaveCount(1);
        const words = page.locator('[data-traits-panel] .gjs-trt-trait__wrp-words textarea');
        await expect(words, 'a new hint waits for its text').toBeFocused();
        await words.fill('Within a day\nby courier');
        await words.press('Tab');
        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-icon button').click();
        await page.locator('[data-emblems] [data-emblem="truck"]').click();

        const picture = page.locator('[data-traits-panel] [data-picture]');
        const panel = page.locator('[data-pictures-panel]');
        await picture.locator('[data-picture-pick]').click();
        await panel.locator('input[type="file"]').setInputFiles({ name: 'plan.png', mimeType: 'image/png', buffer: Buffer.from('picture') });
        await panel.locator('.gjs-am-asset').first().click();
        await expect(panel).toBeHidden();
        await expect(picture.locator('.picture-preview')).toBeVisible();
        await picture.locator('[data-picture-drop]').click();
        await expect(picture.locator('.picture-preview')).toBeHidden();
        await page.click('[data-undo]');
        await expect(picture.locator('.picture-preview'), 'undo returns the picture of the hint').toBeVisible();

        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[0].values.elements)).toEqual([{ kind: 'hint', key: 'e1', icon: 'truck', text: 'Within a day\nby courier', picture: 'plan.webp' }]);
    });

    test('[ACMS-BLD-0064][ACMS-FLOW-0022] a form of a request stands on the canvas as the visitor sees it, takes the width by its edge, saving sends its topic', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        test.skip(!JSON.parse(await root.getAttribute('data-elements')).some((one) => one.kind === 'lead' && one.offered), 'the instance takes no requests');
        const ready = canvas(page).locator(READY);
        const body = ready.first().locator('.site-free-body');
        const form = body.locator('> [data-element]');

        const head = await still(ready.first());
        await drop(page, `[data-type="${free}"]`, { x: head.x + head.width / 2, y: head.y + head.height / 4 });
        await expect(ready).toHaveCount(blocks.length + 1);
        const room = await still(body);
        await drop(page, '[data-element-kind="lead"]', { x: room.x + 20, y: room.y + 20 });
        await expect(form).toHaveCount(1);
        await expect(form.locator('input[name="phone"]')).toBeVisible();
        const [placed, block] = [await still(form), await still(ready.first())];
        expect(block.y + block.height, 'the block grows down to the form').toBeGreaterThanOrEqual(placed.y + placed.height);

        await form.locator('input[name="phone"]').click({ force: true });
        await expect(form, 'a click on a field selects the form').toHaveClass(/gjs-selected/);
        await expect(form.locator('input[name="phone"]')).not.toBeFocused();
        const edge = await page.locator('.gjs-resizer-h-cr').boundingBox();
        await pull(page, { x: edge.x + edge.width / 2, y: edge.y + edge.height / 2 }, { x: -200, y: 0 });
        await expect.poll(async () => placed.width - (await form.boundingBox()).width, 'the edge takes the width').toBeGreaterThan(150);
        expect(await form.evaluate((node) => node.scrollWidth - node.clientWidth), 'a narrow form keeps its fields inside').toBeLessThan(1);

        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-topic input').fill('Fiber');
        await page.locator('[data-traits-panel] .gjs-trt-trait__wrp-topic input').press('Tab');
        const sent = await saving(page);
        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveText('saved');
        expect(JSON.parse(sent[0].blocks[0].values.elements)).toEqual([{ kind: 'lead', key: 'e1', topic: 'Fiber' }]);
    });

    test('[ACMS-BLD-0041][ACMS-FLOW-0022] the first element taken out of the flow keeps the places of its neighbours, undo returns the flow', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const blocks = JSON.parse(await root.getAttribute('data-blocks'));
        const free = await root.getAttribute('data-free');
        const target = blocks.find((block) => block.type === free && JSON.parse(block.values.elements ?? '[]').length > 1 && !JSON.stringify(block.style).includes('"position"'));
        test.skip(!target, 'the page has no free block with elements in the flow');
        const elements = canvas(page).locator(`#${target.anchor} .site-free-body > [data-element]`);
        const places = () => elements.evaluateAll((nodes) => nodes.map((node) => {
            const { left, top, width } = node.getBoundingClientRect();
            const from = node.parentElement.getBoundingClientRect();
            return [left - from.left, top - from.top, width].map(Math.round);
        }));

        await elements.first().scrollIntoViewIfNeeded();
        await still(elements.first());
        const flow = await places();
        const height = await canvas(page).locator(`#${target.anchor}`).evaluate((node) => node.offsetHeight);
        const moved = await elements.first().boundingBox();
        await elements.first().click();
        await expect(page.locator('.gjs-toolbar-item').first(), 'the element shows its panel').toBeVisible();
        await still(elements.first());
        await stands(elements.first(), moved, 'the canvas keeps its scroll');
        await expect(page.locator('.gjs-toolbar-item[data-action="front"]'), 'an element of the flow has no layers').toHaveCount(0);
        await pull(page, { x: moved.x + moved.width / 2, y: moved.y + moved.height / 2 }, { x: 30, y: 0 });
        await expect(elements.first()).toHaveCSS('position', 'absolute');
        await expect(page.locator('.gjs-toolbar-item[data-action="front"]'), 'a free one has').toBeVisible();
        const near = (await places()).slice(1).flatMap((one, at) => one.map((value, axis) => Math.abs(value - flow[at + 1][axis])));
        expect(Math.max(...near), 'the neighbours stay in their places').toBeLessThanOrEqual(1);
        expect(await canvas(page).locator(`#${target.anchor}`).evaluate((node) => node.offsetHeight), 'the block keeps its height').toBeGreaterThanOrEqual(height);

        const block = canvas(page).locator(`#${target.anchor}`);
        await expect(elements.first()).toHaveClass(/gjs-selected/);
        await block.click({ position: { x: 5, y: 5 } });
        await expect(block).toHaveClass(/gjs-selected/);
        await block.evaluate((node) => node.scrollIntoView({ block: 'end' }));
        const taken = await still(block);
        const edge = await page.locator('.gjs-resizer-h-bc').boundingBox();
        await pull(page, { x: edge.x + edge.width / 2, y: edge.y + edge.height / 2 }, { x: 0, y: 40 });
        await expect.poll(async () => (await block.boundingBox()).height, 'the lower edge of the block takes its height').toBeGreaterThan(taken.height + 30);

        await page.click('[data-undo]');
        await page.click('[data-undo]');
        await expect(elements.first(), 'one undo of the move returns the flow').toHaveCSS('position', 'static');
        await expect.poll(places).toEqual(flow);
    });
});

test.describe('a page of a project', () => {
    test.beforeEach(async ({ page }) => {
        await served(page, PROJECTS, 'the instance has no builder projects module');
        await page.locator(`button[hx-get$="${PROJECTS}/new"]`).first().click();
        await page.locator('#record input[name="name"]').fill('Fiber');
        await page.locator('#record button[type="submit"]').click();
        await expect(page).toHaveURL(/\/builder\/projects\/\d+\/pages\/\d+\/editor$/);
    });

    test('[ACMS-UI-0187][ACMS-FLOW-0022] the blocks of an empty page take the free height of the canvas, an element of the panel dropped there takes a new free block', async ({ page }) => {
        const root = page.locator('[data-builder]');
        const free = await root.getAttribute('data-free');
        test.skip(!JSON.parse(await root.getAttribute('data-types')).some((one) => one.type === free), 'the instance has no free block');
        const ready = canvas(page).locator(READY);
        const frame = await page.locator('iframe.gjs-frame').boundingBox();
        const blocks = canvas(page).locator('.site-main');
        expect((await blocks.boundingBox()).height, 'the blocks take the free height of the canvas').toBeGreaterThan(frame.height / 2);

        const title = await canvas(page).locator('.site-title').boundingBox();
        await carry(page, page.locator('[data-palette] [data-element-kind="text"]'), blocks);
        await hold(page, title.y + title.height);
        await page.mouse.up();
        await expect(ready, 'the element takes a free block').toHaveCount(1);
        await expect(ready.first()).toHaveClass(/site-free/);
    });

    test('[ACMS-BLD-0011][ACMS-US-0078] a new project opens its home page in the editor, the page keeps a block with a picture of the project', async ({ page }) => {
        const editor = new URL(page.url()).pathname;
        const kinds = JSON.parse(await page.locator('[data-builder]').getAttribute('data-types'));
        const kind = kinds.find((one) => one.type === 'hero');
        test.skip(!kind, 'the instance has no hero block');
        const ready = canvas(page).locator(READY);
        const dialog = page.locator('#record');
        const panel = page.locator('[data-pictures-panel]');
        const picture = /\/builder\/projects\/\d+\/pictures\/[0-9a-f]{32}\.webp$/;
        await expect(canvas(page).locator('.site-header'), 'the canvas carries the site frame').toBeVisible();
        await expect(ready, 'a new project starts with an empty home page').toHaveCount(0);

        const title = await canvas(page).locator('.site-title').boundingBox();
        await carry(page, page.locator(`[data-palette] [data-type="${kind.type}"]`), canvas(page).locator('.site-main'));
        await hold(page, title.y + title.height);
        await page.mouse.up();
        await expect(dialog).toBeVisible();
        await dialog.locator('input[name="value[title]"]').fill('Fiber to every flat');
        await dialog.locator('[data-picture-pick]').click();
        await panel.locator('input[type="file"]').setInputFiles({ name: 'fiber.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64') });
        await expect(panel.locator('.gjs-am-asset'), 'the panel holds the pictures of the project').toHaveCount(1);
        await panel.locator('.gjs-am-asset').first().click();
        await dialog.locator('form > button[type="submit"]').click();
        await expect(dialog).toBeHidden();
        await expect(ready.locator('img'), 'the canvas shows the picture of the project').toHaveAttribute('src', picture);

        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]'), 'the page of the project saves').toHaveClass(/flash-success/);
        await page.reload();
        await expect(ready.locator('h1, h2').first(), 'the saved page opens with its block').toHaveText('Fiber to every flat');
        await expect.poll(() => ready.locator('img').evaluate((node) => node.complete && node.naturalWidth), 'the owner takes the picture of his project').toBeGreaterThan(0);

        await page.click('[data-exit]');
        await expect(page, 'the editor leaves to the pages of the project').toHaveURL(/\/builder\/projects\/\d+$/);
        await expect(page.locator('tr[data-href]'), 'a page of the project opens in the editor').toHaveAttribute('data-href', editor);
    });

    test('[ACMS-BLD-0051][ACMS-FLOW-0022] a block saved under a name goes to the page from the panel and the library with its content and style, leaves my blocks after a question', async ({ page }) => {
        const ready = canvas(page).locator(READY);
        const keeping = page.locator('[data-keeping]');
        const name = keeping.locator('[name="name"]');
        const refusal = keeping.locator('[data-keep-refusal]');
        const tile = page.locator('[data-palette] [data-saved-block]');
        const question = page.locator('#confirm');
        const labels = Object.fromEntries(JSON.parse(await page.locator('[data-builder]').getAttribute('data-elements')).map(({ kind, label }) => [kind, label]));
        const act = (action) => page.locator(`.gjs-toolbar-item[data-action="${action}"]`).click();
        const colour = page.locator('[data-style-panel] .gjs-sm-property__background-color input').first();

        const heading = await canvas(page).locator('.site-title').boundingBox();
        await carry(page, page.locator('[data-palette] [data-element-kind="text"]'), canvas(page).locator('.site-main'));
        await hold(page, heading.y + heading.height);
        await page.mouse.up();
        await expect(ready).toHaveCount(1);
        await ready.first().click({ position: { x: 5, y: 5 } });
        await colour.fill('#112233');
        await colour.press('Enter');
        await expect(ready.first()).toHaveCSS('background-color', 'rgb(17, 34, 51)');

        await act('keep');
        await name.fill(' ');
        await keeping.locator('[data-keep-form] button').click();
        await expect(refusal, 'a refused name keeps the window with its reason').toBeVisible();
        caught = caught.filter((fault) => !/status of 422|^\{"message":/.test(fault));
        await name.fill('Offer <b>');
        await keeping.locator('[data-keep-form] button').click();
        await expect(keeping).toBeHidden();
        await expect(tile, 'the saved block stands in the panel under its name').toHaveText('Offer <b>');

        const place = await carry(page, tile, ready.first());
        await hold(page, place.y);
        await page.mouse.up();
        await expect(ready, 'the saved block goes to the page without a dialog').toHaveCount(2);
        await act('add');
        await expect(page.locator('[data-library-own]').frameLocator('iframe').locator('.site-section'), 'the library shows the saved block with its style').toHaveCSS('background-color', 'rgb(17, 34, 51)');
        await page.locator('[data-library-own]').click();
        await expect(ready, 'the library carries the saved block').toHaveCount(3);
        for (const at of [0, 1, 2]) {
            await expect(ready.nth(at).locator('[data-element]')).toHaveText(labels.text);
            await expect(ready.nth(at), 'the block comes with its style').toHaveCSS('background-color', 'rgb(17, 34, 51)');
        }

        await page.click('[data-save-document]');
        await expect(page.locator('[data-status]')).toHaveClass(/flash-success/);
        await page.reload();
        await expect(ready).toHaveCount(3);
        await expect(ready.last()).toHaveCSS('background-color', 'rgb(17, 34, 51)');
        await tile.locator('button').click();
        await question.locator('button.danger').click();
        await expect(tile, 'a deleted block leaves the panel').toHaveCount(0);
        await expect(ready, 'the blocks of the page stay').toHaveCount(3);
    });

    test('[ACMS-BLD-0038][ACMS-FLOW-0022] the settings of the page show without a selection and go with the page, a refused one names its reason at the field, the saved ones open the page anew', async ({ page }) => {
        const settings = page.locator('[data-settings]');
        const design = page.locator('[data-design]');
        const title = settings.locator('[name="title"]');
        const save = page.locator('[data-save-document]');
        await expect(settings, 'the column shows the settings of the page').toBeVisible();
        await expect(design).toBeHidden();

        const heading = await canvas(page).locator('.site-title').boundingBox();
        await carry(page, page.locator('[data-palette] [data-element-kind="text"]'), canvas(page).locator('.site-main'));
        await hold(page, heading.y + heading.height);
        await page.mouse.up();
        await expect(canvas(page).locator(READY)).toHaveCount(1);
        await canvas(page).locator(READY).click({ position: { x: 5, y: 5 } });
        await expect(design, 'a selected block takes the column').toBeVisible();
        await expect(settings).toBeHidden();

        await page.click('[data-settings-open]');
        await expect(settings, 'the button of the bar drops the selection').toBeVisible();
        await expect(design).toBeHidden();
        await title.fill('Fiber to every flat');
        await settings.locator('[name="path"]').fill('/Our plans');
        await canvas(page).locator(READY).click({ position: { x: 5, y: 5 } });
        await save.click();
        await expect(settings.locator('.field-refusal'), 'the refusal shows at its field').toBeVisible();
        await expect(page.locator('[data-status]')).toHaveClass(/flash-error/);
        await expect(title, 'the refusal keeps what is entered').toHaveValue('Fiber to every flat');
        await expect(canvas(page).locator(READY), 'the refusal keeps the blocks').toHaveCount(1);
        caught = caught.filter((fault) => !/status of 422|^\{"message":/.test(fault));

        await settings.locator('[name="path"]').fill('/plans');
        const opened = page.waitForEvent('load');
        await save.click();
        await opened;
        await expect(title).toHaveValue('Fiber to every flat');
        await expect(canvas(page).locator('.site-title'), 'the canvas takes the saved title').toContainText('Fiber to every flat');
        await expect(canvas(page).locator(READY), 'the blocks go with the settings').toHaveCount(1);
        await page.click('[data-exit]');
        await expect(page, 'leaving after saving goes without a question').toHaveURL(/\/builder\/projects\/\d+$/);
    });

    test('[ACMS-BLD-0019][ACMS-US-0077] the file of the project goes to the section "Site", the home path the site takes refuses it', async ({ page }) => {
        const project = /^\/builder\/projects\/\d+/.exec(new URL(page.url()).pathname)[0];
        const file = await page.request.get(`${project}/file`);
        expect(file.ok(), 'the owner downloads the file of the project').toBe(true);
        await page.goto(PAGES);
        const rows = await page.locator('tr[data-href]').count();
        test.skip(await page.locator('tr[data-href] td').filter({ hasText: /^\s*\/\s*$/ }).count() === 0, 'the site has no home page');

        await page.locator(`button[hx-get$="${PAGES}/upload"]`).click();
        const field = page.locator('#record .file-field');
        await field.locator('input[type="file"]').setInputFiles({ name: 'fiber.zip', mimeType: 'application/zip', buffer: await file.body() });
        await expect(field.locator('input[name="_uploads[]"]'), 'the file goes to the server at once').toHaveCount(1);
        await page.locator('#record button[type="submit"]').click();
        await expect(page, 'the upload returns to the pages of the site').toHaveURL(new RegExp(`${PAGES}$`));
        await expect(page.locator('.toast-error'), 'the refusal names the path the site takes').toContainText('/');
        await expect(page.locator('tr[data-href]'), 'the refused file adds no page').toHaveCount(rows);
    });
});
