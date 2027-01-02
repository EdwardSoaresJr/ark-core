import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-customer-verify';
fs.mkdirSync(outDir, { recursive: true });
const origin = 'http://127.0.0.1:8110';
const customerId = process.argv[2];
if (!customerId) {
  throw new Error('customer id required');
}

const browser = await puppeteer.launch({
  headless: true,
  args: ['--no-sandbox', '--disable-gpu'],
});

async function login(page) {
  await page.goto(`${origin}/app/login`, { waitUntil: 'networkidle0', timeout: 60000 });
  const token = await page.$eval('input[name="_token"]', (el) => el.value);
  const cookies = await page.cookies();
  const cookieHeader = cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
  const response = await fetch(`${origin}/app/login`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      Cookie: cookieHeader,
      Referer: `${origin}/app/login`,
    },
    body: new URLSearchParams({
      _token: token,
      email: 'advisor@ark.test',
      password: 'password',
    }),
    redirect: 'manual',
  });
  for (const raw of response.headers.getSetCookie?.() ?? []) {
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
    const header = document.querySelector('[data-customer-header]');
    return {
      url: location.pathname + location.search,
      title: header?.querySelector('.ark-customer-header__title')?.textContent?.trim() ?? null,
      shop: header?.querySelector('.ark-customer-header__shop')?.textContent?.trim() ?? null,
      summary: Boolean(document.querySelector('[data-customer-summary]')),
      displayName: document.querySelector('[data-customer-display-name]')?.textContent?.trim() ?? null,
      customerNumber: document.body.innerText.includes('Customer #'),
      call: Boolean([...document.querySelectorAll('a,button')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Call')),
      text: Boolean([...document.querySelectorAll('a,button')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Text')),
      schedule: Boolean([...document.querySelectorAll('a,button')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Schedule')),
      editCustomer: Boolean([...document.querySelectorAll('a,button')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Edit Customer')),
      createRo: Boolean([...document.querySelectorAll('a,button')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Create RO')),
      tabs: [...document.querySelectorAll('[aria-label="Customer Hub Sections"] button')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()),
      vehicles: document.querySelectorAll('[data-customer-vehicle-link]').length,
      viewVehicle: Boolean([...document.querySelectorAll('a')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'View vehicle')),
      recent: Boolean(document.querySelector('[data-customer-recent-activity]')),
      overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
    };
  });
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: false });
  return metrics;
}

const page = await browser.newPage();
await page.setRequestInterception(true);
page.on('request', (request) => {
  request.continue({ url: request.url().replace('http://127.0.0.1:8100', origin) });
});
const loginResult = await login(page);
const href = `${origin}/app/customers/${customerId}?tab=vehicles`;
const results = {
  login: loginResult,
  desktop: await inspect(page, 'customer-1440', 1440, 900, href),
  phone: await inspect(page, 'customer-390', 390, 844, href),
};
const viewVehicle = await page.$('[data-customer-vehicle-link]');
results.vehicleOpen = null;
if (viewVehicle) {
  await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1 });
  await page.goto(href, { waitUntil: 'networkidle0', timeout: 60000 });
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }).catch(() => {}),
    page.click('[data-customer-vehicle-link]'),
  ]);
  results.vehicleOpen = await page.evaluate(() => ({
    url: location.pathname + location.search,
    backToCustomer: Boolean([...document.querySelectorAll('a')].find((el) => /customers\/\d+/.test(el.getAttribute('href') || ''))),
    title: document.querySelector('h1, .page-title, [data-ark-foundation] h2')?.textContent?.trim() ?? document.title,
  }));
  await page.screenshot({ path: `${outDir}/customer-vehicle.png`, fullPage: false });
}
await page.goto(href, { waitUntil: 'networkidle0', timeout: 60000 });
const edit = await page.$('[data-customer-header] button');
results.editModal = null;
if (edit) {
  const buttons = await page.$$('[data-customer-header] button');
  for (const button of buttons) {
    const label = await button.evaluate((el) => el.textContent.replace(/\s+/g, ' ').trim());
    if (label === 'Edit') {
      await button.click();
      await new Promise((resolve) => setTimeout(resolve, 800));
      results.editModal = await page.evaluate(() => ({
        open: Boolean(document.querySelector('[data-workspace-modal], .modal.show, [x-data*="workspace"]')),
        text: document.body.innerText.includes('Edit Customer') || document.body.innerText.includes('First Name') || document.body.innerText.includes('Customer'),
      }));
      break;
    }
  }
}
await browser.close();
console.log(JSON.stringify(results, null, 2));
