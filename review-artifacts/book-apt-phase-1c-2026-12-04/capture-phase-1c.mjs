/**
 * Phase 1C — capture actual Book APT screens on isolated LNP review tenant.
 * Synthetic PublicDemo only. No production hosts.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const ROOT = path.join(__dirname, 'screenshots');
const HOST = 'http://lnpreview.ark-demo-local.test';
const BOOK = HOST + '/book';

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function shot(page, rel, fullPage = true) {
  const out = path.join(ROOT, rel);
  fs.mkdirSync(path.dirname(out), { recursive: true });
  await page.screenshot({ path: out, fullPage });
  console.log('saved', rel);
}

async function clickContinue(page) {
  await page.evaluate(() => {
    const buttons = [...document.querySelectorAll('button')];
    const b = buttons.find((x) => /^(Continue|Next)$/i.test((x.innerText || '').trim()) && x.offsetParent !== null && !x.disabled);
    b?.click();
  });
  await sleep(800);
}

async function selectService(page, name) {
  await page.evaluate((serviceName) => {
    const labels = [...document.querySelectorAll('label')];
    const hit = labels.find((el) => el.innerText.includes(serviceName));
    const input = hit?.querySelector('input[type="checkbox"], input[type="radio"]');
    (input || hit)?.click();
  }, name);
  await sleep(400);
}

async function verifyDemo(page) {
  await page.waitForSelector('#akb-lookup-phone', { visible: true, timeout: 8000 });
  await page.focus('#akb-lookup-phone');
  await page.evaluate(() => { const el = document.querySelector('#akb-lookup-phone'); el.value = ''; el.dispatchEvent(new Event('input', { bubbles: true })); });
  await page.type('#akb-lookup-phone', '7195550142', { delay: 15 });
  await page.click('[data-akb-send-code]');
  await sleep(1200);
  const status = await page.evaluate(() => document.querySelector('[data-akb-verify-status]')?.textContent || '');
  const code = (status.match(/\b(\d{6})\b/) || [])[1];
  if (!code) throw new Error('demo code missing: ' + status);
  await page.type('#akb-code, [data-akb-code], input[autocomplete="one-time-code"]', code, { delay: 10 }).catch(async () => {
    await page.evaluate((c) => {
      const el = document.querySelector('#akb-code') || document.querySelector('input[inputmode="numeric"]');
      if (el) { el.value = c; el.dispatchEvent(new Event('input', { bubbles: true })); }
    }, code);
  });
  await page.evaluate(() => {
    const b = [...document.querySelectorAll('button')].find((x) => /Confirm|Verify|Check/i.test(x.innerText) && x.offsetParent);
    b?.click();
  });
  await sleep(1000);
}

async function journey(page, folder, dark = false) {
  if (dark) {
    await page.evaluate(() => document.documentElement.classList.add('dark'));
  } else {
    await page.evaluate(() => document.documentElement.classList.remove('dark'));
  }
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 60000 });
  await sleep(600);
  await shot(page, `${folder}/01-services.png`);

  await selectService(page, 'Warning lights');
  await selectService(page, 'Brakes');
  await shot(page, `${folder}/01b-services-selected.png`);
  await clickContinue(page);
  await sleep(500);

  // Select required service-option radios if the options stage is showing.
  for (let guard = 0; guard < 3; guard++) {
    const heading = await page.evaluate(() => document.querySelector('.akb-step__title')?.textContent || '');
    if (/help you with|select/i.test(heading) && !/verify|find your|vehicle|when works|review|tell us/i.test(heading)) {
      // still on services — try continue again
      await clickContinue(page);
      continue;
    }
    const picked = await page.evaluate(() => {
      const radios = [...document.querySelectorAll('.akb-step:not([hidden]) input[type="radio"], [data-akb-step] input[type="radio"], .akb-card-options input[type="radio"], fieldset input[type="radio"]')]
        .filter((el) => el.offsetParent !== null && !el.disabled);
      const byName = new Map();
      for (const r of radios) {
        if (!byName.has(r.name)) byName.set(r.name, r);
      }
      for (const r of byName.values()) r.click();
      return byName.size;
    });
    if (picked > 0) {
      await shot(page, `${folder}/01c-service-options.png`);
      await clickContinue(page);
      await sleep(500);
    } else {
      break;
    }
  }

  await shot(page, `${folder}/02-verification.png`);
  await verifyDemo(page);
  await shot(page, `${folder}/02b-after-verify.png`);

  // details / vehicle / concerns / schedule / review
  for (const [i, name] of [
    ['03-customer-details', null],
    ['04-vehicle', null],
    ['05-concerns', null],
    ['06-schedule-preferences', null],
    ['07-review', null],
  ]) {
    await shot(page, `${folder}/${i}.png`);
    // Fill minimal fields when present
    await page.evaluate(() => {
      const first = document.querySelector('#akb-first, [name="first_name"]');
      if (first && !first.value) { first.value = 'Rosa'; first.dispatchEvent(new Event('input', { bubbles: true })); }
      const last = document.querySelector('#akb-last, [name="last_name"]');
      if (last && !last.value) { last.value = 'Example'; last.dispatchEvent(new Event('input', { bubbles: true })); }
      const year = document.querySelector('[name="vehicles[0][year]"]');
      if (year && !year.value) { year.value = '2016'; year.dispatchEvent(new Event('change', { bubbles: true })); }
      const make = document.querySelector('[name="vehicles[0][make]"]');
      if (make && !make.value) { make.value = 'Honda'; make.dispatchEvent(new Event('input', { bubbles: true })); }
      const model = document.querySelector('[name="vehicles[0][model]"]');
      if (model && !model.value) { model.value = 'Civic'; model.dispatchEvent(new Event('input', { bubbles: true })); }
      const day = document.querySelector('label.akb-day input:not(:disabled)');
      day?.click();
      const period = document.querySelector('label.akb-chip input[value="morning"], input[name="preferred_period"]');
      period?.click();
    });
    await sleep(300);
    if (name === null) {
      // detect schedule step by heading
      const heading = await page.evaluate(() => document.querySelector('.akb-step__title')?.textContent || '');
      if (/when works|prefer|schedule|appointment/i.test(heading)) {
        await shot(page, `${folder}/06-schedule-preferences-filled.png`);
      }
      if (/review/i.test(heading)) {
        await shot(page, `${folder}/07-review.png`);
        break;
      }
    }
    await clickContinue(page);
  }

  // submit if on review
  const onReview = await page.evaluate(() => /review/i.test(document.querySelector('.akb-step__title')?.textContent || ''));
  if (onReview) {
    await page.evaluate(() => {
      const b = [...document.querySelectorAll('button')].find((x) => /Send appointment request|Book this appointment/i.test(x.innerText));
      b?.click();
    });
    await sleep(2000);
    await shot(page, `${folder}/08-receipt.png`);
  }
}

async function contrastSample(page) {
  return page.evaluate(() => {
    const sample = (sel) => {
      const el = document.querySelector(sel);
      if (!el) return null;
      const cs = getComputedStyle(el);
      return { sel, color: cs.color, background: cs.backgroundColor, fontSize: cs.fontSize };
    };
    return {
      title: sample('.akb-intro__title, .akb-step__title'),
      hint: sample('.akb-step__hint, .akb-intro__lede'),
      card: sample('.akb-card'),
      button: sample('.akb-btn--primary'),
    };
  });
}

const browser = await puppeteer.launch({
  executablePath: CHROME,
  headless: true,
  defaultViewport: { width: 1440, height: 900 },
  args: ['--no-sandbox', '--disable-dev-shm-usage'],
});

const log = [];
try {
  const desktop = await browser.newPage();
  await journey(desktop, 'desktop/light');
  log.push({ appearance: 'light', contrast: await contrastSample(desktop) });

  await journey(desktop, 'desktop/dark', true);
  log.push({ appearance: 'dark', contrast: await contrastSample(desktop) });

  const mobile = await browser.newPage();
  await mobile.setViewport({ width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
  await journey(mobile, 'mobile/light');

  await mobile.goto(BOOK + '?embed=1', { waitUntil: 'networkidle2' });
  await sleep(500);
  await shot(mobile, 'journeys/embed-mode.png');

  fs.writeFileSync(path.join(ROOT, 'CONTRAST_SAMPLES.json'), JSON.stringify(log, null, 2));
  console.log('done');
} catch (e) {
  console.error(e);
  process.exitCode = 1;
} finally {
  await browser.close();
}
