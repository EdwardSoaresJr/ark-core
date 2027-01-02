import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true });
await page.goto('http://127.0.0.1:8120/app/login', { waitUntil: 'networkidle2', timeout: 60000 });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([
  page.click('button[type=submit]'),
  page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
]);
await page.goto('http://127.0.0.1:8120/app/repair-orders/1/jobs/1/recommendations#recommendation-canned', { waitUntil: 'networkidle2', timeout: 60000 });
const visible = await page.evaluate(() => {
  const canned = document.querySelector('#recommendation-canned');
  return {
    hash: location.hash,
    display: canned ? getComputedStyle(canned).display : 'missing',
    text: canned ? canned.innerText.slice(0, 200) : '',
  };
});
console.log(JSON.stringify(visible));
await browser.close();
