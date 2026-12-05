#!/usr/bin/env node
/**
 * Capture Service-details appearance evidence on lnpbaseline and measure
 * effective foreground/background contrast for the listed booking controls.
 */
import { chromium } from 'playwright';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const LOCAL = 'http://lnpbaseline.ark-demo-local.test';
const OUT = __dirname;
const ensure = (p) => fs.mkdirSync(p, { recursive: true });

function parseColor(raw) {
  if (!raw) return null;
  const s = String(raw).trim();
  if (s === 'transparent' || s === 'rgba(0, 0, 0, 0)') return null;
  const rgba = s.match(/rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)(?:\s*,\s*([\d.]+))?\s*\)/i);
  if (rgba) {
    const a = rgba[4] === undefined ? 1 : Number(rgba[4]);
    if (a <= 0.01) return null;
    return { r: Number(rgba[1]), g: Number(rgba[2]), b: Number(rgba[3]), a };
  }
  const hex = s.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
  if (hex) {
    let h = hex[1];
    if (h.length === 3) h = h.split('').map((c) => c + c).join('');
    return {
      r: parseInt(h.slice(0, 2), 16),
      g: parseInt(h.slice(2, 4), 16),
      b: parseInt(h.slice(4, 6), 16),
      a: 1,
    };
  }
  return null;
}

function relLuminance({ r, g, b }) {
  const f = (c) => {
    const x = c / 255;
    return x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4;
  };
  return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
}

function contrastRatio(fg, bg) {
  const L1 = relLuminance(fg);
  const L2 = relLuminance(bg);
  const lighter = Math.max(L1, L2);
  const darker = Math.min(L1, L2);
  return (lighter + 0.05) / (darker + 0.05);
}

function blend(fg, bg) {
  const a = fg.a ?? 1;
  if (a >= 0.999) return { r: fg.r, g: fg.g, b: fg.b };
  return {
    r: fg.r * a + bg.r * (1 - a),
    g: fg.g * a + bg.g * (1 - a),
    b: fg.b * a + bg.b * (1 - a),
  };
}

async function settle(page) {
  await page.waitForLoadState('domcontentloaded');
  try { await page.waitForLoadState('networkidle', { timeout: 10000 }); } catch {}
  await page.waitForTimeout(350);
}

async function setSiteAppearance(page, appearance) {
  await page.evaluate((mode) => {
    const root = document.documentElement;
    if (mode === 'dark') {
      root.classList.add('dark');
      root.dataset.theme = 'dark';
      root.style.colorScheme = 'dark';
      try {
        localStorage.setItem('theme', 'dark');
        localStorage.setItem('ark-appearance', 'dark');
      } catch {}
    } else {
      root.classList.remove('dark');
      root.dataset.theme = 'light';
      root.style.colorScheme = 'light';
      try {
        localStorage.setItem('theme', 'light');
        localStorage.setItem('ark-appearance', 'light');
      } catch {}
    }
  }, appearance);
  await page.waitForTimeout(200);
}

async function openPopup(page) {
  const triggers = [
    'header a:has-text("Request Appointment")',
    'a:has-text("Request Appointment")',
    'button:has-text("Request Appointment")',
    '[data-ark-book]',
    '.ark-book-float',
  ];
  for (const sel of triggers) {
    const loc = page.locator(sel).first();
    if (await loc.count()) {
      await loc.click({ timeout: 5000 }).catch(() => {});
      const frame = page.frameLocator('iframe[src*="/book"]').first();
      try {
        await frame.locator('.akb, [data-akb], .akb-step').first().waitFor({ timeout: 8000 });
        return frame;
      } catch {}
    }
  }
  return null;
}

