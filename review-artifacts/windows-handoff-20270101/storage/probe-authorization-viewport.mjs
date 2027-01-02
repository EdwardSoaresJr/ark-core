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
await page.goto('http://127.0.0.1:8120/app/repair-orders/1?view=builder&panel=authorization', { waitUntil: 'networkidle2', timeout: 60000 });
await page.waitForFunction(() => {
  const drawer = document.querySelector('[data-ro-builder-authorization-panel]');
  return drawer && getComputedStyle(drawer).display !== 'none';
}, { timeout: 15000 });
await new Promise((resolve) => setTimeout(resolve, 800));
const info = await page.evaluate(() => {
  const drawer = document.querySelector('[data-ro-builder-authorization-panel]');
  const panel = drawer.querySelector('.ark-ro-builder-drawer__panel');
  const close = [...drawer.querySelectorAll('a,button')].find((el) => el.textContent.trim() === 'Close' && el.classList.contains('btn'));
  const view = drawer.querySelector('[data-ro-builder-view-approved]');
  const jobs = [...drawer.querySelectorAll('[data-ro-builder-authorization-job]')].map((el) => {
    const rect = el.getBoundingClientRect();
    return { text: el.innerText.replace(/\s+/g, ' ').trim(), top: rect.top, bottom: rect.bottom };
  });
  return {
    panel: { clientHeight: panel.clientHeight, scrollHeight: panel.scrollHeight },
    close: close ? { top: close.getBoundingClientRect().top, bottom: close.getBoundingClientRect().bottom } : null,
    view: view ? { top: view.getBoundingClientRect().top, bottom: view.getBoundingClientRect().bottom, text: view.textContent.trim() } : null,
    jobs,
    drawerText: drawer.innerText.slice(0, 2200),
  };
});
console.log(JSON.stringify(info, null, 2));
await browser.close();
