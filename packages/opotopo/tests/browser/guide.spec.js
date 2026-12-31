const { execFileSync } = require('child_process');
const { test, expect } = require('@playwright/test');
const { language, configured, opened, saved, installed, scheduled, shot } = require('../../../../tests/browser/guide');
const { created, described } = require('../../../shop/tests/browser/goods');

const sample = {
    en: { site: 'Clay House', category: 'Dishes', name: 'Ceramic mug', description: 'A handmade mug with a saucer. Dishwasher safe.', price: '900', carrier: 'Russian Post', returned: 'returned: 1' },
    ru: { site: 'Дом глины', category: 'Посуда', name: 'Кружка керамическая', description: 'Кружка ручной работы с блюдцем. Можно мыть в посудомоечной машине.', price: '900', carrier: 'Почта России', returned: 'возвращено: 1' },
}[language];

const ADS = '/rest/v1/advertisement/private/ads';
const CATEGORIES = '/rest/v1/advertisement/private/shop-categories';
const FULFILLMENTS = '/rest/v1/order/private/fulfillments';
const ORDERS = '/rest/v1/order/seller/sandbox/orders';
const RETURNS = '/rest/v1/order/seller/returns';
const TABLEWARE = '00000000-0000-0000-0013-000000000022';
const STONEWARE = { typed: '6912 00 230 0', code: '6912002300' };
const CROCKERY = '23.41.12.110';
const STOCK = 5;
const SOLD = 2;
const DAY = 86400000;
const CHECKED = { timeout: 120000, intervals: [3000] };
// ACMS-OTO-0032
const MODERATED = { ...CHECKED, timeout: 600000 };

const marketplace = (...args) => JSON.parse(execFileSync('sh', ['-c', `${process.env.ADZERCMS_SANDBOX} "$@"`, 'sandbox', ...args], { encoding: 'utf8' }) || 'null');
const called = (method, path, body, ...access) => marketplace('call', ...access, method, path, ...body ? [JSON.stringify(body)] : []).body;
const cabinet = (method, path, body) => called(method, `${path}?organizationId=${seller.organizationId}`, body, '--cabinet');
const settings = '/admin/settings/modules/opotopo';

let seller = null;
let purchase = null;
let received = null;

const left = async (page) => {
    await page.goto('/admin/shop/products');
    await page.locator('tr.clickable-row').click();

    return page.locator('input[name="stock[quantity][whole]"]').inputValue();
};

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
    await installed(page, 'stock');
    const form = await created(page, sample);
    await described(page, form, sample.description);
    await form.locator('input[name="active"]').check();
    await form.locator('input[type="checkbox"][name="stock[counted]"]').check();
    await form.locator('input[name="stock[quantity][whole]"]').fill(String(STOCK));
    await saved(page, form);
});

test('[ACMS-US-0038] the owner connects the site', async ({ page }) => {
    const { form, field } = await configured(page, 'modules/opotopo', { '[opotopo.publish]': '1' });
    await shot(page, 'settings', [page.locator('.subnav-page')], [page.locator('.credential button'), field('[opotopo.publish]')]);
    await saved(page, form);
});

test('[ACMS-US-0038] the owner chooses a category of the marketplace', async ({ page }) => {
    test.setTimeout(180000);
    seller = marketplace('open', '--organization', process.env.ADZERCMS_TREE);
    scheduled('adzercms:opotopo');
    await page.goto(settings, { waitUntil: 'networkidle' });
    const refused = page.locator('#refused');
    await shot(page, 'refused', [refused]);

    cabinet('PUT', CATEGORIES, { path: sample.category, categoryId: TABLEWARE });
    scheduled('adzercms:opotopo');
    await page.goto(settings);
    await expect(refused).toHaveCount(0);
});

test('[ACMS-US-0038] the owner gives a product code to the category and to the product', async ({ page }) => {
    await page.goto('/admin/shop/categories');
    await page.locator('tr.clickable-row').click();
    const form = page.locator('form:has(input[name="opotopo[commodity_code]"])');
    await form.locator('input[name="opotopo[commodity_code]"]').fill(STONEWARE.typed);
    await saved(page, form);
    scheduled('adzercms:opotopo');
    const [{ id }] = cabinet('GET', ADS).content;
    expect(cabinet('GET', `${ADS}/${id}`).productCard).toMatchObject({ classifier: 'TNVED', code: STONEWARE.code });

    await page.goto('/admin/shop/products');
    await page.locator('tr.clickable-row').click();
    const own = page.locator('form:has(input[name="opotopo[commodity_code]"])');
    await own.locator('input[name="opotopo[commodity_code]"]').fill(CROCKERY);
    await saved(page, own);
    scheduled('adzercms:opotopo');
    expect(cabinet('GET', `${ADS}/${id}`).productCard).toMatchObject({ classifier: 'OKPD2', code: CROCKERY });
});

test('[ACMS-US-0106] the owner sends an order of the marketplace', async ({ page }) => {
    test.setTimeout(2 * MODERATED.timeout + 2 * CHECKED.timeout);
    scheduled('adzercms:opotopo-events');
    const [{ id }] = cabinet('GET', ADS).content;
    await expect.poll(() => cabinet('GET', `${ADS}/${id}`).status, MODERATED).toBe('ACTIVE');
    cabinet('PATCH', `${ADS}/${id}`, { sellerDeliveryPrice: 300 });
    cabinet('POST', `${ADS}/${id}/publish-changes`);
    scheduled('adzercms:opotopo --full');
    expect(cabinet('GET', `${ADS}/${id}`).sellerDeliveryPrice).toBe(300);
    const order = { advertisementId: id, quantity: SOLD, receiving: { method: 'COURIER', deliveryAddressId: seller.addressId } };
    await expect.poll(() => {
        try {
            purchase = called('POST', ORDERS, order);
            return null;
        } catch (refusal) {
            return JSON.parse(refusal.stdout).body.title;
        }
    }, MODERATED).toBeNull();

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
    received = new URL(page.url()).pathname;
});

test('[ACMS-US-0106] a part of the order comes back', async ({ page }) => {
    test.setTimeout(180000);
    expect(await left(page)).toBe(String(STOCK - SOLD));
    const buyer = `${ORDERS}/${purchase.orderId}/actions`;
    called('POST', buyer, { action: 'RECEIVE' });
    called('POST', buyer, { action: 'RETURN', returnRequest: { lines: [{ orderLineId: purchase.lineIds[0], quantity: 1 }] } });
    const [from, to] = [-DAY, DAY].map((shift) => new Date(Date.now() + shift).toISOString());
    const [claim] = called('GET', `${RETURNS}?${new URLSearchParams({ organizationId: seller.organizationId, from, to })}`).content;
    cabinet('POST', `${FULFILLMENTS}/${purchase.fulfillmentId}/returns/${claim.id}/receive`);
    called('POST', `${RETURNS}/${claim.id}/decision`, { accepted: true });

    await expect.poll(async () => {
        scheduled('adzercms:opotopo-events');
        await page.goto(received);
        return page.getByText(sample.returned, { exact: true }).count();
    }, CHECKED).toBe(1);
    expect(await left(page)).toBe(String(STOCK - SOLD + 1));
});
