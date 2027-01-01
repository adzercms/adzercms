const { expect } = require('@playwright/test');

const arrive = async (page, path) => {
    const asked = [];
    const hear = (request) => request.headers()['hx-request'] && asked.push(request.url());
    page.on('request', hear);
    const answer = await page.goto(path, { waitUntil: 'networkidle' });
    page.off('request', hear);

    return { asked, answer };
};

const whole = async (page, asked, block) => {
    expect(asked, 'the page asks for no block of its own').toEqual([]);
    await expect(page.locator(block)).toBeVisible();
    await expect(page.locator(block).getByText('…', { exact: true })).toHaveCount(0);
};

module.exports = { arrive, whole };
