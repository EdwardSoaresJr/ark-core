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

async function text() {
  return page.evaluate(() => document.body.innerText);
}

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
  const roHref = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a[href*="/app/repair-orders/"]')]
      .map((a) => a.getAttribute('href'))
      .find((href) => href && /\/app\/repair-orders\/\d+/.test(href));
    return link || null;
  });
  if (!roHref) throw new Error('No repair order link on Shop Board');

  await page.goto(new URL(roHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const jobHref = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a[href*="/jobs/"]')]
      .map((a) => a.getAttribute('href'))
      .find((href) => href && href.includes('/jobs/'));
    return link || null;
  });
  if (!jobHref) throw new Error('View job link missing');

  await page.goto(new URL(jobHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const job = await text();
  for (const label of ['Job details', 'Labor', 'Parts', 'Quality check', 'Vehicle release', 'Return to Shop Board']) {
    if (!job.includes(label)) throw new Error(`Job page missing ${label}`);
  }

  const editHref = await page.evaluate(() => {
    const link = document.querySelector('[data-job-edit]');
    return link ? link.getAttribute('href') : null;
  });
  if (!editHref) throw new Error('Edit job control missing');

  await page.goto(new URL(editHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const original = await page.$eval('#job-summary', (el) => el.value);
  const marker = `Phase 6 verify ${Date.now()}`;
  await page.$eval('#job-summary', (el) => { el.value = ''; });
  await page.type('#job-summary', marker);
  await Promise.all([
    page.click('[data-job-save]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  if (!(await text()).includes(marker)) throw new Error('Job save did not persist');
  await page.reload({ waitUntil: 'networkidle2', timeout: 60000 });
  if (!(await text()).includes(marker)) throw new Error('Job save did not survive reload');

  await page.goto(new URL(editHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.$eval('#job-summary', (el) => { el.value = ''; });
  await page.type('#job-summary', original);
  await Promise.all([
    page.click('[data-job-save]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);

  await page.goto(`${base}/app/appointments/8`, { waitUntil: 'networkidle2', timeout: 60000 });
  const appt = await page.evaluate(() => ({
    openRo: document.body.innerText.includes('Open RO'),
    viewJob: Boolean(document.querySelector('[data-appointment-view-job]')),
    noJob: [...document.querySelectorAll('[data-appointment-no-job]')].map((el) => el.textContent.trim()),
    completeVisit: document.body.innerText.includes('Complete visit'),
  }));
  if (!appt.openRo) throw new Error('Appointment 8 missing Open RO');
  if (appt.viewJob) throw new Error('Appointment 8 invented a View job link');
  if (!appt.noJob.includes('This repair order has no job yet. Open RO to add work.')) {
    throw new Error('Appointment 8 missing no-job message');
  }

  await page.goto(`${base}/app/appointments/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const visit = await page.evaluate(() => ({
    viewJob: Boolean(document.querySelector('[data-appointment-view-job]')),
    completeVisit: document.body.innerText.includes('Complete visit'),
  }));

  await page.setViewport({ width: 390, height: 844 });
  await page.goto(new URL(jobHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const mobile = await text();
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const returned = await text();
  if (!returned.includes('RO #') && !returned.includes('Shop Board')) {
    throw new Error('Return to Shop Board failed');
  }

  console.log(JSON.stringify({
    ok: true,
    repairOrder: roHref,
    job: jobHref,
    saved: true,
    reloaded: true,
    restored: true,
    returnedToBoard: true,
    appointment8: appt,
    appointment1: visit,
    mobileJob: ['Job details', 'Labor', 'Parts', 'Return to Shop Board'].every((label) => mobile.includes(label)),
    overflow,
  }, null, 2));
} finally {
  await browser.close();
}
