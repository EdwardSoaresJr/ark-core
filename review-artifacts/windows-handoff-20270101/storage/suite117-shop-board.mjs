import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-117-staging';
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
const base = 'http://shop.ark.localhost:8088';

await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

async function shot(name, width, height, path, fullPage = false) {
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await page.goto(`${base}${path}`, { waitUntil: 'networkidle2', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 400));
  const text = await page.evaluate(() => document.body.innerText);
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage });
  fs.writeFileSync(`${outDir}/${name}.txt`, text);
  return text;
}

const report = {
  server: 'ark-staging-01',
  release: '2026.12.30-119',
  address: `${base}/app`,
  shots: {},
};

const desktop = await shot('shop-board-1440', 1440, 1100, '/app?view=cards');
report.shots.desktop = {
  checkIn: desktop.includes('Check In'),
  estimates: desktop.includes('Estimates'),
  phoneHeadHidden: !(await page.$eval('[data-job-board-phone-head]', (el) => getComputedStyle(el).display !== 'none').catch(() => false)),
};

const phone390 = await shot('shop-board-390', 390, 844, '/app?view=cards');
const metrics390 = await page.evaluate(() => {
  const cards = [...document.querySelectorAll('[data-job-board-phone-card]')].filter((el) => el.offsetParent !== null);
  const visible = cards.filter((el) => {
    const box = el.getBoundingClientRect();
    return box.top >= 0 && box.bottom <= window.innerHeight;
  });
  const firstTwo = cards.slice(0, 2).map((el) => {
    const box = el.getBoundingClientRect();
    return { top: Math.round(box.top), bottom: Math.round(box.bottom), height: Math.round(box.height) };
  });
  return {
    visibleCompleteCards: visible.length,
    firstTwo,
    viewport: window.innerHeight,
    groups: [...document.querySelectorAll('[data-job-board-kanban-column]')].filter((el) => getComputedStyle(el).display !== 'none').map((el) => el.getAttribute('data-job-board-kanban-column')),
    bay: document.body.innerText.includes('Bay 1'),
    due: /Due /.test(document.body.innerText),
    followUp: document.body.innerText.includes('Follow up'),
    notify: document.body.innerText.includes('Notify customer'),
    viewMore: document.body.innerText.includes('View '),
    createRo: document.body.innerText.includes('Create RO'),
    checkIn: document.body.innerText.includes('Check In'),
    search: Boolean(document.querySelector('input[name="q"]')),
    filters: document.body.innerText.includes('Filters'),
  };
});
report.shots.phone390 = metrics390;
fs.writeFileSync(`${outDir}/shop-board-390.txt`, phone390);

await shot('shop-board-390-full', 390, 844, '/app?view=cards', true);
await shot('shop-board-360', 360, 800, '/app?view=cards');
await shot('shop-board-360-full', 360, 800, '/app?view=cards', true);

await page.setViewport({ width: 390, height: 844 });
await page.goto(`${base}/app?view=cards`, { waitUntil: 'networkidle2', timeout: 60000 });
const more = await page.$('[data-job-board-phone-more]:not([hidden])');
if (more) {
  await more.click();
  await new Promise((resolve) => setTimeout(resolve, 200));
}
await page.screenshot({ path: `${outDir}/shop-board-390-view-more.png` });
report.shots.viewMoreClicked = Boolean(more);

const collapse = await page.$('[data-job-board-phone-collapse="waiting_approval"]');
if (collapse) {
  await collapse.click();
  await new Promise((resolve) => setTimeout(resolve, 200));
}
await page.screenshot({ path: `${outDir}/shop-board-390-collapsed.png` });

await page.click('[data-job-board-filter-toggle]');
await new Promise((resolve) => setTimeout(resolve, 200));
await page.screenshot({ path: `${outDir}/shop-board-390-filters.png` });
report.shots.filtersOpen = await page.$eval('[data-job-board-filter-drawer]', (el) => el.classList.contains('is-open'));

await shot('shop-board-390-list', 390, 844, '/app?view=list');
await shot('shop-board-1440-list', 1440, 1100, '/app?view=list');
await shot('dashboard-1440', 1440, 1100, '/app/dashboard');
await shot('dashboard-390', 390, 844, '/app/dashboard');

await page.setViewport({ width: 390, height: 844 });
await page.goto(`${base}/app?view=cards`, { waitUntil: 'networkidle2', timeout: 60000 });
const cardLink = await page.$('[data-job-board-kanban-column="work_in_progress"] [data-job-board-phone-card] .ark-job-board-phone-card__vehicle');
if (cardLink) {
  await Promise.all([
    cardLink.click(),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
}
report.shots.openedRo = page.url();
await page.screenshot({ path: `${outDir}/shop-board-390-ro.png` });
await page.goBack({ waitUntil: 'networkidle2', timeout: 60000 });
report.shots.backUrl = page.url();
await page.screenshot({ path: `${outDir}/shop-board-390-back.png` });

await page.goto(`${base}/app/intake/create`, { waitUntil: 'networkidle2', timeout: 60000 }).catch(() => null);
report.shots.checkInUrl = page.url();
await page.screenshot({ path: `${outDir}/shop-board-390-checkin.png` });

const draft = await shot('draft-ro-5', 390, 844, '/app/repair-orders/5');
report.shots.draft = {
  url: page.url(),
  draft: /draft/i.test(draft),
};

fs.writeFileSync(`${outDir}/suite-117.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
