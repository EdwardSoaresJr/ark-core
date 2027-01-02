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

async function customerSearch(q) {
  const response = await page.goto(`${origin}/app/customers/search?q=${encodeURIComponent(q)}`, {
    waitUntil: 'domcontentloaded',
    timeout: 60000,
  });
  await new Promise((resolve) => setTimeout(resolve, 400));
  return page.evaluate((status) => {
    const links = [...document.querySelectorAll('a[href*="/app/customers/"]')]
      .map((el) => ({
        href: el.getAttribute('href'),
        text: el.textContent.replace(/\s+/g, ' ').trim(),
      }))
      .filter((item) => item.text && !item.href?.includes('/search'));
    const names = [...new Set(links.map((item) => item.text))];
    const empty = /no customers|no results|0 customers|nothing matched/i.test(document.body.innerText);
    return {
      status,
      names,
      empty,
      bodyHasNoMatch: /No customers match|No matching customers|0 customers/i.test(document.body.innerText),
      resultSnippet: document.body.innerText.replace(/\s+/g, ' ').slice(0, 400),
    };
  }, response?.status() ?? null);
}

async function globalSearch(q) {
  const response = await page.goto(`${origin}/app/search?q=${encodeURIComponent(q)}`, {
    waitUntil: 'domcontentloaded',
    timeout: 60000,
  });
  const text = await page.evaluate(() => document.body.innerText);
  let parsed = null;
  try { parsed = JSON.parse(text); } catch { parsed = { raw: text.slice(0, 200) }; }
  return {
    status: response?.status() ?? null,
    count: parsed?.count ?? null,
    labels: (parsed?.results ?? []).map((row) => row.label),
  };
}

const foreign = ['Pat History', 'Two Bay', 'Hybrid Fixture'];
const customerSearches = {};
const globalSearches = {};
for (const q of [...foreign, 'Maria Sanchez']) {
  customerSearches[q] = await customerSearch(q);
  globalSearches[q] = await globalSearch(q);
}

const today = await page.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const todayText = await page.evaluate(() => document.body.innerText);
const customer1 = await page.goto(`${origin}/app/customers/1`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const customer1Heading = await page.evaluate(() => document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim());
const ro1 = await page.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const ro1Text = await page.evaluate(() => document.body.innerText);

console.log(JSON.stringify({
  loginStatus: loginResponse.status,
  todayStatus: today?.status() ?? null,
  todayShop: /ARK STAGING AUTO REPAIR|ARK Staging Auto Repair/.test(todayText),
  todayForeign: foreign.filter((name) => todayText.includes(name)),
  customer1Status: customer1?.status() ?? null,
  customer1Heading,
  ro1Status: ro1?.status() ?? null,
  ro1HasMaria: ro1Text.includes('Maria Sanchez'),
  ro1Foreign: foreign.filter((name) => ro1Text.includes(name)),
  customerSearches,
  globalSearches,
}, null, 2));
await browser.close();
