import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/job-detail';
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

async function capture(path, width, height, name) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle0', timeout: 60000 });
  const info = await page.evaluate(() => {
    const focus = document.querySelector('[data-job-focus]');
    const labor = document.querySelector('[data-job-labor]');
    return {
      focusVisible: !!focus && getComputedStyle(focus).display !== 'none',
      laborClipped: !!labor && getComputedStyle(labor).clip !== 'auto' && labor.getBoundingClientRect().width <= 1,
      text: document.body.innerText.slice(0, 800),
    };
  });
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
  await page.close();
  return { name, status: response?.status() ?? 0, ...info };
}

const results = [];
results.push(await capture('/app/repair-orders/1/jobs/1', 390, 844, 'job-phone'));
results.push(await capture('/app/repair-orders/1/jobs/1?complete=1', 390, 844, 'job-complete-phone'));
results.push(await capture('/app/repair-orders/1/jobs/1', 1280, 900, 'job-desktop'));
await browser.close();
console.log(JSON.stringify(results, null, 2));
