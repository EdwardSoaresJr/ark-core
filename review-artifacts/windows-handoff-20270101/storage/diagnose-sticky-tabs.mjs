import { createRequire } from 'node:module';
import path from 'node:path';

const require = createRequire(path.join(process.cwd(), 'package.json'));
const puppeteer = require('puppeteer');
const base = 'http://127.0.0.1:8120';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
try {
  await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.type('input[name="email"]', 'admin@ark.test');
  await page.type('input[name="password"]', 'password');
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  await page.goto(`${base}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });

  const measure = async (label) => page.evaluate((label) => {
    const card = document.querySelector('.ark-ro-workspace-tabs');
    const header = document.querySelector('.ark-ro-workspace-tabs > .card-header');
    const nav = header?.querySelector('.nav-tabs');
    const link = header?.querySelector('.nav-link');
    const box = (el) => {
      if (!el) return null;
      const r = el.getBoundingClientRect();
      const cs = getComputedStyle(el);
      return {
        top: r.top,
        bottom: r.bottom,
        height: r.height,
        display: cs.display,
        overflow: cs.overflow,
        overflowY: cs.overflowY,
        heightCss: cs.height,
        minHeight: cs.minHeight,
        maxHeight: cs.maxHeight,
        padding: cs.padding,
        position: cs.position,
        lineHeight: cs.lineHeight,
        fontSize: cs.fontSize,
      };
    };
    return {
      label,
      scrollY: window.scrollY,
      innerWidth: window.innerWidth,
      card: box(card),
      header: box(header),
      nav: box(nav),
      link: box(link),
      headerHtml: header?.outerHTML.slice(0, 180),
    };
  }, label);

  const before = await measure('before');
  await page.evaluate(() => window.scrollTo(0, 520));
  await new Promise((resolve) => setTimeout(resolve, 300));
  const after = await measure('after');
  console.log(JSON.stringify({ before, after }, null, 2));
} finally {
  await browser.close();
}
