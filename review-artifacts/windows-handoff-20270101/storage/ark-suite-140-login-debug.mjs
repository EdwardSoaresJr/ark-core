import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({
  headless: true,
  executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  args: ['--no-sandbox', '--disable-gpu'],
});
const page = await browser.newPage();
const response = await page.goto('https://suite.arksms.com/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
const info = await page.evaluate(() => ({
  url: location.href,
  title: document.title,
  text: document.body?.innerText?.slice(0, 400) ?? null,
  html: document.documentElement.outerHTML.slice(0, 400),
}));
console.log(JSON.stringify({ status: response?.status() ?? null, ...info }, null, 2));
await browser.close();
