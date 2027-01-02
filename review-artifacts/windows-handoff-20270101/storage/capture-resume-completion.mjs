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

const route = '/app/repair-orders/1/jobs/1?complete=1';
await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
const file = path.join(outDir, `100-resume-completion-phone-${label}.png`);
await page.screenshot({ path: file, fullPage: false });
const markers = await page.evaluate(() => ({
  complete: !!document.querySelector('[data-job-complete-view]'),
  work: !!document.querySelector('[data-job-complete-work]'),
  photos: !!document.querySelector('[data-job-complete-photos]'),
  verification: !!document.querySelector('[data-job-complete-verification]'),
  review: !!document.querySelector('[data-job-complete-review-status]'),
  confirm: [...document.querySelectorAll('button')].some((el) => el.textContent.includes('Confirm completion')),
  url: location.href,
  text: document.body.innerText.slice(0, 400),
}));
console.log(JSON.stringify({ file, ...markers }));
await browser.close();
