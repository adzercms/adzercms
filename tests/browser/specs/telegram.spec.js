const { join } = require('path');
const { test, expect } = require('@playwright/test');

const CLIENT = join(__dirname, '../../../packages/telegram-app/public/app.js');
const LAUNCH = 'user=%7B%22id%22%3A1%7D&auth_date=1';
const SITE = 'https://site.example';
const WEB = 'https://web.telegram.org/';
const AWAY = 'https://bank.example/pay';
const NIGHT = {
    bg_color: '#17212b',
    section_bg_color: '#1c2836',
    text_color: '#f5f5f5',
    hint_color: '#708499',
    button_color: '#5288c1',
    button_text_color: '#ffffff',
    link_color: '#6ab3f3',
    destructive_text_color: '#ec3942',
};
const DAY = { bg_color: '#ffffff', section_bg_color: '#fefefe', hint_color: '#8e8e93', link_color: 'url(https://intruder.example)' };
const ROLES = {
    '--bg': 'bg_color',
    '--surface': 'section_bg_color',
    '--text': 'text_color',
    '--text-muted': 'hint_color',
    '--primary': 'button_color',
    '--on-primary': 'button_text_color',
    '--primary-text': 'link_color',
    '--error': 'destructive_text_color',
};

const page = (body) => `<!doctype html><title>site</title><script type="module" src="/app.js" data-telegram-home="/cabinet"></script>${body}`;
const PAGES = {
    '/telegram-app': page('<form method="post" action="/telegram-app" data-telegram-launch><input type="hidden" name="init_data"><input type="hidden" name="theme_params"></form><p data-telegram-outside hidden>outside</p>'),
    '/cabinet': page('<a id="profile" href="/profile">profile</a>'),
    '/profile': page('profile'),
    '/start': page('<div data-telegram-write><form method="post" action="/register"><button>create</button></form><a href="/link" data-telegram-link>own</a></div>'),
    '/link': page('linked'),
    '/leave': page(`<a href="${AWAY}" target="_blank" data-telegram-leave>open</a>`),
};

test.use({ storageState: { cookies: [], origins: [] } });

const serve = async (browser) => {
    const posted = [];
    await browser.route(`${SITE}/**`, (route) => {
        const { pathname } = new URL(route.request().url());
        if (pathname === '/app.js') {
            return route.fulfill({ path: CLIENT, contentType: 'text/javascript' });
        }
        if (route.request().method() === 'POST') {
            posted.push([pathname, Object.fromEntries(new URLSearchParams(route.request().postData() ?? ''))]);

            return route.fulfill({ contentType: 'text/html', body: '<!doctype html><script>location.replace("/cabinet")</script>' });
        }

        return route.fulfill({ contentType: 'text/html', body: PAGES[pathname] ?? '' });
    });

    return posted;
};

const frame = async (browser, path) => {
    await browser.route(WEB, (route) => route.fulfill({
        contentType: 'text/html',
        body: `<!doctype html><script>heard = []; addEventListener('message', event => heard.push(JSON.parse(event.data)));</script><iframe src="${SITE}${path}"></iframe>`,
    }));
    await browser.goto(WEB);

    return {
        inside: browser.frameLocator('iframe'),
        heard: (type) => browser.evaluate((name) => heard.filter((event) => event.eventType === name).map((event) => event.eventData), type),
        tell: (type, data) => browser.evaluate(([eventType, eventData]) => {
            document.querySelector('iframe').contentWindow.postMessage(JSON.stringify({ eventType, eventData }), '*');
        }, [type, data]),
    };
};

test('[ACMS-US-0083] [ACMS-TGA-0008] an app of Telegram launches the account, its back button leaves the pages for the account home', async ({ page: browser }) => {
    const posted = await serve(browser);
    await browser.addInitScript(() => {
        window.heard = [];
        window.TelegramWebviewProxy = { postEvent: (type, data) => window.heard.push([type, JSON.parse(data)]) };
    });
    const visible = () => browser.evaluate(() => window.heard.find(([type]) => type === 'web_app_setup_back_button')[1].is_visible);

    await browser.goto(`${SITE}/telegram-app#tgWebAppData=${encodeURIComponent(LAUNCH)}&tgWebAppVersion=9.0`);
    await browser.waitForURL('**/cabinet');
    expect(posted).toEqual([['/telegram-app', { init_data: LAUNCH, theme_params: '' }]]);
    expect(await browser.evaluate(() => window.heard.map(([type]) => type))).toEqual(expect.arrayContaining(['web_app_ready', 'web_app_expand']));
    expect(await visible(), 'the home of the account has no way back').toBe(false);

    await browser.click('#profile');
    await browser.waitForURL('**/profile');
    expect(await visible()).toBe(true);
    await browser.evaluate(() => window.Telegram.WebView.receiveEvent('back_button_pressed'));
    await browser.waitForURL('**/cabinet');
});

