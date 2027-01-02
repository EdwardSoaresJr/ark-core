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
  const links = {};
  for (const label of [
    'Estimate, parts catalog, deposits, payments, and invoice',
    'Warranty and payers',
    'Canned jobs',
    'Remove labor',
    'Remove part',
  ]) {
    links[label] = job.includes(label);
  }

  const marker = `Phase 6 labor ${Date.now()}`;
  await page.$eval('#new-labor-description', (el, value) => { el.value = value; }, marker);
  await Promise.all([
    page.click('[data-job-labor-add] button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  const afterAdd = await text();
  if (!afterAdd.includes(marker)) throw new Error('Labor add did not return to the job page');

  const removeSelector = await page.evaluate((value) => {
    const item = [...document.querySelectorAll('[data-job-labor] .list-group-item')]
      .find((row) => row.innerText.includes(value));
    const button = item ? item.querySelector('[data-job-labor-remove] button[type="submit"]') : null;
    if (!button) return null;
    button.setAttribute('data-phase6-remove', '1');
    return '[data-phase6-remove="1"]';
  }, marker);
  if (!removeSelector) throw new Error('Remove labor control missing after add');

  await Promise.all([
    page.click(removeSelector),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  const afterRemove = await text();
  if (afterRemove.includes(marker)) throw new Error('Labor remove did not clear the added line');
  if (!page.url().includes('/jobs/')) throw new Error('Labor remove left the job page');

  await page.setViewport({ width: 390, height: 844 });
  await page.goto(new URL(jobHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const mobile = await text();
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);

  console.log(JSON.stringify({
    ok: true,
    repairOrder: roHref,
    job: jobHref,
    links,
    laborAddRemove: true,
    mobileJob: ['Job details', 'Labor', 'Parts', 'Canned jobs', 'Return to Shop Board'].every((label) => mobile.includes(label)),
    overflow,
  }, null, 2));
} finally {
  await browser.close();
}
