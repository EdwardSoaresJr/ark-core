import puppeteer from 'puppeteer';
import { execFileSync } from 'node:child_process';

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
const afterLogoutUrl = page.url();
const afterLogoutStatus = await page.evaluate(() => document.body.innerText.includes('Sign in'));
await page.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const blockedUrl = page.url();
const blockedSignIn = await page.evaluate(() => document.body.innerText.includes('Sign in'));
await page.close();

const second = await loginCookies();
const again = await browser.newPage();
await again.setCookie(...second.cookies);
const today = await again.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const relogin = await again.evaluate(() => ({
  url: location.pathname,
  heading: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
  shop: document.body.innerText.includes('ARK STAGING AUTO REPAIR') || document.body.innerText.includes('ARK Staging Auto Repair'),
}));
await again.close();

console.log(JSON.stringify({
  firstLogin: first.status,
  logout,
  afterLogoutUrl,
  afterLogoutSignIn: afterLogoutStatus,
  blockedUrl,
  blockedSignIn,
  secondLogin: second.status,
  secondLocation: second.location,
  todayStatus: today?.status() ?? null,
  relogin,
}, null, 2));
await browser.close();
