import puppeteer from 'puppeteer';

const origin = 'http://127.0.0.1:8110';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--disable-gpu'] });
const page = await browser.newPage();
await page.setRequestInterception(true);
page.on('request', (request) => {
  request.continue({ url: request.url().replace('http://127.0.0.1:8100', origin) });
});
await page.goto(`${origin}/app/login`, { waitUntil: 'networkidle0', timeout: 60000 });
const token = await page.$eval('input[name="_token"]', (el) => el.value);
const cookies = await page.cookies();
const response = await fetch(`${origin}/app/login`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    Cookie: cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; '),
    Referer: `${origin}/app/login`,
  },
  body: new URLSearchParams({ _token: token, email: 'advisor@ark.test', password: 'password' }),
  redirect: 'manual',
});
for (const raw of response.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  await page.setCookie({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await page.setViewport({ width: 1440, height: 900 });
await page.goto(`${origin}/app/customers/search`, { waitUntil: 'networkidle0', timeout: 60000 });
const search = await page.$('input[name="q"], input[placeholder*="Name, phone"]');
await search.click({ clickCount: 3 });
await search.type('Estimate Lee');
await Promise.all([
  page.keyboard.press('Enter'),
  page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }),
]);
const result = await page.evaluate(() => ({
  url: location.pathname + location.search,
  text: document.body.innerText.includes('Estimate Lee'),
  other: document.body.innerText.includes('Pickup Ortiz'),
  foundation: Boolean(document.querySelector('[data-ark-foundation]')),
}));
await page.screenshot({ path: 'C:/Users/edwar/AppData/Local/Temp/ark-foundation-verify/customers-search-1440.png' });
console.log(JSON.stringify(result));
await browser.close();
