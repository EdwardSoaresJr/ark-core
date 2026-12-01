#!/usr/bin/env node
/**
 * Loopback PNG evidence for PSA setup import drill (Puppeteer; Core devDependency).
 *
 * PSA_SETUP_BASE_URL — loopback base (required)
 * PSA_SETUP_SCREENSHOT_DIR — output directory
 * PSA_SETUP_ADMIN_EMAIL / PSA_SETUP_ADMIN_PASSWORD — post-install app login
 * PSA_SETUP_COOKIE_JAR — optional Netscape cookie jar for /setup wizard shots (pre-install)
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const require = createRequire(path.join(__dirname, '../../package.json'));
const puppeteer = require('puppeteer');

const base = process.env.PSA_SETUP_BASE_URL ?? 'http://127.0.0.1:18640';
const screenshotDir = process.env.PSA_SETUP_SCREENSHOT_DIR ?? '.';
const email = process.env.PSA_SETUP_ADMIN_EMAIL ?? 'owner-psa-import@phase4-drill.invalid';
const password = process.env.PSA_SETUP_ADMIN_PASSWORD ?? 'PsaImportDrill1!';
const cookieJar = process.env.PSA_SETUP_COOKIE_JAR ?? '';

fs.mkdirSync(screenshotDir, { recursive: true });

/**
 * @param {string} jarPath
 * @returns {import('puppeteer').CookieParam[]}
 */
function loadNetscapeCookies(jarPath) {
  if (!jarPath || !fs.existsSync(jarPath)) {
    return [];
  }
  const cookies = [];
  const lines = fs.readFileSync(jarPath, 'utf8').split('\n');
  for (const line of lines) {
    if (!line || line.startsWith('#')) {
      continue;
    }
    const parts = line.split('\t');
    if (parts.length < 7) {
      continue;
    }
    const [domain, , cookiePath, secure, expires, name, value] = parts;
    cookies.push({
      name,
      value,
      domain: domain.startsWith('#HttpOnly_') ? domain.replace('#HttpOnly_', '') : domain,
      path: cookiePath,
      secure: secure === 'TRUE',
      expires: Number(expires) || undefined,
    });
  }
  return cookies;
}

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });

const setupPaths = [
  ['01-setup-welcome.png', '/setup'],
  ['02-setup-choose-import.png', '/setup/choose?mode=import'],
  ['03-setup-database.png', '/setup/database'],
  ['04-setup-import.png', '/setup/import'],
  ['05-setup-review.png', '/setup/review'],
];

try {
  const jarCookies = loadNetscapeCookies(cookieJar);
  if (jarCookies.length > 0) {
    const origin = new URL(base).origin;
    await page.goto(`${origin}/setup`, { waitUntil: 'networkidle2', timeout: 60_000 });
    await page.setCookie(...jarCookies.map((c) => ({ ...c, url: origin })));
    for (const [file, route] of setupPaths) {
      await page.goto(`${base}${route}`, { waitUntil: 'networkidle2', timeout: 60_000 });
      await page.screenshot({ path: path.join(screenshotDir, file), fullPage: true });
    }
  }

  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60_000 });
  await page.screenshot({ path: path.join(screenshotDir, '10-login.png'), fullPage: true });

  const loginEmail = await page.$('input[name="email"]');
  if (loginEmail) {
    await page.type('input[name="email"]', email);
    await page.type('input[name="password"]', password);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60_000 }),
      page.click('button[type="submit"]'),
    ]);
    await page.screenshot({ path: path.join(screenshotDir, '11-post-login.png'), fullPage: true });
  } else {
    await page.screenshot({ path: path.join(screenshotDir, '11-post-login.png'), fullPage: true });
  }

  await page.goto(`${base}/app`, { waitUntil: 'networkidle2', timeout: 60_000 });
  await page.screenshot({ path: path.join(screenshotDir, '12-app-home.png'), fullPage: true });

  await page.goto(`${base}/app/repair-orders`, { waitUntil: 'networkidle2', timeout: 60_000 });
  await page.screenshot({ path: path.join(screenshotDir, '13-repair-orders.png'), fullPage: true });

  await page.goto(`${base}/app/customers`, { waitUntil: 'networkidle2', timeout: 60_000 });
  await page.screenshot({ path: path.join(screenshotDir, '14-customers.png'), fullPage: true });
} finally {
  await browser.close();
}