import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/service-visit';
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

const page = await browser.newPage();
await page.setCookie(...sessionCookies);
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
const response = await page.goto(`${origin}/app/appointments/2?visit=1`, { waitUntil: 'networkidle0', timeout: 60000 });
await page.screenshot({ path: `${outDir}/visit-phone.png`, fullPage: false });
await page.keyboard.press('End');
await page.screenshot({ path: `${outDir}/visit-phone-end.png`, fullPage: false });
const text = await page.evaluate(() => document.body.innerText);
const identityCount = await page.$$eval('.ark-appointment-detail, [data-appointment-visit] .card', (nodes) => nodes.length);
console.log(JSON.stringify({
  status: response?.status() ?? 0,
  title: await page.$eval('.page-title', (el) => el.textContent.trim()),
  identityCards: await page.$$eval('[data-appointment-detail]', (nodes) => nodes.length),
  visitCards: identityCount,
  hasTrip: text.includes('Trip to'),
  hasMarkArrived: text.includes('Mark arrived'),
  hasCheckIn: text.includes('Check In / Create RO'),
  hasCustomerLocation: text.includes('Customer & location'),
}, null, 2));
await browser.close();
