import puppeteer from 'puppeteer';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.goto('http://127.0.0.1:8110/app/login', { waitUntil: 'networkidle2' });
await page.type('input[name=email]', 'admin@ark.test');
await page.type('input[name=password]', 'password');
await Promise.all([page.click('button[type=submit]'), page.waitForNavigation({ waitUntil: 'networkidle2' })]);

await page.goto('http://127.0.0.1:8110/app/dashboard', { waitUntil: 'networkidle2' });
const html = await page.content();
const match = html.match(/aria-label="Service Schedule"[\s\S]{0,900}/);
console.log(match ? match[0] : 'no match');
console.log('HAS BAY', html.includes('Bay schedule'));
console.log('HAS VISUALLY HIDDEN SERVICE', html.includes('visually-hidden">Service Schedule'));

await page.goto('http://127.0.0.1:8110/app/work/queues/tasks', { waitUntil: 'networkidle2' });
const att = await page.content();
console.log('attention snooze', att.includes('Snooze'), 'assign', att.includes('Assign'));

await page.goto('http://127.0.0.1:8110/app/shop-board', { waitUntil: 'networkidle2' });
const board = await page.content();
console.log('summary', board.includes('Shop summary'), 'footer marker', board.includes('data-job-board-summary'));
const idx = board.indexOf('data-job-board-view="cards"');
console.log(board.slice(idx, idx + 500));

await browser.close();
