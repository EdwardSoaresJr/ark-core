import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--disable-gpu'] });
const page = await browser.newPage();
await page.goto('http://127.0.0.1:8110/app/login', { waitUntil: 'networkidle0', timeout: 60000 });
const form = await page.evaluate(() => ({
  url: location.href,
  inputs: [...document.querySelectorAll('input')].map((el) => ({ name: el.name, type: el.type, id: el.id })),
  buttons: [...document.querySelectorAll('button')].map((el) => ({ type: el.type, text: el.textContent.trim() })),
  text: document.body.innerText.slice(0, 500),
}));
console.log(JSON.stringify(form, null, 2));
await page.type('input[name="email"]', 'advisor@ark.test');
await page.type('input[name="password"]', 'password');
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }).catch(() => null),
]);
const after = await page.evaluate(() => ({
  url: location.href,
  text: document.body.innerText.slice(0, 800),
}));
console.log(JSON.stringify(after, null, 2));
await browser.close();
