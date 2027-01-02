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

async function open(path, width, height) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle0', timeout: 60000 });
  return { page, status: response?.status() ?? 0 };
}

const results = [];
const shots = [
  ['schedule', '/app/appointments?day=2026-12-29&view=day', 390, 844, 'data-schedule-phone'],
  ['assign', '/app/appointments/2/assign', 390, 844, 'data-appointment-assign'],
  ['diagnosis', '/app/repair-orders/1/visit/diagnosis', 390, 844, 'data-visit-diagnosis'],
  ['supplement', '/app/repair-orders/1/visit/supplement', 390, 844, 'data-visit-supplement'],
  ['approved', '/app/repair-orders/1/visit/approved', 390, 844, 'data-visit-approved'],
  ['verification', '/app/repair-orders/1/verification', 390, 844, 'data-repair-verification'],
  ['payment', '/app/repair-orders/1/visit/payment', 390, 844, 'data-visit-payment'],
  ['complete', '/app/repair-orders/1/visit/complete', 390, 844, 'data-visit-complete'],
  ['schedule-desktop', '/app/appointments?day=2026-12-29&view=day', 1280, 800, 'data-schedule-board="day"'],
];

for (const [name, path, width, height, marker] of shots) {
  const { page, status } = await open(path, width, height);
  const text = await page.evaluate(() => document.body.innerText);
  const html = await page.content();
  const phoneVisible = await page.evaluate(() => {
    const phone = document.querySelector('[data-schedule-phone]');
    if (!phone) return null;
    return getComputedStyle(phone).display !== 'none';
  });
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: false });
  results.push({
    name,
    status,
    marker: html.includes(marker),
    phoneVisible,
    hasServiceSchedule: text.includes('Service Schedule'),
    hasAssign: text.includes('Assign appointment'),
    hasDiagnosis: text.includes('Complete diagnosis') || text.includes('Findings'),
    hasSupplement: text.includes('Projected total'),
    hasApproved: text.includes('Work approved'),
    hasPayment: text.includes('Records a payment already taken'),
    hasComplete: text.includes('Back to schedule'),
    hasDayBoard: html.includes('data-schedule-board="day"'),
  });
  await page.close();
}

fs.writeFileSync(`${outDir}/results.json`, JSON.stringify(results, null, 2));
console.log(JSON.stringify(results, null, 2));
await browser.close();
