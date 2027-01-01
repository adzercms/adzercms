const { expect } = require('@playwright/test');
const { nodes } = require('./session');

const UNSHAPED = /(^|_)(sort|order|page|path|from)$|^(year|month|to)$/;
const RECORD = 'key';
const DOWNLOAD = 'Download is starting';

const links = () => [...document.querySelectorAll('a[href^="/"], [data-href^="/"]')]
    .map((el) => el.getAttribute('href') ?? el.getAttribute('data-href'))
    .filter((href) => href && !href.startsWith('//'));

const shape = (href) => {
    const url = new URL(href, 'https://instance.test');
    const path = url.pathname.split('/')
        .map((part) => (/^[a-z]?\d+$/i.test(part) || (part.includes('.') && !part.endsWith('.php')) ? '*' : part))
        .join('/');
    const kept = [...url.searchParams]
        .filter(([key]) => !UNSHAPED.test(key))
        .map(([key, value]) => `${key}=${key === RECORD ? '*' : value}`)
        .sort()
        .join('&');

    return kept ? `${path}?${kept}` : path;
};

const open = async (page, path) => {
    try {
        return await page.goto(path, { waitUntil: 'domcontentloaded' });
    } catch (error) {
        if (String(error.message).includes(DOWNLOAD)) {
            return null;
        }
        throw error;
    }
};

const outside = (response) => {
    let asked = response.request();
    while (asked.redirectedFrom()) {
        asked = asked.redirectedFrom();
    }

    const answered = new URL(response.url());

    return new URL(asked.url()).origin !== answered.origin && !nodes.includes(answered.hostname);
};

const WALK = {
    limit: 300,
    skip: ['/logout', '/login', '_switch_user'],
};

const crawl = async (page, seeds, faults, { limit, skip, follow = true, visit = async () => false }) => {
    const wanted = (href) => !skip.some((mark) => href.includes(mark));
    const queue = [seeds].flat().map((seed) => [seed, null]);
    const seen = new Map();
    let path = queue[0]?.[0];

    // ACMS-TEST-0071
    const foreign = new Set();
    const logged = (message) => message.type() === 'error' && !foreign.has(message.location().url) && faults.push(`${path}: console — ${message.text()}`);
    const thrown = (error) => faults.push(`${path}: script — ${error.message}`);
    // ACMS-TEST-0217
    let documents = 0;
    const requested = (request) => {
        const frame = request.frame();
        if (frame !== page.mainFrame() && /^https?:/.test(frame.url()) && new URL(frame.url()).origin !== new URL(page.url()).origin) {
            foreign.add(request.url());
        }
        documents += request.isNavigationRequest() && frame === page.mainFrame() && !request.redirectedFrom() ? 1 : 0;
    };
    page.on('console', logged);
    page.on('pageerror', thrown);
    page.on('request', requested);

    try {
        while (queue.length && seen.size < limit) {
            let from;
            [path, from] = queue.shift();
            const mark = shape(path);

            if (seen.has(mark)) {
                continue;
            }
            seen.set(mark, path);

            const told = faults.length;
            documents = 0;
            const response = await open(page, path);
            if (response === null) {
                continue;
            }
            // ACMS-TEST-0195
            if (response && outside(response)) {
                faults.length = told;
                continue;
            }
            const status = response?.status() ?? 0;

            if (status >= 400) {
                faults.push(`${path}: status ${status}${from ? ` from ${from}` : ''}`);
                continue;
            }
            if (!(response?.headers()['content-type'] ?? '').startsWith('text/html')) {
                continue;
            }

            await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {});
            if (documents > 1) {
                faults.push(`${path}: opens ${documents} documents, the last is ${page.url()}`);
            }

            if (await visit(page, path)) {
                break;
            }

            for (const href of follow ? (await page.evaluate(links)).filter(wanted) : []) {
                if (!seen.has(shape(href))) {
                    queue.push([href, path]);
                }
            }
        }
    } finally {
        page.off('console', logged);
        page.off('pageerror', thrown);
        page.off('request', requested);
    }

    return [...seen.keys()];
};

const records = async (page) => {
    await page.goto(process.env.ADZERCMS_RECORDS || '/admin/users', { waitUntil: 'networkidle' });

    return [...new Set(await page.locator('tbody tr[data-href^="/admin/users/"], tbody tr a[href^="/admin/users/"]')
        .evaluateAll((found) => found.map((el) => el.getAttribute('data-href') ?? el.getAttribute('href'))))];
};

const entered = async (page) => {
    const served = await records(page);
    expect(served.length, 'the admin lists no records').toBeGreaterThan(0);

    let refused = 0;
    for (const record of served) {
        await page.goto(record, { waitUntil: 'domcontentloaded' });
        const switcher = page.locator('a[href*="_switch_user="]');

        if (await switcher.count() === 0) {
            continue;
        }
        await switcher.first().click();

        if (await page.locator('.impersonate-bar').isVisible()) {
            return new URL(page.url()).pathname;
        }
        refused += 1;
    }
    expect(refused, 'no offered record lets the operator in — the cabinet is not walked').toBe(0);

    return null;
};

const impersonate = async (page) => {
    const home = await entered(page);
    expect(home, 'no record offers to let the operator in').not.toBeNull();

    return home;
};

const paths = (process.env.ADZERCMS_PATHS ?? '').split(/\s+/).filter(Boolean);
const operated = (path) => /^\/admin(?=[/?#]|$)/.test(path);
const sited = (path) => /^https?:\/\//.test(path);

const walk = async (page, faults, visit) => {
    const named = paths.length > 0;
    const served = paths.filter((path) => !operated(path) && !sited(path));
    const options = { ...WALK, visit, follow: !named };
    const operator = await crawl(page, named ? paths.filter(operated) : '/admin', faults, options);

    if (named && served.length === 0) {
        return;
    }

    // ACMS-TEST-0017
    const home = await entered(page);
    const cabinet = named || home !== null ? await crawl(page, named ? served : home, faults, options) : operator.filter((path) => !operated(path));
    if (home !== null) {
        await page.goto(home, { waitUntil: 'domcontentloaded' });
        await page.locator('.impersonate-exit').click();
        await expect(page.locator('.impersonate-bar'), 'the impersonation ends').toHaveCount(0);
    }

    if (named) {
        return;
    }

    expect.soft(operator, 'the admin walk does not reach record cards')
        .toEqual(expect.arrayContaining(['/admin/users/*']));
    expect.soft(cabinet.length, 'the cabinet walk does not leave its home').toBeGreaterThan(1);
    expect.soft(Math.max(operator.length, cabinet.length),
        'the walk hits its limit — part of the screens stays unseen').toBeLessThan(WALK.limit);
};

const guest = { baseURL: process.env.ADZERCMS_SITE ?? process.env.ADZERCMS_URL, storageState: { cookies: [], origins: [] } };
const unnamed = paths.length > 0 && !paths.some(sited);

const tour = (page, faults, visit) => {
    const named = paths.filter(sited);

    return crawl(page, named.length > 0 ? named : '/', faults, { ...WALK, visit, follow: named.length === 0 });
};

module.exports = { WALK, crawl, guest, impersonate, operated, paths, sited, tour, unnamed, walk };
