import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/phone-job-dictation';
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
const session = [...cookies];
for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  session.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await loginPage.close();

const page = await browser.newPage();
await page.setCookie(...session);
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 1200));
const phone = await page.evaluate(() => {
  const notes = document.querySelector('[data-job-notes]');
  const form = document.querySelector('[data-job-note-add]');
  const complete = document.querySelector('[data-job-open-complete]');
  const phoneNotes = document.querySelector('[data-job-phone-notes]');
  const box = (el) => {
    if (!el) return null;
    const rect = el.getBoundingClientRect();
    const style = getComputedStyle(el);
    return { width: rect.width, height: rect.height, top: rect.top, display: style.display };
  };
  notes?.scrollIntoView({ block: 'center' });
  return {
    url: location.href,
    notes: box(notes),
    form: box(form),
    complete: box(complete),
    phoneNotesDisplay: phoneNotes ? getComputedStyle(phoneNotes).display : null,
    noteText: notes?.innerText.replace(/\s+/g, ' ').trim().slice(0, 180) ?? null,
  };
});
await new Promise((resolve) => setTimeout(resolve, 400));
await page.screenshot({ path: `${outDir}/phone-job-notes.png` });

await page.setViewport({ width: 1440, height: 1100, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 800));
const desktop = await page.evaluate(() => {
  const notes = document.querySelector('[data-job-notes]');
  const complete = document.querySelector('.ark-ro-job-phone-complete');
  const box = (el) => {
    if (!el) return null;
    const rect = el.getBoundingClientRect();
    return { width: rect.width, height: rect.height, display: getComputedStyle(el).display };
  };
  return { notes: box(notes), phoneComplete: box(complete) };
});
await page.screenshot({ path: `${outDir}/desktop-job.png` });
console.log(JSON.stringify({ login: loginResponse.status, phone, desktop }, null, 2));
await browser.close();
