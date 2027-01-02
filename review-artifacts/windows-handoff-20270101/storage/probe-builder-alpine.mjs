import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const rewrite = (url) => url.replace('http://127.0.0.1:8110', base);
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
const errors = [];
const failed = [];
page.on('pageerror', (error) => errors.push(String(error)));
page.on('requestfailed', (request) => failed.push(request.url() + ' ' + request.failure()?.errorText));
await page.setRequestInterception(true);
page.on('request', async (request) => {
  const url = request.url();
  if (!url.startsWith('http://127.0.0.1:8110')) {
    request.continue();
    return;
  }
  try {
    const response = await fetch(rewrite(url), {
      method: request.method(),
      headers: request.headers(),
      body: ['GET', 'HEAD'].includes(request.method()) ? undefined : request.postData(),
      redirect: 'manual',
    });
    const headers = {};
    response.headers.forEach((value, key) => {
      if (key.toLowerCase() !== 'content-encoding' && key.toLowerCase() !== 'transfer-encoding') {
        headers[key] = value;
      }
    });
    request.respond({
      status: response.status,
      headers,
      body: Buffer.from(await response.arrayBuffer()),
    });
  } catch (error) {
    failed.push(url + ' proxy ' + error);
    request.abort();
  }
});
await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);
await page.goto(`${base}/app/repair-orders/1?view=builder`, { waitUntil: 'networkidle2', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 1500));
const state = await page.evaluate(() => ({
  alpine: typeof window.Alpine,
  drawerDisplay: getComputedStyle(document.querySelector('[data-ro-builder-add-drawer]')).display,
}));
await page.click('[data-ro-builder-add-job]');
await new Promise((resolve) => setTimeout(resolve, 500));
const after = await page.evaluate(() => ({
  drawerDisplay: getComputedStyle(document.querySelector('[data-ro-builder-add-drawer]')).display,
  alpine: typeof window.Alpine,
}));
console.log(JSON.stringify({ url: page.url(), state, after, errors, failed: failed.slice(0, 12) }));
await browser.close();
