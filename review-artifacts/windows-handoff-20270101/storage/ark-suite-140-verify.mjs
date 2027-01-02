import puppeteer from 'puppeteer';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/suite-140';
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

async function sessionCookies() {
  const page = await browser.newPage();
  await page.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  const token = await page.$eval('input[name="_token"]', (el) => el.value);
  const cookies = await page.cookies();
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
  const session = [...cookies];
  for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
    const [pair] = raw.split(';');
    const eq = pair.indexOf('=');
    session.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
  }
  await page.close();
  return { status: loginResponse.status, location: loginResponse.headers.get('location'), cookies: session };
}

async function visit(cookies, path, name, width, height) {
  const page = await browser.newPage();
  await page.setCookie(...cookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 900));
  const metrics = await page.evaluate(() => ({
    url: location.pathname + location.search,
    title: document.title,
    h1: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    shop: document.body.innerText.includes('ARK Staging Auto Repair'),
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 2,
    markers: {
      today: /Today|Shop Board|Dashboard/.test(document.body.innerText),
      scoreboard: /Scoreboard|Posted sales|Close ratio|Performance/.test(document.body.innerText),
      vehicle: /Vehicle|Service history|Odyssey|Honda/.test(document.body.innerText),
      workspace: /Repair order #|Work|Parts/.test(document.body.innerText),
      builder: Boolean(document.querySelector('[data-ro-builder]')) || /RO Builder/.test(document.body.innerText),
      settings: Boolean(document.querySelector('[data-settings-hub]')) || /Search shop settings|Shop settings/.test(document.body.innerText),
      nav: Boolean(document.querySelector('.navbar, aside, nav')),
    },
    text: document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 280),
  }));
  await page.screenshot({ path: `${outDir}/${name}.png` });
  await page.close();
  return { status: response?.status() ?? null, ...metrics };
}

const first = await sessionCookies();
const desktop = {
  today: await visit(first.cookies, '/app/today', 'today-desktop', 1440, 1100),
  board: await visit(first.cookies, '/app/shop-board', 'shop-board-desktop', 1440, 1100),
  schedule: await visit(first.cookies, '/app/schedule', 'schedule-desktop', 1440, 1100),
  customer: await visit(first.cookies, '/app/customers/1', 'customer-desktop', 1440, 1100),
  vehicle: await visit(first.cookies, '/app/vehicles/1', 'vehicle-desktop', 1440, 1100),
  scoreboard: await visit(first.cookies, '/app/owner/scoreboard', 'scoreboard-desktop', 1440, 1100),
  workspace: await visit(first.cookies, '/app/repair-orders/1', 'workspace-desktop', 1440, 1100),
  builder: await visit(first.cookies, '/app/repair-orders/1?view=builder', 'builder-desktop', 1440, 1100),
  settings: await visit(first.cookies, '/app/settings/shop', 'settings-desktop', 1440, 1100),
};
const phone = {
  today: await visit(first.cookies, '/app/today', 'today-phone', 390, 844),
  builder: await visit(first.cookies, '/app/repair-orders/1?view=builder', 'builder-phone', 390, 844),
  settings: await visit(first.cookies, '/app/settings/shop', 'settings-phone', 390, 844),
  vehicle: await visit(first.cookies, '/app/vehicles/1', 'vehicle-phone', 390, 844),
};

const isolationPage = await browser.newPage();
await isolationPage.setCookie(...first.cookies);
await isolationPage.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const isolation = await isolationPage.evaluate(() => ({
  stagingShop: document.body.innerText.includes('ARK Staging Auto Repair'),
  foreignShop: /LugsNPlugs|lugsnplugs/i.test(document.body.innerText),
}));
const token = await isolationPage.$eval('meta[name="csrf-token"]', (el) => el.content).catch(() => '');
const cookieHeader = first.cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
const logoutResponse = await fetch(`${origin}/app/logout`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    Cookie: cookieHeader,
    Referer: `${origin}/app/today`,
  },
  body: new URLSearchParams({ _token: token }),
  redirect: 'manual',
});
await isolationPage.close();

const loggedOut = await browser.newPage();
const loggedOutResponse = await loggedOut.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const loggedOutUrl = loggedOut.url();
await loggedOut.close();

const second = await sessionCookies();
const afterRelogin = await visit(second.cookies, '/app/today', 'today-relogin', 1440, 1100);

console.log(JSON.stringify({
  loginStatus: first.status,
  loginLocation: first.location,
  desktop,
  phone,
  isolation,
  logoutStatus: logoutResponse.status,
  logoutLocation: logoutResponse.headers.get('location'),
  loggedOutStatus: loggedOutResponse?.status() ?? null,
  loggedOutUrl,
  reloginStatus: second.status,
  reloginLocation: second.location,
  afterRelogin,
}, null, 2));
await browser.close();
