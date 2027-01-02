import puppeteer from 'puppeteer';

const origin = 'http://127.0.0.1:8110';
const browser = await puppeteer.launch({
  headless: true,
  executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  args: ['--no-sandbox'],
});
const page = await browser.newPage();
await page.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded' });
const token = await page.$eval('input[name="_token"]', (el) => el.value);
const cookies = await page.cookies();
const cookieHeader = cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
const loginResponse = await fetch(`${origin}/app/login`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    Cookie: cookieHeader,
    Referer: `${origin}/app/login`,
  },
  body: new URLSearchParams({ _token: token, email: 'advisor@ark.test', password: 'password' }),
  redirect: 'manual',
});
const session = [...cookies];
for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  session.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await page.setCookie(...session);
await page.setViewport({ width: 390, height: 844 });
const response = await page.goto(`${origin}/app/repair-orders/1/jobs/1?complete=1`, { waitUntil: 'networkidle2' });
const info = await page.evaluate(() => {
  const notes = document.querySelector('[data-job-notes]');
  const box = notes?.getBoundingClientRect();
  return {
    confirm: document.body.innerText.includes('Confirm completion'),
    notesWidth: box?.width ?? null,
    completeForm: Boolean(document.querySelector('[data-job-complete-form], [data-job-complete-confirm]')),
  };
});
console.log(JSON.stringify({ status: response.status(), ...info }));
await browser.close();
