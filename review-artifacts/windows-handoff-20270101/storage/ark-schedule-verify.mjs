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

async function inspect(page, name, width, height, href) {
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await page.goto(href, { waitUntil: 'networkidle0', timeout: 60000 });
  const metrics = await page.evaluate(() => {
    const header = document.querySelector('[data-schedule-header]');
    const views = [...document.querySelectorAll('[data-schedule-view-switch] button')].map((el) => el.textContent.trim());
    return {
      url: location.pathname + location.search,
      title: header?.querySelector('.ark-schedule-header__title')?.textContent?.trim() ?? null,
      shop: header?.querySelector('.ark-schedule-header__shop')?.textContent?.trim() ?? null,
      views,
      dayBoard: Boolean(document.querySelector('[data-schedule-board="day"]')),
      weekBoard: Boolean(document.querySelector('[data-schedule-board="week"]')),
      monthBoard: Boolean(document.querySelector('[data-schedule-board="month"]')),
      miniMonth: Boolean(document.querySelector('[data-schedule-mini-month]')),
      waiting: Boolean(document.querySelector('[data-schedule-waiting]')),
      waitingRows: document.querySelectorAll('[data-schedule-waiting-row]').length,
      cards: document.querySelectorAll('[data-schedule-card]').length,
      lanes: document.querySelectorAll('[data-schedule-lane], .ark-cal-day__lane, [data-lane]').length,
      capacity: Boolean(document.body.innerText.includes('Capacity') || document.querySelector('[data-capacity-rail], .ark-capacity-rail')),
      appointment: Boolean([...document.querySelectorAll('a')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Appointment' || el.getAttribute('href')?.includes('/app/schedule'))),
      scheduleAction: Boolean([...document.querySelectorAll('a')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Schedule')),
      overflowX: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
      splitColumns: getComputedStyle(document.querySelector('.ark-schedule-split') || document.body).gridTemplateColumns,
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
  desktop: await inspect(page, 'schedule-1440', 1440, 900, `${origin}/app/appointments`),
  phone: await inspect(page, 'schedule-390', 390, 844, `${origin}/app/appointments`),
};
results.week = await inspect(page, 'schedule-week-1440', 1440, 900, `${origin}/app/appointments?view=week`);
results.month = await inspect(page, 'schedule-month-1440', 1440, 900, `${origin}/app/appointments?view=month`);
const card = await page.$('[data-schedule-card] .ark-cal-card__body, [data-schedule-waiting-row] a');
results.cardClick = null;
if (await page.$('[data-schedule-card] .ark-cal-card__body')) {
  await page.goto(`${origin}/app/appointments`, { waitUntil: 'networkidle0', timeout: 60000 });
  await page.click('[data-schedule-card] .ark-cal-card__body');
  results.cardClick = await page.evaluate(() => ({
    popover: Boolean(document.querySelector('[data-schedule-popover], .ark-cal-pop, [data-appointment-popover]')),
    openRo: Boolean([...document.querySelectorAll('a')].find((el) => el.textContent.includes('Open RO'))),
    edit: Boolean([...document.querySelectorAll('a')].find((el) => el.textContent.includes('Edit Appointment'))),
  }));
}
await browser.close();
console.log(JSON.stringify(results, null, 2));
