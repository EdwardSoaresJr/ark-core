import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-111-staging';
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
for (const width of [390, 1440]) {
    const height = width === 390 ? 844 : 900;
    await page.setViewport({ width, height, deviceScaleFactor: 1, isMobile: width < 700, hasTouch: width < 700 });
    await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
    await page.evaluate(() => {
        for (const key of Object.keys(localStorage)) {
            if (key.startsWith('ark:dashboard-setup-dismissed:')) localStorage.setItem(key, '1');
        }
        document.getElementById('stancl-setup-prompt')?.remove();
    });
    await page.reload({ waitUntil: 'networkidle0', timeout: 60000 });
    report['dashboard' + width] = await page.evaluate(() => ({
        heading: [...document.querySelectorAll('h2')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter((text) => /schedule/i.test(text)),
        serviceSchedule: document.body.innerText.includes('Service Schedule'),
        baySchedule: document.body.innerText.includes('Bay schedule'),
        bays: [...document.querySelectorAll('.ark-shop-dashboard__bay strong')].map((el) => el.textContent.trim()),
        customers: [...document.querySelectorAll('.ark-shop-dashboard__attention-customer')].map((el) => el.textContent.trim()),
        headerTop: document.querySelector('.ark-topbar') ? Math.round(document.querySelector('.ark-topbar').getBoundingClientRect().top) : null,
        shopBoardButton: [...document.querySelectorAll('a, button')].some((el) => /shop board/i.test(el.textContent || '') && el.getBoundingClientRect().width > 0),
    }));
    await page.screenshot({ path: path.join(out, 'dashboard-' + width + '.png') });
}

await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1 });
await page.goto(base + '/app/settings/shop?section=service-operations', { waitUntil: 'networkidle0', timeout: 60000 });
report.settings = {
    url: page.url(),
    hasServiceOperations: await page.evaluate(() => document.body.innerText.includes('Service Operations') || document.body.innerText.includes('Traditional bay shop')),
    text: await page.evaluate(() => document.body.innerText.slice(0, 500)),
};
await page.screenshot({ path: path.join(out, 'settings-1440.png') });

await page.goto(base + '/app/appointments', { waitUntil: 'networkidle0', timeout: 60000 });
report.schedule = {
    url: page.url(),
    hasDay: await page.evaluate(() => /Day|Week|Month/.test(document.body.innerText)),
};
await page.screenshot({ path: path.join(out, 'appointments-1440.png') });

fs.writeFileSync(path.join(out, 'staging.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
