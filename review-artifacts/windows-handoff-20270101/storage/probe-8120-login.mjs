import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
const response = await page.goto('http://127.0.0.1:8120/app/login', { waitUntil: 'networkidle2', timeout: 60000 });
console.log('status', response.status(), 'url', page.url(), 'title', await page.title());
const html = await page.content();
console.log('email', html.includes('name="email"'), 'login', html.includes('login'));
console.log(html.slice(0, 500));
await browser.close();
