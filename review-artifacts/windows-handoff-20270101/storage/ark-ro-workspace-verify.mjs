import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-ro-workspace-verify';
fs.mkdirSync(outDir, { recursive: true });
const origin = 'http://127.0.0.1:8110';

const browser = await puppeteer.launch({
  headless: true,
  args: ['--no-sandbox', '--disable-gpu'],
});

async function login(page) {
  await page.goto(`${origin}/app/login`, { waitUntil: 'networkidle0', timeout: 60000 });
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
  return { status: response.status, location: response.headers.get('location') };
}

async function inspect(page, name, width, height, href) {
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await page.goto(href, { waitUntil: 'networkidle0', timeout: 60000 });
  const metrics = await page.evaluate(() => {
    const header = document.querySelector('[data-ro-workspace-header]');
    const title = header?.querySelector('.ark-ro-workspace-header__title');
    const desktopTitle = header?.querySelector('.ark-ro-workspace-header__title-desktop');
    const phoneTitle = header?.querySelector('.ark-ro-workspace-header__title-phone');
    return {
      url: location.pathname,
      title: title?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
      desktopTitleVisible: desktopTitle ? getComputedStyle(desktopTitle).display !== 'none' : false,
      phoneTitleVisible: phoneTitle ? getComputedStyle(phoneTitle).display !== 'none' : false,
      status: document.querySelector('[data-ro-workspace-status]')?.textContent?.trim() ?? null,
      customer: document.querySelector('[data-ro-workspace-customer] .ark-ro-workspace-header__customer-name')?.textContent?.trim() ?? null,
      vehicle: document.querySelector('[data-ro-workspace-vehicle] .fw-semibold')?.textContent?.trim() ?? null,
      due: document.querySelector('[data-ro-workspace-due]')?.textContent?.trim() ?? null,
      advisor: document.querySelector('[data-ro-workspace-advisor]')?.textContent?.trim() ?? null,
      technician: document.querySelector('[data-ro-workspace-technician]')?.textContent?.trim() ?? null,
      identityCustomer: Boolean(document.querySelector('[data-identity-present="customer"]')),
      identityVehicle: Boolean(document.querySelector('[data-identity-present="vehicle"]')),
      identityVisit: Boolean(document.querySelector('[data-identity-present="visit"]')),
      identityDue: document.querySelector('[data-identity-present="due"]')?.textContent?.trim() ?? null,
      identityEditCustomer: Boolean(document.querySelector('[data-identity-edit="customer"]')),
      identityEditVehicle: Boolean(document.querySelector('[data-identity-edit="vehicle"]')),
      visitToolbar: Boolean(document.querySelector('#review-toolbar')),
      print: Boolean(document.querySelector('[aria-label="Print"]')),
      approvedSubtotal: [...document.querySelectorAll('[data-total-row="approved-subtotal"] dt')].map((el) => el.textContent.trim()),
      estimateTotal: document.querySelector('#estimate-total-panel .card-title, #estimate-total-panel [data-totals-tab="estimate"]')?.textContent?.trim() ?? null,
      tabs: [...document.querySelectorAll('[data-workspace-tab]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()),
      concern: document.querySelector('#visit-reason')?.textContent?.replace(/\s+/g, ' ').trim().slice(0, 80) ?? null,
      shopBoard: Boolean([...document.querySelectorAll('a')].find((el) => el.textContent.includes('Shop Board'))),
      overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
      call: Boolean(document.querySelector('[data-ro-workspace-header] a[href^="tel:"]')),
      message: Boolean(document.querySelector('[data-ro-workspace-header] a[href="#communication-rail"]')),
    };
  });
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: false });
  return metrics;
}

const page = await browser.newPage();
await page.setRequestInterception(true);
page.on('request', (request) => {
  const url = request.url().replace('http://127.0.0.1:8100', origin);
  request.continue({ url });
});
const loginResult = await login(page);
await page.goto(`${origin}/app?view=cards`, { waitUntil: 'networkidle0', timeout: 60000 });
const href = await page.evaluate(() => {
  const link = [...document.querySelectorAll('a[href*="/repair-orders/"]')].find((el) => /\/repair-orders\/\d+/.test(el.getAttribute('href') || ''));
  return link ? link.href : null;
});
if (!href) {
  throw new Error('No repair order link on the Shop Board');
}
const results = {
  login: loginResult,
  href,
  desktop: await inspect(page, 'repair-order-1440', 1440, 900, href),
  phone: await inspect(page, 'repair-order-390', 390, 844, href),
};
await browser.close();
console.log(JSON.stringify(results, null, 2));