async function gotoDetailsMulti(root, { preferCategories = true } = {}) {
  // root is Page or FrameLocator
  const next = root.locator('.akb-btn--primary, button:has-text("Next"), [data-akb-next]').first();
  // Select 2+ service cards if on services step
  const cards = root.locator('label.akb-card, .akb-card');
  const n = await cards.count();
  let selected = 0;
  for (let i = 0; i < n && selected < 3; i++) {
    const card = cards.nth(i);
    const text = ((await card.innerText().catch(() => '')) || '').toLowerCase();
    if (preferCategories && (text.includes('electrical') || text.includes('battery') || text.includes('starting') || text.includes('oil') || text.includes('inspection') || text.includes('brake') || text.includes('diagnostic'))) {
      await card.click({ timeout: 3000 }).catch(() => {});
      selected++;
      continue;
    }
    if (!preferCategories || selected === 0) {
      await card.click({ timeout: 3000 }).catch(() => {});
      selected++;
    }
  }
  if (selected < 2) {
    for (let i = 0; i < Math.min(n, 3); i++) {
      await cards.nth(i).click({ timeout: 2000 }).catch(() => {});
    }
  }
  await root.page?.()?.waitForTimeout?.(400);
  // click Next until details (basket / questions appear)
  for (let attempt = 0; attempt < 6; attempt++) {
    const hasBasket = await root.locator('.akb-basket, .akb-item__name, .akb-questions').first().count();
    const title = ((await root.locator('.akb-title, .akb-step__title, h2').first().innerText().catch(() => '')) || '').toLowerCase();
    if (hasBasket && (title.includes('detail') || title.includes('service') || (await root.locator('.akb-basket__item').count()) > 0)) {
      if ((await root.locator('.akb-basket__item, .akb-item').count()) > 0) return true;
    }
    if (await next.count()) {
      await next.click({ timeout: 4000 }).catch(() => {});
      await new Promise((r) => setTimeout(r, 500));
    } else break;
  }
  return (await root.locator('.akb-basket__item, .akb-item, .akb-questions').count()) > 0;
}

async function measureIn(pageOrFrame) {
  return pageOrFrame.evaluate(() => {
    function parseColor(raw) {
      if (!raw) return null;
      const s = String(raw).trim();
      if (s === 'transparent' || s === 'rgba(0, 0, 0, 0)') return null;
      const rgba = s.match(/rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)(?:\s*,\s*([\d.]+))?\s*\)/i);
      if (rgba) {
        const a = rgba[4] === undefined ? 1 : Number(rgba[4]);
        if (a <= 0.01) return null;
        return { r: Number(rgba[1]), g: Number(rgba[2]), b: Number(rgba[3]), a };
      }
      return null;
    }
    function relLuminance({ r, g, b }) {
      const f = (c) => {
        const x = c / 255;
        return x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4;
      };
      return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
    }
    function contrastRatio(fg, bg) {
      const L1 = relLuminance(fg);
      const L2 = relLuminance(bg);
      const lighter = Math.max(L1, L2);
      const darker = Math.min(L1, L2);
      return (lighter + 0.05) / (darker + 0.05);
    }
    function blend(fg, bg) {
      const a = fg.a ?? 1;
      if (a >= 0.999) return { r: fg.r, g: fg.g, b: fg.b };
      return {
        r: fg.r * a + bg.r * (1 - a),
        g: fg.g * a + bg.g * (1 - a),
        b: fg.b * a + bg.b * (1 - a),
      };
    }
    function effectiveBg(el) {
      let node = el;
      while (node && node !== document.documentElement) {
        const st = getComputedStyle(node);
        const bg = parseColor(st.backgroundColor);
        if (bg && (bg.a ?? 1) > 0.05) {
          // Walk further if translucent
          if ((bg.a ?? 1) < 0.99) {
            const parent = effectiveBg(node.parentElement);
            if (parent) return blend(bg, parent);
          }
          return bg;
        }
        node = node.parentElement;
      }
      const rootBg = parseColor(getComputedStyle(document.body).backgroundColor)
        || parseColor(getComputedStyle(document.documentElement).backgroundColor)
        || { r: 255, g: 255, b: 255, a: 1 };
      return rootBg;
    }
    function sample(el, label) {
      if (!el) return { label, found: false };
      const st = getComputedStyle(el);
      let fg = parseColor(st.color);
      // placeholders
      if (el.matches?.('input, textarea') && (el.placeholder || '').length) {
        // Try pseudo — browsers may not expose; fall back to color with muted note
        const ph = st.getPropertyValue('color');
        fg = parseColor(ph);
      }
      const bg = effectiveBg(el);
      if (!fg || !bg) return { label, found: true, error: 'missing color', color: st.color, background: st.backgroundColor };
      const effectiveFg = blend(fg, bg);
      const ratio = contrastRatio(effectiveFg, bg);
      return {
        label,
        found: true,
        text: (el.innerText || el.getAttribute('placeholder') || el.value || '').trim().slice(0, 80),
        color: st.color,
        background: `rgb(${Math.round(bg.r)}, ${Math.round(bg.g)}, ${Math.round(bg.b)})`,
        ratio: Math.round(ratio * 100) / 100,
        pass_aa_normal: ratio >= 4.5,
        fontSize: st.fontSize,
        fontWeight: st.fontWeight,
      };
    }

    const pick = (sel) => document.querySelector(sel);
    const picks = [
      sample(pick('.akb-basket__label'), 'basket-label-your-visit'),
      sample(pick('.akb-basket__item'), 'basket-chip'),
      sample(pick('.akb-basket__item button'), 'basket-chip-remove'),
      sample(pick('.akb-basket__add'), 'add-a-service'),
      sample(pick('.akb-item__name'), 'service-detail-heading'),
      sample(pick('.akb-item__remove'), 'remove-service'),
      sample(pick('.akb-label'), 'question-label'),
      sample(pick('.akb-label small'), 'optional-field-label'),
      sample(pick('.akb-chip:not(:has(input:checked))'), 'option-unselected'),
      sample(pick('.akb-chip:has(input:checked)'), 'option-selected'),
      sample(pick('.akb-progress, .akb-subtitle'), 'progress-indicator'),
      sample(pick('.akb-btn--ghost, [data-akb-back]'), 'back-action'),
      sample(pick('.akb-btn--primary, [data-akb-next]'), 'next-action'),
      sample(pick('.akb-title'), 'step-title'),
      sample(pick('.akb-input, .akb-textarea'), 'input-field'),
    ];

    // Placeholder: create a synthetic measurement from ::placeholder if possible
    const input = pick('.akb-input, .akb-textarea');
    if (input) {
      const st = getComputedStyle(input, '::placeholder');
      const fg = parseColor(st.color);
      const bg = (() => {
        const b = parseColor(getComputedStyle(input).backgroundColor);
        if (b && (b.a ?? 1) > 0.05) return b;
        return effectiveBg(input);
      })();
      if (fg && bg) {
        const ratio = contrastRatio(blend(fg, bg), bg);
        picks.push({
          label: 'input-placeholder',
          found: true,
          text: input.getAttribute('placeholder') || '',
          color: st.color,
          background: `rgb(${Math.round(bg.r)}, ${Math.round(bg.g)}, ${Math.round(bg.b)})`,
          ratio: Math.round(ratio * 100) / 100,
          pass_aa_normal: ratio >= 4.5,
          fontSize: st.fontSize,
        });
      } else {
        picks.push({ label: 'input-placeholder', found: false, note: 'pseudo styles unavailable' });
      }
    }

    // Progress dots (decorative — record presence)
    const dots = [...document.querySelectorAll('.akb-dots span')];
    picks.push({
      label: 'progress-dots-count',
      found: dots.length > 0,
      count: dots.length,
      current: dots.filter((d) => d.classList.contains('is-current')).length,
      done: dots.filter((d) => d.classList.contains('is-done')).length,
    });

    return {
      htmlDark: document.documentElement.classList.contains('dark'),
      tokens: {
        publicText: getComputedStyle(document.documentElement).getPropertyValue('--public-text').trim(),
        publicMuted: getComputedStyle(document.documentElement).getPropertyValue('--public-text-muted').trim(),
        publicSurfaceShop: getComputedStyle(document.documentElement).getPropertyValue('--public-surface-shop').trim(),
        akbInk: getComputedStyle(document.documentElement).getPropertyValue('--akb-ink').trim(),
      },
      samples: picks,
    };
  });
}

