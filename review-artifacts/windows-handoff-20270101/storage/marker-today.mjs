import fs from 'node:fs';
import puppeteer from 'puppeteer';

const blade = 'resources/views/operations/today/index.blade.php';
const original = fs.readFileSync(blade, 'utf8');
if (!original.includes('Bay schedule')) {
  console.log('blade missing Bay schedule');
  process.exit(1);
}
fs.writeFileSync(blade, original.replace('Bay schedule', 'Bay schedule PHASE6-VIEW-MARKER'));
console.log('wrote marker', fs.readFileSync(blade, 'utf8').includes('PHASE6-VIEW-MARKER'));

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.goto('http://127.0.0.1:8110/app/login', { waitUntil: 'networkidle2' });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([page.click('button[type=submit]'), page.waitForNavigation({ waitUntil: 'networkidle2' })]);
const response = await page.goto('http://127.0.0.1:8110/app/dashboard', { waitUntil: 'networkidle2' });
const html = await page.content();
console.log('status', response.status());
console.log('marker', html.includes('PHASE6-VIEW-MARKER'));
console.log('bay', html.includes('Bay schedule'));
console.log('service heading', html.includes('Service Schedule</h2>'));
await browser.close();

fs.writeFileSync(blade, original);
console.log('restored', fs.readFileSync(blade, 'utf8').includes('PHASE6-VIEW-MARKER') === false);
