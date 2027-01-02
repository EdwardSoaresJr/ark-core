import fs from 'node:fs';
import puppeteer from 'puppeteer';

const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const outDir = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-115-staging';
fs.mkdirSync(outDir, { recursive: true });

const plans = {
  twobay: { resource: 'bay', resourceName: 'Bay 2', start: '15:00', overlap: '15:00', moved: '16:00', blockStart: '2026-12-31T08:00', blockEnd: '2026-12-31T09:00' },
  solo: { resource: 'truck', resourceName: 'Truck 1', start: '15:00', overlap: '15:00', moved: '16:00', blockStart: '2026-12-31T08:00', blockEnd: '2026-12-31T09:00' },
  fleet: { resource: 'truck', resourceName: 'Truck 4', start: '15:00', overlap: '15:00', moved: '16:00', blockStart: '2026-12-31T08:00', blockEnd: '2026-12-31T09:00' },
  hybrid: { resource: 'truck', resourceName: 'Truck 2', start: '15:00', overlap: '15:00', moved: '16:00', blockStart: '2026-12-31T08:00', blockEnd: '2026-12-31T09:00' },
};

const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP twobay.ss.ark.localhost 127.0.0.1, MAP solo.ss.ark.localhost 127.0.0.1, MAP fleet.ss.ark.localhost 127.0.0.1, MAP hybrid.ss.ark.localhost 127.0.0.1'],
});

async function login(page, shop) {
  const base = `http://${shop.host}:8088`;
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.type('input[name="email"]', shop.email);
  await page.type('input[name="password"]', creds.password);
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  return base;
}

async function fillCreate(page, plan, time) {
  await page.waitForSelector('#appointment-starts-date', { timeout: 30000 });
  await page.$eval('#appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); });
  await page.select('#appointment-starts-time', time);
  await page.select('#appointment-duration', '60');
  if (plan.resource === 'truck') {
    const value = await page.$eval('#schedule-truck', (select, name) => {
      const option = [...select.options].find((row) => row.textContent.trim() === name);
      return option ? option.value : '';
    }, plan.resourceName);
    if (!value) throw new Error(`Truck ${plan.resourceName} missing`);
    await page.select('#schedule-truck', value);
  } else {
    const bayId = await page.evaluate(async (name) => {
      const settings = await fetch('/app/settings/shop?section=service-operations', { credentials: 'same-origin' });
      const html = await settings.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const option = [...doc.querySelectorAll('#block-resource-id option')].find((row) => row.textContent.trim() === name && row.dataset.resourceType === 'bay');
      return option ? option.value : '';
    }, plan.resourceName);
    if (!bayId) throw new Error(`Bay ${plan.resourceName} missing`);
    await page.$eval('form[data-schedule-form]', (form, value) => {
      let input = form.querySelector('input[name="workstation_id"]');
      if (!input) {
        input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'workstation_id';
        form.appendChild(input);
      }
      input.value = value;
    }, bayId);
  }
  await page.$eval('#schedule-concern', (el) => { el.value = 'Suite 115 function check'; });
}

async function assignBay(page, appointmentUrl, bayName) {
  await page.goto(appointmentUrl, { waitUntil: 'networkidle2', timeout: 60000 });
  const id = appointmentUrl.split('/').pop();
  const assigned = await page.evaluate(async (appointmentId, name) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const settings = await fetch('/app/settings/shop?section=service-operations', { credentials: 'same-origin' });
    const html = await settings.text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const option = [...doc.querySelectorAll('#block-resource-id option')].find((row) => row.textContent.trim() === name && row.dataset.resourceType === 'bay');
    if (!option) return { ok: false, reason: 'bay option missing' };
    const body = new URLSearchParams({
      _token: token,
      _method: 'PATCH',
      workstation_id: option.value,
      day: '2026-12-30',
      view: 'day',
    });
    const response = await fetch(`/app/appointments/${appointmentId}/assign`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body,
    });
    return { ok: response.ok || response.redirected, status: response.status, bayId: option.value };
  }, id, bayName);
  return assigned;
}

const report = {
  server: 'ark-staging-01',
  public_ipv4: '64.227.98.127',
  release: '2026.12.30-115',
  shops: {},
};

