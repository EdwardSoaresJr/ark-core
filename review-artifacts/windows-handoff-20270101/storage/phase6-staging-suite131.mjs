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
    addJob: Boolean(document.querySelector('[data-job-add-form]')),
    cannedSearch: Boolean(document.querySelector('[data-job-canned-search]')),
    findings: document.querySelector('[data-job-finding-count]')?.textContent.trim() || null,
    recommendationForm: Boolean(document.querySelector('[data-job-recommendation-form]')),
    warranty: Boolean(document.querySelector('[data-job-warranty-form]')),
    partsCatalog: document.querySelector('[data-job-parts-catalog]')?.getAttribute('href') || null,
    quality: document.body.innerText.includes('Quality check'),
    release: document.body.innerText.includes('Vehicle release'),
  }));
  if (!job.addJob || !job.cannedSearch || !job.recommendationForm || !job.warranty || !job.partsCatalog || !job.quality || !job.release) {
    throw new Error(`Job page missing expected controls: ${JSON.stringify(job)}`);
  }

  await page.goto(`${base}/app/repair-orders/1/jobs/1?canned_q=brake`, { waitUntil: 'networkidle2', timeout: 60000 });
  const canned = await page.evaluate(() => ({
    results: document.querySelectorAll('[data-job-canned-results] a').length,
    empty: Boolean(document.querySelector('[data-job-canned-empty]')),
    first: document.querySelector('[data-job-canned-results] a')?.textContent.trim() || null,
    href: document.querySelector('[data-job-canned-results] a')?.getAttribute('href') || null,
  }));

  let preview = null;
  if (canned.href) {
    await page.goto(new URL(canned.href, base).toString(), { waitUntil: 'networkidle2', timeout: 60000 });
    preview = await page.evaluate(() => ({
      preview: Boolean(document.querySelector('[data-job-canned-preview]')),
      apply: Boolean(document.querySelector('[data-job-canned-apply]')),
      cancel: [...document.querySelectorAll('a')].some((link) => link.textContent.trim() === 'Cancel'),
    }));
    if (!preview.preview || !preview.apply || !preview.cancel) {
      throw new Error(`Canned preview missing expected controls: ${JSON.stringify(preview)}`);
    }
  }

  await page.setViewport({ width: 390, height: 844 });
  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const board = await page.evaluate(() => document.body.innerText.includes('RO #') || document.body.innerText.includes('Shop Board'));
  if (!board) throw new Error('Return to Shop Board failed');

  console.log(JSON.stringify({ ok: true, job, canned, preview, overflow, returnedToBoard: true }, null, 2));
} finally {
  await browser.close();
}
