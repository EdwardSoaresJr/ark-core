import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.goto('http://127.0.0.1:8113/app/login', { waitUntil: 'domcontentloaded' });
await page.type('input[name="email"]', 'admin@ark.test');
await page.type('input[name="password"]', 'password');
await Promise.all([page.click('button[type="submit"]'), page.waitForNavigation({ waitUntil: 'domcontentloaded' })]);
await page.goto('http://127.0.0.1:8113/app/schedule?customer=1', { waitUntil: 'domcontentloaded' });
const info = await page.evaluate(() => ({
    date: document.querySelector('#appointment-starts-date')?.value,
    times: [...document.querySelectorAll('#appointment-starts-time option')].map((el) => el.value).filter(Boolean).slice(0, 8),
    lastTimes: [...document.querySelectorAll('#appointment-starts-time option')].map((el) => el.value).filter(Boolean).slice(-4),
}));
console.log(JSON.stringify(info, null, 2));
await browser.close();
