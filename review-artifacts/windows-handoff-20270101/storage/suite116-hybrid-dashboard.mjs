import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const shop = creds.shops.find((row) => row.key === 'hybrid');
const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-116-staging';
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP hybrid.ss.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
await page.goto(`http://${shop.host}:8088/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name="email"]', shop.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

const shots = [
  ['hybrid-dashboard-bays-1440', 1440, 1100, '/app/dashboard'],
  ['hybrid-dashboard-bays-390', 390, 844, '/app/dashboard'],
  ['hybrid-dashboard-trucks-1440', 1440, 1100, '/app/dashboard?schedule_view=trucks'],
  ['hybrid-dashboard-trucks-390', 390, 844, '/app/dashboard?schedule_view=trucks'],
];

const report = {
  server: 'ark-staging-01',
  public_ipv4: '64.227.98.127',
  release: '2026.12.30-116',
  address: `http://${shop.host}:8088/app/dashboard`,
  shots: {},
};

for (const [name, width, height, path] of shots) {
  await page.setViewport({ width, height });
  await page.goto(`http://${shop.host}:8088${path}`, { waitUntil: 'networkidle2', timeout: 60000 });
  const text = await page.evaluate(() => document.body.innerText);
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
  fs.writeFileSync(`${outDir}/${name}.txt`, text);
  report.shots[name] = {
    url: page.url(),
    bayJob: text.includes('Hybrid bay job'),
    truckStop: text.includes('Hybrid truck stop'),
    unassignedStop: text.includes('Unassigned hybrid stop'),
    notAssignedToBay: text.includes('Not assigned to a bay'),
    truck1: text.includes('Truck 1'),
  };
}

fs.writeFileSync(`${outDir}/suite-116.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
