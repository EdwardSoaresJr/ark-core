import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'https://suite.arksms.com';
const outDir = process.argv[2];
const email = process.env.STAGING_OWNER_EMAIL || 'owner@ark-staging.invalid';
const password = process.env.STAGING_OWNER_PASSWORD;
if (!password) {
  throw new Error('STAGING_OWNER_PASSWORD is required');
}
fs.mkdirSync(outDir, { recursive: true });

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', email);
await page.type('input[name=password]', password);
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

async function freeze() {
  await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }' });
}

async function shot(name) {
  await freeze();
  const file = path.join(outDir, `${name}.png`);
  await page.screenshot({ path: file, fullPage: false });
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await new Promise((resolve) => setTimeout(resolve, 250));
  await page.screenshot({ path: path.join(outDir, `${name}-lower.png`), fullPage: false });
  await page.evaluate(() => window.scrollTo(0, 0));
  return {
    name,
    url: page.url(),
    text: await page.evaluate(() => document.body.innerText.slice(0, 2500)),
  };
}

const notes = [];
await page.goto(`${base}/app/intelligence/employees/1`, { waitUntil: 'networkidle2', timeout: 60000 });
notes.push(await shot('35-agent-profile'));

const tabs = [
  { id: '36', slug: 'agent-tools', tab: 'profile' },
  { id: '38', slug: 'human-handoff', tab: 'profile' },
  { id: '46', slug: 'personality', tab: 'personality' },
  { id: '47', slug: 'voice-selection', tab: 'profile' },
  { id: '48', slug: 'intelligence-schedule', tab: 'schedule' },
  { id: '50', slug: 'employee-handoffs', tab: 'profile' },
  { id: '51', slug: 'review-changes', tab: 'publish' },
];
for (const item of tabs) {
  await page.goto(`${base}/app/intelligence/employees/1?tab=${item.tab}`, { waitUntil: 'networkidle2', timeout: 60000 });
  notes.push(await shot(`${item.id}-${item.slug}`));
}

fs.writeFileSync(path.join(outDir, 'tab-notes.json'), JSON.stringify(notes, null, 2));
await browser.close();
console.log(`captured ${notes.length} screens`);
