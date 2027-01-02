import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
const label = process.argv[3] || 'before';
fs.mkdirSync(outDir, { recursive: true });

const screens = [
  { id: '09', slug: 'call-routing', url: '/app/shop/communications' },
  { id: '10', slug: 'edit-route', url: '/app/shop/communications' },
  { id: '11', slug: 'add-step', url: '/app/shop/communications' },
  { id: '12', slug: 'conditional-routing', url: '/app/shop/communications' },
  { id: '13', slug: 'ring-groups', url: '/app/shop/communications' },
  { id: '14', slug: 'edit-ring-group', url: '/app/shop/communications' },
  { id: '15', slug: 'test-ring-group', url: '/app/shop/communications' },
  { id: '16', slug: 'queues', url: '/app/shop/communications' },
  { id: '17', slug: 'voicemail', url: '/app/communications' },
  { id: '18', slug: 'devices', url: '/app/shop/communications' },
  { id: '19', slug: 'call-simulator', url: '/app/shop/communications' },
  { id: '20', slug: 'hours-holidays', url: '/app/settings/shop?section=hours' },
  { id: '21', slug: 'auto-attendant', url: '/app/shop/communications' },
  { id: '22', slug: 'audio-library', url: '/app/shop/communications' },
  { id: '23', slug: 'live-calls', url: '/app/shop/communications' },
  { id: '24', slug: 'parking-pickup', url: '/app/shop/communications' },
  { id: '25', slug: 'provision-phone', url: '/app/shop/communications' },
  { id: '26', slug: 'recording-policies', url: '/app/shop/communications' },
  { id: '27', slug: 'emergency-calling', url: '/app/shop/communications' },
  { id: '28', slug: 'conference-rooms', url: '/app/shop/communications' },
  { id: '29', slug: 'call-reports', url: '/app/shop/communications' },
  { id: '30', slug: 'spam-controls', url: '/app/shop/communications' },
  { id: '32', slug: 'call-quality', url: '/app/shop/communications' },
  { id: '33', slug: 'bring-your-own-carrier', url: '/app/settings/shop?section=communications' },
];

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

const results = [];
for (const screen of screens) {
  await page.goto(`${base}${screen.url}`, { waitUntil: 'networkidle2', timeout: 60000 });
  const file = path.join(outDir, `${screen.id}-${screen.slug}-desktop-${label}.png`);
  await page.screenshot({ path: file, fullPage: false });
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await new Promise((resolve) => setTimeout(resolve, 200));
  const lowerFile = path.join(outDir, `${screen.id}-${screen.slug}-desktop-${label}-lower.png`);
  await page.screenshot({ path: lowerFile, fullPage: false });
  const text = await page.evaluate(() => document.body.innerText.slice(0, 900));
  results.push({ id: screen.id, slug: screen.slug, url: page.url(), file, lowerFile, text });
}

console.log(JSON.stringify(results, null, 2));
await browser.close();
