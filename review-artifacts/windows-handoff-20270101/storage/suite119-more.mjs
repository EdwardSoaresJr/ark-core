import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
page.on('framenavigated', (frame) => {
  if (frame === page.mainFrame()) console.log('navigated', frame.url());
});
await page.setViewport({ width: 390, height: 844 });
await page.goto('http://shop.ark.localhost:8088/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
await page.goto('http://shop.ark.localhost:8088/app?view=cards', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.waitForSelector('[data-phone-board="all"]');
const before = await page.evaluate(() => {
  const btn = document.querySelector('[data-job-board-phone-more="waiting_approval"]');
  const rect = btn?.getBoundingClientRect();
  return {
    url: location.href,
    hidden: btn?.hidden ?? null,
    text: btn?.textContent.trim() ?? null,
    rect,
    display: btn ? getComputedStyle(btn).display : null,
  };
});
console.log('before', JSON.stringify(before));
await page.evaluate(() => {
  document.querySelector('[data-job-board-phone-more="waiting_approval"]')?.scrollIntoView({ block: 'center' });
});
await page.click('[data-job-board-phone-more="waiting_approval"]');
await new Promise((resolve) => setTimeout(resolve, 800));
const after = await page.evaluate(() => ({
  url: location.href,
  hasColumn: Boolean(document.querySelector('[data-job-board-kanban-column="waiting_approval"]')),
  cards: [...document.querySelectorAll('[data-job-board-kanban-column="waiting_approval"] [data-job-board-phone-card]')].map((el) => ({
    text: el.innerText.replace(/\s+/g, ' ').trim(),
    extra: el.closest('[data-job-board-card]')?.classList.contains('is-phone-extra') ?? null,
  })),
}));
console.log('after', JSON.stringify(after, null, 2));
await browser.close();
