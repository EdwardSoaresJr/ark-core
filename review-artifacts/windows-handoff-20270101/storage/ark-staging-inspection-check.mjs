import puppeteer from 'puppeteer';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/inspect-estimate-release';
fs.mkdirSync(outDir, { recursive: true });
const origin = 'https://suite.arksms.com';

const password = execFileSync('ssh', [
  '-o', 'BatchMode=yes',
  '-o', 'StrictHostKeyChecking=yes',
  'ark-staging-01',
  'python3 -c \'import json; print(json.load(open("/etc/ark-subscriber/app/secrets.json"))["OWNER_PASSWORD"])\'',
], { encoding: 'utf8' }).trim();

if (!password) {
  throw new Error('Staging owner password was not retrieved.');
}

const browser = await puppeteer.launch({
  headless: true,
  executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  args: ['--no-sandbox', '--disable-gpu'],
});

const loginPage = await browser.newPage();
await loginPage.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const token = await loginPage.$eval('input[name="_token"]', (el) => el.value);
const cookies = await loginPage.cookies();
const cookieHeader = cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
const loginResponse = await fetch(`${origin}/app/login`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    Cookie: cookieHeader,
    Referer: `${origin}/app/login`,
  },
  body: new URLSearchParams({
    _token: token,
    email: 'owner@ark-staging.invalid',
    password,
  }),
  redirect: 'manual',
});
const sessionCookies = [...cookies];
for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  sessionCookies.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await loginPage.close();

const page = await browser.newPage();
await page.setCookie(...sessionCookies);
await page.setViewport({ width: 1440, height: 1100, deviceScaleFactor: 1 });

async function visit(path, name) {
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 1000));
  const metrics = await page.evaluate(() => ({
    url: location.pathname + location.search,
    title: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    coverage: document.querySelector('[data-inspection-coverage]')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    headings: [...document.querySelectorAll('h1, h2, .card-title')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean).slice(0, 12),
    text: document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 500),
  }));
  await page.screenshot({ path: `${outDir}/${name}.png` });
  return { status: response?.status() ?? null, ...metrics };
}

const sessionHeader = sessionCookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
async function api(path) {
  const response = await fetch(`${origin}${path}`, {
    headers: { Cookie: sessionHeader, Accept: 'application/json' },
    redirect: 'manual',
  });
  const body = await response.text();
  let message = null;
  try { message = JSON.parse(body).message ?? null; } catch { message = body.slice(0, 120); }
  return { path, status: response.status, message };
}

const result = {
  loginStatus: loginResponse.status,
  loginLocation: loginResponse.headers.get('location'),
  inspection: await visit('/app/repair-orders/1/inspection', 'staging-inspection'),
  inspectionPreview: await visit('/app/repair-orders/1/inspection-portal-preview', 'staging-inspection-preview'),
  estimatePreview: await visit('/app/repair-orders/1/portal-preview', 'staging-estimate-preview'),
  inspectionLink: await api('/app/api/repair-orders/1/inspection-portal-link'),
  estimateLink: await api('/app/api/repair-orders/1/estimate-portal-link'),
};

console.log(JSON.stringify(result, null, 2));
await browser.close();
