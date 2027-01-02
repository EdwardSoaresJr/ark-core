import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto('http://127.0.0.1:8120/app/login', { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);
await page.goto('http://127.0.0.1:8120/app/repair-orders/1?view=builder', { waitUntil: 'networkidle2', timeout: 60000 });
await page.waitForSelector('[data-ro-builder-edit-labor]', { timeout: 15000 });
await page.click('[data-ro-builder-edit-labor]');
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-labor-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 10000 });
const result = await page.evaluate(() => {
  const nested = [...document.querySelectorAll('form form')].map((form) => form.getAttribute('data-ro-builder-labor-technician-form') || form.id || form.action);
  const labor = document.querySelector('[data-ro-builder-labor-update]');
  const tech = document.querySelector('[data-ro-builder-labor-technician-form]');
  const save = document.querySelector('[data-ro-builder-labor-drawer] button.btn-primary');
  const entered = document.querySelector('[name=labor_entered_hours]');
  return {
    nested,
    laborAction: labor ? labor.getAttribute('action') : null,
    laborContainsTech: labor && tech ? labor.contains(tech) : null,
    techContainsLabor: tech && labor ? tech.contains(labor) : null,
    saveForm: save ? save.getAttribute('form') : null,
    enteredForm: entered ? entered.getAttribute('form') : null,
    description: labor ? labor.querySelector('[name=description]')?.value : null,
    hours: labor ? labor.querySelector('[name=quantity]')?.value : null,
    rate: labor ? labor.querySelector('[name=unit_price]')?.value : null,
  };
});
console.log(JSON.stringify(result, null, 2));
await browser.close();
