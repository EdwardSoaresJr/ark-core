import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-customer-verify';
fs.mkdirSync(outDir, { recursive: true });
const origin = 'http://127.0.0.1:8110';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--disable-gpu'] });
const page = await browser.newPage();
await page.setRequestInterception(true);
page.on('request', (request) => {
  request.continue({ url: request.url().replace('http://127.0.0.1:8100', origin) });
});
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
  body: new URLSearchParams({ _token: token, email: 'advisor@ark.test', password: 'password' }),
  redirect: 'manual',
});
for (const raw of response.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  await page.setCookie({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/customers/1?tab=vehicles`, { waitUntil: 'networkidle0', timeout: 60000 });
const clicked = await page.evaluate(() => {
  const buttons = [...document.querySelectorAll('button, a')];
  const edit = buttons.find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Edit Customer')
    || buttons.find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Edit');
  if (!edit) return false;
  edit.click();
  return edit.textContent.replace(/\s+/g, ' ').trim();
});
await page.waitForSelector('[data-workspace-modal-form="hub-customer"]', { timeout: 8000 }).catch(() => {});
const modal = await page.evaluate(() => {
  const form = document.querySelector('[data-workspace-modal-form="hub-customer"]');
  const panel = document.querySelector('[data-workspace-modal-panel]');
  return {
    form: Boolean(form),
    visible: Boolean(form && form.offsetParent !== null),
    firstName: Boolean(document.querySelector('#hub-customer-first-name')),
    panelDisplay: panel ? getComputedStyle(panel).display : null,
  };
});
await page.screenshot({ path: `${outDir}/customer-edit.png`, fullPage: false });
await browser.close();
console.log(JSON.stringify({ clicked, modal }, null, 2));
