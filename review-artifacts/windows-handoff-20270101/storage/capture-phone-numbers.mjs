import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'before';
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

await page.goto(`${base}/app/settings/shop?section=communications`, { waitUntil: 'networkidle2', timeout: 60000 });
const settingsFile = path.join(outDir, `08-phone-numbers-desktop-${label}-settings.png`);
await page.screenshot({ path: settingsFile, fullPage: false });
const settingsUrl = page.url();
const settingsText = await page.evaluate(() => document.body.innerText.slice(0, 1600));

await page.goto(`${base}/app/shop/communications`, { waitUntil: 'networkidle2', timeout: 60000 });
const file = path.join(outDir, `08-phone-numbers-desktop-${label}.png`);
await page.screenshot({ path: file, fullPage: false });
await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
await new Promise((resolve) => setTimeout(resolve, 300));
const lowerFile = path.join(outDir, `08-phone-numbers-desktop-${label}-lower.png`);
await page.screenshot({ path: lowerFile, fullPage: false });
const text = await page.evaluate(() => document.body.innerText.slice(0, 1800));
console.log(JSON.stringify({ settingsUrl, settingsFile, settingsText, url: page.url(), file, lowerFile, text }, null, 2));
await browser.close();
