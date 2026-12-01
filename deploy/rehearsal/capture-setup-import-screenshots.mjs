#!/usr/bin/env node
/**
 * Loopback PNG evidence for PSA setup import drill (Playwright Chromium).
 */
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const base = process.env.PSA_SETUP_BASE_URL ?? 'http://127.0.0.1:18640';
const screenshotDir = process.env.PSA_SETUP_SCREENSHOT_DIR ?? '.';
const email = process.env.PSA_SETUP_ADMIN_EMAIL ?? 'owner-psa-import@phase4-drill.invalid';
const password = process.env.PSA_SETUP_ADMIN_PASSWORD ?? 'PsaImportDrill1!';

fs.mkdirSync(screenshotDir, { recursive: true });

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });

try {
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle' });
  await page.screenshot({ path: path.join(screenshotDir, '10-login.png'), fullPage: true });

  await page.fill('input[name="email"]', email);
  await page.fill('input[name="password"]', password);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"]'),
  ]);
  await page.screenshot({ path: path.join(screenshotDir, '11-post-login.png'), fullPage: true });

  await page.goto(`${base}/app`, { waitUntil: 'networkidle' });
  await page.screenshot({ path: path.join(screenshotDir, '12-app-home.png'), fullPage: true });

  await page.goto(`${base}/app/repair-orders`, { waitUntil: 'networkidle' });
  await page.screenshot({ path: path.join(screenshotDir, '13-repair-orders.png'), fullPage: true });

  await page.goto(`${base}/app/customers`, { waitUntil: 'networkidle' });
  await page.screenshot({ path: path.join(screenshotDir, '14-customers.png'), fullPage: true });
} finally {
  await browser.close();
}