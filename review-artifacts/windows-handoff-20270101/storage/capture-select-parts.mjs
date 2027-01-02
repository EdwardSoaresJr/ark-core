import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'after';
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

const route = '/app/repair-orders/1?view=builder';
await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }' });
await page.waitForSelector('[data-ro-builder-select-parts]', { timeout: 15000 });
await page.click('[data-ro-builder-select-parts]');
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-parts-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 10000 });
await new Promise((resolve) => setTimeout(resolve, 1200));
const file = path.join(outDir, `84-select-parts-desktop-${label}.png`);
await page.screenshot({ path: file, fullPage: false });
await page.evaluate(() => {
  const panel = document.querySelector('[data-ro-builder-parts-drawer] .ark-ro-builder-drawer__panel');
  if (panel) panel.scrollTop = panel.scrollHeight;
  window.scrollTo(0, document.body.scrollHeight);
});
await new Promise((resolve) => setTimeout(resolve, 300));
const lowerFile = path.join(outDir, `84-select-parts-desktop-${label}-lower.png`);
await page.screenshot({ path: lowerFile, fullPage: false });
const fullFile = path.join(outDir, `84-select-parts-desktop-${label}-full.png`);
await page.screenshot({ path: fullFile, fullPage: true });
const text = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-parts-drawer]');
  return drawer ? drawer.innerText.slice(0, 1800) : document.body.innerText.slice(0, 1800);
});
console.log(JSON.stringify({ file, lowerFile, fullFile, url: page.url(), text }, null, 2));
await browser.close();
