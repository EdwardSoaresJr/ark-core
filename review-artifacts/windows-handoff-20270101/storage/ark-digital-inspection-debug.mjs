import puppeteer from 'puppeteer';

const origin = 'http://127.0.0.1:8110';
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
  body: new URLSearchParams({ _token: token, email: 'advisor@ark.test', password: 'password' }),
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
const response = await page.goto(`${origin}/app/repair-orders/1/inspection`, { waitUntil: 'networkidle0', timeout: 60000 });
const state = await page.evaluate(() => ({
  url: location.href,
  title: document.title,
  h1: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
  workflow: Boolean(document.querySelector('[data-inspection-workflow]')),
  jump: Boolean(document.querySelector('[data-inspection-review-jump]')),
  remaining: Boolean(document.querySelector('[data-inspection-filter="remaining"]')),
  continueBtn: Boolean(document.querySelector('[data-inspection-continue]')),
  surface: document.querySelector('[data-inspection-surface]')?.getAttribute('data-inspection-surface') ?? null,
  snippet: document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 500),
}));
console.log(JSON.stringify({ loginStatus: loginResponse.status, status: response?.status() ?? null, ...state }, null, 2));
await browser.close();
