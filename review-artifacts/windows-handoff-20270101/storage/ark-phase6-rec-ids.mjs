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

const pages = [
  `${origin}/app/repair-orders/1`,
  `${origin}/app/repair-orders/1?view=builder`,
  `${origin}/app/repair-orders/1/jobs/1?complete=1`,
  `${origin}/app/repair-orders/1/jobs/1/recommendations`,
];
const found = [];
for (const url of pages) {
  await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });
  const hrefs = await page.evaluate(() => [...document.querySelectorAll('a')].map((el) => el.href));
  found.push({ url: page.url(), rec: hrefs.filter((href) => /\/recommendations\/\d+/.test(href)) });
}
console.log(JSON.stringify(found, null, 2));
await browser.close();
