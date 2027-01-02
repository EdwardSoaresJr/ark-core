import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(path.join(process.cwd(), 'package.json'));
const puppeteer = require('puppeteer');

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
fs.mkdirSync(outDir, { recursive: true });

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

  for (const [name, width, height] of [
    ['workspace-tablet-portrait', 768, 1024],
    ['workspace-tablet-landscape', 1024, 768],
  ]) {
    await page.setViewport({ width, height, isMobile: width < 800, hasTouch: true });
    await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.evaluate(() => window.scrollTo(0, 560));
    await new Promise((resolve) => setTimeout(resolve, 250));
    await page.screenshot({ path: path.join(outDir, `${name}-scrolled-after.png`), fullPage: false });
    await page.evaluate(() => window.scrollTo(0, 0));
    const expand = await page.$('[data-ro-header-expand]');
    if (expand) {
      await page.evaluate(() => document.querySelector('[data-ro-header-expand]')?.click());
      await new Promise((resolve) => setTimeout(resolve, 350));
      await page.screenshot({ path: path.join(outDir, `${name}-expanded-after.png`), fullPage: false });
    }
  }
} finally {
  await browser.close();
}
