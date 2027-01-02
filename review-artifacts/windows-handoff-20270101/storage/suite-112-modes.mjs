import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-112-modes';
fs.mkdirSync(out, { recursive: true });
const shops = [
    { key: 'bay', port: 8111 },
    { key: 'solo', port: 8112 },
    { key: 'fleet', port: 8113 },
    { key: 'hybrid', port: 8114 },
];
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const report = {};

async function settle(page) {
    await new Promise((resolve) => setTimeout(resolve, 800));
}

async function login(page, port) {
    const base = 'http://127.0.0.1:' + port;
    const loginResponse = await page.goto(base + '/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
    const email = await page.$('input[name="email"]');
    if (!email) {
        throw new Error('login missing email on ' + page.url() + ' status ' + loginResponse?.status() + ' text ' + (await page.evaluate(() => document.body?.innerText || '')).slice(0, 200));
    }
    await page.type('input[name="email"]', 'admin@ark.test');
    await page.type('input[name="password"]', 'password');
    await Promise.all([
        page.click('button[type="submit"]'),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    return base;
}

for (const shop of shops) {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    const base = await login(page, shop.port);
    const shopReport = { urlAfterLogin: page.url() };
    for (const width of [1440, 390]) {
        const height = width === 390 ? 844 : 900;
        await page.setViewport({ width, height, deviceScaleFactor: 1, isMobile: width < 700, hasTouch: width < 700 });
        await page.goto(base + '/app/dashboard', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await page.waitForSelector('body', { timeout: 30000 });
        await settle(page);
        shopReport['dashboard' + width] = await page.evaluate(() => ({
            heading: document.body.innerText.includes('Service Schedule'),
            route: document.body.innerText.includes("Today's route") || document.body.innerText.includes('No stops on today'),
            trucks: /Truck \d/.test(document.body.innerText),
            bays: [...document.querySelectorAll('.ark-shop-dashboard__bay strong')].map((el) => el.textContent.trim()),
            views: [...document.querySelectorAll('[aria-label="Service Schedule view"] a, [aria-label="Service Schedule view"] button')].map((el) => el.textContent.trim()),
            next: document.querySelector('.ark-shop-dashboard__next')?.textContent.trim()
                || (document.body.innerText.match(/The shop is closed[^\n]*/)?.[0] ?? ''),
            reminder: document.body.innerText.includes('Finish setting up your shop') || document.body.innerText.includes('Finish shop setup'),
        }));
        await page.screenshot({ path: path.join(out, shop.key + '-dashboard-' + width + '.png') });

        await page.goto(base + '/app/appointments?view=day', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await settle(page);
        shopReport['day' + width] = await page.evaluate(() => ({
            chips: [...document.querySelectorAll('[data-schedule-lenses] a')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()),
            unassigned: document.body.innerText.includes('Unassigned'),
        }));
        await page.screenshot({ path: path.join(out, shop.key + '-day-' + width + '.png') });

        await page.goto(base + '/app/appointments?view=week', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await settle(page);
        shopReport['week' + width] = await page.evaluate(() => ({
            allocate: [...document.querySelectorAll('[aria-label="Week Allocation"] a')].map((el) => el.textContent.trim()),
        }));
        await page.screenshot({ path: path.join(out, shop.key + '-week-' + width + '.png') });

        if (shopReport['week' + width].allocate.includes('Trucks')) {
            await page.goto(base + '/app/appointments?view=week&allocate=truck', { waitUntil: 'domcontentloaded', timeout: 60000 });
            await settle(page);
            shopReport['weekTrucks' + width] = await page.evaluate(() => ({
                textHasUnassigned: document.body.innerText.includes('Unassigned'),
                textHasTruck: /Truck \d/.test(document.body.innerText),
            }));
            await page.screenshot({ path: path.join(out, shop.key + '-week-trucks-' + width + '.png') });
        }
        if (shopReport['week' + width].allocate.includes('Bays')) {
            await page.goto(base + '/app/appointments?view=week&allocate=workstation', { waitUntil: 'domcontentloaded', timeout: 60000 });
            await settle(page);
            await page.screenshot({ path: path.join(out, shop.key + '-week-bays-' + width + '.png') });
        }
    }

    await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1, isMobile: false });
    await page.goto(base + '/app/settings/shop?section=service-operations', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(page);
    shopReport.settings = await page.evaluate(() => ({
        mode: document.querySelector('select[name="service_operation_mode"] option:checked')?.textContent.trim() || null,
        resourceId: document.body.innerText.includes('Resource id'),
        names: [...document.querySelectorAll('#block-resource-id option')].map((el) => el.textContent.trim()).filter((text) => text && text !== 'Choose a name'),
        types: [...document.querySelectorAll('#block-resource-type option')].map((el) => el.textContent.trim()),
    }));
    await page.screenshot({ path: path.join(out, shop.key + '-settings-1440.png') });
    report[shop.key] = shopReport;
    await context.close();
}

fs.writeFileSync(path.join(out, 'modes.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
