import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
await page.goto('http://shop.ark.localhost:8088/app/login', { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

async function measure(width, height) {
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await page.goto('http://shop.ark.localhost:8088/app?view=cards', { waitUntil: 'networkidle2', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 400));
  return page.evaluate(() => {
    const cards = [...document.querySelectorAll('[data-job-board-kanban-column="work_in_progress"] [data-job-board-card]')]
      .filter((el) => getComputedStyle(el).display !== 'none');
    const boxes = cards.map((el) => {
      const box = el.getBoundingClientRect();
      return { top: Math.round(box.top), bottom: Math.round(box.bottom) };
    });
    const second = boxes[1];
    return {
      viewport: window.innerHeight,
      cards: boxes,
      twoComplete: Boolean(second && second.bottom <= window.innerHeight),
      shortfallPx: second ? Math.max(0, second.bottom - window.innerHeight) : null,
    };
  });
}

const report = {
  '390x844': await measure(390, 844),
  '360x800': await measure(360, 800),
};
console.log(JSON.stringify(report, null, 2));
await browser.close();