async function captureSurface({ name, appearance, viewport, mode }) {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport,
    colorScheme: appearance === 'dark' ? 'dark' : 'light',
    deviceScaleFactor: viewport.width < 500 ? 2 : 1,
  });
  const page = await context.newPage();
  let metrics = null;
  let shotPath = null;

  try {
    if (mode === 'popup') {
      await page.goto(LOCAL + '/', { waitUntil: 'domcontentloaded', timeout: 45000 });
      await setSiteAppearance(page, appearance);
      await settle(page);
      const frame = await openPopup(page);
      if (!frame) throw new Error('popup iframe not found');
      await gotoDetailsMulti(frame);
      await page.waitForTimeout(600);
      // Prefer iframe element screenshot
      const iframeEl = page.locator('iframe[src*="/book"]').first();
      shotPath = path.join(OUT, 'popup', `${name}.png`);
      ensure(path.dirname(shotPath));
      if (await iframeEl.count()) {
        await iframeEl.screenshot({ path: shotPath });
      } else {
        await page.screenshot({ path: shotPath });
      }
      // Measure inside iframe
      const iframeHandle = await page.$('iframe[src*="/book"]');
      const frameObj = await iframeHandle.contentFrame();
      metrics = await measureIn(frameObj);
      // Also capture scrolled mid-content for nav visibility when long
      if (name.includes('details') && appearance === 'dark' && viewport.width >= 1000) {
        await frameObj.evaluate(() => {
          const main = document.querySelector('.akb-main, .akb') || document.scrollingElement;
          if (main) main.scrollTop = Math.min(400, main.scrollHeight);
        }).catch(() => {});
        await page.waitForTimeout(200);
        const scrollPath = path.join(OUT, 'popup', `${name}-scrolled-nav.png`);
        await iframeEl.screenshot({ path: scrollPath });
      }
    } else {
      await page.goto(`${LOCAL}/book`, { waitUntil: 'domcontentloaded', timeout: 45000 });
      await setSiteAppearance(page, appearance);
      await settle(page);
      await gotoDetailsMulti(page);
      await page.waitForTimeout(500);
      shotPath = path.join(OUT, 'fullpage', `${name}.png`);
      ensure(path.dirname(shotPath));
      await page.locator('.akb, .akb-page').first().screenshot({ path: shotPath }).catch(async () => {
        await page.screenshot({ path: shotPath });
      });
      metrics = await measureIn(page);
    }
  } finally {
    await browser.close();
  }

  return { name, appearance, mode, viewport, shotPath, metrics };
}

