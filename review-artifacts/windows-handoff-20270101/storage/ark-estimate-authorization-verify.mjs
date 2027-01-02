import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/estimate-authorization';
fs.mkdirSync(outDir, { recursive: true });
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

async function open(path, width, height, name) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle0', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 400));
  const state = await page.evaluate(() => ({
    url: location.pathname + location.search,
    sendOpen: Boolean(document.querySelector('[data-ro-builder-send-panel]')?.offsetParent),
    authOpen: Boolean(document.querySelector('[data-ro-builder-authorization-panel]')?.offsetParent),
    sendTitle: document.querySelector('#ro-builder-send-title')?.textContent?.trim() ?? null,
    authTitle: document.querySelector('#ro-builder-authorization-title')?.textContent?.trim() ?? null,
    jobs: [...document.querySelectorAll('[data-ro-builder-authorization-job]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).slice(0, 6),
    sendTotal: document.querySelector('[data-ro-builder-send-panel] .ark-money:last-of-type')?.textContent?.trim() ?? null,
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
  }));
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: false });
  await page.close();
  return { status: response?.status() ?? null, ...state };
}

const result = {
  loginStatus: loginResponse.status,
  builder: await open('/app/repair-orders/1?view=builder', 1440, 1100, 'builder-desktop'),
  send: await open('/app/repair-orders/1?view=builder&panel=send', 1440, 1100, 'send-desktop'),
  sendPhone: await open('/app/repair-orders/1?view=builder&panel=send', 390, 844, 'send-phone'),
  authorization: await open('/app/repair-orders/1?view=builder&panel=authorization', 1440, 1100, 'authorization-desktop'),
  authorizationPhone: await open('/app/repair-orders/1?view=builder&panel=authorization', 390, 844, 'authorization-phone'),
};
console.log(JSON.stringify(result, null, 2));
await browser.close();
