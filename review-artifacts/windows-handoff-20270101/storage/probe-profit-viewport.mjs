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
await page.click('[data-ro-builder-profit]');
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-profit-drawer]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 10000 });
await new Promise((resolve) => setTimeout(resolve, 800));
const info = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-profit-drawer]');
  const panel = drawer.querySelector('.ark-ro-builder-drawer__panel');
  const wraps = [...drawer.querySelectorAll('.table-responsive')].map((wrap) => ({
    height: wrap.getBoundingClientRect().height,
    scrollHeight: wrap.scrollHeight,
    clientHeight: wrap.clientHeight,
    overflow: getComputedStyle(wrap).overflow,
    text: wrap.innerText.replace(/\s+/g, ' ').trim(),
  }));
  const done = [...drawer.querySelectorAll('button')].find((btn) => btn.textContent.trim() === 'Done');
  return {
    panel: { clientHeight: panel.clientHeight, scrollHeight: panel.scrollHeight },
    wraps,
    done: done ? { top: done.getBoundingClientRect().top, bottom: done.getBoundingClientRect().bottom } : null,
    drawerText: drawer.innerText.slice(0, 2200),
  };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
