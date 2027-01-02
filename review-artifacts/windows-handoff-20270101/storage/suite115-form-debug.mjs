import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const shop = creds.shops.find((row) => row.key === 'twobay');
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP twobay.ss.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 1000 });
await page.goto(`http://${shop.host}:8088/app/login`, { waitUntil: 'networkidle2' });
await page.type('input[name="email"]', shop.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'networkidle2' }),
]);
await page.goto(`http://${shop.host}:8088/app/schedule?customer=1`, { waitUntil: 'networkidle2' });
const info = await page.evaluate(() => ({
  url: location.href,
  title: document.title,
  text: document.body.innerText.slice(0, 1500),
  buttons: [...document.querySelectorAll('button')].map((button) => ({
    text: button.textContent.trim(),
    type: button.type,
    hidden: button.offsetParent === null,
  })),
  hasDate: Boolean(document.querySelector('#appointment-starts-date')),
}));
console.log(JSON.stringify(info, null, 2));
await browser.close();
