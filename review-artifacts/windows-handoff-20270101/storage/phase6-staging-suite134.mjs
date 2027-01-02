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
    complete: Boolean(document.querySelector('[data-job-complete]')),
    visit: Boolean(document.querySelector('[data-job-visit]')),
    visitSummary: Boolean(document.querySelector('[data-job-visit-summary]')),
    visitNote: document.body.innerText.includes('Completing the visit does not close the repair order.'),
    quality: document.body.innerText.includes('Quality check'),
    release: document.body.innerText.includes('Vehicle release'),
    authorizationReview: Boolean(document.querySelector('[data-job-authorization-review]')),
    authorizationHistory: Boolean(document.querySelector('[data-job-authorization-history]')),
    authorizedTotal: Boolean(document.querySelector('[data-job-authorized-total]')),
    approvedSubtotal: Boolean(document.querySelector('[data-job-approved-subtotal]')),
    onlyApproved: document.body.innerText.includes('Only approved work is released.'),
  }));
  if (!job.addJob || !job.complete || !job.quality || !job.release) {
    throw new Error(`Job page missing expected controls: ${JSON.stringify(job)}`);
  }
  if (!job.authorizationReview || !job.authorizationHistory || !job.authorizedTotal || !job.approvedSubtotal || !job.onlyApproved) {
    throw new Error(`Authorization review missing: ${JSON.stringify(job)}`);
  }
  if (job.visit && (!job.visitSummary || !job.visitNote)) {
    throw new Error(`Visit summary missing: ${JSON.stringify(job)}`);
  }

  await page.setViewport({ width: 390, height: 844 });
  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
  const mobileReview = await page.evaluate(() => Boolean(document.querySelector('[data-job-authorization-review]')));
  if (!mobileReview) throw new Error('Mobile job page missing authorization review');

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const board = await page.evaluate(() => document.body.innerText.includes('RO #') || document.body.innerText.includes('Shop Board'));
  if (!board) throw new Error('Return to Shop Board failed');

  console.log(JSON.stringify({ ok: true, job, overflow, mobileReview, returnedToBoard: true }, null, 2));
} finally {
  await browser.close();
}
