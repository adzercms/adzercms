const { execFileSync } = require('child_process');
const { test, expect } = require('@playwright/test');
const { language, configured, opened, saved, installed, scheduled, shot } = require('../../../../tests/browser/guide');
const { created, described } = require('../../../shop/tests/browser/goods');

const sample = {
    en: { site: 'Clay House', category: 'Dishes', name: 'Ceramic mug', description: 'A handmade mug with a saucer. Dishwasher safe.', price: '900', carrier: 'Russian Post' },
    ru: { site: 'Дом глины', category: 'Посуда', name: 'Кружка керамическая', description: 'Кружка ручной работы с блюдцем. Можно мыть в посудомоечной машине.', price: '900', carrier: 'Почта России' },
}[language];

const ADS = '/rest/v1/advertisement/private/ads';
const CATEGORIES = '/rest/v1/advertisement/private/shop-categories';
const ORDERS = '/rest/v1/order/seller/sandbox/orders';
const TABLEWARE = '00000000-0000-0000-0013-000000000022';
const CHECKED = { timeout: 120000, intervals: [3000] };

const marketplace = (...args) => JSON.parse(execFileSync('sh', ['-c', `${process.env.ADZERCMS_SANDBOX} "$@"`, 'sandbox', ...args], { encoding: 'utf8' }) || 'null');
const cabinet = (method, path, body) => marketplace('call', '--cabinet', method, path, ...body ? [JSON.stringify(body)] : []).body;
const settings = '/admin/settings/modules/opotopo';

let seller = null;

test.describe.configure({ mode: 'serial' });
test.skip(!language, 'ADZERCMS_LANGUAGE names the language of the walk');

test.afterAll(() => {
    if (seller) {
        marketplace('close');
    }
});

test('[ACMS-US-0004] the owner installs the module', async ({ page }) => {
    test.setTimeout(600000);
    await opened(page, sample.site);
    await installed(page, 'shop');
    await installed(page, 'opotopo');
    const form = await created(page, sample);
    await described(page, form, sample.description);
    await form.locator('input[name="active"]').check();
    await saved(page, form);
});

test('[ACMS-US-0038] the owner connects the site', async ({ page }) => {
    const { form, field } = await configured(page, 'modules/opotopo', { '[opotopo.publish]': '1' });
    await shot(page, 'settings', [page.locator('.subnav-page')], [page.locator('.credential button'), field('[opotopo.publish]')]);
    await saved(page, form);
});

test('[ACMS-US-0038] the owner chooses a category of the marketplace', async ({ page }) => {
    test.setTimeout(180000);
    seller = marketplace('open', process.env.ADZERCMS_TREE);
    scheduled('adzercms:opotopo');
    await page.goto(settings, { waitUntil: 'networkidle' });
    const refused = page.locator('#refused');
    await shot(page, 'refused', [refused]);

    cabinet('PUT', CATEGORIES, { path: sample.category, categoryId: TABLEWARE });
    scheduled('adzercms:opotopo');
    await page.goto(settings);
    await expect(refused).toHaveCount(0);
});

test('[ACMS-US-0106] the owner sends an order of the marketplace', async ({ page }) => {
    test.setTimeout(300000);
    scheduled('adzercms:opotopo-events');
    const [{ id }] = cabinet('GET', ADS).content;
    await expect.poll(() => cabinet('GET', `${ADS}/${id}`).status, CHECKED).toBe('ACTIVE');
    cabinet('PATCH', `${ADS}/${id}`, { sellerDeliveryPrice: 300 });
    cabinet('POST', `${ADS}/${id}/publish-changes`);
    scheduled('adzercms:opotopo --full');
    expect(cabinet('GET', `${ADS}/${id}`).sellerDeliveryPrice).toBe(300);
    const order = { advertisementId: id, quantity: 1, receiving: { method: 'COURIER', deliveryAddressId: seller.addressId } };
    await expect.poll(() => {
        try {
            return marketplace('call', 'POST', ORDERS, JSON.stringify(order)).status;
        } catch (refusal) {
            return JSON.parse(refusal.stdout).body.title;
        }
    }, CHECKED).toBe(201);

    await expect.poll(async () => {
        scheduled('adzercms:opotopo-events');
        await page.goto('/admin/shop/orders');
        return page.locator('tr.clickable-row').count();
    }, CHECKED).toBe(1);
    await page.locator('tr.clickable-row').click();
    const actions = page.locator('.section').filter({ has: page.locator('button[hx-get$="/dispatch"]') });
    const dispatch = actions.locator('button[hx-get$="/dispatch"]');
    await shot(page, 'order', [actions], [dispatch]);

    await dispatch.click();
    const parcel = page.locator('#record');
    await parcel.locator('input[name="carrierName"]').fill(sample.carrier);
    await parcel.locator('input[name="trackingNumber"]').fill('80100000000000');
    await parcel.locator('button[type="submit"]').click();
    await expect(page.locator('.toast-success').first()).toBeVisible();
    await expect(dispatch).toBeVisible();
});
