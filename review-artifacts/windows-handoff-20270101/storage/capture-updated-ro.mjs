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

const route = '/app/repair-orders/1';
await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
const file = path.join(outDir, `108-updated-ro-phone-${label}.png`);
await page.screenshot({ path: file, fullPage: false });
const jobs = await page.$('[data-ro-phone-jobs]');
let jobsFile = null;
if (jobs) {
  await jobs.evaluate((node) => node.scrollIntoView({ block: 'start' }));
  await new Promise((resolve) => setTimeout(resolve, 300));
  jobsFile = path.join(outDir, `108-updated-ro-phone-${label}-jobs.png`);
  await page.screenshot({ path: jobsFile, fullPage: false });
}
const markers = await page.evaluate(() => ({
  url: location.href,
  title: document.title,
  phoneJobs: !!document.querySelector('[data-ro-phone-jobs]'),
  text: document.body.innerText.slice(0, 1200),
}));
console.log(JSON.stringify({ file, jobsFile, ...markers }));
await browser.close();
