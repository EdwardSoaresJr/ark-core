import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'before';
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

const route = '/app/repair-orders/1?view=builder&panel=send';
await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-send-panel]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 15000 });
const file = path.join(outDir, `104-send-estimate-phone-${label}.png`);
await page.screenshot({ path: file, fullPage: false });
const markers = await page.evaluate(() => ({
  send: !!document.querySelector('[data-ro-builder-send-panel]'),
  to: !!document.querySelector('[data-send-estimate-to]'),
  message: !!document.querySelector('[data-send-estimate-message]'),
  url: location.href,
  text: document.querySelector('[data-ro-builder-send-panel]')?.innerText?.slice(0, 500) || '',
}));
console.log(JSON.stringify({ file, ...markers }));
await browser.close();
