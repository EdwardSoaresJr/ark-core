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

  const results = [];
  for (const id of [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]) {
    const response = await page.goto(`${base}/app/appointments/${id}`, { waitUntil: 'networkidle2', timeout: 60000 });
    const text = await page.evaluate(() => document.body.innerText);
    results.push({
      id,
      status: response ? response.status() : null,
      url: page.url(),
      viewJob: text.includes('View job'),
      completeVisit: text.includes('Complete visit'),
      repairOrder: /RO #\d+/.test(text),
      snippet: text.split('\n').filter(Boolean).slice(0, 12),
    });
  }
  console.log(JSON.stringify(results, null, 2));
} finally {
  await browser.close();
}
