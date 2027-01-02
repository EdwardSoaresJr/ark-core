import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(path.join(process.cwd(), 'package.json'));
const puppeteer = require('puppeteer');
const outDir = process.argv[2];
const base = 'http://127.0.0.1:8120';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
try {
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.type('input[name="email"]', 'admin@ark.test');
  await page.type('input[name="password"]', 'password');
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);

  await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.evaluate(() => window.scrollTo(0, 700));
  await new Promise((resolve) => setTimeout(resolve, 400));
  const desktop = await page.evaluate(() => {
    const header = document.querySelector('.ark-ro-workspace-tabs > .card-header');
    const rect = header.getBoundingClientRect();
    return { scrollY: window.scrollY, top: rect.top, bottom: rect.bottom, text: header.innerText.slice(0, 60) };
  });
  await page.screenshot({ path: path.join(outDir, 'workspace-desktop-scrolled-after.png'), fullPage: false });

  await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
  await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.evaluate(() => window.scrollTo(0, 520));
  await new Promise((resolve) => setTimeout(resolve, 400));
  const phone = await page.evaluate(() => {
    const header = document.querySelector('.ark-ro-workspace-tabs > .card-header');
    const rect = header.getBoundingClientRect();
    return { scrollY: window.scrollY, top: rect.top, bottom: rect.bottom, text: header.innerText.slice(0, 60) };
  });
  await page.screenshot({ path: path.join(outDir, 'workspace-phone-scrolled-after.png'), fullPage: false });
  console.log(JSON.stringify({ desktop, phone }));
} finally {
  await browser.close();
}
