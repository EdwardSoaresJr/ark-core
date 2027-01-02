import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire(path.join(process.cwd(), 'package.json'));
const puppeteer = require('puppeteer');

const base = 'http://127.0.0.1:8120';
const outDir = process.argv[2];
fs.mkdirSync(outDir, { recursive: true });

const shots = [
  ['73-dashboard-desktop-after.png', '/app/dashboard', 1440, 900],
  ['73-dashboard-desktop-after-lower.png', '/app/dashboard', 1440, 900, true],
  ['74-scoreboard-desktop-after.png', '/app/owner/scoreboard', 1440, 900],
  ['74-scoreboard-desktop-after-lower.png', '/app/owner/scoreboard', 1440, 900, true],
  ['75-shop-board-desktop-after.png', '/app/shop-board', 1440, 900],
  ['75-shop-board-desktop-after-lower.png', '/app/shop-board', 1440, 900, true],
  ['80-attention-desktop-after.png', '/app/work/queues/tasks', 1440, 900],
  ['80-attention-desktop-after-lower.png', '/app/work/queues/tasks', 1440, 900, true],
  ['91-dashboard-phone-after.png', '/app/dashboard', 390, 844],
  ['91-dashboard-phone-after-lower.png', '/app/dashboard', 390, 844, true],
  ['92-shop-board-phone-after.png', '/app/shop-board', 390, 844],
  ['92-shop-board-phone-after-lower.png', '/app/shop-board', 390, 844, true],
];

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();

try {
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.type('input[name="email"]', 'admin@ark.test');
  await page.type('input[name="password"]', 'password');
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);

  const report = [];
  for (const [file, route, width, height, lower] of shots) {
    await page.setViewport({ width, height });
    const response = await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60000 });
    if (lower) {
      await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    }
    await page.screenshot({ path: path.join(outDir, file), fullPage: !lower });
    report.push({
      file,
      route,
      status: response?.status() ?? 0,
      title: await page.title(),
      url: page.url(),
    });
  }

  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(`${base}/app/dashboard`, { waitUntil: 'networkidle2', timeout: 60000 });
  const kpiHref = await page.$eval('[data-dashboard-card="estimate"]', (el) => el.getAttribute('href'));
  await Promise.all([
    page.click('[data-dashboard-card="estimate"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  const kpiUrl = page.url();
  const kpiTitle = await page.title();

  await page.goto(`${base}/app/dashboard`, { waitUntil: 'networkidle2', timeout: 60000 });
  const followHref = await page.$eval('a.btn', (el) => el.getAttribute('href')).catch(() => null);
  const attentionButtons = await page.$$eval('.ark-shop-dashboard a.btn', (els) => els.map((el) => ({
    text: el.textContent.trim(),
    href: el.getAttribute('href'),
  })));

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const notify = await page.$$eval('[data-job-board-notify-customer]', (els) => els.map((el) => ({
    text: el.textContent.trim(),
    href: el.getAttribute('href'),
  })));
  const occupancy = await page.$eval('[data-job-board-summary]', (el) => el.textContent.replace(/\s+/g, ' ').trim());

  await page.goto(`${base}/app/owner/scoreboard`, { waitUntil: 'networkidle2', timeout: 60000 });
  const chartLabel = await page.$eval('.ark-scoreboard-chart', (el) => el.getAttribute('aria-label'));
  const chartHeight = await page.$eval('.ark-scoreboard-chart', (el) => getComputedStyle(el).height);

  await page.goto(`${base}/app/work/queues/tasks`, { waitUntil: 'networkidle2', timeout: 60000 });
  const attentionText = await page.$eval('[data-attention-detail]', (el) => el.textContent.replace(/\s+/g, ' ').trim());
  const attentionUrl = page.url();

  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const notifyHref = await page.$eval('[data-job-board-notify-customer]', (el) => el.getAttribute('href'));
  await Promise.all([
    page.click('[data-job-board-notify-customer]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  const notifyLanding = page.url();
  const notifyTitle = await page.title();

  const checks = {
    kpiHref,
    kpiUrl,
    kpiTitle,
    attentionButtons,
    notify,
    occupancy,
    chartLabel,
    chartHeight,
    attentionHasReviewText: attentionText.includes('Review text'),
    attentionHasDraft: attentionText.includes('Text draft not recorded'),
    attentionHasSnooze: attentionText.includes('Snooze'),
    attentionHasAssign: attentionText.includes('Assign'),
    attentionHasComplete: attentionText.includes('Mark complete'),
    attentionUrl,
    notifyHref,
    notifyLanding,
    notifyTitle,
  };
  fs.writeFileSync(path.join(outDir, 'group1-after.json'), JSON.stringify({ report, checks }, null, 2));
  console.log(JSON.stringify({ report, checks }, null, 2));
} finally {
  await browser.close();
}
