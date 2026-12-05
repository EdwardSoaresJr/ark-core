/**
 * Phase 1A — capture actual Book APT screens on isolated LNP review tenant.
 * Synthetic PublicDemo only. No production hosts. No real SMS/email.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const ROOT = path.join(__dirname, "screenshots", "journeys");
const HOST = 'http://lnpreview.ark-demo-local.test';
const BOOK = HOST + '/book';
const STAFF_LOGIN = HOST + '/app/login';
const OWNER_EMAIL = 'lnpreview-owner@ark-demo-local.test';
const OWNER_PASSWORD = process.env.BOOK_APT_LNP_STAFF_PASSWORD || 'lnp-phase1a-review-only';

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function shot(page, rel, fullPage = true) {
  const out = path.join(ROOT, rel);
  fs.mkdirSync(path.dirname(out), { recursive: true });
  await page.screenshot({ path: out, fullPage });
  console.log('saved', rel);
}

async function clickButton(page, pattern) {
  const re = pattern instanceof RegExp ? pattern : new RegExp(pattern, 'i');
  const text = await page.evaluate((source) => {
    const rx = new RegExp(source, 'i');
    const buttons = [...document.querySelectorAll('button, a[role="button"], input[type="submit"]')];
    const b = buttons.find((x) => rx.test((x.innerText || x.value || '').trim()) && x.offsetParent !== null && !x.disabled);
    if (!b) return null;
    b.click();
    return (b.innerText || b.value || '').trim();
  }, re.source);
  await sleep(700);
  return text;
}

async function selectService(page, name) {
  const ok = await page.evaluate((serviceName) => {
    const labels = [...document.querySelectorAll('label')];
    const hit = labels.find((el) => el.innerText.includes(serviceName));
    if (!hit) return false;
    const input = hit.querySelector('input[type="checkbox"], input[type="radio"]');
    if (input) input.click();
    else hit.click();
    return true;
  }, name);
  if (!ok) throw new Error('service not found: ' + name);
  await sleep(500);
}

async function chooseOption(page, labelText) {
  const ok = await page.evaluate((text) => {
    const opts = [...document.querySelectorAll('label, button')];
    const hit = opts.find((el) => {
      const t = el.innerText.trim();
      return t === text || t.startsWith(text + '\n') || t.split('\n')[0] === text;
    });
    if (!hit) return false;
    const input = hit.querySelector('input');
    (input || hit).click();
    return true;
  }, labelText);
  await sleep(350);
  return ok;
}

async function setInput(page, selector, value) {
  await page.waitForSelector(selector, { timeout: 8000 });
  await page.focus(selector);
  await page.evaluate((sel) => {
    const el = document.querySelector(sel);
    if (!el) return;
    el.value = '';
    el.dispatchEvent(new Event('input', { bubbles: true }));
  }, selector);
  await page.type(selector, value, { delay: 12 });
}

async function verifyPhone(page, phone, folderPrefix) {
  await page.waitForSelector('#akb-lookup-phone', { visible: true, timeout: 8000 });
  await page.focus('#akb-lookup-phone');
  await page.evaluate(() => {
    const el = document.querySelector('#akb-lookup-phone');
    el.value = '';
    el.dispatchEvent(new Event('input', { bubbles: true }));
  });
  await page.type('#akb-lookup-phone', phone, { delay: 20 });
  await sleep(200);

  let status = '';
  let code = null;
  for (let attempt = 0; attempt < 4 && !code; attempt++) {
    await page.click('[data-akb-send-code]');
    await sleep(1200);
    status = await page.evaluate(() => document.querySelector('[data-akb-verify-status]')?.textContent || '');
    console.log('verify status', status);
    code = (status.match(/\b(\d{6})\b/) || [])[1] || null;
    if (!code && /wait a moment|cooldown|try again/i.test(status)) {
      console.log('cooldown; sleeping 35s');
      await sleep(35000);
    }
  }
  if (folderPrefix) await shot(page, `${folderPrefix}-demo-code.png`);
  if (!code) throw new Error('demo code not visible: ' + status);

  await page.waitForSelector('#akb-code', { visible: true, timeout: 8000 });
  await setInput(page, '#akb-code', code);
  await page.click('[data-akb-check-code]');
  await sleep(1200);
  return code;
}

async function pickDayAndPeriod(page) {
  await page.evaluate(() => {
    const days = [...document.querySelectorAll('button, label, input[type="radio"]')];
    const day = days.find((d) => {
      const t = (d.innerText || d.value || '').replace(/\s+/g, '');
      return /^(Mon|Tue|Wed|Thu|Fri|Sat)/.test(t) && d.offsetParent !== null;
    });
    if (day) day.click();
  });
  await sleep(400);
  const morning = await chooseOption(page, 'Morning');
  if (!morning) await chooseOption(page, 'Flexible');
}

async function runNewCustomer(browser, viewport, folder, phone) {
  const page = await browser.newPage();
  await page.setViewport(viewport);
  await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await sleep(800);
  await shot(page, `${folder}/01-services.png`);

  await selectService(page, 'Warning lights & diagnostics');
  await sleep(400);
  await chooseOption(page, 'Check engine light');
  await shot(page, `${folder}/01b-service-options.png`);
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(600);
  await shot(page, `${folder}/02-verification.png`);

  await verifyPhone(page, phone, `${folder}/02b`);
  await shot(page, `${folder}/03-customer-details.png`);

  await setInput(page, 'input[name="first_name"]', 'Alex');
  await setInput(page, 'input[name="last_name"]', 'Reviewer');
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(700);
  await shot(page, `${folder}/04-vehicle.png`);

  await page.select('#akb-v0-year', '2016').catch(() => {});
  await setInput(page, '#akb-v0-make, input[name="vehicles[0][make]"]', 'Honda');
  await setInput(page, '#akb-v0-model, input[name="vehicles[0][model]"]', 'Civic');
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(700);
  await shot(page, `${folder}/05-concern-details.png`);

  await chooseOption(page, 'Drop off').catch(() => {});
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(700);
  await shot(page, `${folder}/06-schedule-preferences.png`);

  await pickDayAndPeriod(page);
  await shot(page, `${folder}/06b-schedule-preferences-selected.png`);
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(700);
  await shot(page, `${folder}/07-review.png`);

  await clickButton(page, /Send appointment request|Book this appointment/);
  await sleep(2500);
  await shot(page, `${folder}/08-request-confirmation.png`);
  console.log('receipt', page.url());
  await page.close();
}

async function runExistingCustomer(browser, folder) {
  const page = await browser.newPage();
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await selectService(page, 'Maintenance');
  await sleep(400);
  await chooseOption(page, 'Oil change');
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(600);
  await shot(page, `${folder}/01-verification.png`);
  // Seeded synthetic customer phone
  await verifyPhone(page, '7195550142', `${folder}/01b`);
  await shot(page, `${folder}/02-recognition-or-details.png`);
  const body = await page.evaluate(() => document.body.innerText);
  fs.writeFileSync(path.join(ROOT, `${folder}/body-excerpt.txt`), body.slice(0, 4000));
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(700);
  await shot(page, `${folder}/03-vehicle-selection.png`);
  await page.close();
}

async function runMobileAddress(browser, folder) {
  const page = await browser.newPage();
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await selectService(page, 'Mobile battery test or replacement');
  await sleep(400);
  await chooseOption(page, 'Test only');
  await shot(page, `${folder}/01-mobile-service.png`);
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(600);
  await verifyPhone(page, '5550108888', `${folder}/01b`);
  await setInput(page, 'input[name="first_name"]', 'Morgan');
  await setInput(page, 'input[name="last_name"]', 'Mobile');
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(700);
  await page.select('#akb-v0-year', '2016').catch(() => {});
  await setInput(page, '#akb-v0-make, input[name="vehicles[0][make]"]', 'Ford');
  await setInput(page, '#akb-v0-model, input[name="vehicles[0][model]"]', 'F-150');
  await setInput(page, 'input[name="address[line1]"]', '123 Review Lane');
  await setInput(page, 'input[name="address[city]"]', 'Colorado Springs');
  await setInput(page, 'input[name="address[postal_code]"]', '80903');
  await shot(page, `${folder}/02-service-address.png`);
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(700);
  await clickButton(page, /^(Continue|Next)$/).catch(() => {});
  await sleep(700);
  await pickDayAndPeriod(page);
  await clickButton(page, /^(Continue|Next)$/);
  await sleep(700);
  await shot(page, `${folder}/03-review-mobile.png`);
  await clickButton(page, /Send appointment request|Book this appointment/);
  await sleep(2500);
  await shot(page, `${folder}/04-receipt.png`);
  await page.close();
}

async function runDarkAndEmbed(browser) {
  const page = await browser.newPage();
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await page.click('button[aria-label="Switch to dark mode"]').catch(() => {});
  await sleep(500);
  await shot(page, 'desktop/01-services-dark.png');
  await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await page.click('button[aria-label="Switch to dark mode"]').catch(() => {});
  await sleep(400);
  await shot(page, 'mobile/01-services-dark.png');
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(BOOK + '?embed=1', { waitUntil: 'networkidle2', timeout: 90000 });
  await shot(page, 'desktop/embed-mode.png');
  await page.close();
}

async function runShopSide(browser) {
  const page = await browser.newPage();
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(STAFF_LOGIN, { waitUntil: 'networkidle2', timeout: 90000 });
  await shot(page, 'shop-side/00-login.png');
  await setInput(page, 'input[name="email"], input[type="email"]', OWNER_EMAIL);
  await setInput(page, 'input[name="password"], input[type="password"]', OWNER_PASSWORD);
  await clickButton(page, /sign in|log in/);
  await sleep(2500);
  await shot(page, 'shop-side/01-after-login.png');

  const paths = [
    '/app/booking-builder',
    '/app/booking-builder?tab=branding',
    '/app/booking-builder?tab=templates',
    '/app/settings/booking',
    '/app/appointments',
    '/app/schedule',
  ];
  for (const p of paths) {
    const res = await page.goto(HOST + p, { waitUntil: 'networkidle2', timeout: 90000 });
    await sleep(900);
    const slug = p.replace(/\W+/g, '-').replace(/^-|-$/g, '');
    await shot(page, `shop-side/${slug}.png`);
    console.log('shop', p, res?.status());
  }

  // Try open first pending request for conversion / pick-a-time if present
  await page.goto(HOST + '/app/appointments', { waitUntil: 'networkidle2', timeout: 90000 });
  await sleep(800);
  const requestHref = await page.evaluate(() => {
    const a = [...document.querySelectorAll('a')].find((el) => /appointment_request|schedule\?|Pick a time|Review/i.test(el.href + el.innerText));
    return a?.href || null;
  });
  if (requestHref) {
    await page.goto(requestHref, { waitUntil: 'networkidle2', timeout: 90000 });
    await sleep(900);
    await shot(page, 'shop-side/appointment-request-conversion.png');
  }
  await page.close();
}

const browser = await puppeteer.launch({
  executablePath: CHROME,
  headless: 'new',
  args: ['--no-sandbox', '--window-size=1440,900'],
  defaultViewport: null,
});

try {
  await runNewCustomer(browser, { width: 1440, height: 900 }, 'desktop/new-customer', '5550109999');
  await sleep(35000);
  await runNewCustomer(browser, { width: 390, height: 844, isMobile: true, hasTouch: true }, 'mobile/new-customer', '5550107777');
  await sleep(35000);
  await runExistingCustomer(browser, 'desktop/existing-customer');
  await sleep(35000);
  console.log('skip primary LNP mobile card — captured separately');
  await runDarkAndEmbed(browser);
  await runShopSide(browser);
  console.log('CAPTURE_COMPLETE');
} catch (e) {
  console.error('CAPTURE_ERROR', e);
  process.exitCode = 1;
} finally {
  await browser.close();
}
