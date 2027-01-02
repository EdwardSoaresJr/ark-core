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
  const table = drawer.querySelector('table');
  const rows = [...table.querySelectorAll('tr')].map((row) => {
    const rect = row.getBoundingClientRect();
    const style = getComputedStyle(row);
    return {
      text: row.innerText.replace(/\s+/g, ' ').trim(),
      display: style.display,
      visibility: style.visibility,
      height: style.height,
      rect: { top: rect.top, bottom: rect.bottom, height: rect.height },
    };
  });
  return {
    panelScroll: { top: panel.scrollTop, height: panel.clientHeight, scrollHeight: panel.scrollHeight },
    table: {
      display: getComputedStyle(table).display,
      height: table.getBoundingClientRect().height,
      html: table.innerText,
    },
    rows,
  };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
