const { mkdirSync, writeFileSync } = require('fs');
const { test, expect } = require('@playwright/test');
const { walk } = require('../crawl');

const pace = process.env.ADZERCMS_PACE;
const VISITS = 3;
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

test.skip(!pace, 'ADZERCMS_PACE names the directory of the timings');

test('[ACMS-TEST-0211] pages are timed', async ({ page, isMobile }, info) => {
    test.setTimeout(0);
    const pages = [];
    mkdirSync(pace, { recursive: true });

    if (isMobile) {
        const browser = await page.context().newCDPSession(page);
        await browser.send('Emulation.setCPUThrottlingRate', { rate: PHONE_SLOWDOWN });
    }

    await walk(page, [], async (_, path) => {
        const visits = [await page.evaluate(timing, TASK)];
        while (visits.length < VISITS) {
            await page.goto(path, { waitUntil: 'networkidle' });
            visits.push(await page.evaluate(timing, TASK));
        }
        const { route, server, fragments, ...numbers } = visits.at(-1);
        const shares = new Set(visits.flatMap((visit) => Object.keys(visit.server)));
        pages.push({
            path,
            route,
            ...Object.fromEntries(Object.keys(numbers).map((key) => [key, Math.round(middle(visits.map((visit) => visit[key])))])),
            server: Object.fromEntries([...shares].map((share) => [share, middle(visits.map((visit) => visit.server[share] ?? 0))])),
            fragments,
        });
        writeFileSync(`${pace}/${info.project.name}.json`, `${JSON.stringify(pages, null, 1)}\n`);

        return false;
    });

    expect(pages.length, 'the walk times no page').toBeGreaterThan(0);
});
