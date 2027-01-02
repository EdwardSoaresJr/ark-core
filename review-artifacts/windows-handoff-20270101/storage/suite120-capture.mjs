import fs from 'node:fs';
import puppeteer from 'puppeteer';

const owner = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const modes = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const hybrid = modes.shops.find((row) => row.key === 'hybrid');
const outDir = 'C:/Projects/ark-ecosystem/postgresql-sync/ark-stancl/docs/evidence/suite-120';
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({
  headless: true,
  args: [
    '--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1, MAP hybrid.ss.ark.localhost 127.0.0.1',
  ],
});

async function login(page, host, email, password) {
  await page.goto(`http://${host}:8088/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.type('input[name="email"]', email);
  await page.type('input[name="password"]', password);
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
  ]);
}

function countsFrom(page) {
  return page.evaluate(() => {
    const all = document.querySelector('[data-job-board-phone-filter="all"] span')?.textContent?.trim() ?? null;
    const mine = document.querySelector('[data-job-board-phone-filter="mine"] span')?.textContent?.trim() ?? null;
    const cards = [...document.querySelectorAll('[data-job-board-phone-card]')].map((el) => el.innerText.replace(/\s+/g, ' ').trim());
    const hide = [...document.querySelectorAll('button, a')].some((el) => (el.textContent || '').trim() === 'Hide');
    const collapse = [...document.querySelectorAll('[data-job-board-phone-group-label], [aria-label^="Collapse "], [aria-label^="Expand "]')].map((el) => el.getAttribute('aria-label') || el.textContent.trim());
    const chevrons = document.querySelectorAll('.ark-job-board-phone-group__toggle svg, [aria-label^="Collapse "] svg').length;
    return {
      url: location.href,
      all,
      mine,
      cards,
      hide,
      collapse,
      chevrons,
      phoneBoard: document.querySelector('[data-phone-board]')?.getAttribute('data-phone-board') ?? null,
    };
  });
}

const page = await browser.newPage();
await login(page, 'shop.ark.localhost', owner.email, owner.password);

await page.setViewport({ width: 390, height: 844 });
await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=cards', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.waitForSelector('[data-phone-board]');
const board390 = await countsFrom(page);
await page.screenshot({ path: `${outDir}/shop-board-390.png`, fullPage: true });

await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=cards&q=F-150', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.waitForSelector('[data-phone-board]');
const search390 = await countsFrom(page);
await page.screenshot({ path: `${outDir}/shop-board-390-search-f150.png`, fullPage: true });

await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=list&q=F-150', { waitUntil: 'domcontentloaded', timeout: 60000 });
const searchList = await page.evaluate(() => ({
  url: location.href,
  text: document.body.innerText.slice(0, 1200),
  rows: [...document.querySelectorAll('[data-job-board-list-row], tbody tr')].map((el) => el.innerText.replace(/\s+/g, ' ').trim()).slice(0, 20),
}));
await page.screenshot({ path: `${outDir}/shop-board-390-search-f150-list.png`, fullPage: true });

await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=cards&q=F-150', { waitUntil: 'domcontentloaded', timeout: 60000 });
await Promise.all([
  page.click('[data-job-board-phone-filter="mine"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);
const mineSearch = await countsFrom(page);
await page.screenshot({ path: `${outDir}/shop-board-390-search-f150-mine.png`, fullPage: true });

await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=cards', { waitUntil: 'domcontentloaded', timeout: 60000 });
const cleared = await countsFrom(page);

await page.setViewport({ width: 360, height: 800 });
await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=cards', { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.screenshot({ path: `${outDir}/shop-board-360.png`, fullPage: true });
const board360 = await countsFrom(page);

await page.setViewport({ width: 1440, height: 1100 });
await page.goto('http://shop.ark.localhost:8088/app/shop-board?view=cards', { waitUntil: 'domcontentloaded', timeout: 60000 });
const desktop = await page.evaluate(() => ({
  url: location.href,
  phoneFiltersVisible: (() => {
    const el = document.querySelector('[data-job-board-phone-filters]');
    return el ? getComputedStyle(el).display !== 'none' : false;
  })(),
  kanban: Boolean(document.querySelector('[data-job-board-kanban]')),
  hideDesktop: [...document.querySelectorAll('button, a')].some((el) => (el.textContent || '').trim() === 'Hide'),
}));
await page.screenshot({ path: `${outDir}/shop-board-desktop-1440.png` });

await page.setViewport({ width: 390, height: 844 });
await page.goto('http://shop.ark.localhost:8088/app/intake/new', { waitUntil: 'domcontentloaded', timeout: 60000 });
const checkIn = { url: page.url(), title: await page.title(), text: await page.evaluate(() => document.body.innerText.slice(0, 400)) };
await page.screenshot({ path: `${outDir}/check-in-390.png` });

await page.goto('http://shop.ark.localhost:8088/app/dashboard', { waitUntil: 'domcontentloaded', timeout: 60000 });
const dashboard = await page.evaluate(() => ({
  url: location.href,
  setupHidden: document.getElementById('ark-dashboard-setup')?.hidden ?? null,
  setupPrompt: Boolean(document.getElementById('stancl-setup-prompt')),
  text: document.body.innerText.slice(0, 500),
}));
await page.screenshot({ path: `${outDir}/dashboard-390.png`, fullPage: true });

const hybridPage = await browser.newPage();
await login(hybridPage, hybrid.host, hybrid.email, modes.password);
await hybridPage.setViewport({ width: 1440, height: 1100 });
await hybridPage.goto(`http://${hybrid.host}:8088/app/dashboard`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const hybridBays = await hybridPage.evaluate(() => document.body.innerText);
await hybridPage.screenshot({ path: `${outDir}/hybrid-dashboard-bays-1440.png`, fullPage: true });
await hybridPage.goto(`http://${hybrid.host}:8088/app/dashboard?schedule_view=trucks`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const hybridTrucks = await hybridPage.evaluate(() => ({
  text: document.body.innerText,
  tracks: document.querySelectorAll('.ark-shop-dashboard__track').length,
  assign: [...document.querySelectorAll('button')].some((el) => (el.textContent || '').trim() === 'Assign'),
  typeUnknown: document.body.innerText.includes('Type unknown'),
}));
await hybridPage.screenshot({ path: `${outDir}/hybrid-dashboard-trucks-1440.png`, fullPage: true });

await hybridPage.setViewport({ width: 390, height: 844 });
await hybridPage.goto(`http://${hybrid.host}:8088/app/dashboard?schedule_view=trucks`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await hybridPage.screenshot({ path: `${outDir}/hybrid-dashboard-trucks-390.png` });
const scroll = await hybridPage.evaluate(async () => {
  const last = [...document.querySelectorAll('.ark-shop-dashboard__route-stop, .ark-shop-dashboard__block, [data-schedule-unassigned]')].at(-1);
  last?.scrollIntoView({ block: 'end' });
  await new Promise((resolve) => setTimeout(resolve, 300));
  const bar = document.querySelector('[data-phone-bottom-bar], .ark-phone-bottom-bar, nav.navbar');
  const lastRect = last?.getBoundingClientRect() ?? null;
  const barRect = bar?.getBoundingClientRect() ?? null;
  return {
    lastText: last?.innerText?.slice(0, 200) ?? null,
    lastBottom: lastRect?.bottom ?? null,
    barTop: barRect?.top ?? null,
    reachable: lastRect ? lastRect.bottom <= (window.innerHeight + 2) : false,
    scrollY: window.scrollY,
    innerHeight: window.innerHeight,
  };
});
await hybridPage.screenshot({ path: `${outDir}/hybrid-dashboard-trucks-390-scrolled.png` });

const report = {
  captured_at: new Date().toISOString(),
  release: '2026.12.30-120',
  stancl: '4b1b991628763802c1036e17be3a203f7dfaa767',
  core: 'f9ff49ab162b1c4150fc248308238250a0dca427',
  owner_visual_acceptance: false,
  board390,
  search390,
  searchList,
  mineSearch,
  cleared,
  board360,
  desktop,
  checkIn,
  dashboard,
  hybrid: {
    bayJob: hybridBays.includes('Hybrid bay job') || hybridBays.includes('9:00'),
    truckStop: hybridTrucks.text.includes('Hybrid truck stop') || hybridTrucks.text.includes('Truck 1'),
    unassigned: hybridTrucks.text.includes('Unassigned') || hybridBays.includes('Unassigned'),
    tracks: hybridTrucks.tracks,
    assign: hybridTrucks.assign,
    typeUnknown: hybridTrucks.typeUnknown,
    baysExcerpt: hybridBays.slice(0, 1500),
    trucksExcerpt: hybridTrucks.text.slice(0, 1500),
  },
  scroll,
};
fs.writeFileSync(`${outDir}/suite-120-functions.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify({
  board390: { all: board390.all, mine: board390.mine, hide: board390.hide, chevrons: board390.chevrons, cards: board390.cards.length },
  search390: { all: search390.all, mine: search390.mine, cards: search390.cards },
  mineSearch: { url: mineSearch.url, all: mineSearch.all, mine: mineSearch.mine, cards: mineSearch.cards },
  cleared: { all: cleared.all, mine: cleared.mine },
  desktop,
  checkIn: { url: checkIn.url, title: checkIn.title },
  hybrid: report.hybrid,
  scroll,
}, null, 2));
await browser.close();
