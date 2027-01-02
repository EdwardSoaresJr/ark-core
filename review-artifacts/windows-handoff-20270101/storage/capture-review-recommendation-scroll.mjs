import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'after';
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);
await page.goto(`${base}/app/repair-orders/1/recommendations/1/review?concern_id=1`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
await new Promise((resolve) => setTimeout(resolve, 400));
const file = path.join(outDir, `99-review-recommendation-phone-${label}-lower.png`);
await page.screenshot({ path: file, fullPage: false });
const markers = await page.evaluate(() => ({
  heading: document.querySelector('[data-recommendation-review] h2, .page-title')?.textContent?.trim() || '',
  send: [...document.querySelectorAll('button, a')].some((el) => el.textContent.includes('Send to advisor')),
  url: location.href,
}));
console.log(JSON.stringify({ file, ...markers }));
await browser.close();
