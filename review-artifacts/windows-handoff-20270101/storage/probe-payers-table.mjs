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
await page.click('[data-ro-builder-manage-payers]');
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-payers-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 10000 });
await new Promise((resolve) => setTimeout(resolve, 800));
const info = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-payers-drawer]');
  const table = drawer.querySelector('table');
  const wrap = table.closest('.table-responsive');
  const rows = [...table.querySelectorAll('tr')].map((row) => {
    const rect = row.getBoundingClientRect();
    return { text: row.innerText.replace(/\s+/g, ' ').trim(), top: rect.top, bottom: rect.bottom, height: rect.height };
  });
  const points = [430, 450, 470].map((y) => {
    const el = document.elementFromPoint(1100, y);
    return { y, tag: el?.tagName, text: (el?.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 80) };
  });
  return {
    wrap: { height: wrap.getBoundingClientRect().height, scrollHeight: wrap.scrollHeight, clientHeight: wrap.clientHeight },
    tableHeight: table.getBoundingClientRect().height,
    rows,
    points,
  };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
