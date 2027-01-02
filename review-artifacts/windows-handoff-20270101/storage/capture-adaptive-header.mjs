import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(path.join(process.cwd(), 'package.json'));
const puppeteer = require('puppeteer');

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'before';
fs.mkdirSync(outDir, { recursive: true });

const shots = [
  ['workspace-desktop', '/app/repair-orders/1', 1440, 900],
  ['workspace-phone', '/app/repair-orders/1', 390, 844],
  ['workspace-tablet-portrait', '/app/repair-orders/1', 768, 1024],
  ['workspace-tablet-landscape', '/app/repair-orders/1', 1024, 768],
  ['builder-desktop', '/app/repair-orders/1?view=builder', 1440, 900],
  ['builder-phone', '/app/repair-orders/1?view=builder', 390, 844],
  ['authorization-desktop', '/app/repair-orders/1?view=builder&panel=authorization', 1440, 900],
  ['inspection-desktop', '/app/repair-orders/1/inspection', 1440, 900],
  ['inspection-phone', '/app/repair-orders/1/inspection', 390, 844],
  ['job-desktop', '/app/repair-orders/1/jobs/1', 1440, 900],
  ['job-phone', '/app/repair-orders/1/jobs/1', 390, 844],
  ['release-desktop', '/app/repair-orders/1/release', 1440, 900],
  ['release-phone', '/app/repair-orders/1/release', 390, 844],
];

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

  const report = [];
  for (const [name, route, width, height] of shots) {
    await page.setViewport({ width, height, isMobile: width < 500, hasTouch: width < 500 });
    const response = await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }' });
    await new Promise((resolve) => setTimeout(resolve, 400));
    const file = path.join(outDir, `${name}-${label}.png`);
    await page.screenshot({ path: file, fullPage: false });
    const text = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 1600));
    const headers = await page.evaluate(() => ({
      workspace: Boolean(document.querySelector('[data-ro-workspace-header]')),
      builder: Boolean(document.querySelector('[data-ro-builder-header]')),
      identity: Boolean(document.querySelector('[data-identity-band]')),
      adaptive: Boolean(document.querySelector('[data-ro-adaptive-header]')),
      inspection: Boolean(document.querySelector('[data-inspection-workflow]')),
      job: Boolean(document.querySelector('[data-job-identity]')),
      release: Boolean(document.querySelector('[data-release-identity]')),
    }));
    report.push({ name, route, status: response?.status() ?? 0, url: page.url(), file, headers, text });
  }

  if (label !== 'before') {
    await page.setViewport({ width: 1440, height: 900, isMobile: false, hasTouch: false });
    await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.screenshot({ path: path.join(outDir, `workspace-desktop-semi-${label}.png`), fullPage: false });
    await page.evaluate(() => window.scrollTo(0, 700));
    await new Promise((resolve) => setTimeout(resolve, 250));
    await page.screenshot({ path: path.join(outDir, `workspace-desktop-scrolled-${label}.png`), fullPage: false });
    await page.evaluate(() => window.scrollTo(0, 0));
    const expand = await page.$('[data-ro-header-expand]');
    if (expand) {
      await expand.click();
      await new Promise((resolve) => setTimeout(resolve, 250));
      await page.screenshot({ path: path.join(outDir, `workspace-desktop-expanded-${label}.png`), fullPage: false });
    }

    await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
    await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.screenshot({ path: path.join(outDir, `workspace-phone-semi-${label}.png`), fullPage: false });
    await page.evaluate(() => window.scrollTo(0, 560));
    await new Promise((resolve) => setTimeout(resolve, 250));
    await page.screenshot({ path: path.join(outDir, `workspace-phone-scrolled-${label}.png`), fullPage: false });
    await page.evaluate(() => window.scrollTo(0, 0));
    const details = await page.$('[data-ro-header-expand]');
    if (details) {
      await details.click();
      await new Promise((resolve) => setTimeout(resolve, 350));
      await page.screenshot({ path: path.join(outDir, `workspace-phone-expanded-${label}.png`), fullPage: false });
    }
  }

  fs.writeFileSync(path.join(outDir, `header-${label}.json`), JSON.stringify(report, null, 2));
  console.log(JSON.stringify(report.map(({ name, route, status, headers }) => ({ name, route, status, headers })), null, 2));
} finally {
  await browser.close();
}
