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

await page.goto(`${base}/app/phone-system`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.waitForFunction(() => !document.body.innerText.includes('Loading phone settings'), { timeout: 30000 }).catch(() => {});
await new Promise((resolve) => setTimeout(resolve, 1500));
notes.push(await shot('31-ai-receptionist-loaded'));

await page.goto(`${base}/app/intelligence/employees`, { waitUntil: 'networkidle2', timeout: 60000 });
const averyHref = await page.evaluate(() => {
  const links = [...document.querySelectorAll('a')];
  const open = links.find((link) => /\/app\/intelligence\/employees\/\d+/.test(link.getAttribute('href') || '') && /Open/.test(link.textContent || ''));
  return open ? open.href : null;
});
notes.push({ averyHref });
if (averyHref) {
  await page.goto(averyHref, { waitUntil: 'networkidle2', timeout: 60000 });
  notes.push(await shot('35-agent-profile'));
}

await page.goto(`${base}/app/intelligence/approvals`, { waitUntil: 'networkidle2', timeout: 60000 });
const approvalTargets = [
  { id: '40', match: 'appointment_request' },
  { id: '41', match: 'repair_order_draft' },
  { id: '58', match: 'Scout' },
  { id: '59', match: 'Morgan' },
  { id: '60', match: 'Quinn' },
  { id: '61', match: 'Parker' },
];
for (const target of approvalTargets) {
  await page.goto(`${base}/app/intelligence/approvals`, { waitUntil: 'networkidle2', timeout: 60000 });
  const clicked = await page.evaluate((match) => {
    const rows = [...document.querySelectorAll('a, button, [role=button], li, tr, .list-group-item')];
    const row = rows.find((el) => (el.textContent || '').includes(match));
    if (!row) return false;
    row.click();
    return true;
  }, target.match);
  await new Promise((resolve) => setTimeout(resolve, 800));
  notes.push({ clicked, match: target.match, ...(await shot(`${target.id}-approval-detail`)) });
}

await page.goto(`${base}/app/intelligence/performance/roi`, { waitUntil: 'networkidle2', timeout: 60000 });
notes.push(await shot('66-roi-top'));
const reviewHref = await page.evaluate(() => {
  const links = [...document.querySelectorAll('a')];
  const review = links.find((link) => /Review attribution/i.test(link.textContent || ''));
  return review ? review.href : null;
});
notes.push({ reviewHref });
if (reviewHref) {
  await page.goto(reviewHref, { waitUntil: 'networkidle2', timeout: 60000 });
  notes.push(await shot('69-avery-attribution'));
}

await page.goto(`${base}/app/intelligence/performance/roi?employee=Quinn`, { waitUntil: 'networkidle2', timeout: 60000 }).catch(() => {});
await page.goto(`${base}/app/intelligence/performance/roi`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.evaluate(() => {
  const select = document.querySelector('select');
  if (!select) return;
  const option = [...select.options].find((item) => /Quinn/i.test(item.textContent || ''));
  if (option) {
    select.value = option.value;
    select.dispatchEvent(new Event('change', { bubbles: true }));
  }
});
const apply = await page.$('button');
const buttons = await page.$$('button, input[type=submit]');
for (const button of buttons) {
  const label = await page.evaluate((el) => el.textContent || el.value || '', button);
  if (/Apply filters/i.test(label)) {
    await button.click();
    await page.waitForNetworkIdle({ timeout: 15000 }).catch(() => {});
    break;
  }
}
notes.push(await shot('70-quinn-roi'));
const quinnReview = await page.evaluate(() => {
  const links = [...document.querySelectorAll('a')];
  const review = links.find((link) => /Review attribution/i.test(link.textContent || ''));
  return review ? review.href : null;
});
notes.push({ quinnReview });
if (quinnReview) {
  await page.goto(quinnReview, { waitUntil: 'networkidle2', timeout: 60000 });
  notes.push(await shot('72-quinn-attribution'));
}

await page.goto(`${base}/app/communications`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.evaluate(() => {
  const rows = [...document.querySelectorAll('a, button, [role=button], li, div')];
  const row = rows.find((el) => /Riley Chen/.test(el.textContent || '') && (el.textContent || '').length < 400);
  if (row) row.click();
});
await new Promise((resolve) => setTimeout(resolve, 1000));
notes.push(await shot('71-quinn-inbox-riley'));

await page.goto(`${base}/app/communications`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.evaluate(() => {
  const rows = [...document.querySelectorAll('a, button, [role=button], li, div')];
  const row = rows.find((el) => /Maria Sanchez/.test(el.textContent || '') && (el.textContent || '').length < 400);
  if (row) row.click();
});
await new Promise((resolve) => setTimeout(resolve, 1000));
notes.push(await shot('68-inbox-maria'));

fs.writeFileSync(path.join(outDir, 'detail-notes.json'), JSON.stringify(notes, null, 2));
console.log(JSON.stringify(notes.map((row) => ({
  name: row.name,
  url: row.url,
  averyHref: row.averyHref,
  reviewHref: row.reviewHref,
  quinnReview: row.quinnReview,
  clicked: row.clicked,
  match: row.match,
  text: row.text ? row.text.slice(0, 700) : undefined,
})), null, 2));
await browser.close();
