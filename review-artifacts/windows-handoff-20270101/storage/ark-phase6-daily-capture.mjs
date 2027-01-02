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

async function open(path, width, height) {
  const page = await browser.newPage();
  await page.setCookie(...session);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle2', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 700));
  return { page, status: response?.status() ?? 0, url: page.url() };
}

async function snap(page, name) {
  await page.screenshot({ path: `${outDir}/${name}.png` });
  const text = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 400));
  return text;
}

const results = [];
const shots = [
  ['/app/intake/new', 1440, 1100, '118-checkin-desktop'],
  ['/app/intake/new', 390, 844, '118-checkin-phone'],
  ['/app/repair-orders/1?view=builder', 1440, 1100, '82-builder-desktop-recheck'],
  ['/app/repair-orders/1', 1440, 1100, '76-ro-desktop-recheck'],
  ['/app/repair-orders/1/inspection', 1440, 1100, '95-inspection-desktop'],
  ['/app/repair-orders/1/inspection', 390, 844, '95-inspection-phone-recheck'],
  ['/app/repair-orders/6', 390, 844, '110-release-ro6-phone'],
  ['/app/repair-orders/3', 390, 844, '110-release-ro3-phone'],
  ['/app/appointments/9', 390, 844, '114-appointment-9-phone'],
  ['/app/appointments/1', 390, 844, '114-appointment-1-phone'],
  ['/app/work/queues/follow-ups', 1440, 1100, '80-attention-followups-desktop'],
  ['/app/customers/1', 390, 844, '77-customer-phone'],
  ['/app/vehicles/1', 390, 844, '78-vehicle-phone'],
];

for (const [path, width, height, name] of shots) {
  const { page, status, url } = await open(path, width, height);
  const text = await snap(page, name);
  results.push({ name, path, status, url, text });
  await page.close();
}

const builder = await open('/app/repair-orders/1?view=builder', 1440, 1100);
const builderButtons = await builder.page.evaluate(() => [...document.querySelectorAll('button, a')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean).slice(0, 80));
results.push({ name: 'builder-controls', buttons: builderButtons, url: builder.url });

async function clickText(page, labels) {
  return page.evaluate((wanted) => {
    const nodes = [...document.querySelectorAll('button, a, [role="button"]')];
    for (const label of wanted) {
      const match = nodes.find((el) => el.textContent.replace(/\s+/g, ' ').trim() === label || el.textContent.replace(/\s+/g, ' ').includes(label));
      if (match) {
        match.click();
        return label;
      }
    }
    return null;
  }, labels);
}

const drawerTries = [
  ['83-add-job-desktop', ['Add job', '+ Add job', 'Add Work', '+ Add Work']],
  ['84-select-parts-desktop', ['Add part', '+ Add part', 'Select parts']],
  ['85-edit-labor-desktop', ['Add labor', '+ Labor', '+ Add labor']],
  ['86-pricing-desktop', ['Pricing', 'Discounts', 'Pricing and discounts']],
  ['87-payers-desktop', ['Payers', 'Manage payers']],
  ['88-authorization-desktop', ['Authorization', 'Review approval', 'Authorization review']],
  ['89-profitability-desktop', ['Profitability', 'Margin']],
  ['90-send-estimate-desktop', ['Send estimate', 'Customer Display']],
];

for (const [name, labels] of drawerTries) {
  await builder.page.goto(`${origin}/app/repair-orders/1?view=builder`, { waitUntil: 'networkidle2', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 500));
  const clicked = await clickText(builder.page, labels);
  await new Promise((resolve) => setTimeout(resolve, 800));
  const text = await snap(builder.page, name);
  results.push({ name, clicked, text: text.slice(0, 300) });
}
await builder.page.close();

const job = await open('/app/repair-orders/1', 390, 844);
const jobHref = await job.page.evaluate(() => {
  const link = [...document.querySelectorAll('a[href*="/jobs/"]')][0];
  return link ? link.getAttribute('href') : null;
});
results.push({ name: 'job-href', jobHref });
await job.page.close();

if (jobHref) {
  const jobPath = jobHref.startsWith('http') ? new URL(jobHref).pathname : jobHref;
  for (const [suffix, name, w, h] of [
    ['', '94-job-phone-recheck', 390, 844],
    ['', '94-job-desktop', 1440, 1100],
    ['/complete', '96-complete-job-phone', 390, 844],
    ['/recommendations', '97-add-recommendation-phone', 390, 844],
  ]) {
    const { page, status, url } = await open(`${jobPath}${suffix}`, w, h);
    const text = await snap(page, name);
    results.push({ name, path: `${jobPath}${suffix}`, status, url, text });
    await page.close();
  }
}

fs.writeFileSync(`${outDir}/phase6-daily-capture.json`, JSON.stringify(results, null, 2));
await browser.close();
console.log(JSON.stringify(results.map((row) => ({ name: row.name, status: row.status, clicked: row.clicked, url: row.url, jobHref: row.jobHref })), null, 2));
