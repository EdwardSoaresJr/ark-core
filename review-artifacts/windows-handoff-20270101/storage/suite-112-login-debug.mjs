import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
const response = await page.goto('http://127.0.0.1:8111/app/login', { waitUntil: 'domcontentloaded', timeout: 30000 });
console.log(JSON.stringify({
    status: response?.status(),
    url: page.url(),
    title: await page.title(),
    hasEmail: await page.$('input[name="email"]') !== null,
    text: (await page.evaluate(() => document.body?.innerText || '')).slice(0, 400),
}, null, 2));
await browser.close();
