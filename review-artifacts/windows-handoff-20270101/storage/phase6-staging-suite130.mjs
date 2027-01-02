import fs from 'node:fs';
import puppeteer from 'puppeteer';

const owner = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const base = 'http://shop.ark.localhost:8088';
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
page.setDefaultTimeout(45000);

try {
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.type('input[name="email"]', owner.email);
  await page.type('input[name="password"]', owner.password);
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  if (page.url().includes('/login')) {
    throw new Error('Primary shop login did not leave the login page');
  }

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const job = await page.evaluate(() => ({
    findings: document.querySelector('[data-job-finding-count]')?.textContent.trim() || null,
    recommendation: Boolean(document.querySelector('[data-job-recommendation]')),
    recommendationForm: Boolean(document.querySelector('[data-job-recommendation-form]')),
    recommendationList: Boolean(document.querySelector('[data-job-recommendation-list]')),
    openCount: document.querySelector('[data-job-recommendation] .card-actions')?.textContent.trim() || null,
    warranty: Boolean(document.querySelector('[data-job-warranty-form]')),
    partsCatalog: document.querySelector('[data-job-parts-catalog]')?.getAttribute('href') || null,
    quality: document.body.innerText.includes('Quality check'),
    release: document.body.innerText.includes('Vehicle release'),
  }));
  if (!job.recommendation || !job.recommendationForm || !job.warranty || !job.partsCatalog || !job.quality || !job.release) {
    throw new Error(`Job page missing expected controls: ${JSON.stringify(job)}`);
  }

  await page.setViewport({ width: 390, height: 844 });
  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const board = await page.evaluate(() => document.body.innerText.includes('RO #') || document.body.innerText.includes('Shop Board'));
  if (!board) throw new Error('Return to Shop Board failed');

  console.log(JSON.stringify({ ok: true, job, overflow, returnedToBoard: true }, null, 2));
} finally {
  await browser.close();
}
