import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/inspect-estimate-release';
fs.mkdirSync(outDir, { recursive: true });
const origin = 'http://127.0.0.1:8110';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--disable-gpu'] });

async function login(page) {
  await page.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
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
  return { status: response.status, cookies: await page.cookies() };
}

const loginPage = await browser.newPage();
const session = await login(loginPage);
await loginPage.close();

async function open(path, name, width, height) {
  const page = await browser.newPage();
  await page.setCookie(...session.cookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 800));
  const metrics = await page.evaluate(() => ({
    url: location.pathname + location.search,
    title: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    headings: [...document.querySelectorAll('h1, h2, .card-title, .subheader')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean).slice(0, 18),
    text: document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 700),
  }));
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: false });
  await page.close();
  return { status: response?.status() ?? null, ...metrics };
}

const cookieHeader = session.cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
async function api(path) {
  const response = await fetch(`${origin}${path}`, {
    headers: { Cookie: cookieHeader, Accept: 'application/json' },
    redirect: 'manual',
  });
  const body = await response.text();
  return { path, status: response.status, body: body.slice(0, 400) };
}

const pages = {
  inspection: await open('/app/repair-orders/1/inspection', 'inspection-desktop', 1440, 1100),
  inspectionPhone: await open('/app/repair-orders/1/inspection', 'inspection-phone', 390, 844),
  estimatePreview: await open('/app/repair-orders/1/portal-preview', 'estimate-preview', 1440, 1100),
  inspectionPreview: await open('/app/repair-orders/1/inspection-portal-preview', 'inspection-preview', 1440, 1100),
  builder: await open('/app/repair-orders/1?view=builder', 'builder', 1440, 1100),
  job: await open('/app/repair-orders/1/jobs/1', 'job', 1440, 1100),
};

const links = {
  inspectionPortal: await api('/app/api/repair-orders/1/inspection-portal-link'),
  estimatePortal: await api('/app/api/repair-orders/1/estimate-portal-link'),
};

console.log(JSON.stringify({ loginStatus: session.status, pages, links }, null, 2));
await browser.close();
