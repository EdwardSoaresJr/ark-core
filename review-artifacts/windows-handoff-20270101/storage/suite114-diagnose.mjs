import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-114-diagnose';
fs.mkdirSync(outDir, { recursive: true });

const shops = creds.shops;
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});

async function remap(tenant) {
  const { execFileSync } = await import('node:child_process');
  const sql = `UPDATE domains SET tenant_id = '${tenant}' WHERE domain = 'shop.ark.localhost';`;
  execFileSync('ssh', ['ark-staging-01', `sudo -u postgres psql -d ark_subscriber -c "${sql}"`], { stdio: 'pipe' });
}

async function login(page, email) {
  await page.goto('http://shop.ark.localhost:8088/app/login', { waitUntil: 'networkidle2', timeout: 60000 });
  await page.type('input[name="email"]', email);
  await page.type('input[name="password"]', creds.password);
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
}

function snippet(text, needles) {
  const lines = text.split('\n').map((line) => line.trim()).filter(Boolean);
  const hits = [];
  for (const needle of needles) {
    const index = lines.findIndex((line) => line.toLowerCase().includes(needle.toLowerCase()));
    if (index >= 0) hits.push(lines.slice(index, index + 4).join(' | '));
  }
  return hits;
}

const report = {};
try {
  for (const shop of shops) {
    await remap(shop.tenant);
    const page = await browser.newPage();
    await page.setViewport({ width: 1440, height: 900 });
    await login(page, shop.email);
    await page.goto('http://shop.ark.localhost:8088/app/dashboard', { waitUntil: 'networkidle2', timeout: 60000 });
    const dash = await page.evaluate(() => document.body.innerText);
    await page.goto('http://shop.ark.localhost:8088/app/appointments?day=2026-12-30&view=day', { waitUntil: 'networkidle2', timeout: 60000 });
    const day = await page.evaluate(() => document.body.innerText);
    const weekUrl = shop.key === 'twobay'
      ? 'http://shop.ark.localhost:8088/app/appointments?day=2026-12-30&view=week&allocate=workstation'
      : 'http://shop.ark.localhost:8088/app/appointments?day=2026-12-30&view=week&allocate=truck';
    await page.goto(weekUrl, { waitUntil: 'networkidle2', timeout: 60000 });
    const week = await page.evaluate(() => document.body.innerText);
    report[shop.key] = {
      dashboard: snippet(dash, ['No appointments', 'No stops', 'Today\'s appointments', 'Bay 1', 'Truck 1', 'Fleet truck', 'Solo truck', 'Hybrid', 'brakes']),
      day: snippet(day, ['Capacity', 'SCHEDULED', 'Agenda', 'Fleet truck', 'Solo truck', 'Hybrid', 'brakes', 'Unassigned']),
      week: snippet(week, ['Capacity', 'SCHEDULED', 'Truck 1', 'Truck 4', 'Unassigned', 'Bay 1', '0.0 h', '1h', '2h']),
    };
    fs.writeFileSync(`${outDir}/${shop.key}-dash.txt`, dash);
    fs.writeFileSync(`${outDir}/${shop.key}-day.txt`, day);
    fs.writeFileSync(`${outDir}/${shop.key}-week.txt`, week);
    await page.close();
  }
} finally {
  await remap('bd4c4ea4-00d8-4cad-a0d2-3af39a09d5c0');
  await browser.close();
}

fs.writeFileSync(`${outDir}/report.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
