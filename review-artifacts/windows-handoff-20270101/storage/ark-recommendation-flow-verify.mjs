import puppeteer from 'puppeteer';
import fs from 'node:fs';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-ca2a86e0-05ca-408b-84f5-19bd81804a73/files/recommendation-flow';
fs.mkdirSync(outDir, { recursive: true });
const origin = 'http://127.0.0.1:8110';

const browser = await puppeteer.launch({
  headless: true,
  executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  args: ['--no-sandbox', '--disable-gpu'],
});
const loginPage = await browser.newPage();
await loginPage.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const token = await loginPage.$eval('input[name="_token"]', (el) => el.value);
const cookies = await loginPage.cookies();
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
const sessionCookies = [...cookies];
for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  sessionCookies.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await loginPage.close();

async function open(path, width, height) {
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle0', timeout: 60000 });
  return { page, status: response?.status() ?? 0 };
}

const results = [];

{
  const { page, status } = await open('/app/repair-orders/1/jobs/1?complete=1', 390, 844);
  const href = await page.$eval('[data-job-complete-recommendation]', (el) => el.getAttribute('href'));
  await page.screenshot({ path: `${outDir}/complete-job.png`, fullPage: true });
  results.push({ name: 'complete-job', status, href });
  await page.close();
}

{
  const { page, status } = await open('/app/repair-orders/1/jobs/1/recommendations', 390, 844);
  const text = await page.evaluate(() => document.body.innerText);
  await page.screenshot({ path: `${outDir}/add-recommendation.png`, fullPage: true });
  results.push({
    name: 'add-recommendation',
    status,
    hasTitle: text.includes('Add recommendation'),
    hasFindings: text.includes('Inspection findings'),
    hasCanned: text.includes('Canned jobs'),
  });
  await page.close();
}

{
  const page = await browser.newPage();
  await page.setCookie(...sessionCookies);
  await page.goto(`${origin}/app/repair-orders/1/jobs/1/recommendations`, { waitUntil: 'networkidle0', timeout: 60000 });
  const csrf = await page.$eval('input[name="_token"]', (el) => el.value);
  const cookieHeaderNow = (await page.cookies()).map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
  const create = await fetch(`${origin}/app/repair-orders/1/recommendations`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      Cookie: cookieHeaderNow,
      Referer: `${origin}/app/repair-orders/1/jobs/1/recommendations`,
    },
    body: new URLSearchParams({
      _token: csrf,
      title: 'Front wiper blades',
      customer_description: 'Replace worn front wiper blades.',
      advisor_note: 'Internal only',
      return_to: 'flow',
      concern_id: '1',
    }),
    redirect: 'manual',
  });
  results.push({ name: 'create-recommendation', status: create.status, location: create.headers.get('location') });
  await page.close();
}

const reviewPath = results.find((row) => row.name === 'create-recommendation')?.location?.replace(origin, '') ?? '';
if (reviewPath) {
  const { page, status } = await open(reviewPath, 390, 844);
  const text = await page.evaluate(() => document.body.innerText);
  await page.screenshot({ path: `${outDir}/review-recommendation.png`, fullPage: true });
  results.push({
    name: 'review-recommendation',
    status,
    hasSend: text.includes('Send to advisor'),
    noCustomerContact: text.includes('does not contact the customer'),
  });
  await page.close();
}

{
  const { page, status } = await open('/app/repair-orders/1', 390, 844);
  const recHref = await page.evaluate(() => {
    const link = [...document.querySelectorAll('a')].find((el) => (el.getAttribute('href') || '').includes('/finding-review'));
    return link ? link.getAttribute('href') : null;
  });
  await page.close();
  const addHtml = await (async () => {
    const opened = await open('/app/repair-orders/1/jobs/1/recommendations', 390, 844);
    const href = await opened.page.evaluate(() => {
      const link = [...document.querySelectorAll('a')].find((el) => (el.textContent || '').includes('Front wiper blades'));
      return link ? link.getAttribute('href') : null;
    });
    await opened.page.close();
    return href;
  })();
  results.push({ name: 'existing-recommendation-link', recHref, addHtml });
}

{
  const opened = await open('/app/repair-orders/1/jobs/1/recommendations', 1280, 900);
  const href = await opened.page.evaluate(() => {
    const link = [...document.querySelectorAll('a')].find((el) => (el.getAttribute('href') || '').includes('/review'));
    return link ? link.getAttribute('href') : null;
  });
  await opened.page.close();
  if (href) {
    const reviewUrl = href.startsWith('http') ? href : `${origin}${href}`;
    const findingReview = reviewUrl.replace('/review', '/finding-review');
    const { page, status } = await open(findingReview.replace(origin, ''), 390, 844);
    const text = await page.evaluate(() => document.body.innerText);
    await page.screenshot({ path: `${outDir}/finding-review.png`, fullPage: true });
    results.push({
      name: 'finding-review',
      status,
      hasBuild: text.includes('Build estimate'),
      hasKeep: text.includes('Keep on file'),
    });
    await page.close();

    const addon = findingReview.replace('/finding-review', '/add-on');
    const addonOpen = await open(addon.replace(origin, ''), 390, 844);
    const addonText = await addonOpen.page.evaluate(() => document.body.innerText);
    await addonOpen.page.screenshot({ path: `${outDir}/estimate-addon.png`, fullPage: true });
    results.push({
      name: 'estimate-addon',
      status: addonOpen.status,
      hasApproved: addonText.includes('Approved subtotal'),
      hasPreview: addonText.includes('Customer preview'),
    });
    await addonOpen.page.close();

    const follow = findingReview.replace('/finding-review', '/follow-up');
    const followOpen = await open(follow.replace(origin, ''), 390, 844);
    await followOpen.page.screenshot({ path: `${outDir}/deferred-follow-up.png`, fullPage: true });
    results.push({ name: 'deferred-follow-up', status: followOpen.status });
    await followOpen.page.close();
  }
}

for (const [path, name] of [
  ['/app/repair-orders/1/customer-preview', 'customer-preview'],
  ['/app/repair-orders/1/jobs/1/approved', 'work-approved'],
  ['/app/repair-orders/1/verification', 'repair-verification'],
  ['/app/repair-orders/1', 'updated-ro'],
  ['/app/repair-orders/1/portal-preview', 'portal-preview'],
]) {
  const { page, status } = await open(path, 390, 844);
  const text = await page.evaluate(() => document.body.innerText.slice(0, 500));
  await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
  results.push({ name, status, text });
  await page.close();
}

await browser.close();
console.log(JSON.stringify(results, null, 2));
