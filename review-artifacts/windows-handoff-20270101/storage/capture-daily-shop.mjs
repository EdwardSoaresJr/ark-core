import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'before';
fs.mkdirSync(outDir, { recursive: true });

const shots = [
  ['80-attention-desktop', '/app/work/queues/tasks', 1440, 900],
  ['80-attention-phone', '/app/work/queues/tasks', 390, 844],
  ['73-dashboard-desktop', '/app/dashboard', 1440, 900],
  ['91-dashboard-phone', '/app/dashboard', 390, 844],
  ['75-shop-board-desktop', '/app/shop-board', 1440, 900],
  ['92-shop-board-phone', '/app/shop-board', 390, 844],
  ['74-scoreboard-desktop', '/app/owner/scoreboard', 1440, 900],
];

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

const report = [];
for (const [name, route, width, height] of shots) {
  await page.setViewport({ width, height, isMobile: width < 500, hasTouch: width < 500 });
  await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
  const file = path.join(outDir, `${name}-${label}.png`);
  await page.screenshot({ path: file, fullPage: false });
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await new Promise((resolve) => setTimeout(resolve, 300));
  const lowerFile = path.join(outDir, `${name}-${label}-lower.png`);
  await page.screenshot({ path: lowerFile, fullPage: false });
  const text = await page.evaluate(() => document.body.innerText.slice(0, 1800));
  report.push({ name, route, url: page.url(), file, lowerFile, text });
}
console.log(JSON.stringify(report, null, 2));
await browser.close();
