import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/recommendation-flow';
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

async function shot(path, name, selector) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle0', timeout: 60000 });
  if (selector) {
    for (let i = 0; i < 20; i += 1) {
      const top = await page.$eval(selector, (el) => el.getBoundingClientRect().top);
      if (top < 520 && top > 80) break;
      await page.keyboard.press('PageDown');
      await new Promise((resolve) => setTimeout(resolve, 80));
    }
  }
  const info = await page.evaluate((sel) => {
    const target = sel ? document.querySelector(sel) : null;
    return {
      scrollY: window.scrollY,
      targetTop: target?.getBoundingClientRect().top ?? null,
      targetText: target?.innerText?.slice(0, 180) ?? null,
    };
  }, selector);
  await page.screenshot({ path: `${outDir}/${name}.png` });
  await page.close();
  return { name, status: response?.status() ?? 0, ...info };
}

const results = [];
results.push(await shot('/app/repair-orders/1/jobs/1?complete=1', 'complete-job-viewport', '[data-job-complete-recommendation]'));
results.push(await shot('/app/repair-orders/1/recommendations/1/review?concern_id=1', 'review-viewport', '[data-recommendation-review] button.btn-primary'));
results.push(await shot('/app/repair-orders/1', 'updated-ro-jobs', '[data-ro-phone-jobs]'));
await browser.close();
console.log(JSON.stringify(results, null, 2));
