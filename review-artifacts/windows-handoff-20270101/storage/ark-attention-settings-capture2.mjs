import puppeteer from 'puppeteer';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/mockup-inventory';
const origin = 'http://127.0.0.1:8110';

async function login(email) {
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
    body: new URLSearchParams({ _token: token, email, password: 'password' }),
    redirect: 'manual',
  });
  const sessionCookies = [...cookies];
  for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
    const [pair] = raw.split(';');
    const eq = pair.indexOf('=');
    sessionCookies.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
  }
  await loginPage.close();
  return { browser, sessionCookies };
}

const advisor = await login('advisor@ark.test');
const page = await advisor.browser.newPage();
await page.setCookie(...advisor.sessionCookies);
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
const attention = await page.goto(`${origin}/app/work/queues/tasks`, { waitUntil: 'networkidle0', timeout: 60000 });
await page.screenshot({ path: `${outDir}/attention.png`, fullPage: false });
console.log(`attention ${attention?.status() ?? 0} ${page.url()}`);
await advisor.browser.close();

const admin = await login('admin@ark.test');
const adminPage = await admin.browser.newPage();
await adminPage.setCookie(...admin.sessionCookies);
await adminPage.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
const settings = await adminPage.goto(`${origin}/app/settings/shop`, { waitUntil: 'networkidle0', timeout: 60000 });
await adminPage.screenshot({ path: `${outDir}/settings.png`, fullPage: false });
console.log(`settings ${settings?.status() ?? 0} ${adminPage.url()}`);
await admin.browser.close();
