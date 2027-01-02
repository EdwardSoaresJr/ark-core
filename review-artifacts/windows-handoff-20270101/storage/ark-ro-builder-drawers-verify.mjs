import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/ro-builder-drawers';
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

async function openDrawer(page, selector) {
  await page.evaluate((sel) => {
    document.querySelector(sel)?.click();
  }, selector);
  await new Promise((resolve) => setTimeout(resolve, 400));
}

const page = await browser.newPage();
await page.setCookie(...sessionCookies);
await page.setViewport({ width: 1440, height: 1100, deviceScaleFactor: 1 });
const response = await page.goto(`${origin}/app/repair-orders/1?view=builder`, { waitUntil: 'networkidle0', timeout: 60000 });
const status = response?.status() ?? 0;
const title = await page.title();
const bodyText = await page.evaluate(() => document.body.innerText.slice(0, 400));

await openDrawer(page, '[data-ro-builder-add-job]');
const addVisible = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-add-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none' && drawer.innerText.includes('Add job');
});
await page.screenshot({ path: `${outDir}/add-job.png` });

await page.evaluate(() => document.querySelector('[data-ro-builder-add-drawer] [aria-label="Close add job"]')?.click());
await new Promise((resolve) => setTimeout(resolve, 200));
await openDrawer(page, '[data-ro-builder-select-parts]');
const partsVisible = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-parts-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none' && drawer.innerText.includes('will not place an order');
});
await page.screenshot({ path: `${outDir}/select-parts.png` });

await page.evaluate(() => document.querySelector('[data-ro-builder-parts-drawer] [aria-label="Close select parts"]')?.click());
await new Promise((resolve) => setTimeout(resolve, 200));
await openDrawer(page, '[data-ro-builder-edit-labor]');
const laborVisible = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-labor-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none' && drawer.innerText.includes('Edit labor');
});
await page.screenshot({ path: `${outDir}/edit-labor.png` });

await page.evaluate(() => document.querySelector('[data-ro-builder-labor-drawer] [aria-label="Close edit labor"]')?.click());
await new Promise((resolve) => setTimeout(resolve, 200));
await openDrawer(page, '[data-ro-builder-pricing]');
const pricingVisible = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-pricing-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none' && drawer.innerText.includes('Pricing and discounts');
});
await page.screenshot({ path: `${outDir}/pricing.png` });

await page.evaluate(() => document.querySelector('[data-ro-builder-pricing-drawer] [aria-label="Close pricing and discounts"]')?.click());
await new Promise((resolve) => setTimeout(resolve, 200));
await openDrawer(page, '[data-ro-builder-manage-payers]');
const payersVisible = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-payers-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none' && drawer.innerText.includes('Manage payers');
});
await page.screenshot({ path: `${outDir}/payers.png` });

await page.evaluate(() => document.querySelector('[data-ro-builder-payers-drawer] [aria-label="Close manage payers"]')?.click());
await new Promise((resolve) => setTimeout(resolve, 200));
await openDrawer(page, '[data-ro-builder-profit]');
const profitVisible = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-profit-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none' && drawer.innerText.includes('Order profitability');
});
await page.screenshot({ path: `${outDir}/profitability.png` });

await browser.close();
console.log(JSON.stringify({ status, title, addVisible, partsVisible, laborVisible, pricingVisible, payersVisible, profitVisible, bodyText }, null, 2));
