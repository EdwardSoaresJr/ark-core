/**
 * Local-only Book APT discovery screenshot capture.
 * Synthetic PublicDemo shop only. No production hosts. No real SMS/email.
 */
import fs from 'node:fs';
import path from 'node:path';
import puppeteer from 'puppeteer-core';

const CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const ROOT = path.resolve('screenshots');
const BOOK = 'http://demo.ark-demo-local.test/book';
const CORE_BOOK = 'https://demo-auto.test/book';
const STAFF_LOGIN = 'http://demo.ark-demo-local.test/app/login';
const OWNER_EMAIL = 'demo-owner@ark-demo-local.test';
const OWNER_PASSWORD = process.env.BOOK_APT_DISCOVERY_STAFF_PASSWORD || '';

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
    el.value = '';
    el.dispatchEvent(new Event('input', { bubbles: true }));
  }, selector);
  await page.type(selector, value, { delay: 12 });
}

async function verifyPhone(page, phone, folderPrefix) {
  // Lookup field is #akb-lookup-phone (not contact_phone — that is filled after verify)
  await page.waitForSelector('#akb-lookup-phone', { visible: true, timeout: 8000 });
  await page.focus('#akb-lookup-phone');
  await page.evaluate(() => {
    const el = document.querySelector('#akb-lookup-phone');
    el.value = '';
    el.dispatchEvent(new Event('input', { bubbles: true }));
  });
  await page.type('#akb-lookup-phone', phone, { delay: 20 });
  await sleep(200);

  // PublicDemo: code is shown on demand via /book/verify, never sent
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
  console.log('code', code);
  if (!code) throw new Error('demo code not visible: ' + status);

  await page.waitForSelector('#akb-code', { visible: true, timeout: 8000 });
  await setInput(page, '#akb-code', code);
  await page.click('[data-akb-check-code]');
  await sleep(1200);
  return code;
}

async function pickDayAndPeriod(page) {
  await page.evaluate(() => {
    const days = [...document.querySelectorAll('button, label')];
    const day = days.find((d) => {
      const t = d.innerText.replace(/\s+/g, '');
      return /^(Mon|Tue|Wed|Thu|Fri)/.test(t) && d.offsetParent !== null;
    });
    if (day) day.click();
  });
  await sleep(400);
  const morning = await chooseOption(page, 'Morning');
  if (!morning) await chooseOption(page, 'Flexible');
}

async function runNewCustomerShopFlow(browser, viewport, folder) {
  const page = await browser.newPage();
  await page.setViewport(viewport);
  await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await sleep(800);
  await shot(page, `${folder}/01-services.png`);

  await selectService(page, 'Diagnostics');
  await sleep(400);
  await chooseOption(page, 'Check engine light');
  await shot(page, `${folder}/01b-service-options.png`);
  await clickButton(page, /^Next$/);
  await sleep(600);
  await shot(page, `${folder}/02-find-information.png`);

  const phone = folder.includes('mobile/') ? '5550107777' : '5550109999';
  await verifyPhone(page, phone, `${folder}/02b`);
  await shot(page, `${folder}/03-details.png`);

  await setInput(page, 'input[name="first_name"]', 'Alex');
  await setInput(page, 'input[name="last_name"]', 'Synthetic');
  await clickButton(page, /^Next$/);
  await sleep(700);
  await shot(page, `${folder}/04-vehicle.png`);

  await page.select('#akb-v0-year', '2020');
  await setInput(page, '#akb-v0-make, input[name="vehicles[0][make]"]', 'Toyota');
  await setInput(page, '#akb-v0-model, input[name="vehicles[0][model]"]', 'Camry');
  await clickButton(page, /^Next$/);
  await sleep(700);
  await shot(page, `${folder}/05-details-questions.png`);

  await chooseOption(page, 'Drop off');
  await clickButton(page, /^Next$/);
  await sleep(700);
  await shot(page, `${folder}/06-schedule.png`);

  await pickDayAndPeriod(page);
  await shot(page, `${folder}/06b-schedule-selected.png`);
  await clickButton(page, /^Next$/);
  await sleep(700);
  await shot(page, `${folder}/07-review.png`);

  await clickButton(page, /Send appointment request|Book this appointment/);
  await sleep(2500);
  await shot(page, `${folder}/08-receipt.png`);
  const url = page.url();
  console.log('receipt url', url);
  await page.close();
  return url;
}

