import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/phone-repair-order';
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
const phone = await page.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'networkidle0', timeout: 60000 });
await page.screenshot({ path: `${outDir}/ro-phone.png`, fullPage: false });
const phoneState = await page.evaluate(() => {
  const jobs = document.querySelector('[data-ro-phone-jobs]');
  const identity = document.querySelector('#ro-identity-band');
  const concerns = document.querySelector('#worksheet-concerns');
  const visible = (el) => {
    if (!(el instanceof HTMLElement)) return false;
    const style = getComputedStyle(el);
    return style.clip !== 'rect(0px, 0px, 0px, 0px)' && style.display !== 'none' && el.getBoundingClientRect().height > 8;
  };
  return {
    status: document.title,
    jobsVisible: visible(jobs),
    identityClipped: !visible(identity),
    concernsClipped: !visible(concerns),
    viewJob: Boolean(document.querySelector('[data-ro-phone-jobs] a')?.textContent?.includes('View job')),
    approved: document.body.innerText.includes('Approved subtotal'),
    inspection: document.body.innerText.includes('Inspection'),
    addWork: document.body.innerText.includes('Add Work'),
    workTab: document.body.innerText.includes('Work'),
  };
});
await page.keyboard.press('End');
await page.screenshot({ path: `${outDir}/ro-phone-end.png`, fullPage: false });

await page.setViewport({ width: 1280, height: 800, deviceScaleFactor: 1 });
const desktop = await page.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'networkidle0', timeout: 60000 });
await page.screenshot({ path: `${outDir}/ro-desktop.png`, fullPage: false });
const desktopState = await page.evaluate(() => {
  const jobs = document.querySelector('[data-ro-phone-jobs]');
  const identity = document.querySelector('#ro-identity-band');
  const concerns = document.querySelector('#worksheet-concerns');
  const visible = (el) => el instanceof HTMLElement && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8;
  return {
    jobsHidden: !(jobs instanceof HTMLElement) || getComputedStyle(jobs).display === 'none',
    identityVisible: visible(identity),
    concernsVisible: visible(concerns),
    repairOrderTitle: document.body.innerText.includes('Repair order #1'),
  };
});

const builder = await page.goto(`${origin}/app/repair-orders/1?view=builder`, { waitUntil: 'networkidle0', timeout: 60000 });
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await page.reload({ waitUntil: 'networkidle0' });
await page.screenshot({ path: `${outDir}/builder-phone.png`, fullPage: false });
const builderState = await page.evaluate(() => ({
  builder: Boolean(document.querySelector('[data-ro-builder]')),
  concernsVisible: (() => {
    const concerns = document.querySelector('#worksheet-concerns');
    return concerns instanceof HTMLElement && getComputedStyle(concerns).clip !== 'rect(0px, 0px, 0px, 0px)' && concerns.getBoundingClientRect().height > 8;
  })(),
}));

fs.writeFileSync(`${outDir}/result.json`, JSON.stringify({
  phoneStatus: phone?.status() ?? 0,
  desktopStatus: desktop?.status() ?? 0,
  builderStatus: builder?.status() ?? 0,
  phoneState,
  desktopState,
  builderState,
}, null, 2));
await browser.close();
console.log(JSON.stringify({ phoneState, desktopState, builderState }, null, 2));
