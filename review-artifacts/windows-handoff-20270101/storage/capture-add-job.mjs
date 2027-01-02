import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'after';
const tab = process.argv[4] || 'canned';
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
await page.waitForSelector('[data-ro-builder-add-job]', { timeout: 15000 });
await page.click('[data-ro-builder-add-job]');
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-add-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 10000 });
if (tab === 'custom' || tab === 'findings') {
  const wanted = tab === 'custom' ? 'Custom job' : 'Inspection findings';
  const buttons = await page.$$('[data-ro-builder-add-drawer] .ark-ro-builder-drawer__tabs button');
  for (const button of buttons) {
    const text = await button.evaluate((el) => el.textContent.trim());
    if (text.startsWith(wanted)) {
      await button.click();
      break;
    }
  }
  if (tab === 'custom') {
    await page.waitForSelector('#ro-builder-custom-summary', { visible: true, timeout: 5000 });
  }
}
await new Promise((resolve) => setTimeout(resolve, 1200));
const file = path.join(outDir, `83-add-job-desktop-${label}.png`);
await page.screenshot({ path: file, fullPage: false });
await page.evaluate(() => {
  const panel = document.querySelector('[data-ro-builder-add-drawer] .ark-ro-builder-drawer__panel');
  if (panel) panel.scrollTop = panel.scrollHeight;
  window.scrollTo(0, document.body.scrollHeight);
});
await new Promise((resolve) => setTimeout(resolve, 300));
const lowerFile = path.join(outDir, `83-add-job-desktop-${label}-lower.png`);
await page.screenshot({ path: lowerFile, fullPage: false });
const fullFile = path.join(outDir, `83-add-job-desktop-${label}-full.png`);
await page.screenshot({ path: fullFile, fullPage: true });
const text = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-add-drawer]');
  return drawer ? drawer.innerText.slice(0, 1800) : document.body.innerText.slice(0, 1800);
});
console.log(JSON.stringify({ file, lowerFile, fullFile, url: page.url(), tab, text }, null, 2));
await browser.close();