async function runReturningCustomer(browser, viewport, folder) {
  const page = await browser.newPage();
  await page.setViewport(viewport);
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await selectService(page, 'Oil change');
  await sleep(400);
  await chooseOption(page, 'Full synthetic');
  await clickButton(page, /^Next$/);
  await sleep(600);
  await shot(page, `${folder}/01-find-information.png`);
  await verifyPhone(page, '5550101234', `${folder}/01b`);
  await shot(page, `${folder}/02-welcome-or-details.png`);
  // welcome back text?
  const body = await page.evaluate(() => document.body.innerText);
  fs.writeFileSync(path.join(ROOT, `${folder}/body-excerpt.txt`), body.slice(0, 4000));
  await clickButton(page, /^Next$/);
  await sleep(700);
  await shot(page, `${folder}/03-vehicles.png`);
  await page.close();
}

async function runMobileFlow(browser, viewport, folder) {
  const page = await browser.newPage();
  await page.setViewport(viewport);
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await selectService(page, 'Oil change at your location');
  await sleep(400);
  await chooseOption(page, 'Synthetic');
  await shot(page, `${folder}/01-mobile-service.png`);
  await clickButton(page, /^Next$/);
  await sleep(600);
  await verifyPhone(page, '5550108888', `${folder}/01b`);
  await setInput(page, 'input[name="first_name"]', 'Morgan');
  await setInput(page, 'input[name="last_name"]', 'Mobile');
  await clickButton(page, /^Next$/);
  await sleep(700);
  await page.select('#akb-v0-year', '2016');
  await setInput(page, '#akb-v0-make, input[name="vehicles[0][make]"]', 'Ford');
  await setInput(page, '#akb-v0-model, input[name="vehicles[0][model]"]', 'F-150');
  // Prefer location = customer site if radio present
  await page.evaluate(() => {
    const loc = document.querySelector('input[name="location"][value="customer_site"], input[name="location"][value="mobile"]');
    if (loc) loc.click();
  });
  await sleep(300);
  await setInput(page, 'input[name="address[line1]"]', '123 Demo Lane');
  await setInput(page, 'input[name="address[city]"]', 'Denver');
  await setInput(page, 'input[name="address[postal_code]"]', '80202');
  await shot(page, `${folder}/02-service-address.png`);
  await clickButton(page, /^Next$/);
  await sleep(700);
  await chooseOption(page, 'Drop off').catch(() => {});
  await clickButton(page, /^Next$/);
  await sleep(700);
  await pickDayAndPeriod(page);
  await clickButton(page, /^Next$/);
  await sleep(700);
  await shot(page, `${folder}/03-review-mobile.png`);
  await clickButton(page, /Send appointment request|Book this appointment/);
  await sleep(2500);
  await shot(page, `${folder}/04-receipt.png`);
  await page.close();
}

async function runCoreLeadForm(browser) {
  const page = await browser.newPage();
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(CORE_BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await shot(page, 'core-lead-form/desktop-light.png');
  await page.click('button[aria-label="Switch to dark mode"]').catch(() => {});
  await sleep(400);
  await shot(page, 'core-lead-form/desktop-dark.png');
  await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
  await page.goto(CORE_BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await shot(page, 'core-lead-form/mobile-light.png');
  await page.close();
}

async function runDarkAndEmbed(browser) {
  const page = await browser.newPage();
  await page.setViewport({ width: 1440, height: 900 });
  await page.goto(BOOK, { waitUntil: 'networkidle2', timeout: 90000 });
  await page.click('button[aria-label="Switch to dark mode"]').catch(() => {});
  await sleep(500);
  await shot(page, 'desktop/01-services-dark.png');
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
    '/app/schedule',
    '/app/appointments',
    '/app/settings/booking',
    '/app/booking-builder',
    '/app/leads',
    '/app/check-in',
  ];
  for (const p of paths) {
    const res = await page.goto('http://demo.ark-demo-local.test' + p, { waitUntil: 'networkidle2', timeout: 90000 });
    await sleep(900);
    const slug = p.replace(/\W+/g, '-').replace(/^-|-$/g, '');
    await shot(page, `shop-side/${slug}.png`);
    console.log('shop', p, res?.status());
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
  // Desktop new-customer already captured; continue remaining journeys with unique phones.
  await runNewCustomerShopFlow(browser, { width: 390, height: 844, isMobile: true, hasTouch: true }, 'mobile/new-customer-shop');
  await sleep(35000); // Core verification resend cooldown
  await runReturningCustomer(browser, { width: 1440, height: 900 }, 'desktop/existing-customer');
  await sleep(35000);
  await runMobileFlow(browser, { width: 1440, height: 900 }, 'desktop/mobile-appointment');
  await runCoreLeadForm(browser);
  if (!OWNER_PASSWORD) { console.log('skip shop-side: set BOOK_APT_DISCOVERY_STAFF_PASSWORD'); } else { await runShopSide(browser); }
  console.log('CAPTURE_COMPLETE');
} catch (e) {
  console.error('CAPTURE_ERROR', e);
  process.exitCode = 1;
} finally {
  await browser.close();
}
