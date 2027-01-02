import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844 });
await page.goto('http://shop.ark.localhost:8088/app/login', { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);
await page.goto('http://shop.ark.localhost:8088/app?view=cards', { waitUntil: 'networkidle2', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 400));
const before = await page.$eval('[data-job-board-kanban-column="waiting_approval"]', (el) => el.className);
await page.click('[data-job-board-phone-collapse="waiting_approval"]');
await new Promise((resolve) => setTimeout(resolve, 200));
const after = await page.$eval('[data-job-board-kanban-column="waiting_approval"]', (el) => ({
  className: el.className,
  bodyDisplay: getComputedStyle(el.querySelector('[data-job-board-kanban-column-body]')).display,
}));
const initials = await page.$$eval('.ark-job-board-phone-card__avatar', (nodes) => nodes.map((n) => n.textContent.trim()));
const htmlHasAvatar = await page.$eval('[data-job-board-kanban-column="work_in_progress"]', (el) => el.innerHTML.includes('ark-job-board-phone-card__avatar'));
console.log(JSON.stringify({ before, after, initials, htmlHasAvatar }, null, 2));
await page.screenshot({ path: 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-117-staging/shop-board-390-collapsed.png' });
await browser.close();
