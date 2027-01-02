import puppeteer from 'puppeteer';

const origin = 'http://127.0.0.1:8110';
const out = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/ro-builder/builder-phone-viewport.png';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--disable-gpu'] });
const loginPage = await browser.newPage();
await loginPage.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const token = await loginPage.$eval('input[name="_token"]', (el) => el.value);
const cookies = await loginPage.cookies();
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
const page = await browser.newPage();
for (const raw of response.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  await page.setCookie({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/repair-orders/1?view=builder`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.waitForSelector('[data-ro-builder-header]', { timeout: 30000 });
await page.screenshot({ path: out });
console.log(await page.evaluate(() => ({
  title: document.querySelector('[data-ro-builder-header] h1')?.textContent?.trim(),
  customer: document.querySelector('[data-ro-builder-customer] .fw-semibold')?.textContent?.trim(),
  jobs: document.querySelector('[data-ro-builder-jobs]')?.textContent?.replace(/\s+/g, ' ').trim().slice(0, 120),
  overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
})));
await browser.close();
