import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8111';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2' });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([page.click('button[type=submit]'), page.waitForNavigation({ waitUntil: 'networkidle2' })]);

await page.goto(`${base}/app/dashboard`, { waitUntil: 'networkidle2' });
const html = await page.content();
console.log('8111 bay', html.includes('Bay schedule'));
console.log('8111 service heading', html.includes('Service Schedule</h2>'));
console.log('8111 hidden service', html.includes('visually-hidden">Service Schedule'));

await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2' });
const board = await page.content();
console.log('8111 summary', board.includes('Shop summary'), board.includes('data-job-board-summary'));

await page.goto(`${base}/app/work/queues/tasks`, { waitUntil: 'networkidle2' });
const att = await page.content();
console.log('8111 snooze', att.includes('Snooze'), 'assign', att.includes('Assign'));

await browser.close();
