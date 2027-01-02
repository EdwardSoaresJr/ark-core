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

  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const job = await page.evaluate(() => ({
    mileage: Boolean(document.querySelector('[data-job-mileage-form]')),
    coverage: Boolean(document.querySelector('[data-job-inspection-coverage]')),
    findings: document.querySelector('[data-job-finding-count]')?.textContent.trim() || null,
    laborGuide: document.body.innerText.includes('Labor guide'),
    timeClock: document.body.innerText.includes('Time Clock'),
    sendEstimate: document.body.innerText.includes('Send estimate'),
    catalog: document.body.innerText.includes('Estimate, parts catalog, deposits, payments, and invoice'),
    quality: document.body.innerText.includes('Quality check'),
    release: document.body.innerText.includes('Vehicle release'),
  }));
  if (!job.mileage || !job.coverage || !job.findings || !job.laborGuide || !job.catalog || !job.quality || !job.release) {
    throw new Error(`Job page missing expected controls: ${JSON.stringify(job)}`);
  }

  await page.goto(`${base}/app/appointments/8`, { waitUntil: 'networkidle2', timeout: 60000 });
  const appt = await page.evaluate(() => ({
    openRo: document.body.innerText.includes('Open RO'),
    viewJob: Boolean(document.querySelector('[data-appointment-view-job]')),
    noJob: document.body.innerText.includes('This repair order has no job yet. Open RO to add work.'),
  }));
  if (!appt.openRo || appt.viewJob || !appt.noJob) throw new Error('Appointment 8 no-job state failed');

  await page.setViewport({ width: 390, height: 844 });
  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
  const mobileFindings = await page.evaluate(() => Boolean(document.querySelector('[data-job-finding-count]')));

  console.log(JSON.stringify({ ok: true, job, appointment8: appt, overflow, mobileFindings }, null, 2));
} finally {
  await browser.close();
}
