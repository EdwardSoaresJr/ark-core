import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-schedule-verify';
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

const page = await browser.newPage();
await page.setRequestInterception(true);
page.on('request', (request) => {
  const url = request.url().replace('http://127.0.0.1:8100', origin);
  request.continue({ url });
});
const loginResult = await login(page);
await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/appointments?day=2026-12-29&view=day`, { waitUntil: 'networkidle0', timeout: 60000 });
const before = await page.evaluate(() => ({
  url: location.pathname + location.search,
  cards: [...document.querySelectorAll('[data-schedule-card]')].map((el) => el.innerText.replace(/\s+/g, ' ').trim()),
  lanes: [...document.querySelectorAll('[data-schedule-lane] .ark-cal-day__head')].map((el) => el.textContent.trim()),
  waitingRows: [...document.querySelectorAll('[data-schedule-waiting-row]')].map((el) => el.innerText.replace(/\s+/g, ' ').trim()),
  waitingCount: document.querySelector('[data-schedule-waiting] .badge')?.textContent?.trim() ?? null,
  capacity: Boolean(document.querySelector('[data-schedule-capacity]')),
  overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
}));
await page.screenshot({ path: `${outDir}/schedule-dec29-1440.png`, fullPage: false });
let popover = null;
if (await page.$('[data-schedule-card] .ark-cal-card__body')) {
  await page.click('[data-schedule-card] .ark-cal-card__body');
  popover = await page.evaluate(() => ({
    open: Boolean(document.querySelector('[data-schedule-popover]')),
    text: document.querySelector('[data-schedule-popover]')?.innerText.replace(/\s+/g, ' ').trim() ?? null,
    edit: Boolean([...document.querySelectorAll('[data-schedule-popover] a')].find((el) => el.textContent.includes('Edit Appointment'))),
    call: Boolean([...document.querySelectorAll('[data-schedule-popover] a')].find((el) => el.textContent.trim() === 'Call')),
    textLink: Boolean([...document.querySelectorAll('[data-schedule-popover] a')].find((el) => el.textContent.trim() === 'Text')),
  }));
  await page.screenshot({ path: `${outDir}/schedule-dec29-popover.png`, fullPage: false });
}
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/appointments?day=2026-12-29&view=day`, { waitUntil: 'networkidle0', timeout: 60000 });
const phone = await page.evaluate(() => ({
  cards: document.querySelectorAll('[data-schedule-card]').length,
  overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
  splitColumns: getComputedStyle(document.querySelector('.ark-schedule-split') || document.body).gridTemplateColumns,
}));
await page.screenshot({ path: `${outDir}/schedule-dec29-390.png`, fullPage: true });
await browser.close();
console.log(JSON.stringify({ login: loginResult, before, popover, phone }, null, 2));
