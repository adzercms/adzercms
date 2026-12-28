const dns = require('dns');
const { isIP } = require('net');
const { defineConfig, devices } = require('@playwright/test');
const { results, session: storageState } = require('./session');

const baseURL = process.env.ADZERCMS_URL;
if (!baseURL) {
    throw new Error('ADZERCMS_URL is not set: the runner gives the instance address');
}

const { hostname } = new URL(baseURL);
const address = process.env.ADZERCMS_ADDRESS;
const hosts = [hostname, ...(process.env.ADZERCMS_HOSTS ?? '').split(/\s+/).filter(Boolean)];
if (address) {
    const { lookup } = dns.promises;
    const family = isIP(address);
    dns.promises.lookup = (host, options) => (hosts.includes(host)
        ? Promise.resolve(options.family === family ? [{ address, family }] : [])
        : lookup(host, options));
}

const guide = /guide\.spec\.js$/;
const site = new URL(process.env.ADZERCMS_SITE ?? baseURL).hostname;

module.exports = defineConfig({
    testDir: process.env.ADZERCMS_SPECS || './specs',
    outputDir: results,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    use: {
        baseURL,
        launchOptions: {
            args: address ? [`--host-resolver-rules=${hosts.map((host) => `MAP ${host} ${address}`).join(', ')}`] : [],
            env: { ...process.env, HOME: process.env.ADZERCMS_HOME ?? process.env.HOME },
        },
        trace: 'retain-on-failure',
        actionTimeout: 15000,
        navigationTimeout: 30000,
    },
    projects: [
        { name: 'login', testDir: './specs', testMatch: /login\.setup\.js/, teardown: 'logout' },
        { name: 'logout', testDir: './specs', testMatch: /logout\.teardown\.js/, use: { storageState } },
        {
            name: 'phone',
            testIgnore: guide,
            dependencies: ['login'],
            use: { ...devices['Galaxy S24'], storageState },
        },
        {
            name: 'desktop',
            testIgnore: guide,
            dependencies: ['login'],
            use: { ...devices['Desktop Chrome'], storageState },
        },
        {
            name: 'guide',
            testMatch: guide,
            dependencies: ['login'],
            snapshotPathTemplate: '{testDir}/../../docs/images/{arg}{ext}',
            use: {
                ...devices['Desktop Chrome'], viewport: { width: 1100, height: 800 }, locale: process.env.ADZERCMS_LANGUAGE, storageState,
                launchOptions: { args: [`--host-resolver-rules=MAP *.${site} ${hostname}`] },
            },
        },
    ],
});
