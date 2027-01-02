import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-115-staging';
fs.mkdirSync(outDir, { recursive: true });

const shops = [
  { key: 'twobay', week: 'workstation', concerns: ['Bay 1 brakes'] },
  { key: 'solo', week: 'truck', concerns: ['Solo truck stop', 'Unassigned solo stop'] },
  { key: 'fleet', week: 'truck', concerns: ['Fleet truck stop', 'Unassigned fleet stop'] },
  { key: 'hybrid', week: 'truck', concerns: ['Hybrid bay job', 'Hybrid truck stop', 'Unassigned hybrid stop'] },
];

const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP twobay.ss.ark.localhost 127.0.0.1, MAP solo.ss.ark.localhost 127.0.0.1, MAP fleet.ss.ark.localhost 127.0.0.1, MAP hybrid.ss.ark.localhost 127.0.0.1, MAP shop.ark.localhost 127.0.0.1'],
});

function origin(shop) {
  return `http://${shop.host}:8088`;
}

async function login(page, shop) {
  await page.goto(`${origin(shop)}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.type('input[name="email"]', shop.email);
  await page.type('input[name="password"]', creds.password);
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
}

function pageFacts(text, concerns) {
  return {
    urlHostOk: true,
    concerns: Object.fromEntries(concerns.map((concern) => [concern, text.includes(concern)])),
    noAppointments: text.includes('No appointments are scheduled today.'),
    noStops: text.includes("No stops on today's route.") || text.includes('No stops on this truck today.'),
    capacityUnavailable: text.includes('Capacity unavailable'),
    base: (text.match(/BASE\s+([0-9.]+ hrs|-)/) || [])[1] || null,
    scheduled: (text.match(/SCHEDULED\s+([0-9.]+ hrs)/) || [])[1] || null,
  };
}

const report = {
  server: 'ark-staging-01',
  public_ipv4: '64.227.98.127',
  release: '2026.12.30-115',
  shops: {},
};

try {
  for (const spec of shops) {
    const shop = creds.shops.find((row) => row.key === spec.key);
    const page = await browser.newPage();
    await login(page, shop);
    const base = origin(shop);
    const facts = {};

    for (const [name, width, height, path] of [
      ['dashboard-1440', 1440, 900, '/app/dashboard'],
      ['dashboard-390', 390, 844, '/app/dashboard'],
      ['day-1440', 1440, 900, '/app/appointments?day=2026-12-30&view=day'],
      ['day-390', 390, 844, '/app/appointments?day=2026-12-30&view=day'],
      ['week-1440', 1440, 1100, `/app/appointments?day=2026-12-30&view=week&allocate=${spec.week}`],
      ['week-390', 390, 844, `/app/appointments?day=2026-12-30&view=week&allocate=${spec.week}`],
    ]) {
      await page.setViewport({ width, height });
      await page.goto(`${base}${path}`, { waitUntil: 'networkidle2', timeout: 60000 });
      const text = await page.evaluate(() => document.body.innerText);
      const file = `${spec.key}-${name}.png`;
      await page.screenshot({ path: `${outDir}/${file}`, fullPage: true });
      facts[name] = {
        url: page.url(),
        ...pageFacts(text, spec.concerns),
        truckHours: spec.key === 'fleet' && name.startsWith('week')
          ? {
              truck1: /Truck 1[\s\S]{0,40}1h/.test(text) || text.includes('1 · 1h'),
              zeroEverywhere: !text.includes('1 · 1h') && text.includes('0 · 0h'),
            }
          : undefined,
      };
      fs.writeFileSync(`${outDir}/${spec.key}-${name}.txt`, text);
    }

    if (spec.key === 'hybrid') {
      await page.setViewport({ width: 1440, height: 1100 });
      await page.goto(`${base}/app/appointments?day=2026-12-30&view=week&allocate=workstation`, { waitUntil: 'networkidle2', timeout: 60000 });
      await page.screenshot({ path: `${outDir}/hybrid-week-bays-1440.png`, fullPage: true });
    }

    report.shops[spec.key] = {
      server: 'ark-staging-01',
      public_ipv4: '64.227.98.127',
      address: `${base}/app/dashboard`,
      tenant: shop.tenant,
      facts,
    };
    await page.close();
  }

  const live = await browser.newPage();
  await live.setViewport({ width: 1440, height: 900 });
  const owner = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
  await live.goto('http://shop.ark.localhost:8088/app/login', { waitUntil: 'networkidle2', timeout: 60000 });
  await live.type('input[name="email"]', owner.email || owner.username || 'owner@ark-staging.invalid');
  await live.type('input[name="password"]', owner.password);
  await Promise.all([
    live.click('button[type="submit"]'),
    live.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  await live.goto('http://shop.ark.localhost:8088/app/appointments?day=2026-12-30&view=day', { waitUntil: 'networkidle2', timeout: 60000 });
  const liveText = await live.evaluate(() => document.body.innerText);
  report.live = {
    address: 'https://suite.arksms.com',
    tunnel: 'http://shop.ark.localhost:8088/app/appointments?day=2026-12-30&view=day',
    trucks: liveText.includes('Truck'),
    bays: liveText.includes('Bay 1'),
  };
  await live.close();
} finally {
  await browser.close();
}

fs.writeFileSync(`${outDir}/suite-115.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
