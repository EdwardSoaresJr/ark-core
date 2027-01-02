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

await page.goto(`${base}/app/repair-orders/1/inspection`, { waitUntil: 'networkidle2', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 800));
await page.evaluate(() => {
  const buttons = [...document.querySelectorAll('[data-inspection-section] .card-header')];
  const leftFront = buttons.find((button) => (button.textContent || '').includes('Left Front'));
  leftFront?.click();
});
await new Promise((resolve) => setTimeout(resolve, 400));
await page.evaluate(() => {
  const section = [...document.querySelectorAll('[data-inspection-section]')].find((el) => (el.textContent || '').includes('Left Front'));
  section?.scrollIntoView({ block: 'start' });
});
await new Promise((resolve) => setTimeout(resolve, 300));
const file = path.join(outDir, `95-inspection-point-${label}.png`);
await page.screenshot({ path: file, fullPage: false });
await page.evaluate(() => window.scrollTo(0, window.scrollY + 700));
await new Promise((resolve) => setTimeout(resolve, 200));
const lowerFile = path.join(outDir, `95-inspection-point-${label}-lower.png`);
await page.screenshot({ path: lowerFile, fullPage: false });
const text = await page.evaluate(() => document.body.innerText.slice(0, 2200));
console.log(JSON.stringify({ file, lowerFile, url: page.url(), title: await page.title(), text }, null, 2));
await browser.close();