const looks = (scheme, palette) => ({ scheme, '--border': `color-mix(in oklab, ${palette.hint_color} 25%, ${palette.section_bg_color})`, ...Object.fromEntries(Object.entries(ROLES).map(([role, param]) => [role, palette[param] ?? ''])) });
const look = (place) => place.evaluate((roles) => {
    const style = getComputedStyle(document.documentElement);

    return { scheme: style.colorScheme, ...Object.fromEntries(roles.map((role) => [role, style.getPropertyValue(role)])) };
}, ['--border', ...Object.keys(ROLES)]);
const themes = async (browser) => (await browser.context().cookies(SITE)).filter(({ name }) => name === 'theme').map(({ value }) => value);

test('[ACMS-US-0083] [ACMS-TGA-0010] the account takes the colors of Telegram on every page and follows their change', async ({ page: browser }) => {
    const posted = await serve(browser);
    await browser.goto(`${SITE}/telegram-app#tgWebAppData=${encodeURIComponent(LAUNCH)}&tgWebAppThemeParams=${encodeURIComponent(JSON.stringify(NIGHT))}`);
    await browser.waitForURL('**/cabinet');
    expect(posted).toEqual([['/telegram-app', { init_data: LAUNCH, theme_params: JSON.stringify(NIGHT) }]]);
    expect(await look(browser)).toEqual(looks('dark', NIGHT));
    expect(await themes(browser)).toEqual(['dark']);

    await browser.evaluate((params) => window.Telegram.WebView.receiveEvent('theme_changed', { theme_params: params }), DAY);
    const day = looks('light', { ...DAY, link_color: '' });
    expect(await look(browser), 'a color Telegram does not name is of the theme').toEqual(day);
    expect(await themes(browser)).toEqual(['light']);

    await browser.click('#profile');
    await browser.waitForURL('**/profile');
    expect(await look(browser)).toEqual(day);
});

test('[ACMS-US-0083] [ACMS-TGA-0010] the frame of Telegram Web takes the colors and keeps the theme for the site', async ({ page: browser }) => {
    await serve(browser);
    const telegram = await frame(browser, '/cabinet');
    await telegram.inside.locator('#profile').waitFor();
    await telegram.tell('theme_changed', { theme_params: NIGHT });

    const inner = browser.frames().find((place) => place.url().startsWith(SITE));
    await expect.poll(() => look(inner)).toEqual(looks('dark', NIGHT));
    expect(await inner.evaluate(() => document.cookie)).toBe('theme=dark');
});

test('[ACMS-US-0083] outside Telegram the address sends nothing and names the way in', async ({ page: browser }) => {
    const posted = await serve(browser);
    await browser.goto(`${SITE}/telegram-app`);

    await expect(browser.locator('[data-telegram-outside]')).toBeVisible();
    expect(posted).toEqual([]);
});

for (const [action, button, target] of [['created', 'button', '/cabinet'], ['connected', 'a', '/link']]) {
    test(`[ACMS-US-0083] [ACMS-TGA-0007] the right to write is asked before the account is ${action}, a refusal does not stop it`, async ({ page: browser }) => {
        await serve(browser);
        const telegram = await frame(browser, '/start');
        const opened = () => browser.frames().some((inner) => inner.url() === SITE + target);
        await telegram.inside.locator(button).click();
        await expect.poll(() => telegram.heard('web_app_request_write_access')).toHaveLength(1);
        expect(opened(), 'the action waits for the answer').toBe(false);

        await telegram.tell('write_access_requested', { status: 'cancelled' });
        await expect.poll(opened).toBe(true);
    });
}

test('[ACMS-US-0083] [ACMS-TGA-0009] the frame of Telegram Web opens another site outside', async ({ page: browser }) => {
    await serve(browser);
    const telegram = await frame(browser, '/leave');
    await telegram.inside.locator('a').click();

    await expect.poll(() => telegram.heard('web_app_open_link')).toEqual([{ url: AWAY }]);
});
