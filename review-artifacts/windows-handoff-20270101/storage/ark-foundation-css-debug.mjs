import puppeteer from 'puppeteer';

const origin = 'http://127.0.0.1:8110';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--disable-gpu'] });
const page = await browser.newPage();
await page.goto(`${origin}/app/login`, { waitUntil: 'networkidle0', timeout: 60000 });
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
await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${origin}/app/today`, { waitUntil: 'networkidle0', timeout: 60000 });
const info = await page.evaluate(() => {
  const sheets = [...document.querySelectorAll('link[rel="stylesheet"]')].map((el) => el.href);
  const foundation = document.querySelector('[data-ark-foundation]');
  const sidebar = document.querySelector('.navbar-vertical');
  const canvas = document.querySelector('.page-wrapper');
  const primary = document.querySelector('.btn-primary');
  const pick = (el) => el ? {
    tag: el.tagName,
    className: el.className,
    bg: getComputedStyle(el).backgroundColor,
    color: getComputedStyle(el).color,
  } : null;
  return {
    url: location.href,
    sheets,
    foundation: Boolean(foundation),
    htmlBg: getComputedStyle(document.documentElement).backgroundColor,
    bodyBg: getComputedStyle(document.body).backgroundColor,
    page: pick(foundation),
    sidebar: pick(sidebar),
    canvas: pick(canvas),
    primary: pick(primary),
    canvasVar: getComputedStyle(document.documentElement).getPropertyValue('--ark-canvas'),
    primaryVar: getComputedStyle(document.documentElement).getPropertyValue('--ark-primary'),
  };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
