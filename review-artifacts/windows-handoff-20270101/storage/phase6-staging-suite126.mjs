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
  for (const label of ['Job details', 'Labor', 'Parts', 'Mileage', 'Quality check', 'Vehicle release', 'Return to Shop Board']) {
    if (!job.includes(label)) throw new Error(`Job page missing ${label}`);
  }
  const coverage = await page.evaluate(() => Boolean(document.querySelector('[data-job-inspection-coverage]')));
  if (!coverage) throw new Error('Inspection coverage missing');

  const originalIn = await page.$eval('#job-mileage-in', (el) => el.value);
  const originalOut = await page.$eval('#job-mileage-out', (el) => el.value);
  const nextOut = String((Number(originalOut || originalIn || '44000') || 44000) + 1);
  await page.$eval('#job-mileage-out', (el, value) => { el.value = value; }, nextOut);
  await Promise.all([
    page.click('[data-job-mileage-form] button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  if (!(await text()).includes('Mileage')) throw new Error('Mileage save left the job page');
  const savedOut = await page.$eval('#job-mileage-out', (el) => el.value);
  if (savedOut !== nextOut) throw new Error('Mileage out did not persist');

  await page.$eval('#job-mileage-in', (el, value) => { el.value = value; }, originalIn);
  await page.$eval('#job-mileage-out', (el, value) => { el.value = value; }, originalOut);
  await Promise.all([
    page.click('[data-job-mileage-form] button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  const restoredOut = await page.$eval('#job-mileage-out', (el) => el.value);
  if (restoredOut !== originalOut) throw new Error('Mileage out was not restored');

  const inspectionHref = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a')]
      .find((a) => (a.getAttribute('href') || '').includes('/inspection') && (a.textContent || '').includes('Open inspection'));
    return link ? link.getAttribute('href') : null;
  });
  if (!inspectionHref) throw new Error('Open inspection link missing');
  await page.goto(new URL(inspectionHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const inspection = await text();
  if (!inspection.includes('Return to job')) throw new Error('Inspection missing Return to job');
  await Promise.all([
    page.click('a[href*="/jobs/"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  if (!page.url().includes('/jobs/')) throw new Error('Return to job did not open the job page');

  await page.goto(`${base}/app/appointments/8`, { waitUntil: 'networkidle2', timeout: 60000 });
  const appt = await page.evaluate(() => ({
    openRo: document.body.innerText.includes('Open RO'),
    viewJob: Boolean(document.querySelector('[data-appointment-view-job]')),
    noJob: document.body.innerText.includes('This repair order has no job yet. Open RO to add work.'),
  }));
  if (!appt.openRo || appt.viewJob || !appt.noJob) throw new Error('Appointment 8 no-job state failed');

  await page.setViewport({ width: 390, height: 844 });
  await page.goto(new URL(jobHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const mobile = await text();
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  if (!(await text()).includes('RO #') && !(await text()).includes('Shop Board')) {
    throw new Error('Return to Shop Board failed');
  }

  console.log(JSON.stringify({
    ok: true,
    repairOrder: roHref,
    job: jobHref,
    mileageSavedAndRestored: true,
    inspectionReturn: true,
    appointment8: appt,
    mobileJob: ['Job details', 'Labor', 'Parts', 'Mileage', 'Return to Shop Board'].every((label) => mobile.includes(label)),
    overflow,
  }, null, 2));
} finally {
  await browser.close();
}
