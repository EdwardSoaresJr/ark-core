import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const suffix = process.argv[3] || 'before';
fs.mkdirSync(outDir, { recursive: true });

const shots = [
  [`79-schedule-desktop-${suffix}.png`, '/app/appointments', 1440, 900],
  [`77-customer-desktop-${suffix}.png`, '/app/customers/3', 1440, 900],
  [`78-vehicle-desktop-${suffix}.png`, '/app/vehicles/3', 1440, 900],
  [`check-in-desktop-${suffix}.png`, '/app/intake/new?customer_id=3&vehicle_id=3', 1440, 900],
  [`118-check-in-phone-${suffix}.png`, '/app/intake/new?customer_id=3&vehicle_id=3', 390, 844],
];

const rewrite = (url) => url.replace('http://127.0.0.1:8110', base);
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setRequestInterception(true);
page.on('request', (request) => {
  const url = request.url();
  if (url.startsWith('http://127.0.0.1:8110')) {
    request.continue({ url: rewrite(url) });
    return;
  }
  request.continue();
});

await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

const report = [];
for (const [file, route, width, height] of shots) {
  await page.setViewport({ width, height });
  const response = await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
  if (!page.url().startsWith(base)) {
    await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
  }
  await page.screenshot({ path: path.join(outDir, file), fullPage: true });
  report.push({ file, route, url: page.url(), status: response?.status() ?? null, title: await page.title() });
}
fs.writeFileSync(path.join(outDir, `group2-${suffix}.json`), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
