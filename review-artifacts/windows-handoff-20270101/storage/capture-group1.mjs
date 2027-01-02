import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(path.join(process.cwd(), 'package.json'));
const puppeteer = require('puppeteer');

const base = 'http://127.0.0.1:8110';
const outDir = process.argv[2];
fs.mkdirSync(outDir, { recursive: true });

const shots = [
  ['73-dashboard-desktop-after.png', '/app/dashboard', 1440, 900],
  ['74-scoreboard-desktop-after.png', '/app/owner/scoreboard', 1440, 900],
  ['75-shop-board-desktop-after.png', '/app/shop-board', 1440, 900],
  ['80-attention-desktop-after.png', '/app/work/tasks', 1440, 900],
  ['91-dashboard-phone-after.png', '/app/dashboard', 390, 844],
  ['92-shop-board-phone-after.png', '/app/shop-board', 390, 844],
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
  for (const [file, route, width, height] of shots) {
    await page.setViewport({ width, height });
    const response = await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.screenshot({ path: path.join(outDir, file), fullPage: true });
    report.push({
      file,
      route,
      status: response?.status() ?? 0,
      title: await page.title(),
      url: page.url(),
    });
  }
  fs.writeFileSync(path.join(outDir, 'group1-after.json'), JSON.stringify(report, null, 2));
  console.log(JSON.stringify(report, null, 2));
} finally {
  await browser.close();
}
