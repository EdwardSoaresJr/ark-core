import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-112-modes';
fs.mkdirSync(out, { recursive: true });
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const context = await browser.createBrowserContext();
const page = await context.newPage();
await page.setViewport({ width: 1440, height: 900 });
const base = 'http://127.0.0.1:8113';
const report = {};

async function settle() {
    await new Promise((resolve) => setTimeout(resolve, 600));
}

await page.goto(base + '/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.type('input[name="email"]', 'admin@ark.test');
await page.type('input[name="password"]', 'password');
await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);

await page.goto(base + '/app/dashboard', { waitUntil: 'domcontentloaded', timeout: 60000 });
await settle();
report.dashboardClosed = await page.evaluate(() => document.body.innerText.includes('The shop is closed for today.') || document.body.innerText.includes('Next opening'));
report.dashboardText = await page.evaluate(() => {
    const match = document.body.innerText.match(/The shop is closed[^\n]*|Next opening[^\n]*|Open now[^\n]*/);
    return match ? match[0] : '';
});

await page.goto(base + '/app/schedule?customer=1', { waitUntil: 'domcontentloaded', timeout: 60000 });
await settle();
report.createForm = await page.evaluate(() => ({
    url: location.href,
    hasTruck: !!document.querySelector('#schedule-truck'),
    trucks: [...document.querySelectorAll('#schedule-truck option')].map((el) => el.textContent.trim()),
    hasConcern: !!document.querySelector('#schedule-concern'),
}));
await page.screenshot({ path: path.join(out, 'fleet-create-1440.png') });

if (report.createForm.hasConcern) {
    await page.$eval('#appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.select('#appointment-starts-time', '14:00');
    await page.select('#schedule-truck', '4');
    await page.$eval('#schedule-concern', (el) => { el.value = 'Function create Truck 4'; });
    await Promise.all([
        page.evaluate(() => [...document.querySelectorAll('button[type="submit"]')].find((el) => el.textContent.trim() === 'Schedule')?.click()),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    report.afterCreate = { url: page.url(), text: await page.evaluate(() => document.body.innerText.slice(0, 500)) };
    await page.screenshot({ path: path.join(out, 'fleet-created-1440.png') });
}

const createdId = (report.afterCreate?.url || '').match(/appointments\/(\d+)/)?.[1] || null;
report.createdId = createdId;

await page.goto(base + '/app/schedule?customer=2', { waitUntil: 'domcontentloaded', timeout: 60000 });
await settle();
if (await page.$('#schedule-concern')) {
    await page.$eval('#appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.select('#appointment-starts-time', '14:00');
    await page.select('#schedule-truck', '4');
    await page.$eval('#schedule-concern', (el) => { el.value = 'Function overlap Truck 4'; });
    await Promise.all([
        page.evaluate(() => [...document.querySelectorAll('button[type="submit"]')].find((el) => el.textContent.trim() === 'Schedule')?.click()),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null),
    ]);
    await settle();
    report.overlap = await page.evaluate(() => ({
        url: location.href,
        error: document.querySelector('.alert-danger, .invalid-feedback, [role="alert"]')?.textContent.trim() || '',
        textHasOverlap: /overlap|already|travel buffer|blocked/i.test(document.body.innerText),
        snippet: document.body.innerText.slice(0, 400),
    }));
    await page.screenshot({ path: path.join(out, 'fleet-overlap-1440.png') });
}

if (createdId) {
    await page.goto(base + '/app/appointments/' + createdId, { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle();
    await page.click('[data-appointment-editor] summary');
    await settle();
    await page.$eval('[data-appointment-editor] #appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.select('[data-appointment-editor] #appointment-starts-time', '15:00');
    await Promise.all([
        page.click('[data-appointment-editor] button[type="submit"]'),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    report.reschedule = await page.evaluate(() => document.body.innerText.slice(0, 400));
    await page.screenshot({ path: path.join(out, 'fleet-rescheduled-1440.png') });

    const canceled = await page.evaluate(() => {
        const button = [...document.querySelectorAll('[data-appointment-status-actions] button')].find((el) => /cancel/i.test(el.textContent));
        button?.click();
        return !!button;
    });
    if (canceled) {
        await page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null);
        await settle();
    }
    report.cancel = {
        clicked: canceled,
        text: await page.evaluate(() => document.body.innerText.slice(0, 400)),
    };
    await page.screenshot({ path: path.join(out, 'fleet-canceled-1440.png') });
}

await page.goto(base + '/app/settings/shop?section=service-operations', { waitUntil: 'domcontentloaded', timeout: 60000 });
await settle();
await page.select('#block-resource-type', 'truck');
await page.evaluate(() => document.querySelector('#block-resource-type')?.dispatchEvent(new Event('change', { bubbles: true })));
await settle();
const truckOption = await page.evaluate(() => {
    const option = [...document.querySelectorAll('#block-resource-id option')].find((el) => el.textContent.trim() === 'Truck 4' && !el.hidden && el.style.display !== 'none');
    return option ? option.value : '';
});
if (truckOption) {
    await page.select('#block-resource-id', truckOption);
}
await page.$eval('#block-starts', (el) => { el.value = '2026-12-30T08:00'; });
await page.$eval('#block-ends', (el) => { el.value = '2026-12-30T09:00'; });
await page.$eval('#block-reason', (el) => { el.value = 'Truck 4 wash'; });
await Promise.all([
    page.click('form[action*="schedule-blocks"] button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
await settle();
report.blocked = await page.evaluate(() => ({
    named: document.body.innerText.includes('Truck 4') && document.body.innerText.includes('Truck 4 wash'),
    resourceId: document.body.innerText.includes('Resource id'),
}));
await page.screenshot({ path: path.join(out, 'fleet-blocked-1440.png'), fullPage: true });

const bay = await browser.createBrowserContext();
const bayPage = await bay.newPage();
await bayPage.setViewport({ width: 1440, height: 900 });
await bayPage.goto('http://127.0.0.1:8111/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
await bayPage.type('input[name="email"]', 'admin@ark.test');
await bayPage.type('input[name="password"]', 'password');
await Promise.all([
    bayPage.click('button[type="submit"]'),
    bayPage.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
await bayPage.goto('http://127.0.0.1:8111/app/dashboard', { waitUntil: 'domcontentloaded', timeout: 60000 });
await settle();
report.bayNext = await bayPage.evaluate(() => document.querySelector('.ark-shop-dashboard__next')?.textContent.trim() || '');
await bay.close();

fs.writeFileSync(path.join(out, 'functions.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
