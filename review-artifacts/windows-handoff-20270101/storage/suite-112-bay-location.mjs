import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-112-staging';
fs.mkdirSync(out, { recursive: true });
const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const base = 'https://suite.arksms.com';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto(base + '/app/login', { waitUntil: 'networkidle0', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }),
]);
await page.goto(base + '/app/locations', { waitUntil: 'networkidle0', timeout: 60000 });
const locations = await page.evaluate(() => [...document.querySelectorAll('tbody tr')].map((row) => ({
    name: row.querySelector('td')?.textContent.trim() || '',
    current: row.innerText.includes('Current'),
})));
await page.screenshot({ path: path.join(out, 'locations-1440.png') });
const bay = locations.find((location) => /bay/i.test(location.name) && !location.current);
if (bay) {
    const switched = await page.evaluate((name) => {
        const row = [...document.querySelectorAll('tbody tr')].find((el) => (el.querySelector('td')?.textContent || '').includes(name));
        row?.querySelector('button')?.click();
        return !!row;
    }, bay.name);
    await page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }).catch(() => {});
    await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
    const dash = await page.evaluate(() => ({
        shop: document.body.innerText.slice(0, 200),
        heading: document.body.innerText.includes('Service Schedule'),
        bays: [...document.querySelectorAll('.ark-shop-dashboard__bay strong')].map((el) => el.textContent.trim()),
        next: document.querySelector('.ark-shop-dashboard__next')?.textContent.trim() || '',
    }));
    await page.screenshot({ path: path.join(out, 'staging-bay-dashboard-1440.png') });
    await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
    await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
    await page.screenshot({ path: path.join(out, 'staging-bay-dashboard-390.png') });
    await page.setViewport({ width: 1440, height: 900, isMobile: false });
    await page.goto(base + '/app/appointments?view=day', { waitUntil: 'networkidle0', timeout: 60000 });
    await page.screenshot({ path: path.join(out, 'staging-bay-day-1440.png') });
    await page.goto(base + '/app/appointments?view=week', { waitUntil: 'networkidle0', timeout: 60000 });
    const week = await page.evaluate(() => [...document.querySelectorAll('[aria-label="Week Allocation"] a')].map((el) => el.textContent.trim()));
    await page.screenshot({ path: path.join(out, 'staging-bay-week-1440.png') });
    console.log(JSON.stringify({ locations, switched, dash, week }, null, 2));
} else {
    console.log(JSON.stringify({ locations, switched: false }, null, 2));
}
await browser.close();
