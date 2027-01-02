import puppeteer from 'puppeteer';

const origin = 'http://127.0.0.1:8110';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--disable-gpu'] });
const page = await browser.newPage();
await page.setRequestInterception(true);
page.on('request', (request) => {
  request.continue({ url: request.url().replace('http://127.0.0.1:8100', origin) });
});
await page.goto(`${origin}/app/login`, { waitUntil: 'networkidle0', timeout: 60000 });
const token = await page.$eval('input[name="_token"]', (el) => el.value);
const cookies = await page.cookies();
const cookieHeader = cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
const response = await fetch(`${origin}/app/login`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    Cookie: cookieHeader,
    Referer: `${origin}/app/login`,
  },
  body: new URLSearchParams({ _token: token, email: 'advisor@ark.test', password: 'password' }),
  redirect: 'manual',
});
for (const raw of response.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  await page.setCookie({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
const results = {};
for (const view of ['day', 'week', 'month']) {
  await page.goto(`${origin}/app/appointments?day=2026-12-29&view=${view}`, { waitUntil: 'networkidle0', timeout: 60000 });
  results[view] = await page.evaluate(() => ({
    overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
    scrollWidth: document.documentElement.scrollWidth,
    clientWidth: document.documentElement.clientWidth,
    board: document.querySelector('[data-schedule-board]')?.getAttribute('data-schedule-board') ?? null,
    cards: document.querySelectorAll('[data-schedule-card]').length,
  }));
}
await browser.close();
console.log(JSON.stringify(results, null, 2));
