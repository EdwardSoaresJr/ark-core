import puppeteer from 'puppeteer';

const origin = 'http://127.0.0.1:8110';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--disable-gpu'] });
const page = await browser.newPage();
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
await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'networkidle0', timeout: 60000 });
await page.click('[data-workspace-tab="inspect"]');
await new Promise((resolve) => setTimeout(resolve, 4000));
const inspect = await page.evaluate(() => {
  const panel = document.querySelector('#repair-order-workspace-panel-inspect');
  return {
    display: panel ? getComputedStyle(panel).display : null,
    hidden: panel?.hasAttribute('x-cloak') ?? null,
    text: panel?.textContent?.replace(/\s+/g, ' ').trim().slice(0, 180) ?? null,
    tab: document.querySelector('[data-workspace-tab="inspect"]')?.getAttribute('aria-selected'),
  };
});
await page.screenshot({ path: 'C:/Users/edwar/AppData/Local/Temp/ark-ro-workspace-verify/repair-order-inspect-1440.png' });
console.log(JSON.stringify(inspect, null, 2));
await browser.close();
