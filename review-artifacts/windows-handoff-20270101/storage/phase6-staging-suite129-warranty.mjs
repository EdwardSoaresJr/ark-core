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

const log = (step, extra = {}) => console.error(JSON.stringify({ step, ...extra }));

try {
  log('login');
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

  log('open-job');
  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const before = await page.evaluate(() => ({
    inherit: Boolean(document.querySelector('[data-job-warranty-inherit]')),
    text: document.querySelector('[data-job-warranty]')?.innerText || '',
  }));
  log('before', before);

  if (!before.inherit) {
    await page.$eval('#job-warranty-months', (el) => { el.value = '12'; });
    await page.$eval('#job-warranty-miles', (el) => { el.value = '12000'; });
    await page.$eval('#job-warranty-description', (el) => { el.value = 'Suite 129 synthetic warranty'; });
    log('save-override');
    await Promise.all([
      page.click('[data-job-warranty-form] button[type="submit"]'),
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
    ]);
  }

  const afterSave = await page.evaluate(() => ({
    url: location.pathname,
    inherit: Boolean(document.querySelector('[data-job-warranty-inherit]')),
    errors: document.querySelector('[data-job-errors]')?.textContent.trim() || null,
    text: document.querySelector('[data-job-warranty]')?.innerText || '',
  }));
  log('after-save', afterSave);
  if (!afterSave.url.endsWith('/jobs/1') || !afterSave.inherit) {
    throw new Error(`Warranty override did not return to the job: ${JSON.stringify(afterSave)}`);
  }

  log('restore-inherit');
  await Promise.all([
    page.click('[data-job-warranty-inherit] button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  const afterInherit = await page.evaluate(() => ({
    url: location.pathname,
    inherit: Boolean(document.querySelector('[data-job-warranty-inherit]')),
    errors: document.querySelector('[data-job-errors]')?.textContent.trim() || null,
    text: document.querySelector('[data-job-warranty]')?.innerText || '',
  }));
  log('after-inherit', afterInherit);
  if (!afterInherit.url.endsWith('/jobs/1') || afterInherit.inherit) {
    throw new Error(`Warranty inheritance was not restored: ${JSON.stringify(afterInherit)}`);
  }

  log('appointment');
  await page.goto(`${base}/app/appointments/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const appointment = await page.evaluate(() => ({
    viewJob: Boolean(document.querySelector('[data-appointment-view-job]')),
    complete: document.body.innerText.includes('Complete visit'),
    status: document.querySelector('[data-appointment-status]')?.textContent.trim() || null,
  }));

  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const visit = await page.evaluate(() => ({
    card: Boolean(document.querySelector('[data-job-visit]')),
    checkIn: Boolean(document.querySelector('[data-job-visit-check-in]')),
    complete: Boolean(document.querySelector('[data-job-visit-complete-form]')),
    location: document.querySelector('[data-job-visit-location]')?.textContent.trim() || null,
  }));

  console.log(JSON.stringify({ ok: true, before, afterSave, afterInherit, appointment, visit }, null, 2));
} finally {
  await browser.close();
}
