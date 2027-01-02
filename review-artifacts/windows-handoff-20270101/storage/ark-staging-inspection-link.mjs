import puppeteer from 'puppeteer';
import { execFileSync } from 'node:child_process';

const origin = 'https://suite.arksms.com';
const password = execFileSync('ssh', [
  '-o', 'BatchMode=yes',
  '-o', 'StrictHostKeyChecking=yes',
  'ark-staging-01',
  'python3 -c \'import json; print(json.load(open("/etc/ark-subscriber/app/secrets.json"))["OWNER_PASSWORD"])\'',
], { encoding: 'utf8' }).trim();

const browser = await puppeteer.launch({
  headless: true,
  executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  args: ['--no-sandbox', '--disable-gpu'],
});
const page = await browser.newPage();
await page.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
await page.type('input[name="email"]', 'owner@ark-staging.invalid');
await page.type('input[name="password"]', password);
await Promise.all([
  page.click('button[type="submit"]'),
  page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
]);

const result = await page.evaluate(async () => {
  async function read(path) {
    const response = await fetch(path, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const text = await response.text();
    let message = null;
    let hasUrl = false;
    try {
      const json = JSON.parse(text);
      message = json.message ?? null;
      hasUrl = typeof json.url === 'string' && json.url.length > 0;
    } catch {
      message = text.slice(0, 160);
    }
    return { path, status: response.status, message, hasUrl };
  }
  return {
    url: location.pathname,
    inspection: await read('/app/api/repair-orders/1/inspection-portal-link'),
    estimate: await read('/app/api/repair-orders/1/estimate-portal-link'),
  };
});

console.log(JSON.stringify(result, null, 2));
await browser.close();
