import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-112-staging';
fs.mkdirSync(out, { recursive: true });
const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const base = 'https://suite.arksms.com';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();

await page.goto(base + '/app/login', { waitUntil: 'networkidle0', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }),
]);

const report = {};

await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1 });
await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
report.dashboard1440 = await page.evaluate(() => ({
    reminder: document.body.innerText.includes('Finish setting up your shop'),
    dismiss: [...document.querySelectorAll('button')].some((el) => el.textContent.trim() === 'Dismiss'),
    heading: [...document.querySelectorAll('h2')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter((text) => /schedule/i.test(text)),
    bays: [...document.querySelectorAll('.ark-shop-dashboard__bay strong')].map((el) => el.textContent.trim()),
    shopBoard: [...document.querySelectorAll('a, button')].some((el) => (el.textContent || '').replace(/\s+/g, ' ').trim() === 'Shop Board' && el.getBoundingClientRect().top < 200 && el.getBoundingClientRect().width > 0),
}));
await page.screenshot({ path: path.join(out, 'dashboard-1440.png') });

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
await page.evaluate(() => {
    const dismiss = [...document.querySelectorAll('button')].find((el) => /^dismiss$/i.test((el.textContent || '').trim()));
    dismiss?.click();
});
await new Promise((resolve) => setTimeout(resolve, 300));
report.dashboard390 = await page.evaluate(() => ({
    headerTop: document.querySelector('.ark-topbar') ? Math.round(document.querySelector('.ark-topbar').getBoundingClientRect().top) : null,
    customers: [...document.querySelectorAll('.ark-shop-dashboard__attention-customer')].map((el) => el.textContent.trim()),
    bays: [...document.querySelectorAll('.ark-shop-dashboard__bay strong')].map((el) => el.textContent.trim()),
    heading: document.body.innerText.includes('Service Schedule'),
}));
await page.screenshot({ path: path.join(out, 'dashboard-390.png') });

await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1, isMobile: false });
await page.goto(base + '/app/appointments?view=day', { waitUntil: 'networkidle0', timeout: 60000 });
report.day1440 = await page.evaluate(() => ({
    resources: [...document.querySelectorAll('a, button, [role="tab"]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter((text) => /bay|truck|agenda|technician|trucks/i.test(text)).slice(0, 20),
    hasTrucks: /\bTrucks\b/.test(document.body.innerText),
}));
await page.screenshot({ path: path.join(out, 'live-day-1440.png') });

await page.goto(base + '/app/appointments?view=week', { waitUntil: 'networkidle0', timeout: 60000 });
report.week1440 = await page.evaluate(() => ({
    allocate: [...document.querySelectorAll('[aria-label="Week Allocation"] a')].map((el) => el.textContent.trim()),
    hasTrucks: [...document.querySelectorAll('[aria-label="Week Allocation"] a')].some((el) => el.textContent.trim() === 'Trucks'),
    hasBays: [...document.querySelectorAll('[aria-label="Week Allocation"] a')].some((el) => el.textContent.trim() === 'Bays'),
}));
await page.screenshot({ path: path.join(out, 'live-week-1440.png') });

await page.goto(base + '/app/settings/shop?section=service-operations', { waitUntil: 'networkidle0', timeout: 60000 });
report.settings = await page.evaluate(() => ({
    url: location.href,
    mode: document.querySelector('select[name="service_operation_mode"]')?.value || null,
    resourceIdLabel: document.body.innerText.includes('Resource id'),
    nameLabel: [...document.querySelectorAll('label')].some((el) => el.textContent.trim() === 'Name'),
    bayOptions: [...document.querySelectorAll('#block-resource-id option')].map((el) => el.textContent.trim()).filter(Boolean),
}));
await page.screenshot({ path: path.join(out, 'settings-1440.png') });

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
await page.goto(base + '/app/appointments?view=day', { waitUntil: 'networkidle0', timeout: 60000 });
report.day390 = await page.evaluate(() => ({
    headerTop: document.querySelector('.ark-topbar') ? Math.round(document.querySelector('.ark-topbar').getBoundingClientRect().top) : null,
    hasTrucks: /\bTrucks\b/.test(document.body.innerText),
}));
await page.screenshot({ path: path.join(out, 'live-day-390.png') });
await page.goto(base + '/app/appointments?view=week', { waitUntil: 'networkidle0', timeout: 60000 });
await page.screenshot({ path: path.join(out, 'live-week-390.png') });

await page.goto(base + '/app/shop-board', { waitUntil: 'networkidle0', timeout: 60000 });
report.shopBoard390 = await page.evaluate(() => ({
    search: !!document.querySelector('input[type="search"], input[name="q"]'),
    checkIn: [...document.querySelectorAll('a, button')].some((el) => /check in/i.test(el.textContent || '') && el.getBoundingClientRect().width > 0),
    filters: [...document.querySelectorAll('button, a')].some((el) => /^filters$/i.test((el.textContent || '').trim()) && el.getBoundingClientRect().width > 0),
}));
await page.screenshot({ path: path.join(out, 'shop-board-390.png') });

fs.writeFileSync(path.join(out, 'live.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
