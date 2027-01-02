import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 1440, height: 900 });
await page.goto('http://127.0.0.1:8113/app/login', { waitUntil: 'domcontentloaded' });
await page.type('input[name="email"]', 'admin@ark.test');
await page.type('input[name="password"]', 'password');
await Promise.all([page.click('button[type="submit"]'), page.waitForNavigation({ waitUntil: 'domcontentloaded' })]);
await page.goto('http://127.0.0.1:8113/app/settings/shop?section=hours', { waitUntil: 'domcontentloaded' });
await new Promise((resolve) => setTimeout(resolve, 800));
console.log(await page.evaluate(() => document.body.innerText.slice(0, 1500)));
await page.screenshot({ path: 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-112-modes/fleet-hours-1440.png', fullPage: true });
await browser.close();
