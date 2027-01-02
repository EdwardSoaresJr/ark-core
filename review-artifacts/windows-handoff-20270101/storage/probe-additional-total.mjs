import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);
await page.goto(`${base}/app/repair-orders/1/portal-preview`, { waitUntil: 'networkidle2', timeout: 60000 });
const markers = await page.evaluate(() => ({
  additional: document.querySelector('[data-additional-total]')?.innerText || null,
  approved: document.querySelector('[data-already-approved]')?.innerText || null,
  heading: document.querySelector('h1')?.innerText || null,
  work: [...document.querySelectorAll('h2')].map((el) => el.innerText),
}));
console.log(JSON.stringify(markers, null, 2));
await browser.close();
