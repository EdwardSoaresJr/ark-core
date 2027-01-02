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
  ['79-schedule-week-bays-desktop-after.png', '/app/appointments?view=week&allocate=workstation', 1440, 900, false],
  ['79-schedule-week-tech-desktop-after.png', '/app/appointments?view=week&allocate=technician', 1440, 900, false],
  ['79-schedule-week-bays-oct-desktop-after.png', '/app/appointments?day=2026-10-15&view=week&allocate=workstation', 1440, 900, false],
  ['111-hybrid-schedule-week-bays-phone-after.png', '/app/appointments?view=week&allocate=workstation', 390, 844, true],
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
    boardNow: document.querySelectorAll('[data-schedule-board-now]').length,
    boardNowVisible: [...document.querySelectorAll('[data-schedule-board-now]')].some((el) => el.offsetParent !== null),
    allocation: document.querySelector('[data-schedule-board="week-allocation"]') !== null,
    text: document.body.innerText.slice(0, 1800),
  }));
  results.push({ file, ...markers });
}

console.log(JSON.stringify(results, null, 2));
await browser.close();
