import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto('http://127.0.0.1:8113/app/login', { waitUntil: 'domcontentloaded' });
await page.type('input[name="email"]', 'admin@ark.test');
await page.type('input[name="password"]', 'password');
await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
]);
await page.goto('http://127.0.0.1:8113/app/schedule?customer=1', { waitUntil: 'domcontentloaded' });
const info = await page.evaluate(() => ({
    url: location.href,
    buttons: [...document.querySelectorAll('button')].map((el) => ({
        text: el.textContent.trim(),
        type: el.type,
        className: el.className,
        visible: !!(el.offsetWidth || el.offsetHeight),
    })),
    fields: [...document.querySelectorAll('input, select, textarea')].map((el) => el.name || el.id).filter(Boolean),
}));
console.log(JSON.stringify(info, null, 2));
await browser.close();
