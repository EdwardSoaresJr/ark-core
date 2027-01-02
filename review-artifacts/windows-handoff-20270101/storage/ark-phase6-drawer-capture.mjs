import puppeteer from 'puppeteer';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-49a1f898-e375-45ec-8e8a-7f4016050d7b/files/media/suite-141/inventory';
const origin = 'https://suite.arksms.com';
const password = execFileSync('ssh', [
  '-o', 'BatchMode=yes',
  '-o', 'StrictHostKeyChecking=yes',
  'ark-staging-01',
  'python3 -c \'import json; print(json.load(open("/etc/ark-subscriber/app/secrets.json"))["OWNER_PASSWORD"])\'',
], { encoding: 'utf8' }).trim();

const browser = await puppeteer.launch({
  headless: true,
  protocolTimeout: 120000,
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

const page = await browser.newPage();
await page.setCookie(...session);
await page.setViewport({ width: 1440, height: 1100, deviceScaleFactor: 1 });

async function builder() {
  await page.goto(`${origin}/app/repair-orders/1?view=builder`, { waitUntil: 'networkidle2', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 600));
}

const results = [];
const actions = [
  ['83-add-job-desktop', '[data-ro-builder-add-job]'],
  ['84-select-parts-desktop', '[data-ro-builder-select-parts]'],
  ['85-edit-labor-desktop', '[data-ro-builder-edit-labor]'],
  ['88-authorization-desktop', '[data-ro-builder-authorization]'],
  ['89-profitability-desktop', '[data-ro-builder-profit]'],
  ['90-send-estimate-desktop', '[data-ro-builder-send], a.btn-primary'],
];

for (const [name, selector] of actions) {
  await builder();
  const clicked = await page.evaluate((sel) => {
    const el = document.querySelector(sel);
    if (!el) return false;
    el.click();
    return true;
  }, selector);
  await new Promise((resolve) => setTimeout(resolve, 900));
  await page.screenshot({ path: `${outDir}/${name}.png` });
  const text = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 350));
  results.push({ name, selector, clicked, url: page.url(), text });
}

await page.goto(`${origin}/app/repair-orders/3/release`, { waitUntil: 'networkidle2', timeout: 60000 }).catch(() => null);
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/repair-orders/3`, { waitUntil: 'networkidle2', timeout: 60000 });
const releaseHref = await page.evaluate(() => {
  const link = [...document.querySelectorAll('a')].find((el) => /vehicle release/i.test(el.textContent));
  return link ? link.href : null;
});
if (releaseHref) {
  await page.goto(releaseHref, { waitUntil: 'networkidle2', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 600));
  await page.screenshot({ path: `${outDir}/110-release-screen-phone.png` });
  results.push({ name: '110-release-screen-phone', url: page.url(), text: await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 350)) });
}

fs.writeFileSync(`${outDir}/phase6-drawer-capture.json`, JSON.stringify(results, null, 2));
await browser.close();
console.log(JSON.stringify(results, null, 2));