try {
  for (const shop of creds.shops) {
    const plan = plans[shop.key];
    const page = await browser.newPage();
    await page.setViewport({ width: 1440, height: 1000 });
    const base = await login(page, shop);
    const result = {
      server: 'ark-staging-01',
      public_ipv4: '64.227.98.127',
      address: `${base}/app/schedule?customer=1`,
      tenant: shop.tenant,
    };

    await page.goto(`${base}/app/schedule?customer=1`, { waitUntil: 'networkidle2', timeout: 60000 });
    result.createFormUrl = page.url();
    const formText = await page.evaluate(() => document.body.innerText);
    result.readOnly = /read-only|unpaid|trial has ended/i.test(formText);
    await fillCreate(page, plan, plan.start);
    await Promise.all([
      page.click('form[data-schedule-form] button[type="submit"]'),
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
    ]);
    result.createdUrl = page.url();
    const createdText = await page.evaluate(() => document.body.innerText);
    result.created = /3:00 PM/.test(createdText) && createdText.includes('Suite 115 function check');
    if (plan.resource === 'bay') {
      result.assigned = await assignBay(page, result.createdUrl, plan.resourceName);
    }
    await page.goto(result.createdUrl, { waitUntil: 'networkidle2', timeout: 60000 });
    await page.screenshot({ path: `${outDir}/${shop.key}-created-1440.png`, fullPage: true });

    await page.goto(`${base}/app/schedule?customer=1`, { waitUntil: 'networkidle2', timeout: 60000 });
    await fillCreate(page, plan, plan.overlap);
    await Promise.all([
      page.click('form[data-schedule-form] button[type="submit"]'),
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
    ]);
    const overlapText = await page.evaluate(() => document.body.innerText);
    result.overlapUrl = page.url();
    result.overlap = /already booked|blocked at this time/i.test(overlapText);
    result.overlapMessage = (overlapText.match(/That [^\n]+/) || [])[0] || '';
    await page.screenshot({ path: `${outDir}/${shop.key}-overlap-1440.png`, fullPage: true });

    await page.goto(result.createdUrl, { waitUntil: 'networkidle2', timeout: 60000 });
    const editor = await page.$('[data-appointment-editor] summary');
    if (editor) await editor.click();
    await page.waitForSelector('[data-appointment-editor] #appointment-starts-time', { timeout: 15000 });
    await page.select('[data-appointment-editor] #appointment-starts-time', plan.moved);
    await Promise.all([
      page.click('[data-appointment-editor] button[type="submit"]'),
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
    ]);
    const movedText = await page.evaluate(() => document.body.innerText);
    result.rescheduleUrl = page.url();
    result.rescheduled = /4:00 PM/.test(movedText);
    await page.screenshot({ path: `${outDir}/${shop.key}-rescheduled-1440.png`, fullPage: true });

    const cancelClicked = await page.evaluate(() => {
      const button = [...document.querySelectorAll('button')].find((row) => row.textContent.trim() === 'Canceled');
      if (!button) return false;
      button.click();
      return true;
    });
    if (cancelClicked) {
      await page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 });
    }
    const cancelText = await page.evaluate(() => document.body.innerText);
    result.cancelUrl = page.url();
    result.canceled = /Canceled/.test(cancelText);
    await page.screenshot({ path: `${outDir}/${shop.key}-canceled-1440.png`, fullPage: true });

    await page.goto(`${base}/app/settings/shop?section=service-operations`, { waitUntil: 'networkidle2', timeout: 60000 });
    result.blockedFormUrl = page.url();
    const settingsText = await page.evaluate(() => document.body.innerText);
    result.namedPicker = settingsText.includes('Name') && !settingsText.includes('Resource id');
    await page.select('#block-resource-type', plan.resource);
    const resourceId = await page.$eval('#block-resource-id', (select, name) => {
      const option = [...select.options].find((row) => row.textContent.trim() === name);
      return option ? option.value : '';
    }, plan.resourceName);
    await page.select('#block-resource-id', resourceId);
    await page.$eval('#block-starts', (el, value) => { el.value = value; }, plan.blockStart);
    await page.$eval('#block-ends', (el, value) => { el.value = value; }, plan.blockEnd);
    await page.$eval('#block-reason', (el) => { el.value = 'Suite 115 blocked time'; });
    await Promise.all([
      page.click('form[action*="schedule-blocks"] button[type="submit"]'),
      page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
    ]);
    const blockedText = await page.evaluate(() => document.body.innerText);
    result.blockedUrl = page.url();
    result.blocked = blockedText.includes('Blocked time saved') || blockedText.includes('Suite 115 blocked time');
    result.blockedLine = (blockedText.match(new RegExp(`${plan.resourceName}[^\\n]*`)) || [])[0] || '';
    await page.screenshot({ path: `${outDir}/${shop.key}-blocked-1440.png`, fullPage: true });

    report.shops[shop.key] = result;
    await page.close();
  }
} finally {
  await browser.close();
}

fs.writeFileSync(`${outDir}/functions.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
