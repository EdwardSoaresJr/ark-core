import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844 });
await page.goto('http://shop.ark.localhost:8088/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
for (const url of [
  'http://shop.ark.localhost:8088/app?view=cards',
  'http://shop.ark.localhost:8088/app/shop-board?view=cards',
  'http://shop.ark.localhost:8088/app/shop-board',
]) {
  await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
  const info = await page.evaluate(() => ({
    url: location.href,
    phoneBoard: document.querySelector('[data-phone-board]')?.getAttribute('data-phone-board') ?? null,
    title: document.title,
    text: document.body.innerText.slice(0, 180),
  }));
  console.log(JSON.stringify({ requested: url, ...info }));
}
await browser.close();
