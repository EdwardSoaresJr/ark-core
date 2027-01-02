import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto('http://127.0.0.1:8113/app/login', { waitUntil: 'domcontentloaded' });
await page.type('input[name="email"]', 'admin@ark.test');
await page.type('input[name="password"]', 'password');
await Promise.all([page.click('button[type="submit"]'), page.waitForNavigation({ waitUntil: 'domcontentloaded' })]);
await page.goto('http://127.0.0.1:8113/app/schedule?customer=1', { waitUntil: 'domcontentloaded' });
await page.$eval('#appointment-starts-date', (el) => { el.value = '2026-12-30'; });
await page.select('#appointment-starts-time', '14:00');
await page.select('#schedule-truck', '4');
await page.$eval('#schedule-concern', (el) => { el.value = 'Function create Truck 4'; });
const posted = [];
page.on('request', (request) => {
    if (request.method() === 'POST' && request.url().includes('/app/appointments')) {
        posted.push(request.postData());
    }
});
await Promise.all([
    page.evaluate(() => [...document.querySelectorAll('button[type="submit"]')].find((el) => el.textContent.trim() === 'Schedule')?.click()),
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
]);
await new Promise((resolve) => setTimeout(resolve, 800));
const error = await page.evaluate(() => document.querySelector('.alert-danger')?.textContent.trim() || '');
const text = await page.evaluate(() => document.body.innerText.slice(0, 700));
console.log(JSON.stringify({ error, posted, url: page.url(), text }, null, 2));
await browser.close();
