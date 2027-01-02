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

await page.goto(`${origin}/app/repair-orders/1/jobs/1/recommendations`, { waitUntil: 'networkidle2', timeout: 60000 });
const hrefs = await page.evaluate(() => [...document.querySelectorAll('a')].map((el) => el.href).filter((href) => /recommend|finding|add-on|follow-up|review/i.test(href)));
const results = [{ name: 'recommendation-hrefs', hrefs }];

const finding = hrefs.find((href) => /findings\//.test(href));
if (finding) {
  await page.goto(finding, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.screenshot({ path: `${outDir}/98-document-finding-phone.png` });
  results.push({ name: '98-document-finding-phone', url: page.url(), text: await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 280)) });
}

await page.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
const recLinks = await page.evaluate(() => [...document.querySelectorAll('a')].map((el) => ({ text: (el.textContent || '').trim(), href: el.href })).filter((row) => /recommend|review|add-on|follow-up/i.test(row.text + row.href)));
results.push({ name: 'ro-rec-links', recLinks });

for (const [name, match] of [
  ['99-review-recommendation-phone', /recommendations\/\d+\/review/],
  ['101-advisor-review-phone', /finding-review/],
  ['102-estimate-addon-phone', /add-on/],
  ['107-deferred-follow-up-phone', /follow-up/],
]) {
  const href = recLinks.map((row) => row.href).find((href) => match.test(href));
  if (!href) {
    results.push({ name, missing: 'No matching rendered link on RO #1.' });
    continue;
  }
  await page.goto(href, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.screenshot({ path: `${outDir}/${name}.png` });
  results.push({ name, url: page.url(), text: await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 280)) });
}

fs.writeFileSync(`${outDir}/phase6-finding-capture.json`, JSON.stringify(results, null, 2));
await browser.close();
console.log(JSON.stringify(results, null, 2));
