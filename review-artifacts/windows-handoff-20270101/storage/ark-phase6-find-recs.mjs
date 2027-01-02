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
const report = [];

for (const ro of [1, 2, 3, 4, 5, 6, 7, 8]) {
  const response = await page.goto(`${origin}/app/repair-orders/${ro}`, { waitUntil: 'networkidle2', timeout: 60000 });
  const hrefs = await page.evaluate(() => [...document.querySelectorAll('a')].map((el) => el.href));
  report.push({
    ro,
    http: response?.status() ?? null,
    url: page.url(),
    rec: hrefs.filter((href) => /recommend|finding-review|add-on|follow-up/.test(href)).slice(0, 20),
  });
}

await page.goto(`${origin}/app/appointments/9`, { waitUntil: 'networkidle2', timeout: 60000 });
const appointment = await page.evaluate(() => ({
  text: document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 800),
  hrefs: [...document.querySelectorAll('a,button')].map((el) => ({ text: (el.textContent || '').trim().slice(0, 60), href: el.href || null })),
}));
report.push({ appointment });

const visitPaths = [
  '/app/appointments/9/visit',
  '/app/appointments/9/start',
  '/app/appointments/9/service-visit',
  '/app/service-visits/9',
  '/app/appointments/9?visit=1',
];
for (const path of visitPaths) {
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle2', timeout: 60000 });
  report.push({
    path,
    http: response?.status() ?? null,
    url: page.url(),
    text: await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 240)),
  });
}

fs.writeFileSync(`${outDir}/phase6-find-recs.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
