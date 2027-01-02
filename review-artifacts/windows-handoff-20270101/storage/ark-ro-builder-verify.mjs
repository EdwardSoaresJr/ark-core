import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/ro-builder';
fs.mkdirSync(outDir, { recursive: true });
const origin = 'http://127.0.0.1:8110';

const browser = await puppeteer.launch({
  headless: true,
  args: ['--no-sandbox', '--disable-gpu'],
});

async function login(page) {
  await page.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  const token = await page.$eval('input[name="_token"]', (el) => el.value);
  const cookies = await page.cookies();
  const cookieHeader = cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
  const body = new URLSearchParams({
    _token: token,
    email: 'advisor@ark.test',
    password: 'password',
  });
  const response = await fetch(`${origin}/app/login`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      Cookie: cookieHeader,
      Referer: `${origin}/app/login`,
    },
    body,
    redirect: 'manual',
  });
  const setCookie = response.headers.getSetCookie?.() ?? [];
  for (const raw of setCookie) {
    const [pair] = raw.split(';');
    const eq = pair.indexOf('=');
    await page.setCookie({
      name: pair.slice(0, eq),
      value: pair.slice(eq + 1),
      url: origin,
    });
  }
  return response.status;
}

const loginPage = await browser.newPage();
const loginStatus = await login(loginPage);
const cookies = await loginPage.cookies();
await loginPage.close();

const page = await browser.newPage();
await page.setCookie(...cookies);
await page.setViewport({ width: 1440, height: 1100, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/repair-orders/1?view=builder`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.waitForSelector('[data-ro-builder-header]', { timeout: 30000 });
const builder = await page.evaluate(() => ({
  url: location.href,
  title: document.querySelector('[data-ro-builder-header] h1')?.textContent?.trim() ?? null,
  saved: document.querySelector('[data-ro-builder-saved]')?.textContent?.trim() ?? null,
  preview: document.querySelector('[data-ro-builder-preview]')?.getAttribute('href') ?? null,
  send: document.querySelector('[data-ro-builder-send]')?.getAttribute('href') ?? null,
  customer: document.querySelector('[data-ro-builder-customer] .fw-semibold')?.textContent?.trim() ?? null,
  vehicle: document.querySelector('[data-ro-builder-vehicle] .fw-semibold')?.textContent?.trim() ?? null,
  jobs: document.querySelector('[data-ro-builder-job-count]')?.textContent?.trim() ?? null,
  jobNames: [...document.querySelectorAll('[data-ro-builder-job]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()),
  tabs: [...document.querySelectorAll('[data-workspace-tab]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()),
  summary: document.querySelector('[data-ro-builder-summary] .card-title')?.textContent?.trim() ?? null,
  labor: document.querySelector('[data-ro-builder-labor]')?.textContent?.trim() ?? null,
  parts: document.querySelector('[data-ro-builder-parts]')?.textContent?.trim() ?? null,
  total: document.querySelector('[data-ro-builder-total]')?.textContent?.trim() ?? null,
  payers: document.querySelector('[data-ro-builder-payers] .card-title')?.textContent?.trim() ?? null,
  addJob: Boolean(document.querySelector('[data-ro-builder-add-job]')),
  canned: Boolean(document.querySelector('[data-ro-builder-canned]')),
  concernCard: Boolean(document.querySelector('#worksheet-concerns .card')),
  orderSummary: Boolean([...document.querySelectorAll('.card-title')].find((el) => el.textContent.includes('Order summary'))),
  assets: [...document.querySelectorAll('link[rel="stylesheet"]')].map((el) => el.href).filter((href) => href.includes('127.0.0.1:8110/build/')),
}));
await page.screenshot({ path: `${outDir}/builder-desktop.png`, fullPage: true });

await page.$eval('[data-ro-builder-add-job]', (el) => el.click());
await new Promise((resolve) => setTimeout(resolve, 700));
const addJob = await page.evaluate(() => {
  const chooser = document.querySelector('[data-workspace-add-work-chooser]');
  const modal = document.querySelector('[data-workspace-modal], .modal.show, [data-workspace-modal-panel]');
  return {
    chooserPresent: Boolean(chooser),
    chooserText: chooser?.textContent?.replace(/\s+/g, ' ').trim().slice(0, 220) ?? null,
    modalVisible: Boolean(modal && getComputedStyle(modal).display !== 'none' && !modal.hasAttribute('x-cloak')),
  };
});
await page.screenshot({ path: `${outDir}/builder-add-job.png` });

const phone = await browser.newPage();
await phone.setCookie(...cookies);
await phone.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await phone.goto(`${origin}/app/repair-orders/1?view=builder`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await phone.waitForSelector('[data-ro-builder-header]', { timeout: 30000 });
const phoneMetrics = await phone.evaluate(() => ({
  title: document.querySelector('[data-ro-builder-header] h1')?.textContent?.trim() ?? null,
  overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
  identityColumns: getComputedStyle(document.querySelector('.ark-ro-builder-header__identity')).gridTemplateColumns,
  jobs: document.querySelector('[data-ro-builder-job-count]')?.textContent?.trim() ?? null,
}));
await phone.screenshot({ path: `${outDir}/builder-phone.png`, fullPage: true });

console.log(JSON.stringify({ loginStatus, builder, addJob, phoneMetrics }, null, 2));
await browser.close();
