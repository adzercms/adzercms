const { mkdirSync, writeFileSync } = require('fs');
const { test, expect } = require('@playwright/test');
const { WALK, crawl, paths, sited, walk } = require('../crawl');

const pace = process.env.ADZERCMS_PACE;
const VISITS = 3;
const SAMPLE = 3;
const TASK = 50;
const PHONE_SLOWDOWN = 4;

const timing = async (task) => {
    const observed = (type) => new Promise((resolve) => {
        const observer = new PerformanceObserver((list) => {
            observer.disconnect();
            resolve(list.getEntries());
        });
        observer.observe({ type, buffered: true });
        setTimeout(() => {
            observer.disconnect();
            resolve([]);
        }, 100);
    });
    const [navigation] = performance.getEntriesByType('navigation');
    const resources = performance.getEntriesByType('resource');
    const asked = ({ initiatorType }) => ['fetch', 'xmlhttprequest'].includes(initiatorType);
    const answered = ({ serverTiming }) => ({
        route: serverTiming.find(({ name }) => name === 'route')?.description,
        server: Object.fromEntries(serverTiming.filter(({ name }) => name !== 'route').map(({ name, duration }) => [name, duration])),
    });
    const [paints, tasks] = await Promise.all([observed('largest-contentful-paint'), observed('longtask')]);

    return {
        ...answered(navigation),
        ttfb: navigation.responseStart - navigation.requestStart,
        connect: navigation.requestStart - navigation.startTime,
        fcp: performance.getEntriesByName('first-contentful-paint')[0]?.startTime ?? 0,
        lcp: paints.at(-1)?.startTime ?? 0,
        ready: navigation.domContentLoadedEventEnd,
        settled: Math.max(navigation.responseEnd, ...resources.map(({ responseEnd }) => responseEnd)),
        blocked: tasks.reduce((sum, { duration }) => sum + duration - task, 0),
        elements: document.querySelectorAll('*').length,
        weight: navigation.decodedBodySize,
        sent: [navigation, ...resources].reduce((sum, { transferSize }) => sum + transferSize, 0),
        files: resources.filter((entry) => !asked(entry)).length,
        loaded: resources.filter((entry) => !asked(entry) && entry.transferSize > 0).length,
        fragments: resources.filter(asked).map((entry) => ({
            path: entry.name.replace(location.origin, ''), start: Math.round(entry.startTime), duration: Math.round(entry.duration), ...answered(entry),
        })),
    };
};

const middle = (values) => values.sort((a, b) => a - b)[Math.floor(values.length / 2)];

const prepare = async (page, isMobile) => {
    test.setTimeout(0);
    mkdirSync(pace, { recursive: true });

    if (isMobile) {
        const browser = await page.context().newCDPSession(page);
        await browser.send('Emulation.setCPUThrottlingRate', { rate: PHONE_SLOWDOWN });
    }
};

const timed = async (page, path, visits, address) => {
    while (visits.length < VISITS) {
        await page.goto(address(), { waitUntil: 'networkidle' });
        visits.push(await page.evaluate(timing, TASK));
    }
    const { route, server, fragments, ...numbers } = visits.at(-1);
    const shares = new Set(visits.flatMap((visit) => Object.keys(visit.server)));

    return {
        path,
        route,
        ...Object.fromEntries(Object.keys(numbers).map((key) => [key, Math.round(middle(visits.map((visit) => visit[key])))])),
        server: Object.fromEntries([...shares].map((share) => [share, middle(visits.map((visit) => visit.server[share] ?? 0))])),
        fragments,
    };
};

const uncached = (path, origin) => {
    const address = new URL(path, origin);
    address.searchParams.set('pace', Date.now());

    return address.href;
};

const save = (name, pages) => {
    writeFileSync(`${pace}/${name}.json`, `${JSON.stringify(pages, null, 1)}\n`);
};

test.skip(!pace, 'ADZERCMS_PACE names the directory of the timings');

test('[ACMS-TEST-0211] pages are timed', async ({ page, isMobile }, info) => {
    test.skip(paths.length > 0 && paths.every(sited), 'ADZERCMS_PATHS names no page of the admin and the cabinet');
    const pages = [];
    await prepare(page, isMobile);

    await walk(page, [], async (_, path) => {
        pages.push(await timed(page, path, [await page.evaluate(timing, TASK)], () => path));
        save(info.project.name, pages);

        return false;
    });

    expect(pages.length, 'the walk times no page').toBeGreaterThan(0);
});

test.describe('site', () => {
    const origin = process.env.ADZERCMS_SITE ?? process.env.ADZERCMS_URL;
    const named = paths.filter(sited);
    test.use({ baseURL: origin, serviceWorkers: 'block', storageState: { cookies: [], origins: [] } });

    test('[ACMS-TEST-0213] pages of the site are timed as a guest', async ({ page, isMobile }, info) => {
        test.skip(paths.length > 0 && named.length === 0, 'ADZERCMS_PATHS names no page of the site');
        const routes = new Map();
        const pages = [];
        await prepare(page, isMobile);

        await crawl(page, named.length > 0 ? named : '/', [], {
            ...WALK,
            follow: named.length === 0,
            visit: async (_, path) => {
                const { route, server } = await page.evaluate(timing, TASK);
                routes.set(route, [...routes.get(route) ?? [], { path, total: server.total ?? 0 }]);

                return false;
            },
        });

        for (const found of routes.values()) {
            const slowest = found.sort((a, b) => b.total - a.total).slice(0, named.length || SAMPLE);
            for (const { path } of slowest) {
                pages.push({ ...await timed(page, path, [], () => uncached(path, origin)), alike: found.length });
                save(`${info.project.name}-site`, pages);
            }
        }

        expect(pages.length, 'the walk times no page of the site').toBeGreaterThan(0);
    });
});
