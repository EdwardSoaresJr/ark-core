import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-117-staging';
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844 });
await page.goto('http://shop.ark.localhost:8088/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
await page.goto('http://shop.ark.localhost:8088/app?view=cards', { waitUntil: 'domcontentloaded', timeout: 60000 });
const href = await page.$eval('.ark-job-board-toolbar-checkin a', (el) => el.href);
await Promise.all([
  page.click('.ark-job-board-toolbar-checkin a'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
const text = await page.evaluate(() => document.body.innerText.slice(0, 500));
await page.screenshot({ path: `${outDir}/shop-board-390-checkin.png` });
console.log(JSON.stringify({ href, url: page.url(), text }, null, 2));
await browser.close();
