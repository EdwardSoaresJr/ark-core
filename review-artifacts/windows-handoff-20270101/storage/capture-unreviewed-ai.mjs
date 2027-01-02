import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
fs.mkdirSync(outDir, { recursive: true });

const screens = [
  { id: '31', slug: 'ai-receptionist', url: '/app/shop/communications' },
  { id: '34', slug: 'voice-agents', url: '/app/shop/communications' },
  { id: '35', slug: 'agent-profile', url: '/app/shop/communications' },
  { id: '36', slug: 'agent-tools', url: '/app/shop/communications' },
  { id: '37', slug: 'agent-knowledge', url: '/app/shop/communications' },
  { id: '38', slug: 'human-handoff', url: '/app/shop/communications' },
  { id: '39', slug: 'agent-sandbox', url: '/app/shop/communications' },
  { id: '40', slug: 'appointment-request', url: '/app/shop/communications' },
  { id: '41', slug: 'repair-order-draft', url: '/app/shop/communications' },
  { id: '45', slug: 'add-employee', url: '/app/owner/call-intelligence' },
  { id: '46', slug: 'personality', url: '/app/owner/call-intelligence' },
  { id: '47', slug: 'voice-selection', url: '/app/owner/call-intelligence' },
  { id: '48', slug: 'intelligence-schedule', url: '/app/owner/call-intelligence' },
  { id: '49', slug: 'knowledge-base', url: '/app/owner/call-intelligence' },
  { id: '50', slug: 'employee-handoffs', url: '/app/owner/call-intelligence' },
  { id: '51', slug: 'review-changes', url: '/app/owner/call-intelligence' },
  { id: '52', slug: 'live-activity', url: '/app/owner/call-intelligence' },
  { id: '53', slug: 'monitor-conversation', url: '/app/owner/call-intelligence' },
  { id: '54', slug: 'activity-history', url: '/app/owner/call-intelligence' },
  { id: '55', slug: 'training-corrections', url: '/app/owner/call-intelligence' },
  { id: '56', slug: 'performance', url: '/app/owner/call-intelligence' },
  { id: '57', slug: 'usage', url: '/app/owner/call-intelligence' },
  { id: '58', slug: 'scout-technician-note', url: '/app/owner/call-intelligence' },
  { id: '59', slug: 'morgan-warranty-review', url: '/app/owner/call-intelligence' },
  { id: '60', slug: 'quinn-follow-up', url: '/app/owner/call-intelligence' },
  { id: '61', slug: 'parker-parts-comparison', url: '/app/owner/call-intelligence' },
  { id: '62', slug: 'ai-providers', url: '/app/settings/shop' },
  { id: '63', slug: 'edit-preferences', url: '/app/settings/shop' },
  { id: '64', slug: 'ark-managed', url: '/app/settings/shop' },
  { id: '65', slug: 'bring-your-own-key', url: '/app/settings/shop' },
  { id: '66', slug: 'intelligence-roi', url: '/app/owner/call-intelligence' },
  { id: '67', slug: 'avery-recovered-calls', url: '/app/owner/call-intelligence' },
  { id: '68', slug: 'avery-inbox', url: '/app/communications' },
  { id: '69', slug: 'avery-attribution', url: '/app/owner/call-intelligence' },
  { id: '70', slug: 'quinn-recovered-work', url: '/app/owner/call-intelligence' },
  { id: '71', slug: 'quinn-inbox', url: '/app/communications' },
  { id: '72', slug: 'quinn-attribution', url: '/app/owner/call-intelligence' },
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

const cache = new Map();
const results = [];
for (const screen of screens) {
  if (!cache.has(screen.url)) {
    await page.goto(`${base}${screen.url}`, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }' });
    const file = path.join(outDir, `${screen.id}-${screen.slug}-desktop.png`);
    await page.screenshot({ path: file, fullPage: false });
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await new Promise((resolve) => setTimeout(resolve, 200));
    const lowerFile = path.join(outDir, `${screen.id}-${screen.slug}-desktop-lower.png`);
    await page.screenshot({ path: lowerFile, fullPage: false });
    const text = await page.evaluate(() => document.body.innerText.slice(0, 1800));
    cache.set(screen.url, { url: page.url(), text, sourceFile: file, sourceLower: lowerFile });
  } else {
    const cached = cache.get(screen.url);
    fs.copyFileSync(cached.sourceFile, path.join(outDir, `${screen.id}-${screen.slug}-desktop.png`));
    fs.copyFileSync(cached.sourceLower, path.join(outDir, `${screen.id}-${screen.slug}-desktop-lower.png`));
  }
  const cached = cache.get(screen.url);
  results.push({
    id: screen.id,
    slug: screen.slug,
    requested: screen.url,
    url: cached.url,
    text: cached.text,
  });
}

fs.writeFileSync(path.join(outDir, 'capture-notes.json'), JSON.stringify(results, null, 2));
console.log(JSON.stringify(results.map((row) => ({ id: row.id, url: row.url, text: row.text.slice(0, 400) })), null, 2));
await browser.close();
