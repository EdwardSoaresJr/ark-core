import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'after';
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({
  headless: true,
  args: [
    '--no-sandbox',
    '--disable-lcd-text',
    '--disable-font-subpixel-positioning',
    '--font-render-hinting=none',
    '--force-color-profile=srgb',
  ],
});
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

const route = '/app/repair-orders/1?view=builder';
await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }' });
await page.waitForSelector('[data-ro-builder-profit]', { timeout: 15000 });
await page.click('[data-ro-builder-profit]');
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-profit-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 10000 });
await page.evaluate(() => document.fonts.ready);
await new Promise((resolve) => setTimeout(resolve, 1800));
const file = path.join(outDir, `89-profitability-desktop-${label}.png`);
let previousShot = null;
let stableShot = null;
for (let attempt = 0; attempt < 12; attempt++) {
  const shot = await page.screenshot({ fullPage: false });
  const hash = crypto.createHash('sha256').update(shot).digest('hex');
  if (previousShot && previousShot.hash === hash) {
    stableShot = shot;
    break;
  }
  previousShot = { hash, shot };
  await new Promise((resolve) => setTimeout(resolve, 250));
}
if (!stableShot) {
  throw new Error('Order profitability first viewport did not stabilize');
}
fs.writeFileSync(file, stableShot);
await page.evaluate(() => {
  const panel = document.querySelector('[data-ro-builder-profit-drawer] .ark-ro-builder-drawer__panel');
  if (panel) panel.scrollTop = panel.scrollHeight;
  window.scrollTo(0, document.body.scrollHeight);
});
await new Promise((resolve) => setTimeout(resolve, 300));
const lowerFile = path.join(outDir, `89-profitability-desktop-${label}-lower.png`);
await page.screenshot({ path: lowerFile, fullPage: false });
const fullFile = path.join(outDir, `89-profitability-desktop-${label}-full.png`);
await page.screenshot({ path: fullFile, fullPage: true });
const text = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-profit-drawer]');
  return drawer ? drawer.innerText.slice(0, 2400) : document.body.innerText.slice(0, 2400);
});
console.log(JSON.stringify({ file, lowerFile, fullFile, url: page.url(), text }, null, 2));
await browser.close();
