import puppeteer from 'puppeteer';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-49a1f898-e375-45ec-8e8a-7f4016050d7b/files/media/suite-141';
const origin = 'https://suite.arksms.com';
const password = execFileSync('ssh', [
  '-o', 'BatchMode=yes',
  '-o', 'StrictHostKeyChecking=yes',
  'ark-staging-01',
  'python3 -c \'import json; print(json.load(open("/etc/ark-subscriber/app/secrets.json"))["OWNER_PASSWORD"])\'',
], { encoding: 'utf8' }).trim();

const browser = await puppeteer.launch({
  headless: true,
  executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  args: ['--no-sandbox', '--disable-gpu'],
});

async function loginCookies() {
  const page = await browser.newPage();
  await page.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  const token = await page.$eval('input[name="_token"]', (el) => el.value);
  const cookies = await page.cookies();
  const cookieHeader = cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
  const loginResponse = await fetch(`${origin}/app/login`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      Cookie: cookieHeader,
      Referer: `${origin}/app/login`,
    },
    body: new URLSearchParams({ _token: token, email: 'owner@ark-staging.invalid', password }),
    redirect: 'manual',
  });
  const session = [...cookies];
  for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
    const [pair] = raw.split(';');
    const eq = pair.indexOf('=');
    session.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
  }
  await page.close();
  return { status: loginResponse.status, location: loginResponse.headers.get('location'), cookies: session };
}

const first = await loginCookies();
const page = await browser.newPage();
await page.setCookie(...first.cookies);
await page.setViewport({ width: 1440, height: 1100, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 1200));
await page.keyboard.press('End');
await new Promise((resolve) => setTimeout(resolve, 400));
const jobDesktop = await page.evaluate(() => {
  const note = document.querySelector('#job-note-description, [data-job-note-add]');
  const dictation = document.querySelector('[data-native-repair-dictation]');
  note?.scrollIntoView({ block: 'center' });
  return {
    note: Boolean(note),
    dictation: Boolean(dictation),
    text: dictation?.innerText?.replace(/\s+/g, ' ').trim().slice(0, 180) ?? null,
    near: Boolean(note && dictation && Math.abs(note.getBoundingClientRect().top - dictation.getBoundingClientRect().top) < 400),
  };
});
await new Promise((resolve) => setTimeout(resolve, 300));
await page.screenshot({ path: `${outDir}/job-desktop-dictation.png` });

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 1200));
for (let i = 0; i < 8; i++) await page.keyboard.press('PageDown');
const jobPhone = await page.evaluate(() => {
  const note = document.querySelector('#job-note-description, [data-job-note-add]');
  const dictation = document.querySelector('[data-native-repair-dictation]');
  dictation?.scrollIntoView({ block: 'center' });
  return {
    note: Boolean(note),
    dictation: Boolean(dictation),
    text: dictation?.innerText?.replace(/\s+/g, ' ').trim().slice(0, 180) ?? null,
  };
});
await new Promise((resolve) => setTimeout(resolve, 300));
await page.screenshot({ path: `${outDir}/job-phone-dictation.png` });

await page.setViewport({ width: 1440, height: 1100, deviceScaleFactor: 1 });
const intel = await page.goto(`${origin}/app/intelligence`, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null);
let intelMetrics = { status: intel?.status() ?? null, url: page.url() };
if (!intel || (intel.status() ?? 500) >= 400) {
  const alt = await page.goto(`${origin}/app/intelligence-review`, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null);
  intelMetrics = { status: alt?.status() ?? null, url: page.url() };
}
intelMetrics.heading = await page.evaluate(() => document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? document.body.innerText.replace(/\s+/g, ' ').slice(0, 180));
await page.screenshot({ path: `${outDir}/intelligence-desktop.png` });

await page.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const logout = await page.evaluate(async () => {
  const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
  const form = document.querySelector('form[action*="logout"]');
  if (form) {
    form.submit();
    return { method: 'form', action: form.getAttribute('action') };
  }
  const response = await fetch('/app/logout', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-CSRF-TOKEN': token,
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: new URLSearchParams({ _token: token }),
    credentials: 'same-origin',
    redirect: 'manual',
  });
  return { method: 'fetch', status: response.status, location: response.headers.get('location') };
});
await new Promise((resolve) => setTimeout(resolve, 1500));
await page.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const blockedUrl = page.url();
const blockedSignIn = await page.evaluate(() => /sign in|log in/i.test(document.body.innerText));
await page.close();

const second = await loginCookies();
const again = await browser.newPage();
await again.setCookie(...second.cookies);
const today = await again.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const relogin = await again.evaluate(() => ({
  url: location.pathname,
  heading: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
  shop: /ARK Staging Auto Repair/i.test(document.body.innerText),
}));
const ro = await again.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const persist = await again.evaluate(() => ({
  maria: document.body.innerText.includes('Maria Sanchez'),
  odyssey: /Odyssey/.test(document.body.innerText),
}));
await again.close();

const report = {
  jobDesktop,
  jobPhone,
  intelMetrics,
  firstLogin: first.status,
  logout,
  blockedUrl,
  blockedSignIn,
  secondLogin: second.status,
  secondLocation: second.location,
  todayStatus: today?.status() ?? null,
  relogin,
  roStatus: ro?.status() ?? null,
  persist,
};
fs.writeFileSync(`${outDir}/logout-job.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
