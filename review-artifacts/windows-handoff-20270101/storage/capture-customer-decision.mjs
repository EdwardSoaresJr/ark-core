import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'before';
fs.mkdirSync(outDir, { recursive: true });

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

const route = process.argv[4] || '/app/repair-orders/2/portal-preview';
await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
const file = path.join(outDir, `105-customer-decision-phone-${label}.png`);
await page.screenshot({ path: file, fullPage: false });
await page.evaluate(() => {
  const work = [...document.querySelectorAll('h2')].find((el) => el.innerText.trim() === 'RECOMMENDED WORK')
    || document.querySelector('[data-additional-total]');
  work?.scrollIntoView({ block: 'start' });
});
const mid = path.join(outDir, `105-customer-decision-phone-${label}-work.png`);
await page.screenshot({ path: mid, fullPage: false });
await page.evaluate(() => {
  const decision = document.querySelector('[data-customer-decision="1"] #portal-estimate-authorize')
    || document.querySelector('#portal-estimate-authorize')
    || document.querySelector('[data-additional-total]');
  decision?.scrollIntoView({ block: 'start' });
});
const lower = path.join(outDir, `105-customer-decision-phone-${label}-lower.png`);
await page.screenshot({ path: lower, fullPage: false });
const markers = await page.evaluate(() => ({
  url: location.href,
  title: document.title,
  decision: document.querySelector('[data-customer-decision]')?.getAttribute('data-customer-decision'),
  previewForm: !!document.querySelector('[data-staff-preview-form]'),
  text: document.body.innerText.slice(0, 800),
}));
console.log(JSON.stringify({ file, mid, lower, ...markers }));
await browser.close();
