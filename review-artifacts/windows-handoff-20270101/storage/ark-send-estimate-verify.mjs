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
const response = await page.goto(`${origin}/app/repair-orders/1?view=builder&panel=send`, { waitUntil: 'networkidle0', timeout: 60000 });
await page.screenshot({ path: `${outDir}/send-phone.png`, fullPage: false });
await page.evaluate(() => {
  const panel = document.querySelector('[data-ro-builder-send-panel] .ark-ro-builder-drawer__panel');
  if (panel) panel.scrollTop = panel.scrollHeight;
});
await page.screenshot({ path: `${outDir}/send-phone-end.png`, fullPage: false });
const text = await page.evaluate(() => document.body.innerText);
console.log(JSON.stringify({
  status: response?.status() ?? 0,
  hasSend: text.includes('Send estimate'),
  hasMessage: text.includes('Message'),
  hasSecure: text.includes('Secure estimate link'),
  hasPrivate: text.includes('Internal notes stay private'),
  hasCancel: text.includes('Cancel'),
}, null, 2));
await browser.close();
