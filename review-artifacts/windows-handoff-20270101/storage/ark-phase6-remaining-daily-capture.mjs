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
page.setDefaultTimeout(60000);

async function snap(name, width, height) {
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await new Promise((resolve) => setTimeout(resolve, 500));
  await page.screenshot({ path: `${outDir}/${name}.png`, captureBeyondViewport: false });
  const text = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 400));
  return { name, url: page.url(), text };
}

async function open(url) {
  await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });
}

const results = [];

await page.setViewport({ width: 1440, height: 1100, deviceScaleFactor: 1 });
await open(`${origin}/app/repair-orders/1?view=builder`);
const drawers = [
  ['83-add-job-desktop', 'add', '[data-ro-builder-add-drawer]'],
  ['84-select-parts-desktop', 'parts', '[data-ro-builder-parts-drawer]'],
  ['85-edit-labor-desktop', 'labor', '[data-ro-builder-labor-drawer]'],
  ['89-profitability-desktop', 'profit', '[data-ro-builder-profit-drawer]'],
];
for (const [name, panel, selector] of drawers) {
  await open(`${origin}/app/repair-orders/1?view=builder`);
  await page.evaluate((nextPanel) => {
    window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: nextPanel, concernId: null } }));
  }, panel);
  await page.waitForSelector(selector, { visible: true, timeout: 10000 }).catch(() => null);
  results.push(await snap(name, 1440, 1100));
}

await open(`${origin}/app/repair-orders/1?view=builder&panel=authorization`);
results.push(await snap('88-authorization-desktop', 1440, 1100));
await open(`${origin}/app/repair-orders/1?view=builder&panel=send`);
results.push(await snap('90-send-estimate-desktop', 1440, 1100));

await open(`${origin}/app/repair-orders/1`);
const jobHref = await page.evaluate(() => {
  const link = [...document.querySelectorAll('a')].find((el) => /\/jobs\//.test(el.href));
  return link ? link.href : null;
});
if (jobHref) {
  await open(jobHref);
  results.push(await snap('94-job-phone-links', 390, 844));
  const jobLinks = await page.evaluate(() => [...document.querySelectorAll('a,button')].map((el) => ({
    text: (el.textContent || '').replace(/\s+/g, ' ').trim(),
    href: el.href || null,
  })).filter((row) => row.text).slice(0, 40));
  results.push({ name: 'job-links', jobHref, jobLinks });
}

const phonePages = [
  ['96-complete-job-phone', jobHref],
  ['103-customer-preview-phone', `${origin}/app/repair-orders/1/portal-preview`],
  ['110-release-screen-phone', `${origin}/app/repair-orders/3/release`],
  ['112-assign-phone', `${origin}/app/appointments/9/assign`],
  ['114-appointment-phone', `${origin}/app/appointments/9`],
  ['95-inspection-phone-recheck', `${origin}/app/repair-orders/1/inspection`],
  ['118-checkin-phone-recheck', `${origin}/app/intake/new`],
];
for (const [name, url] of phonePages) {
  if (!url) continue;
  try {
    await open(url);
    results.push(await snap(name, 390, 844));
  } catch (error) {
    results.push({ name, url, error: String(error) });
  }
}

await open(`${origin}/app/repair-orders/1`);
const recHref = await page.evaluate(() => {
  const link = [...document.querySelectorAll('a')].find((el) => /recommend/i.test(el.textContent) || /recommend/i.test(el.href));
  return link ? link.href : null;
});
if (recHref) {
  await open(recHref);
  results.push(await snap('97-recommendation-phone', 390, 844));
}

fs.writeFileSync(`${outDir}/phase6-remaining-daily-capture.json`, JSON.stringify(results, null, 2));
await browser.close();
console.log(JSON.stringify(results.map((row) => ({ name: row.name, url: row.url, error: row.error, text: row.text })), null, 2));
