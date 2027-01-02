import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8120';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1280, height: 900 });
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);

const token = await page.evaluate(() => document.querySelector('meta[name=csrf-token]')?.content || '');
const post = async (url, body) => page.evaluate(async ({ url, body, token }) => {
  const form = new URLSearchParams(body);
  const res = await fetch(url, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-CSRF-TOKEN': token,
      Accept: 'application/json',
    },
    body: form,
    redirect: 'manual',
  });
  return { status: res.status, location: res.headers.get('location'), text: (await res.text()).slice(0, 400) };
}, { url, body, token });

const added = await post(`${base}/app/repair-orders/1/recommendations/1/add-to-estimate`, {
  _token: token,
  return_to: 'flow',
  concern_id: '1',
});
const presented = await post(`${base}/app/api/repair-orders/1/estimate-presentation`, {
  _token: token,
});
console.log(JSON.stringify({ added, presented }, null, 2));
await browser.close();
