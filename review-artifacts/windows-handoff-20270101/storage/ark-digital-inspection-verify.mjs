import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/digital-inspection';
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

async function inspect(width, height, name) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}/app/repair-orders/1/inspection`, { waitUntil: 'networkidle0', timeout: 60000 });
  const before = await page.evaluate(() => ({
    title: document.querySelector('[data-inspection-workflow] h2')?.textContent?.trim() ?? null,
    vehicle: document.querySelector('[data-inspection-workflow-vehicle]')?.textContent?.trim() ?? null,
    customer: document.querySelector('[data-inspection-workflow-customer]')?.textContent?.trim() ?? null,
    checked: document.querySelector('[data-inspection-checked]')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    review: document.querySelector('[data-inspection-review] h2')?.textContent?.trim() ?? null,
    passed: document.querySelector('[data-inspection-review-passed]')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    monitor: document.querySelector('[data-inspection-review-monitor]')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    attention: document.querySelector('[data-inspection-review-attention]')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    sectionWalk: [...document.querySelectorAll('h2')].some((el) => el.textContent.includes('Section Walk')),
    otherFindings: Boolean(document.querySelector('[data-inspection-other-findings]')),
    dock: Boolean(document.querySelector('[data-inspection-dock]')),
    continueLabel: document.querySelector('[data-inspection-continue]')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    viewAll: Boolean(document.querySelector('[data-inspection-view-all]')),
    share: document.querySelector('[data-portal-link="inspection"]')?.textContent?.replace(/\s+/g, ' ').trim().slice(0, 180) ?? null,
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
    assets: [...document.querySelectorAll('link[rel="stylesheet"], script[src]')].map((el) => el.href || el.src).filter((url) => url.includes('/build/')).slice(0, 4),
  }));
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: false });
  await page.evaluate(() => document.querySelector('[data-inspection-filter="remaining"]')?.click());
  await new Promise((resolve) => setTimeout(resolve, 300));
  const remaining = await page.evaluate(() => ({
    filterActive: document.querySelector('[data-inspection-filter="remaining"]')?.classList.contains('btn-primary') ?? false,
    visibleSections: [...document.querySelectorAll('[data-inspection-section]')].filter((el) => el.offsetParent !== null).length,
  }));
  await page.evaluate(() => document.querySelector('[data-inspection-continue]')?.scrollIntoView({ block: 'center' }));
  await page.evaluate(() => document.querySelector('[data-inspection-continue]')?.click());
  await new Promise((resolve) => setTimeout(resolve, 400));
  const continued = await page.evaluate(() => ({
    remainingFilter: document.querySelector('[data-inspection-filter="remaining"]')?.classList.contains('btn-primary') ?? false,
    openSection: [...document.querySelectorAll('[data-inspection-section]')].some((el) => el.classList.contains('is-open')),
  }));
  await page.screenshot({ path: `${outDir}/${name}-remaining.png`, fullPage: false });
  await page.evaluate(() => document.getElementById('inspection-review')?.scrollIntoView({ block: 'start' }));
  await new Promise((resolve) => setTimeout(resolve, 400));
  await page.screenshot({ path: `${outDir}/${name}-review.png`, fullPage: false });
  const link = await page.evaluate(async () => {
    const response = await fetch('/app/api/repair-orders/1/inspection-portal-link', {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    const payload = await response.json().catch(() => ({}));
    return { status: response.status, message: payload.message ?? null };
  });
  await page.close();
  return { status: response?.status() ?? null, ...before, remaining, continued, link };
}

const result = {
  loginStatus: loginResponse.status,
  loginLocation: loginResponse.headers.get('location'),
  desktop: await inspect(1440, 1100, 'inspection-desktop'),
  phone: await inspect(390, 844, 'inspection-phone'),
};
console.log(JSON.stringify(result, null, 2));
await browser.close();
