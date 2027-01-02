import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

const shots = [
  ['79-schedule-week-desktop-after.png', '/app/appointments?view=week', 1440, 900, false],
  ['79-schedule-month-desktop-after.png', '/app/appointments?view=month', 1440, 900, false],
  ['79-schedule-week-dec29-desktop-after.png', '/app/appointments?day=2026-12-29&view=week', 1440, 900, false],
  ['79-schedule-week-oct-desktop-after.png', '/app/appointments?day=2026-10-15&view=week', 1440, 900, false],
  ['111-hybrid-schedule-week-phone-after.png', '/app/appointments?view=week', 390, 844, true],
  ['111-hybrid-schedule-month-phone-after.png', '/app/appointments?view=month', 390, 844, true],
];

const results = [];
for (const [name, route, width, height, mobile] of shots) {
  await page.setViewport({ width, height, isMobile: mobile, hasTouch: mobile });
  await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }' });
  await new Promise((resolve) => setTimeout(resolve, 600));
  const file = path.join(outDir, name);
  await page.screenshot({ path: file, fullPage: false });
  const markers = await page.evaluate(() => ({
    url: location.href,
    weekNow: document.querySelectorAll('[data-schedule-week-now]').length,
    monthNow: document.querySelectorAll('[data-schedule-month-now]').length,
    phoneNow: document.querySelectorAll('[data-schedule-phone-now]').length,
    boardNow: document.querySelectorAll('[data-schedule-board-now]').length,
    boardNowVisible: [...document.querySelectorAll('[data-schedule-board-now]')].some((el) => el.offsetParent !== null),
    text: document.body.innerText.slice(0, 1800),
  }));
  results.push({ file, ...markers });
}

console.log(JSON.stringify(results, null, 2));
await browser.close();
