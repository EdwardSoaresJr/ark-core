import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(path.join(process.cwd(), 'package.json'));
const puppeteer = require('puppeteer');

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
fs.mkdirSync(outDir, { recursive: true });

const shots = [
  ['79-schedule-desktop-after.png', '/app/appointments', 1440, 900],
  ['79-schedule-desktop-dec29-after.png', '/app/appointments?day=2026-12-29', 1440, 900],
  ['111-hybrid-schedule-phone-after.png', '/app/appointments', 390, 844],
  ['111-hybrid-schedule-phone-dec29-after.png', '/app/appointments?day=2026-12-29', 390, 844],
  ['112-assign-appointment-phone-after.png', '/app/appointments/1/assign', 390, 844],
  ['113-assignment-confirmed-phone-after.png', '/app/appointments?day=2026-12-29', 390, 844],
  ['114-appointment-details-phone-after.png', '/app/appointments/1', 390, 844],
  ['115-start-service-visit-phone-after.png', '/app/appointments/1?visit=1', 390, 844],
  ['116-on-the-way-phone-after.png', '/app/appointments/1?visit=1&trip=1', 390, 844],
  ['117-arrival-phone-after.png', '/app/appointments/1?visit=1', 390, 844],
  ['118-vehicle-checkin-phone-after.png', '/app/intake/new?customer_id=1&vehicle_id=1&appointment_id=1&concern=Front%20brakes', 390, 844],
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
    await page.setViewport({ width, height, isMobile: width < 500, hasTouch: width < 500 });
    const response = await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.screenshot({ path: path.join(outDir, file), fullPage: false });
    const text = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 1800));
    report.push({
      file,
      route,
      status: response?.status() ?? 0,
      url: page.url(),
      title: await page.title(),
      text,
    });
  }
  fs.writeFileSync(path.join(outDir, 'group2-after.json'), JSON.stringify(report, null, 2));
  console.log(JSON.stringify(report.map(({ file, route, status, url }) => ({ file, route, status, url })), null, 2));
} finally {
  await browser.close();
}
