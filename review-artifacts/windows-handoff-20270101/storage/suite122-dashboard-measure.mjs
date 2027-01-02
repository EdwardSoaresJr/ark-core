import fs from 'node:fs';
import puppeteer from 'puppeteer';

const modes = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const hybrid = modes.shops.find((row) => row.key === 'hybrid');
const outDir = 'C:/Projects/ark-ecosystem/postgresql-sync/ark-stancl/docs/evidence/suite-122';
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({
  headless: true,
  args: [
    '--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1, MAP hybrid.ss.ark.localhost 127.0.0.1',
  ],
});

const page = await browser.newPage();
await page.goto(`http://${hybrid.host}:8088/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.type('input[name="email"]', hybrid.email);
await page.type('input[name="password"]', modes.password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);

function almost(a, b) {
  return Math.abs(a - b) <= 1;
}

async function measure(width, collapsed) {
  await page.setViewport({ width, height: 1100, deviceScaleFactor: 1 });
  await page.goto(`http://${hybrid.host}:8088/app/dashboard`, { waitUntil: 'networkidle0', timeout: 60000 });
  if (collapsed) {
    const toggle = await page.$('[data-bs-toggle="sidebar-folded"]');
    if (!toggle) throw new Error('Sidebar fold control is missing');
    await toggle.click();
    await new Promise((r) => setTimeout(r, 400));
  }
  const result = await page.evaluate(() => {
    const rect = (el) => {
      const r = el.getBoundingClientRect();
      return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, height: r.height };
    };
    const cards = [...document.querySelectorAll('.ark-shop-dashboard__card')].map(rect);
    const attention = document.querySelector('[aria-label="Needs attention"]');
    const schedule = document.querySelector('[aria-label="Service Schedule"]');
    const appointments = document.querySelector('[aria-label="Today\'s appointments"]');
    const grid = document.querySelector('.ark-shop-dashboard__grid');
    return {
      cards,
      attention: attention ? rect(attention) : null,
      schedule: schedule ? rect(schedule) : null,
      appointments: appointments ? rect(appointments) : null,
      grid: grid ? rect(grid) : null,
      phoneCards: getComputedStyle(document.querySelector('.ark-shop-dashboard__grid')).gridTemplateColumns,
    };
  });
  const shot = `${outDir}/hybrid-dashboard-${width}-${collapsed ? 'collapsed' : 'expanded'}.png`;
  await page.screenshot({ path: shot, fullPage: true });
  return { width, collapsed, shot, ...result };
}

const widths = [1366, 1440, 1920];
const reports = [];
for (const width of widths) {
  for (const collapsed of [false, true]) {
    reports.push(await measure(width, collapsed));
  }
}

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
await page.goto(`http://${hybrid.host}:8088/app/dashboard`, { waitUntil: 'networkidle0', timeout: 60000 });
await page.screenshot({ path: `${outDir}/hybrid-dashboard-390.png`, fullPage: true });
const phone = await page.evaluate(() => {
  const cards = [...document.querySelectorAll('.ark-shop-dashboard__card')].map((el) => el.getBoundingClientRect());
  const attention = document.querySelector('[aria-label="Needs attention"]').getBoundingClientRect();
  const schedule = document.querySelector('[aria-label="Service Schedule"]').getBoundingClientRect();
  return {
    cardCount: cards.length,
    firstRowTwoAcross: cards.length >= 2 && Math.abs(cards[0].top - cards[1].top) <= 1 && cards[1].left > cards[0].right - 1,
    stackedMiddle: schedule.top >= attention.bottom - 1,
  };
});

const checks = reports.map((row) => {
  const cards = row.cards;
  const cardWidthsEqual = cards.length === 4 && cards.every((c) => almost(c.width, cards[0].width));
  const attentionAligns = row.attention && cards[1] && almost(row.attention.right, cards[1].right) && almost(row.attention.left, cards[0].left);
  const scheduleAligns = row.schedule && cards[2] && almost(row.schedule.left, cards[2].left) && almost(row.schedule.right, cards[3].right);
  const middleEqual = row.attention && row.schedule && almost(row.attention.width, row.schedule.width);
  const middleTops = row.attention && row.schedule && almost(row.attention.top, row.schedule.top) && almost(row.attention.bottom, row.schedule.bottom);
  const appointmentsFull = row.appointments && row.grid && almost(row.appointments.left, row.grid.left) && almost(row.appointments.right, row.grid.right);
  const gutter = cards.length === 4 ? cards[1].left - cards[0].right : null;
  const middleGutter = row.attention && row.schedule ? row.schedule.left - row.attention.right : null;
  return {
    width: row.width,
    collapsed: row.collapsed,
    cardWidthsEqual,
    attentionAligns,
    scheduleAligns,
    middleEqual,
    middleTops,
    appointmentsFull,
    gutter,
    middleGutter,
    gutterMatch: gutter != null && middleGutter != null && almost(gutter, middleGutter),
    pass: cardWidthsEqual && attentionAligns && scheduleAligns && middleEqual && middleTops && appointmentsFull && gutter != null && middleGutter != null && almost(gutter, middleGutter),
  };
});

const summary = { checks, phone, allPass: checks.every((c) => c.pass) && phone.firstRowTwoAcross && phone.stackedMiddle };
fs.writeFileSync(`${outDir}/measurements.json`, JSON.stringify({ reports, summary }, null, 2));
console.log(JSON.stringify(summary, null, 2));
await browser.close();
if (!summary.allPass) process.exit(1);
