#!/usr/bin/env node
import { chromium } from 'playwright';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const LIVE = 'https://lugsnplugs.com';
const LOCAL = 'http://lnpbaseline.ark-demo-local.test';

const PAGES = [
  { id: 'home', path: '/' },
  { id: 'services', path: '/services' },
  { id: 'warranty', path: '/warranty' },
  { id: 'book', path: '/book' },
  { id: 'portal-access', path: '/portal/access' },
];

const VIEWPORTS = [
  { id: 'desktop-1440', width: 1440, height: 900 },
  { id: 'phone-390', width: 390, height: 844 },
];

const APPEARANCES = ['light', 'dark'];

function ensure(p) { fs.mkdirSync(p, { recursive: true }); }

async function settle(page) {
  await page.waitForLoadState('domcontentloaded');
  try { await page.waitForLoadState('networkidle', { timeout: 12000 }); } catch {}
  await page.evaluate(async () => {
    for (const img of document.images) {
      img.loading = 'eager';
      if (img.dataset.src && !img.src) img.src = img.dataset.src;
    }
    window.scrollTo(0, document.body.scrollHeight);
    await new Promise((r) => setTimeout(r, 400));
    window.scrollTo(0, 0);
    if (document.fonts?.ready) await document.fonts.ready;
  });
  await page.waitForTimeout(300);
}

async function setAppearance(page, appearance) {
  await page.evaluate((mode) => {
    const root = document.documentElement;
    if (mode === 'dark') {
      root.classList.add('dark');
      root.dataset.theme = 'dark';
      root.style.colorScheme = 'dark';
      try { localStorage.setItem('theme', 'dark'); localStorage.setItem('color-scheme', 'dark'); localStorage.setItem('ark-appearance', 'dark'); } catch {}
    } else {
      root.classList.remove('dark');
      root.dataset.theme = 'light';
      root.style.colorScheme = 'light';
      try { localStorage.setItem('theme', 'light'); localStorage.setItem('color-scheme', 'light'); localStorage.setItem('ark-appearance', 'light'); } catch {}
    }
    document.dispatchEvent(new CustomEvent('ark:appearance', { detail: { mode } }));
  }, appearance);
  await page.waitForTimeout(200);
}

async function shot(page, outPath) {
  ensure(path.dirname(outPath));
  await page.screenshot({ path: outPath, fullPage: false });
}

async function captureOrigin(browser, origin, bucket) {
  for (const vp of VIEWPORTS) {
    for (const appearance of APPEARANCES) {
      const context = await browser.newContext({
        viewport: { width: vp.width, height: vp.height },
        colorScheme: appearance === 'dark' ? 'dark' : 'light',
      });
      const page = await context.newPage();
      for (const p of PAGES) {
        const url = origin + p.path;
        try {
          await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 });
          await setAppearance(page, appearance);
          await settle(page);
          const file = path.join(__dirname, bucket, `${p.id}-${appearance}-${vp.id}.png`);
          await shot(page, file);
          console.log('ok', bucket, p.id, appearance, vp.id);
          if (p.id === 'home' && appearance === 'light' && vp.id === 'desktop-1440') {
            // footer crop via full-page mid/bottom scroll shot
            await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
            await page.waitForTimeout(250);
            await shot(page, path.join(__dirname, bucket, `footer-${appearance}-${vp.id}.png`));
            await page.evaluate(() => window.scrollTo(0, 0));
          }
          if (p.id === 'home' && appearance === 'light' && vp.id === 'desktop-1440') {
            // nav-focused: top of page already captured as home
          }
        } catch (e) {
          console.error('FAIL', bucket, p.id, appearance, vp.id, e.message);
        }
      }
      await context.close();
    }
  }
}

const browser = await chromium.launch({ headless: true });
try {
  await captureOrigin(browser, LIVE, 'live');
  await captureOrigin(browser, LOCAL, 'local');
} finally {
  await browser.close();
}
console.log('done');
