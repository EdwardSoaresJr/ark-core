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
await page.waitForSelector('[data-job-board-kanban-column="work_in_progress"] .ark-job-board-phone-card__vehicle');
await Promise.all([
  page.click('[data-job-board-kanban-column="work_in_progress"] .ark-job-board-phone-card__vehicle'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
const opened = page.url();
await page.screenshot({ path: `${outDir}/shop-board-390-ro.png` });
await page.goBack({ waitUntil: 'domcontentloaded', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 500));
const back = page.url();
const restored = await page.evaluate(() => document.body.innerText.includes('2014 Ford F-150 XLT') && document.body.innerText.includes('Due 11:00 AM'));
await page.screenshot({ path: `${outDir}/shop-board-390-back.png` });
await page.goto('http://shop.ark.localhost:8088/app/intake/create', { waitUntil: 'domcontentloaded', timeout: 60000 });
const checkIn = page.url();
await page.screenshot({ path: `${outDir}/shop-board-390-checkin.png` });
await page.goto('http://shop.ark.localhost:8088/app/repair-orders/5', { waitUntil: 'domcontentloaded', timeout: 60000 });
const draftText = await page.evaluate(() => document.body.innerText);
await page.screenshot({ path: `${outDir}/draft-ro-5.png` });
fs.writeFileSync(`${outDir}/draft-ro-5.txt`, draftText);
console.log(JSON.stringify({ opened, back, restored, checkIn, draft: /draft/i.test(draftText) }, null, 2));
await browser.close();
