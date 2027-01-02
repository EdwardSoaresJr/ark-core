import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
page.on('response', (response) => {
  const url = response.url();
  if (url.includes('8110') || url.includes('8111') || url.includes('login') || url.includes('dashboard')) {
    console.log('resp', response.status(), url);
  }
});
await page.goto('http://127.0.0.1:8111/app/login', { waitUntil: 'networkidle2' });
console.log('after login page', page.url());
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([page.click('button[type=submit]'), page.waitForNavigation({ waitUntil: 'networkidle2' })]);
console.log('after submit', page.url());
await page.goto('http://127.0.0.1:8111/app/dashboard', { waitUntil: 'networkidle2' });
console.log('dashboard url', page.url(), 'title', await page.title());
const html = await page.content();
console.log('bay', html.includes('Bay schedule'), 'service h2', html.includes('Service Schedule</h2>'));
await page.goto('http://127.0.0.1:8111/app/work/queues/tasks', { waitUntil: 'networkidle2' });
console.log('attention url', page.url());
const att = await page.content();
console.log('snooze', att.includes('Snooze'), 'assign', att.includes('Assign'), 'mark complete', att.includes('Mark complete'));
await browser.close();
