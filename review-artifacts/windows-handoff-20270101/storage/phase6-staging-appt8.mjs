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

  await page.goto(`${base}/app/appointments/8`, { waitUntil: 'networkidle2', timeout: 60000 });
  const appt = await page.evaluate(() => ({
    textHasOpenRo: document.body.innerText.includes('Open RO'),
    links: [...document.querySelectorAll('a')].map((a) => ({ href: a.getAttribute('href'), text: a.textContent.trim() })).filter((row) => /repair-order|Open RO|View job|job/i.test(`${row.href} ${row.text}`)),
  }));

  await page.goto(`${base}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const jobVisit = await page.evaluate(() => ({
    visit: Boolean(document.querySelector('[data-job-visit]')),
    completeVisit: document.body.innerText.includes('Complete visit'),
  }));

  await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  const ro = await page.evaluate(() => ({
    viewJob: document.body.innerText.includes('View job'),
    jobs: document.body.innerText.includes('Jobs'),
    catalog: /catalog|PartsTech|parts/i.test(document.body.innerText),
    warranty: /warranty/i.test(document.body.innerText),
  }));

  console.log(JSON.stringify({ appt, jobVisit, ro }, null, 2));
} finally {
  await browser.close();
}
