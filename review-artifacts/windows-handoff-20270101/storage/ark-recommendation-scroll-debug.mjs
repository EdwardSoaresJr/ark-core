import puppeteer from 'puppeteer';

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

const page = await browser.newPage();
await page.setCookie(...sessionCookies);
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'networkidle0', timeout: 60000 });
const before = await page.evaluate(() => ({
  innerHeight: window.innerHeight,
  scrollingElement: document.scrollingElement?.tagName ?? null,
  htmlScrollHeight: document.documentElement.scrollHeight,
  bodyScrollHeight: document.body.scrollHeight,
  htmlClientHeight: document.documentElement.clientHeight,
  bodyClientHeight: document.body.clientHeight,
  positionHtml: getComputedStyle(document.documentElement).position,
  positionBody: getComputedStyle(document.body).position,
  heightHtml: getComputedStyle(document.documentElement).height,
  heightBody: getComputedStyle(document.body).height,
  overflowHtml: getComputedStyle(document.documentElement).overflow,
  overflowBody: getComputedStyle(document.body).overflow,
}));
await page.keyboard.press('End');
await new Promise((resolve) => setTimeout(resolve, 300));
const afterKey = await page.evaluate(() => ({
  scrollY: window.scrollY,
  htmlScrollTop: document.documentElement.scrollTop,
  bodyScrollTop: document.body.scrollTop,
}));
await page.mouse.wheel({ deltaY: 1800 });
await new Promise((resolve) => setTimeout(resolve, 300));
const afterWheel = await page.evaluate(() => ({
  scrollY: window.scrollY,
  jobsTop: document.querySelector('[data-ro-phone-jobs]')?.getBoundingClientRect().top ?? null,
}));
await page.screenshot({ path: 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/recommendation-flow/updated-ro-jobs-debug.png' });
await browser.close();
console.log(JSON.stringify({ before, afterKey, afterWheel }, null, 2));
