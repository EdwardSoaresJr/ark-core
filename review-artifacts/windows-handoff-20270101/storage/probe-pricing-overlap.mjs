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
  const table = drawer.querySelector('table');
  const wrap = table.closest('.table-responsive');
  const billing = [...drawer.querySelectorAll('label, p, div, form')].find((el) => el.textContent.trim().startsWith('Billing class'));
  const td = table.querySelector('tbody td');
  const tdStyle = getComputedStyle(td);
  const wrapStyle = getComputedStyle(wrap);
  const tableStyle = getComputedStyle(table);
  const tbody = table.querySelector('tbody');
  const points = [470, 500, 530, 555].map((y) => {
    const el = document.elementFromPoint(1100, y);
    return {
      y,
      tag: el?.tagName,
      className: el?.className,
      text: (el?.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 80),
    };
  });
  return {
    wrap: {
      overflow: wrapStyle.overflow,
      height: wrap.getBoundingClientRect().height,
      top: wrap.getBoundingClientRect().top,
      bottom: wrap.getBoundingClientRect().bottom,
    },
    table: {
      overflow: tableStyle.overflow,
      color: tableStyle.color,
      background: tableStyle.backgroundColor,
    },
    tbody: {
      display: getComputedStyle(tbody).display,
      height: tbody.getBoundingClientRect().height,
      color: getComputedStyle(tbody).color,
    },
    td: {
      color: tdStyle.color,
      background: tdStyle.backgroundColor,
      opacity: tdStyle.opacity,
      visibility: tdStyle.visibility,
      fontSize: tdStyle.fontSize,
    },
    billing: billing ? {
      tag: billing.tagName,
      className: billing.className,
      top: billing.getBoundingClientRect().top,
      text: billing.innerText.replace(/\s+/g, ' ').trim().slice(0, 80),
    } : null,
    points,
  };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
