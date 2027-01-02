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
await page.goto(`${base}/app/repair-orders/1?view=builder&panel=send`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-send-panel]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 15000 });
await page.evaluate(() => {
  const panel = document.querySelector('[data-ro-builder-send-panel] .ark-ro-builder-drawer__panel');
  if (panel) panel.scrollTop = panel.scrollHeight;
});
await new Promise((resolve) => setTimeout(resolve, 400));
const file = path.join(outDir, `104-send-estimate-phone-${label}-lower.png`);
await page.screenshot({ path: file, fullPage: false });
const markers = await page.evaluate(() => ({
  included: document.querySelector('[data-send-estimate-included]')?.innerText?.slice(0, 180) || '',
  totals: document.querySelector('[data-send-estimate-totals]')?.innerText?.slice(0, 240) || '',
  send: [...document.querySelectorAll('button')].some((el) => el.textContent.includes('Send estimate')),
}));
console.log(JSON.stringify({ file, ...markers }));
await browser.close();