const jobs = [
  { name: 'desktop-dark-details-multi', appearance: 'dark', mode: 'popup', viewport: { width: 1280, height: 900 } },
  { name: 'desktop-light-details-multi', appearance: 'light', mode: 'popup', viewport: { width: 1280, height: 900 } },
  { name: 'mobile-dark-details-multi', appearance: 'dark', mode: 'popup', viewport: { width: 390, height: 844 } },
  { name: 'mobile-light-details-multi', appearance: 'light', mode: 'popup', viewport: { width: 390, height: 844 } },
  { name: 'desktop-dark-details-multi', appearance: 'dark', mode: 'fullpage', viewport: { width: 1280, height: 900 } },
  { name: 'desktop-light-details-multi', appearance: 'light', mode: 'fullpage', viewport: { width: 1280, height: 900 } },
];

const results = [];
for (const job of jobs) {
  console.log('capture', job.mode, job.name, job.appearance);
  try {
    const r = await captureSurface(job);
    results.push(r);
    const fails = (r.metrics?.samples || []).filter((s) => s.found && s.pass_aa_normal === false);
    console.log('  tokens', JSON.stringify(r.metrics?.tokens));
    console.log('  fails', fails.map((f) => `${f.label}:${f.ratio}`).join(', ') || 'none');
  } catch (e) {
    console.error('  FAIL', e.message);
    results.push({ ...job, error: e.message });
  }
}

const metricsPath = path.join(OUT, 'metrics', 'details-contrast-2026-12-05.json');
ensure(path.dirname(metricsPath));
fs.writeFileSync(metricsPath, JSON.stringify({ captured_at: new Date().toISOString(), results }, null, 2));

// Markdown summary
const lines = [
  '# Service details contrast — post-fix (2026-12-05)',
  '',
  'Measured on `lnpbaseline.ark-demo-local.test` after appearance-token injection.',
  'Threshold: normal text ≥ 4.5:1 (WCAG AA).',
  '',
];
for (const r of results) {
  lines.push(`## ${r.mode} / ${r.name} (${r.appearance})`);
  if (r.error) {
    lines.push(`ERROR: ${r.error}`, '');
    continue;
  }
  lines.push(`Screenshot: \`${path.relative(OUT, r.shotPath)}\``);
  lines.push(`html.dark=${r.metrics?.htmlDark} tokens=${JSON.stringify(r.metrics?.tokens)}`);
  lines.push('');
  lines.push('| Element | Ratio | AA | Sample |');
  lines.push('|--|--|--|--|');
  for (const s of r.metrics?.samples || []) {
    if (s.label === 'progress-dots-count') {
      lines.push(`| ${s.label} | — | — | count=${s.count} current=${s.current} done=${s.done} |`);
      continue;
    }
    if (!s.found) {
      lines.push(`| ${s.label} | — | n/a | not found |`);
      continue;
    }
    const aa = s.pass_aa_normal ? 'pass' : '**FAIL**';
    lines.push(`| ${s.label} | ${s.ratio}:1 | ${aa} | ${(s.text || '').replace(/\|/g, '/').slice(0, 40)} |`);
  }
  lines.push('');
}
const mdPath = path.join(OUT, 'metrics', 'DETAILS_CONTRAST_SUMMARY.md');
fs.writeFileSync(mdPath, lines.join('\n'));
console.log('wrote', metricsPath);
console.log('wrote', mdPath);
