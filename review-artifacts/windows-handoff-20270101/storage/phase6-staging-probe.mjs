import fs from 'node:fs';
import puppeteer from 'puppeteer';

const secrets = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const hybrid = secrets.shops.find((shop) => shop.key === 'hybrid');
const browser = await puppeteer.launch({
  headless: true,
  args: ['--host-resolver-rules=MAP hybrid.ss.ark.localhost 127.0.0.1, MAP shop.ark.localhost 127.0.0.1'],
});
const page = await browser.newPage();
page.setDefaultTimeout(45000);
try {
  const base = `http://${hybrid.host}:8088`;
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle2', timeout: 60000 });
  const before = page.url();
  await page.type('input[name="email"]', hybrid.email);
  await page.type('input[name="password"]', secrets.password);
  await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }),
  ]);
  await page.goto(`${base}/app/shop-board`, { waitUntil: 'networkidle2', timeout: 60000 });
  const info = await page.evaluate(() => ({
    url: location.href,
    title: document.title,
    text: document.body.innerText.slice(0, 1200),
    links: [...document.querySelectorAll('a')].map((a) => a.getAttribute('href')).filter(Boolean).slice(0, 60),
  }));
  console.log(JSON.stringify({ host: hybrid.host, emailDomain: hybrid.email.split('@')[1], before, ...info }, null, 2));
} finally {
  await browser.close();
}
