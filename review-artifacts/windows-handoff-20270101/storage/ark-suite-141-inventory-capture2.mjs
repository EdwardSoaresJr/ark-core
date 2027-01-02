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
  return { page, status: response?.status() ?? 0 };
}

const results = [];
for (const [path, width, height, name] of [
  ['/app/dashboard', 1440, 1100, '73-dashboard-desktop'],
  ['/app/appointments', 1440, 1100, '79-schedule-desktop'],
  ['/app/work/queues/tasks', 1440, 1100, '80-attention-desktop'],
  ['/app/settings/shop', 1440, 1100, '81-settings-desktop'],
  ['/app/dashboard', 390, 844, '91-dashboard-phone'],
  ['/app/appointments', 390, 844, '111-schedule-phone'],
  ['/app/work/queues/tasks', 390, 844, '80-attention-phone'],
  ['/app/settings/shop', 390, 844, '81-settings-phone'],
  ['/app/repair-orders/1/builder', 390, 844, '82-builder-phone'],
  ['/app/phone-system', 1440, 1100, '01-phone-system-wait'],
]) {
  const { page, status } = await open(path, width, height);
  if (name === '01-phone-system-wait') {
    await new Promise((resolve) => setTimeout(resolve, 4000));
  }
  await page.screenshot({ path: `${outDir}/${name}.png` });
  const text = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 180));
  results.push({ name, path, status, text });
  await page.close();
}

const score = await open('/app/dashboard', 1440, 1100);
await score.page.evaluate(() => {
  const tab = [...document.querySelectorAll('a, button')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Scoreboard');
  tab?.click();
});
await new Promise((resolve) => setTimeout(resolve, 1000));
await score.page.screenshot({ path: `${outDir}/74-scoreboard-desktop.png` });
results.push({
  name: '74-scoreboard-desktop',
  status: score.status,
  text: await score.page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 180)),
});
await score.page.close();

fs.writeFileSync(`${outDir}/capture2.json`, JSON.stringify(results, null, 2));
console.log(JSON.stringify(results, null, 2));
await browser.close();
