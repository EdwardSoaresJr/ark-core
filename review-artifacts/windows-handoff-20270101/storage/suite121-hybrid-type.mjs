import fs from 'node:fs';
import puppeteer from 'puppeteer';

const modes = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const hybrid = modes.shops.find((row) => row.key === 'hybrid');
const outDir = 'C:/Projects/ark-ecosystem/postgresql-sync/ark-stancl/docs/evidence/suite-121';
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({
  headless: true,
  args: [
    '--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1, MAP hybrid.ss.ark.localhost 127.0.0.1',
  ],
});

const page = await browser.newPage();
await page.goto(`http://${hybrid.host}:8088/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.type('input[name="email"]', hybrid.email);
await page.type('input[name="password"]', modes.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);

await page.setViewport({ width: 1440, height: 1100 });
await page.goto(`http://${hybrid.host}:8088/app/dashboard`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const bays = await page.evaluate(() => {
  const unassigned = document.querySelector('[data-schedule-unassigned]');
  return {
    url: location.href,
    unassignedText: unassigned ? unassigned.innerText : '',
    typeLabels: [...document.querySelectorAll('.ark-shop-dashboard__unassigned-type')].map((el) => el.textContent.trim()),
    hasTypeUnknown: document.body.innerText.includes('Type unknown'),
    hasScheduled: (unassigned?.innerText || '').includes('Scheduled'),
    hasAssign: Boolean(unassigned?.querySelector('button')),
  };
});
await page.screenshot({ path: `${outDir}/hybrid-dashboard-bays-1440.png`, fullPage: true });

await page.setViewport({ width: 390, height: 844 });
await page.goto(`http://${hybrid.host}:8088/app/dashboard`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.evaluate(() => {
  const last = document.querySelector('[data-schedule-unassigned] .ark-shop-dashboard__route-stop:last-child');
  last?.scrollIntoView();
});
const phone = await page.evaluate(() => {
  const unassigned = document.querySelector('[data-schedule-unassigned]');
  return {
    unassignedText: unassigned ? unassigned.innerText : '',
    typeLabels: [...document.querySelectorAll('.ark-shop-dashboard__unassigned-type')].map((el) => el.textContent.trim()),
    hasTypeUnknown: document.body.innerText.includes('Type unknown'),
  };
});
await page.screenshot({ path: `${outDir}/hybrid-dashboard-390.png`, fullPage: true });

await browser.close();
const report = { bays, phone };
fs.writeFileSync(`${outDir}/suite-121-type.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
