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
  const board = await text();
  if (!board.includes('RO #') && !board.includes('No open repair orders')) {
    throw new Error(`Shop Board did not load at ${page.url()}`);
  }

  const roHref = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a[href*="/app/repair-orders/"]')]
      .map((a) => a.getAttribute('href'))
      .find((href) => href && /\/app\/repair-orders\/\d+/.test(href));
    return link || null;
  });
  if (!roHref) {
    throw new Error('No repair order link on Shop Board');
  }

  await page.goto(new URL(roHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const show = await text();
  if (!show.includes('View job')) {
    throw new Error('Repair order page missing View job');
  }

  const jobHref = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a[href*="/jobs/"]')]
      .map((a) => a.getAttribute('href'))
      .find((href) => href && href.includes('/jobs/'));
    return link || null;
  });
  if (!jobHref) {
    throw new Error('View job link missing');
  }

  await page.goto(new URL(jobHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const job = await text();
  for (const label of ['Job details', 'Labor', 'Parts', 'Quality check', 'Vehicle release', 'Return to Shop Board']) {
    if (!job.includes(label)) {
      throw new Error(`Job page missing ${label}`);
    }
  }

  const editHref = await page.evaluate(() => {
    const link = document.querySelector('[data-job-edit]');
    return link ? link.getAttribute('href') : null;
  });
  if (!editHref) {
    throw new Error('Edit job control missing');
  }

  await page.goto(new URL(editHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  const summary = await page.$('#job-summary');
  if (!summary) {
    throw new Error('Job edit form missing');
  }
  const original = await page.$eval('#job-summary', (el) => el.value);
  const marker = `Phase 6 verify ${Date.now()}`;
  await page.$eval('#job-summary', (el) => { el.value = ''; });
  await page.type('#job-summary', marker);
  await Promise.all([
    page.click('[data-job-save]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  const saved = await text();
  if (!saved.includes(marker)) {
    throw new Error('Job save did not persist on the job page');
  }

  await page.reload({ waitUntil: 'networkidle2', timeout: 60000 });
  const reloaded = await text();
  if (!reloaded.includes(marker)) {
    throw new Error('Job save did not survive reload');
  }

  await page.goto(new URL(editHref, base).href, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.$eval('#job-summary', (el) => { el.value = ''; });
  await page.type('#job-summary', original);
  await Promise.all([
    page.click('[data-job-save]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const returned = await text();
  if (!returned.includes('RO #') && !returned.includes('Shop Board')) {
    throw new Error('Return to Shop Board failed');
  }

  console.log(JSON.stringify({
    ok: true,
    host: 'shop.ark.localhost',
    board: true,
    repairOrder: roHref,
    job: jobHref,
    saved: true,
    reloaded: true,
    restored: true,
    returnedToBoard: true,
  }));
} finally {
  await browser.close();
}
