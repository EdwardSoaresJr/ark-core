import puppeteer from 'puppeteer';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-49a1f898-e375-45ec-8e8a-7f4016050d7b/files/media/suite-141/inventory';
fs.mkdirSync(outDir, { recursive: true });
const origin = 'https://suite.arksms.com';
const password = execFileSync('ssh', [
  '-o', 'BatchMode=yes',
  '-o', 'StrictHostKeyChecking=yes',
  'ark-staging-01',
  'python3 -c \'import json; print(json.load(open("/etc/ark-subscriber/app/secrets.json"))["OWNER_PASSWORD"])\'',
], { encoding: 'utf8' }).trim();

const browser = await puppeteer.launch({
  headless: true,
  executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  args: ['--no-sandbox', '--disable-gpu'],
});
const login = await browser.newPage();
await login.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const token = await login.$eval('input[name="_token"]', (el) => el.value);
const cookies = await login.cookies();
const cookieHeader = cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
const loginResponse = await fetch(`${origin}/app/login`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    Cookie: cookieHeader,
    Referer: `${origin}/app/login`,
  },
  body: new URLSearchParams({ _token: token, email: 'owner@ark-staging.invalid', password }),
  redirect: 'manual',
});
const session = [...cookies];
for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  session.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await login.close();

const shots = [
  ['/app', 1440, 1100, '73-dashboard-desktop'],
  ['/app?tab=scoreboard', 1440, 1100, '74-scoreboard-desktop'],
  ['/app/shop-board', 1440, 1100, '75-shop-board-desktop'],
  ['/app/repair-orders/1', 1440, 1100, '76-ro-desktop'],
  ['/app/customers/1', 1440, 1100, '77-customer-desktop'],
  ['/app/vehicles/1', 1440, 1100, '78-vehicle-desktop'],
  ['/app/schedule', 1440, 1100, '79-schedule-desktop'],
  ['/app/attention', 1440, 1100, '80-attention-desktop'],
  ['/app/settings', 1440, 1100, '81-settings-desktop'],
  ['/app/repair-orders/1/builder', 1440, 1100, '82-builder-desktop'],
  ['/app', 390, 844, '91-dashboard-phone'],
  ['/app/shop-board', 390, 844, '92-shop-board-phone'],
  ['/app/repair-orders/1', 390, 844, '93-ro-phone'],
  ['/app/repair-orders/1/jobs/1', 390, 844, '94-job-phone'],
  ['/app/repair-orders/1/inspection', 390, 844, '95-inspection-phone'],
  ['/app/schedule', 390, 844, '111-schedule-phone'],
  ['/app/appointments/9', 390, 844, '114-appointment-phone'],
  ['/app/repair-orders/1/release', 390, 844, '110-release-phone'],
  ['/app/phone-system', 1440, 1100, '01-phone-system-desktop'],
  ['/app/intelligence', 1440, 1100, '44-intelligence-desktop'],
  ['/app/intelligence/employees', 1440, 1100, '43-employees-desktop'],
  ['/app/intelligence/approvals', 1440, 1100, '42-approvals-desktop'],
];

const results = [];
for (const [path, width, height, name] of shots) {
  const page = await browser.newPage();
  await page.setCookie(...session);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  let status = 0;
  try {
    const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle2', timeout: 60000 });
    status = response?.status() ?? 0;
    await new Promise((resolve) => setTimeout(resolve, 800));
    await page.screenshot({ path: `${outDir}/${name}.png` });
    const title = await page.title();
    const text = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 220));
    results.push({ name, path, status, title, text });
  } catch (error) {
    results.push({ name, path, status, error: String(error.message || error) });
  }
  await page.close();
}
fs.writeFileSync(`${outDir}/capture.json`, JSON.stringify(results, null, 2));
console.log(JSON.stringify(results.map(({ name, status, title }) => ({ name, status, title })), null, 2));
await browser.close();
