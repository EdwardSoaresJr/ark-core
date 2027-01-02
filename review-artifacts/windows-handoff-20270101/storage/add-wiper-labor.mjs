import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);
await page.goto(`${base}/app/repair-orders/1?view=builder`, { waitUntil: 'networkidle2', timeout: 60000 });
const token = await page.evaluate(() => document.querySelector('meta[name=csrf-token]')?.content || '');
const result = await page.evaluate(async (token) => {
  const body = new URLSearchParams({
    _token: token,
    repair_order_concern_id: '2',
    type: 'labor',
    description: 'Replace front wiper blades',
    quantity: '1.00',
    unit_price: '44.00',
  });
  const res = await fetch('/app/repair-orders/1/lines', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-CSRF-TOKEN': token,
      Accept: 'text/html',
    },
    body,
    redirect: 'follow',
  });
  return { status: res.status, url: res.url, text: (await res.text()).slice(0, 200) };
}, token);
console.log(JSON.stringify(result));
await browser.close();
