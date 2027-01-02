import puppeteer from 'puppeteer';
import { execFileSync } from 'node:child_process';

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
  body: new URLSearchParams({ _token: token, email: 'owner@ark-staging.invalid', password }),
  redirect: 'manual',
});
const session = [...cookies];
for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  session.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await loginPage.close();

const page = await browser.newPage();
await page.setCookie(...session);
const inspection = await page.goto(`${origin}/app/repair-orders/1/inspection`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const pageState = await page.evaluate(() => ({
  coverage: document.querySelector('[data-inspection-coverage]')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
  hasWorkflow: Boolean(document.querySelector('[data-inspection-workflow]')),
  sectionWalk: [...document.querySelectorAll('h2')].some((el) => el.textContent.includes('Section Walk')),
  remaining: document.body.innerText.includes('remaining'),
}));
const link = await page.evaluate(async () => {
  const response = await fetch('/app/api/repair-orders/1/inspection-portal-link', {
    headers: { Accept: 'application/json' },
    credentials: 'same-origin',
  });
  const payload = await response.json().catch(() => ({}));
  return { status: response.status, message: payload.message ?? null, hasUrl: Boolean(payload.url || payload.portal_url || payload.link) };
});
console.log(JSON.stringify({
  loginStatus: loginResponse.status,
  inspectionStatus: inspection?.status() ?? null,
  ...pageState,
  link,
}, null, 2));
await browser.close();
