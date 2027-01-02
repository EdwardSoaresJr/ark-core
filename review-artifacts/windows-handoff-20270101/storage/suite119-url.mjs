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
await page.goto('http://shop.ark.localhost:8088/app?view=cards', { waitUntil: 'domcontentloaded', timeout: 60000 });
const info = await page.evaluate(() => {
  const col = document.querySelector('[data-job-board-kanban-column="waiting_approval"]');
  const buttons = [...(col?.querySelectorAll('button, a') || [])].map((el) => ({
    tag: el.tagName,
    text: (el.textContent || '').trim(),
    href: el.getAttribute('href'),
    attrs: [...el.attributes].map((attr) => `${attr.name}=${attr.value}`),
  }));
  return { url: location.href, buttons };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
