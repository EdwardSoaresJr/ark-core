import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const shop = creds.shops.find((row) => row.key === 'twobay');
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP twobay.ss.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
await page.goto(`http://${shop.host}:8088/app/login`, { waitUntil: 'networkidle2' });
await page.type('input[name="email"]', shop.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'networkidle2' }),
]);
await page.goto(`http://${shop.host}:8088/app/appointments/3`, { waitUntil: 'networkidle2' });
const clicked = await page.evaluate(() => {
  const button = [...document.querySelectorAll('button')].find((row) => row.textContent.trim() === 'Canceled');
  if (!button) return false;
  button.click();
  return true;
});
if (clicked) await page.waitForNavigation({ waitUntil: 'networkidle2' });
const text = await page.evaluate(() => document.body.innerText);
console.log(JSON.stringify({ url: page.url(), clicked, canceled: text.includes('Canceled') }));
await browser.close();
