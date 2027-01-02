import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/ro-builder-remaining';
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

async function capture(width, height, name) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}/app/repair-orders/1?view=builder`, { waitUntil: 'networkidle0', timeout: 60000 });
  const visible = await page.evaluate(() => {
    const jobs = document.querySelector('[data-ro-builder-jobs]');
    const lines = document.querySelector('#estimate-lines');
    const jobsBox = jobs?.getBoundingClientRect();
    const linesBox = lines?.getBoundingClientRect();
    return {
      jobsVisible: Boolean(jobsBox && jobsBox.height > 20 && jobsBox.width > 20),
      oldLinesClipped: Boolean(linesBox && linesBox.height <= 2),
      text: document.body.innerText.includes('RO Builder') && document.body.innerText.includes('Jobs') && document.body.innerText.includes('+ Labor'),
      overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
    };
  });
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
  if (name === 'builder-desktop') {
    await page.evaluate(() => document.querySelector('[data-ro-builder-add-job]')?.click());
    await new Promise((resolve) => setTimeout(resolve, 800));
    const addJob = await page.evaluate(() => {
      const chooser = document.querySelector('[data-workspace-add-work-chooser]');
      const box = chooser?.getBoundingClientRect();
      return {
        chooserVisible: Boolean(box && box.height > 20 && box.width > 20),
        chooserText: (chooser?.innerText ?? '').slice(0, 200),
      };
    });
    await page.screenshot({ path: `${outDir}/add-job-desktop.png`, fullPage: true });
    visible.addJob = addJob;
  }
  await page.close();
  return { name, status: response?.status() ?? 0, ...visible };
}

const results = [
  await capture(1280, 900, 'builder-desktop'),
  await capture(390, 844, 'builder-phone'),
];
await browser.close();
console.log(JSON.stringify(results, null, 2));
