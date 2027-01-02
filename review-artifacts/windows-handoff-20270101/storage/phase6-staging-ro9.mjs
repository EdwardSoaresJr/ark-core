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
  await page.goto(`${base}/app/repair-orders/9`, { waitUntil: 'networkidle2', timeout: 60000 });
  const info = await page.evaluate(() => ({
    url: location.href,
    viewJob: document.body.innerText.includes('View job'),
    noJobs: document.body.innerText.includes('No jobs on this repair order'),
    addJob: /Add job|Add concern|Add work/i.test(document.body.innerText),
    snippet: document.body.innerText.split('\n').filter(Boolean).slice(0, 25),
  }));
  console.log(JSON.stringify(info, null, 2));
} finally {
  await browser.close();
}
