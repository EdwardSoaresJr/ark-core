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

const screens = [
  { id: '31', slug: 'ai-receptionist', url: '/app/phone-system' },
  { id: '34', slug: 'voice-agents', url: '/app/intelligence/employees' },
  { id: '35', slug: 'agent-profile', url: '/app/intelligence/employees' },
  { id: '36', slug: 'agent-tools', url: '/app/intelligence/employees' },
  { id: '37', slug: 'agent-knowledge', url: '/app/intelligence/knowledge' },
  { id: '38', slug: 'human-handoff', url: '/app/intelligence/employees' },
  { id: '39', slug: 'agent-sandbox', url: '/app/intelligence/avery/test' },
  { id: '40', slug: 'appointment-request', url: '/app/intelligence/approvals' },
  { id: '41', slug: 'repair-order-draft', url: '/app/intelligence/approvals' },
  { id: '45', slug: 'add-employee', url: '/app/intelligence/employees/new' },
  { id: '46', slug: 'personality', url: '/app/intelligence/employees' },
  { id: '47', slug: 'voice-selection', url: '/app/intelligence/employees' },
  { id: '48', slug: 'intelligence-schedule', url: '/app/intelligence/employees' },
  { id: '49', slug: 'knowledge-base', url: '/app/intelligence/knowledge' },
  { id: '50', slug: 'employee-handoffs', url: '/app/intelligence/employees' },
  { id: '51', slug: 'review-changes', url: '/app/intelligence/employees' },
  { id: '52', slug: 'live-activity', url: '/app/intelligence/live' },
  { id: '53', slug: 'monitor-conversation', url: '/app/intelligence/live' },
  { id: '54', slug: 'activity-history', url: '/app/intelligence-review' },
  { id: '55', slug: 'training-corrections', url: '/app/intelligence/training' },
  { id: '56', slug: 'performance', url: '/app/intelligence/performance' },
  { id: '57', slug: 'usage', url: '/app/intelligence/settings' },
  { id: '58', slug: 'scout-technician-note', url: '/app/intelligence/approvals' },
  { id: '59', slug: 'morgan-warranty-review', url: '/app/intelligence/approvals' },
  { id: '60', slug: 'quinn-follow-up', url: '/app/intelligence/approvals' },
  { id: '61', slug: 'parker-parts-comparison', url: '/app/intelligence/approvals' },
  { id: '62', slug: 'ai-providers', url: '/app/intelligence/settings' },
  { id: '63', slug: 'edit-preferences', url: '/app/intelligence/settings' },
  { id: '64', slug: 'ark-managed', url: '/app/intelligence/settings' },
  { id: '65', slug: 'bring-your-own-key', url: '/app/intelligence/settings' },
  { id: '66', slug: 'intelligence-roi', url: '/app/intelligence/performance/roi' },
  { id: '67', slug: 'avery-recovered-calls', url: '/app/intelligence/performance/roi' },
  { id: '68', slug: 'avery-inbox', url: '/app/communications' },
  { id: '69', slug: 'avery-attribution', url: '/app/intelligence/performance/roi' },
  { id: '70', slug: 'quinn-recovered-work', url: '/app/intelligence/performance/roi' },
  { id: '71', slug: 'quinn-inbox', url: '/app/communications' },
  { id: '72', slug: 'quinn-attribution', url: '/app/intelligence/performance/roi' },
];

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

const cache = new Map();
const results = [];
for (const screen of screens) {
  if (!cache.has(screen.url)) {
    const response = await page.goto(`${base}${screen.url}`, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.addStyleTag({ content: '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }' });
    const file = path.join(outDir, `${screen.id}-${screen.slug}-desktop.png`);
    await page.screenshot({ path: file, fullPage: false });
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await new Promise((resolve) => setTimeout(resolve, 250));
    const lowerFile = path.join(outDir, `${screen.id}-${screen.slug}-desktop-lower.png`);
    await page.screenshot({ path: lowerFile, fullPage: false });
    const text = await page.evaluate(() => document.body.innerText.slice(0, 2200));
    cache.set(screen.url, {
      status: response ? response.status() : null,
      url: page.url(),
      text,
      sourceFile: file,
      sourceLower: lowerFile,
    });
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
    status: cached.status,
    url: cached.url,
    text: cached.text,
  });
}

fs.writeFileSync(path.join(outDir, 'capture-notes.json'), JSON.stringify(results, null, 2));
console.log(JSON.stringify(results.map((row) => ({
  id: row.id,
  status: row.status,
  url: row.url,
  text: row.text.slice(0, 500),
})), null, 2));
await browser.close();
