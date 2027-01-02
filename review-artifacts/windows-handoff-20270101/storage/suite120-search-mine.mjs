import fs from 'node:fs';
import puppeteer from 'puppeteer';

const owner = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const outDir = 'C:/Projects/ark-ecosystem/postgresql-sync/ark-stancl/docs/evidence/suite-120';
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844 });
await page.goto('http://shop.ark.localhost:8088/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.type('input[name="email"]', owner.email);
await page.type('input[name="password"]', owner.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);

async function snap(name, url) {
  await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.waitForSelector('[data-phone-board], [data-job-board-list], body');
  const data = await page.evaluate(() => ({
    url: location.href,
    all: document.querySelector('[data-job-board-phone-filter="all"] span')?.textContent?.trim() ?? null,
    mine: document.querySelector('[data-job-board-phone-filter="mine"] span')?.textContent?.trim() ?? null,
    cards: [...document.querySelectorAll('[data-job-board-phone-card]')].map((el) => el.innerText.replace(/\s+/g, ' ').trim()),
    text: document.body.innerText.slice(0, 800),
  }));
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
  return data;
}

const camry = await snap('shop-board-390-search-camry', 'http://shop.ark.localhost:8088/app/shop-board?view=cards&q=Camry');
const toyota = await snap('shop-board-390-search-toyota', 'http://shop.ark.localhost:8088/app/shop-board?view=cards&q=Toyota');
await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=cards&q=Toyota', { waitUntil: 'domcontentloaded', timeout: 60000 });
await Promise.all([
  page.click('[data-job-board-phone-filter="mine"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
const toyotaMine = await page.evaluate(() => ({
  url: location.href,
  all: document.querySelector('[data-job-board-phone-filter="all"] span')?.textContent?.trim() ?? null,
  mine: document.querySelector('[data-job-board-phone-filter="mine"] span')?.textContent?.trim() ?? null,
  cards: [...document.querySelectorAll('[data-job-board-phone-card]')].map((el) => el.innerText.replace(/\s+/g, ' ').trim()),
}));
await page.screenshot({ path: `${outDir}/shop-board-390-search-toyota-mine.png`, fullPage: true });

const zero = await snap('shop-board-390-search-zero', 'http://shop.ark.localhost:8088/app/shop-board?view=cards&q=NO-SUCH-VEHICLE');
const result = { camry, toyota, toyotaMine, zero };
fs.writeFileSync(`${outDir}/suite-120-search-counts.json`, JSON.stringify(result, null, 2));
console.log(JSON.stringify({
  camry: { all: camry.all, mine: camry.mine, cards: camry.cards },
  toyota: { all: toyota.all, mine: toyota.mine, cards: toyota.cards },
  toyotaMine,
  zero: { all: zero.all, mine: zero.mine, cards: zero.cards },
}, null, 2));
await browser.close();
