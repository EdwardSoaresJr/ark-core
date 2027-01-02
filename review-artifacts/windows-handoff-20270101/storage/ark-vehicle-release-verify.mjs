import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/vehicle-release';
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

async function open(width, height, name) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}/app/repair-orders/1/release`, { waitUntil: 'networkidle0', timeout: 60000 });
  const state = await page.evaluate(() => ({
    title: document.querySelector('[data-vehicle-release]') ? document.title : null,
    heading: document.body.innerText.includes('Vehicle release'),
    identity: document.querySelector('[data-release-identity]')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    quality: document.querySelector('[data-release-quality]')?.textContent?.replace(/\s+/g, ' ').trim().slice(0, 180) ?? null,
    invoice: document.querySelector('[data-release-invoice]')?.textContent?.replace(/\s+/g, ' ').trim().slice(0, 180) ?? null,
    pickup: document.querySelector('[data-release-pickup]')?.textContent?.replace(/\s+/g, ' ').trim().slice(0, 180) ?? null,
    confirm: document.querySelector('[data-release-form] button[type=submit]')?.textContent?.trim() ?? null,
    payment: [...document.querySelectorAll('a')].some((el) => el.textContent.includes('Open payment workspace')),
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
  }));
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
  await page.close();
  return { status: response?.status() ?? null, ...state };
}

console.log(JSON.stringify({
  loginStatus: loginResponse.status,
  desktop: await open(1440, 1100, 'release-desktop'),
  phone: await open(390, 844, 'release-phone'),
}, null, 2));
await browser.close();
