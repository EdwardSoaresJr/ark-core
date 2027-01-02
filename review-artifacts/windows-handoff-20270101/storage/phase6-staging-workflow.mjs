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

async function login() {
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.type('input[name="email"]', owner.email);
  await page.type('input[name="password"]', owner.password);
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
}

async function body() {
  return page.evaluate(() => document.body.innerText);
}

try {
  await login();
  await page.setViewport({ width: 1440, height: 1100 });
  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const desktop = await body();
  const desktopChecks = {};
  for (const label of [
    'Job details', 'Labor', 'Parts', 'Pricing and discounts', 'Recommendation',
    'Authorization', 'Quality check', 'Vehicle release', 'Closeout',
    'Print estimate', 'Customer preview', 'Inspection', 'Send estimate',
    'Return to Shop Board',
  ]) {
    desktopChecks[label] = desktop.includes(label);
  }

  const inspectionHref = await page.$eval('a[href*="/inspection"]', (el) => el.href).catch(() => null);
  const previewHref = await page.$eval('[data-job-customer-preview]', (el) => el.href).catch(() => null);
  const printHref = await page.$eval('[data-job-print-estimate]', (el) => el.href).catch(() => null);

  let inspectionOk = false;
  if (inspectionHref) {
    await page.goto(inspectionHref, { waitUntil: 'networkidle2', timeout: 60000 });
    inspectionOk = !(await body()).includes('Server Error') && page.url().includes('/inspection');
  }

  let previewOk = false;
  if (previewHref) {
    await page.goto(previewHref, { waitUntil: 'networkidle2', timeout: 60000 });
    const preview = await body();
    previewOk = !preview.includes('Server Error') && (preview.includes('Estimate') || preview.includes('RO') || preview.includes('Preview'));
  }

  let printStatus = null;
  if (printHref) {
    const response = await page.goto(printHref, { waitUntil: 'networkidle2', timeout: 60000 });
    printStatus = response ? response.status() : null;
  }

  await page.setViewport({ width: 390, height: 844 });
  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const mobileBoard = await body();
  await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const mobileRo = await body();
  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const mobileJob = await body();
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);

  await page.goto(`${base}/app/appointments`, { waitUntil: 'networkidle2', timeout: 60000 });
  const appointments = await body();
  const appointmentHref = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a[href*="/app/appointments/"]')]
      .map((a) => a.getAttribute('href'))
      .find((href) => href && /\/app\/appointments\/\d+/.test(href));
    return link || null;
  });
  let visit = { found: false };
  if (appointmentHref) {
    await page.goto(new URL(appointmentHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
    const visitText = await body();
    visit = {
      found: true,
      href: appointmentHref,
      viewJob: visitText.includes('View job'),
      completeVisit: visitText.includes('Complete visit'),
      schedule: visitText.includes('Schedule'),
    };
  }

  console.log(JSON.stringify({
    desktopChecks,
    inspectionOk,
    previewOk,
    printStatus,
    mobile: {
      board: mobileBoard.includes('Shop Board') || mobileBoard.includes('RO #'),
      repairOrder: mobileRo.includes('View job') || mobileRo.includes('RO #'),
      job: ['Job details', 'Labor', 'Parts', 'Quality check', 'Vehicle release', 'Return to Shop Board'].every((label) => mobileJob.includes(label)),
      overflow,
    },
    appointments: appointments.includes('Appointment') || appointments.includes('Schedule'),
    visit,
  }, null, 2));
} finally {
  await browser.close();
}
