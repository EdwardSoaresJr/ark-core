import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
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

async function inspect(url) {
  await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }' });
  await new Promise((resolve) => setTimeout(resolve, 800));
  return page.evaluate(() => {
    const now = document.querySelector('[data-schedule-now]');
    const label = now?.querySelector('.ark-cal-now__label')?.textContent?.trim() || null;
    const style = now ? getComputedStyle(now) : null;
    return {
      url: location.href,
      title: document.title,
      nowCount: document.querySelectorAll('[data-schedule-now]').length,
      nowLabel: label,
      nowTop: now ? now.style.top : null,
      borderTop: style ? style.borderTopColor : null,
      text: document.body.innerText.slice(0, 1800),
    };
  });
}

const today = await inspect(`${base}/app/appointments`);
const todayShot = path.join(outDir, '79-schedule-desktop-after.png');
await page.screenshot({ path: todayShot, fullPage: false });
await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
await new Promise((resolve) => setTimeout(resolve, 300));
const todayLower = path.join(outDir, '79-schedule-desktop-after-lower.png');
await page.screenshot({ path: todayLower, fullPage: false });

const dec29 = await inspect(`${base}/app/appointments?day=2026-12-29`);
const dec29Shot = path.join(outDir, '79-schedule-desktop-dec29-after.png');
await page.evaluate(() => window.scrollTo(0, 0));
await page.screenshot({ path: dec29Shot, fullPage: false });

console.log(JSON.stringify({ today, todayShot, todayLower, dec29, dec29Shot }, null, 2));
await browser.close();
