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
await page.click('[data-ro-builder-pricing]');
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-pricing-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 10000 });
await new Promise((resolve) => setTimeout(resolve, 800));
const info = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-pricing-drawer]');
  const panel = drawer.querySelector('.ark-ro-builder-drawer__panel');
  const cancel = [...drawer.querySelectorAll('button')].find((btn) => btn.textContent.trim() === 'Cancel');
  const saveFee = [...drawer.querySelectorAll('button')].find((btn) => btn.textContent.trim() === 'Save tax and shop fee');
  const table = drawer.querySelector('table');
  return {
    panel: { clientHeight: panel.clientHeight, scrollHeight: panel.scrollHeight, scrollTop: panel.scrollTop },
    tableText: table.innerText,
    cancel: cancel ? cancel.getBoundingClientRect() : null,
    saveFee: saveFee ? saveFee.getBoundingClientRect() : null,
    drawerText: drawer.innerText.slice(0, 1800),
  };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
