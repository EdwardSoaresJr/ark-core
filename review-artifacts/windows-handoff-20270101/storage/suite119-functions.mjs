import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-117-staging';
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

async function board() {
  await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=cards', { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.waitForSelector('[data-phone-board]');
  await page.evaluate(() => {
    const all = document.querySelector('[data-job-board-phone-filter="all"]');
    if (all instanceof HTMLAnchorElement) {
      return;
    }
    all?.click();
  });
  await page.waitForSelector('[data-phone-board="all"]');
}

await board();
const waitingMoreText = await page.evaluate(() => {
  const btn = document.querySelector('[data-job-board-phone-more="waiting_approval"]');
  return btn ? { text: btn.textContent.trim(), hidden: btn.hidden } : null;
});
if (waitingMoreText) {
  await page.evaluate(() => {
    const btn = document.querySelector('[data-job-board-phone-more="waiting_approval"]');
    btn?.scrollIntoView({ block: 'center' });
    btn?.click();
  });
  await new Promise((resolve) => setTimeout(resolve, 400));
}
await page.waitForSelector('[data-job-board-kanban-column="waiting_approval"]');
const waitingCards = await page.evaluate(() => [...document.querySelectorAll('[data-job-board-kanban-column="waiting_approval"] [data-job-board-phone-card]')].map((el) => el.innerText.replace(/\s+/g, ' ').trim()));
await page.screenshot({ path: `${outDir}/shop-board-390-waiting-more.png` });

await board();
await Promise.all([
  page.click('[data-job-board-phone-filter="mine"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
const mineUrl = page.url();
const mineText = await page.evaluate(() => document.body.innerText);
await page.screenshot({ path: `${outDir}/shop-board-390-my-jobs.png` });

await board();
await page.evaluate(() => document.querySelector('[data-job-board-phone-filter="work_in_progress"]')?.click());
await new Promise((resolve) => setTimeout(resolve, 300));
const inBayVisible = await page.evaluate(() => [...document.querySelectorAll('[data-job-board-kanban-column]')].filter((el) => getComputedStyle(el).display !== 'none').map((el) => el.getAttribute('data-job-board-kanban-column')));
await page.screenshot({ path: `${outDir}/shop-board-390-in-bay.png` });

await board();
await page.type('#job-board-search', 'F-150');
await Promise.all([
  page.keyboard.press('Enter'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
const searchText = await page.evaluate(() => document.body.innerText);
const searchUrl = page.url();
await page.screenshot({ path: `${outDir}/shop-board-390-search.png` });

await board();
await page.evaluate(() => document.querySelector('[data-job-board-filter-toggle]')?.click());
const techValue = await page.$eval('#job-board-tech option:nth-child(2)', (el) => el.value);
const techName = await page.$eval('#job-board-tech option:nth-child(2)', (el) => el.textContent.trim());
await page.select('#job-board-tech', techValue);
await Promise.all([
  page.click('[data-job-board-filter-apply]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
const filteredUrl = page.url();
const filteredClass = await page.$eval('[data-job-board-filter-toggle]', (el) => el.className);
await page.screenshot({ path: `${outDir}/shop-board-390-filtered.png` });
await page.evaluate(() => document.querySelector('[data-job-board-filter-toggle]')?.click());
const clearHref = await page.$eval('[data-job-board-filter-clear]', (el) => el.href).catch(() => null);
if (clearHref) {
  await Promise.all([
    page.click('[data-job-board-filter-clear]'),
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
  ]);
}
const clearedUrl = page.url();
await page.screenshot({ path: `${outDir}/shop-board-390-cleared.png` });

await board();
const followHref = await page.evaluate(() => {
  const action = [...document.querySelectorAll('.ark-job-board-phone-card__action')].find((el) => /follow up/i.test(el.textContent || ''));
  return action ? { href: action.href, text: action.textContent.trim() } : null;
});
if (followHref) {
  await Promise.all([
    page.evaluate(() => {
      const action = [...document.querySelectorAll('.ark-job-board-phone-card__action')].find((el) => /follow up/i.test(el.textContent || ''));
      action?.click();
    }),
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
  ]);
}
const followUrl = page.url();
const followBody = await page.evaluate(() => document.body.innerText.slice(0, 500));
await page.screenshot({ path: `${outDir}/shop-board-390-follow-up.png` });

await board();
const notify = await page.evaluate(() => {
  const action = [...document.querySelectorAll('.ark-job-board-phone-card__action')].find((el) => /notify customer/i.test(el.textContent || ''));
  return action ? { href: action.href, text: action.textContent.trim() } : null;
});
if (notify) {
  await Promise.all([
    page.evaluate(() => {
      const action = [...document.querySelectorAll('.ark-job-board-phone-card__action')].find((el) => /notify customer/i.test(el.textContent || ''));
      action?.click();
    }),
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
  ]);
}
const notifyUrl = page.url();
const notifyBody = await page.evaluate(() => document.body.innerText.slice(0, 600));
await page.screenshot({ path: `${outDir}/shop-board-390-notify.png` });

const result = {
  waitingMoreText,
  waitingCards,
  mineUrl,
  mineHasAssigned: /Demo Technician|ARK Staging Owner|ARK Staging/.test(mineText),
  inBayVisible,
  searchUrl,
  searchHasF150: /F-150/.test(searchText),
  searchHasCamry: /Camry/.test(searchText),
  techName,
  filteredUrl,
  filteredClass,
  clearHref,
  clearedUrl,
  followHref,
  followUrl,
  followBody,
  notify,
  notifyUrl,
  notifyBody,
};
fs.writeFileSync(`${outDir}/suite-119-functions.json`, JSON.stringify(result, null, 2));
console.log(JSON.stringify(result, null, 2));
await browser.close();
