import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-shop-board-verify';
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

async function inspect(page, name, width, height) {
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await page.goto(`${origin}/app?view=cards`, { waitUntil: 'networkidle0', timeout: 60000 });
  const metrics = await page.evaluate(() => {
    const title = document.querySelector('.ark-job-board-phone-head__title, .page-title');
    const shop = document.querySelector('.ark-job-board-phone-head__shop');
    const create = document.querySelector('.ark-job-board-phone-head__create');
    const checkIn = [...document.querySelectorAll('a')].find((el) => el.textContent.trim() === 'Check In');
    const board = [...document.querySelectorAll('[data-job-board-layout-option]')].map((el) => ({
      option: el.getAttribute('data-job-board-layout-option'),
      label: el.textContent.trim(),
    }));
    const lanes = [...document.querySelectorAll('[data-job-board-lane-tab], [data-job-board-kanban-lane], [data-home-lane-key]')].map((el) => (
      el.getAttribute('data-job-board-lane-tab')
      || el.getAttribute('data-job-board-kanban-lane')
      || el.getAttribute('data-home-lane-key')
    ));
    const cards = [...document.querySelectorAll('[data-job-board-card]')].slice(0, 8).map((card) => ({
      customer: card.querySelector('[data-job-card-customer]')?.textContent?.trim() ?? null,
      assignee: card.querySelector('[data-job-board-row-technician]')?.textContent?.trim() ?? null,
      avatar: card.querySelector('.ark-job-board-card-assignee__avatar')?.textContent?.trim() ?? null,
    }));
    const phoneCards = document.querySelectorAll('[data-job-board-phone-card]').length;
    return {
      url: location.pathname + location.search,
      title: title?.textContent?.trim() ?? null,
      shop: shop?.textContent?.trim() ?? null,
      createRo: create?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
      checkIn: Boolean(checkIn),
      board,
      laneCount: new Set(lanes.filter(Boolean)).size,
      lanes: [...new Set(lanes.filter(Boolean))],
      cards,
      phoneCards,
      overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
      phoneHeadDisplay: getComputedStyle(document.querySelector('.ark-job-board-phone-head')).display,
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
const results = {
  login: loginResult,
  desktop: await inspect(page, 'shop-board-1440', 1440, 900),
  phone: await inspect(page, 'shop-board-390', 390, 844),
};
await browser.close();
console.log(JSON.stringify(results, null, 2));
