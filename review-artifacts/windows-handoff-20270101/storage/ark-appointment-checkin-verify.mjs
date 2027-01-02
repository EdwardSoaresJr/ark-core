import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/appointment-checkin';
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

async function capture(path, width, height, name, expectText) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle0', timeout: 60000 });
  const text = await page.evaluate(() => document.body.innerText);
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
  const missing = expectText.filter((item) => !text.includes(item));
  await page.close();
  return { name, status: response?.status() ?? 0, overflow, missing, title: text.split('\n').slice(0, 8) };
}

const results = [];
results.push(await capture('/app/appointments/1', 1280, 900, 'appointment-desktop', ['Appointment details', 'Customer & location', 'Service notes', 'Start service visit', 'Check In / Create RO']));
results.push(await capture('/app/appointments/1', 390, 844, 'appointment-phone', ['Appointment details', 'Customer & location', 'Start service visit']));
results.push(await capture('/app/appointments/1?visit=1', 390, 844, 'visit-phone', ['Start service visit', 'Mark arrived', 'Check In / Create RO']));
results.push(await capture('/app/schedule', 1280, 900, 'schedule-create-desktop', ['Schedule Appointment', 'Service Schedule']));
results.push(await capture('/app/schedule', 390, 844, 'schedule-create-phone', ['Schedule Appointment']));
results.push(await capture('/app/intake/new?appointment_id=1&customer_id=1&vehicle_id=1', 390, 844, 'checkin-phone', ['Check In', 'Vehicle check-in', 'Customer concern']));
results.push(await capture('/app/intake/new?appointment_id=1&customer_id=1&vehicle_id=1', 1280, 900, 'checkin-desktop', ['Check In', 'Vehicle check-in']));
results.push(await capture('/app/appointments/1?visit=1', 1280, 900, 'visit-desktop', ['Start service visit', 'Mark arrived']));
results.push(await capture('/app/appointments', 390, 844, 'schedule-phone', ['Schedule']));
await browser.close();
console.log(JSON.stringify(results, null, 2));
