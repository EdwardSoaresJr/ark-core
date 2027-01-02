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
  protocolTimeout: 180000,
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
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });

async function snap(name) {
  await new Promise((resolve) => setTimeout(resolve, 400));
  await page.screenshot({ path: `${outDir}/${name}.png`, captureBeyondViewport: false });
  return {
    name,
    url: page.url(),
    statusHint: await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 280)),
  };
}

const pages = [
  ['97-add-recommendation-phone', `${origin}/app/repair-orders/1/jobs/1/recommendations`],
  ['99-review-recommendation-phone', `${origin}/app/repair-orders/1/jobs/1/recommendations`],
  ['102-estimate-addon-phone', `${origin}/app/repair-orders/1?view=builder`],
  ['103-staff-customer-preview-phone', `${origin}/app/repair-orders/1/customer-preview`],
  ['104-send-estimate-phone', `${origin}/app/repair-orders/1?view=builder&panel=send`],
  ['106-work-approved-phone', `${origin}/app/repair-orders/1/jobs/1/approved`],
  ['108-updated-ro-phone', `${origin}/app/repair-orders/1`],
  ['109-repair-verification-phone', `${origin}/app/repair-orders/1/verification`],
  ['113-schedule-after-assign-phone', `${origin}/app/appointments?day=2027-01-04`],
  ['115-start-visit-phone', `${origin}/app/appointments/9`],
  ['119-diagnosis-phone', `${origin}/app/repair-orders/1/visit/diagnosis`],
  ['120-supplement-phone', `${origin}/app/repair-orders/1/visit/supplement`],
  ['121-approval-phone', `${origin}/app/repair-orders/1/visit/approved`],
  ['122-visit-verification-phone', `${origin}/app/repair-orders/1/verification`],
  ['123-visit-payment-phone', `${origin}/app/repair-orders/3/visit/payment`],
  ['124-visit-complete-phone', `${origin}/app/repair-orders/3/visit/complete`],
];

const results = [];
for (const [name, url] of pages) {
  try {
    const response = await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });
    results.push({ ...(await snap(name)), http: response?.status() ?? null });
  } catch (error) {
    results.push({ name, url, error: String(error) });
  }
}

await page.goto(`${origin}/app/repair-orders/1/inspection`, { waitUntil: 'networkidle2', timeout: 60000 });
const findingHref = await page.evaluate(() => {
  const link = [...document.querySelectorAll('a')].find((el) => /findings\//.test(el.href));
  return link ? link.href : null;
});
if (findingHref) {
  await page.goto(findingHref, { waitUntil: 'networkidle2', timeout: 60000 });
  results.push(await snap('98-document-finding-phone'));
} else {
  results.push({ name: '98-document-finding-phone', missing: 'No findings link on the inspection page.' });
}

fs.writeFileSync(`${outDir}/phase6-phone-workflow-capture.json`, JSON.stringify(results, null, 2));
await browser.close();
console.log(JSON.stringify(results, null, 2));
