import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-foundation-verify';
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
  const location = response.headers.get('location');
  return { status: response.status, location };
}

async function measure(page, name, width, height, path) {
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await page.goto(`${origin}${path}`, { waitUntil: 'networkidle0', timeout: 60000 });
  const metrics = await page.evaluate(() => {
    const pageEl = document.querySelector('[data-ark-foundation]');
    const sidebar = document.querySelector('.navbar-vertical');
    const canvas = document.querySelector('.page-wrapper');
    const search = document.querySelector('.ark-topbar-search');
    const title = document.querySelector('.page-title, .ark-shop-dashboard__title, .ark-job-board-phone-head__title');
    const primary = document.querySelector('.btn-primary');
    const cs = (el) => (el ? getComputedStyle(el) : null);
    return {
      url: location.pathname + location.search,
      foundation: Boolean(pageEl),
      sidebarBg: cs(sidebar)?.backgroundColor ?? null,
      canvasBg: cs(canvas)?.backgroundColor ?? null,
      searchText: search?.textContent?.trim() ?? null,
      title: title?.textContent?.trim() ?? null,
      primaryBg: cs(primary)?.backgroundColor ?? null,
      overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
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
const results = [{ login: loginResult }];
results.push(await measure(page, 'customers-1440', 1440, 900, '/app/customers/search'));
results.push(await measure(page, 'shop-board-1440', 1440, 900, '/app'));
results.push(await measure(page, 'today-1440', 1440, 900, '/app/today'));
results.push(await measure(page, 'shop-board-390', 390, 844, '/app'));
results.push(await measure(page, 'today-390', 390, 844, '/app/today'));

await browser.close();
console.log(JSON.stringify(results, null, 2));
