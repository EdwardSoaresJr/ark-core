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
  const panel = drawer.querySelector('.ark-ro-builder-drawer__panel');
  const table = drawer.querySelector('table');
  const wrap = table?.closest('.table-responsive');
  const cancel = [...drawer.querySelectorAll('button')].find((btn) => btn.textContent.trim() === 'Cancel');
  const cancelRect = cancel?.getBoundingClientRect();
  return {
    panel: { clientHeight: panel.clientHeight, scrollHeight: panel.scrollHeight, scrollTop: panel.scrollTop },
    wrap: wrap ? { height: wrap.getBoundingClientRect().height, overflow: getComputedStyle(wrap).overflow, top: wrap.getBoundingClientRect().top, bottom: wrap.getBoundingClientRect().bottom } : null,
    tableText: table ? table.innerText : null,
    cancel: cancelRect ? { top: cancelRect.top, bottom: cancelRect.bottom } : null,
    drawerText: drawer.innerText.slice(0, 2200),
  };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
