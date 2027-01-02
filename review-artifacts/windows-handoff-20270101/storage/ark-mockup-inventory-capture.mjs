import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/mockup-inventory';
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

const shots = [
  ['dashboard-phone', '/app', 390, 844],
  ['dashboard-desktop', '/app', 1280, 800],
  ['board-phone', '/app/repair-orders', 390, 844],
  ['ro-phone', '/app/repair-orders/1', 390, 844],
  ['ro-desktop', '/app/repair-orders/1', 1280, 800],
  ['job-phone', '/app/repair-orders/1/jobs/1', 390, 844],
  ['release-phone', '/app/repair-orders/1/vehicle-release', 390, 844],
  ['schedule-phone', '/app/appointments?view=day', 390, 844],
  ['attention-phone', '/app/attention', 390, 844],
  ['settings-phone', '/app/settings', 390, 844],
  ['customer-phone', '/app/customers/1', 390, 844],
  ['vehicle-phone', '/app/vehicles/1', 390, 844],
  ['scoreboard-phone', '/app?tab=scoreboard', 390, 844],
];

const page = await browser.newPage();
await page.setCookie(...sessionCookies);
const notes = [];
for (const [name, path, width, height] of shots) {
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle0', timeout: 60000 });
  const status = response?.status() ?? 0;
  const title = await page.title();
  const text = await page.evaluate(() => document.body?.innerText?.slice(0, 500) ?? '');
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: false });
  notes.push({ name, path, status, title, text });
}
fs.writeFileSync(`${outDir}/notes.json`, JSON.stringify(notes, null, 2));
await browser.close();
console.log(notes.map((note) => `${note.name} ${note.status} ${note.title}`).join('\n'));
