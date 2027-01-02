import puppeteer from 'puppeteer';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-49a1f898-e375-45ec-8e8a-7f4016050d7b/files/media/suite-141/inventory';
const origin = 'https://suite.arksms.com';
const password = execFileSync('ssh', [
  '-o', 'BatchMode=yes',
  '-o', 'StrictHostKeyChecking=yes',
  'ark-staging-01',
  'python3 -c \'import json; print(json.load(open("/etc/ark-subscriber/app/secrets.json"))["OWNER_PASSWORD"])\'',
], { encoding: 'utf8' }).trim();

const browser = await puppeteer.launch({
  headless: true,
  protocolTimeout: 180000,
  executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  args: ['--no-sandbox', '--disable-gpu'],
});
const login = await browser.newPage();
await login.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const token = await login.$eval('input[name="_token"]', (el) => el.value);
const cookies = await login.cookies();
const cookieHeader = cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
const loginResponse = await fetch(`${origin}/app/login`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    Cookie: cookieHeader,
    Referer: `${origin}/app/login`,
  },
  body: new URLSearchParams({ _token: token, email: 'owner@ark-staging.invalid', password }),
  redirect: 'manual',
});
const session = [...cookies];
for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
  const [pair] = raw.split(';');
  const eq = pair.indexOf('=');
  session.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
}
await login.close();

const page = await browser.newPage();
await page.setCookie(...session);
await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1 });
const results = [];

async function capture(name, url) {
  const response = await page.goto(url, { waitUntil: 'networkidle2', timeout: 60000 });
  await page.screenshot({ path: `${outDir}/${name}.png` });
  results.push({
    name,
    url: page.url(),
    http: response?.status() ?? null,
    text: await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 320)),
  });
}

await page.goto(`${origin}/app/repair-orders/1/jobs/1/recommendations`, { waitUntil: 'networkidle2', timeout: 60000 });
const recHrefs = await page.evaluate(() => [...document.querySelectorAll('a,button')].map((el) => ({
  text: (el.textContent || '').trim().slice(0, 80),
  href: el.href || null,
})));
results.push({ name: 'recommendation-controls', recHrefs: recHrefs.filter((row) => /finding|recommend|review|canned|deferred/i.test(row.text + (row.href || ''))) });

const findingHref = recHrefs.map((row) => row.href).find((href) => href && /\/findings\//.test(href));
if (findingHref) {
  await capture('98-document-finding-phone', findingHref);
} else {
  const clicked = await page.evaluate(() => {
    const button = [...document.querySelectorAll('a,button')].find((el) => /Document finding/i.test(el.textContent || ''));
    if (!button) return false;
    button.click();
    return true;
  });
  if (clicked) {
    await page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 15000 }).catch(() => {});
    await page.screenshot({ path: `${outDir}/98-document-finding-phone.png` });
    results.push({
      name: '98-document-finding-phone',
      url: page.url(),
      text: await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 320)),
    });
  } else {
    results.push({ name: '98-document-finding-phone', missing: 'Document finding control did not open a finding screen.' });
  }
}

await page.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'networkidle2', timeout: 60000 });
const roHrefs = await page.evaluate(() => [...document.querySelectorAll('a')].map((el) => el.href));
results.push({ name: 'ro-recommendation-hrefs', hrefs: roHrefs.filter((href) => /recommend|finding|add-on|follow-up|complete/i.test(href)) });

await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
const jobHrefs = await page.evaluate(() => [...document.querySelectorAll('a')].map((el) => ({ text: (el.textContent || '').trim(), href: el.href })));
results.push({ name: 'job-hrefs', hrefs: jobHrefs.filter((row) => /complete|recommend|finding|review|verify/i.test(row.text + row.href)) });

const completeHref = jobHrefs.map((row) => row.href).find((href) => /complete/.test(href));
if (completeHref) {
  await capture('96-complete-job-dedicated-phone', completeHref);
} else {
  results.push({ name: '96-complete-job-dedicated-phone', missing: 'Job page has no dedicated complete-job URL.' });
}

for (const id of [1, 2, 3, 4, 5]) {
  for (const [name, path] of [
    [`99-review-recommendation-${id}-phone`, `/app/repair-orders/1/recommendations/${id}/review`],
    [`101-advisor-review-${id}-phone`, `/app/repair-orders/1/recommendations/${id}/finding-review`],
    [`102-estimate-addon-${id}-phone`, `/app/repair-orders/1/recommendations/${id}/add-on`],
    [`107-deferred-follow-up-${id}-phone`, `/app/repair-orders/1/recommendations/${id}/follow-up`],
  ]) {
    const response = await page.goto(`${origin}${path}`, { waitUntil: 'networkidle2', timeout: 60000 });
    const status = response?.status() ?? null;
    if (status && status < 400 && !/login/i.test(page.url())) {
      await page.screenshot({ path: `${outDir}/${name}.png` });
      results.push({
        name,
        url: page.url(),
        http: status,
        text: await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 320)),
      });
    } else {
      results.push({ name, http: status, url: page.url(), missing: 'Recommendation screen did not render.' });
    }
  }
}

await capture('105-customer-decision-phone', `${origin}/app/repair-orders/1/portal-preview`);
await capture('115-appointment-actions-phone', `${origin}/app/appointments/9`);
const appointmentActions = await page.evaluate(() => [...document.querySelectorAll('a,button')].map((el) => (el.textContent || '').trim()).filter(Boolean).slice(0, 40));
results.push({ name: 'appointment-actions', appointmentActions });

fs.writeFileSync(`${outDir}/phase6-remaining-daily-capture-2.json`, JSON.stringify(results, null, 2));
await browser.close();
console.log(JSON.stringify(results.map((row) => ({ name: row.name, url: row.url, http: row.http, missing: row.missing, text: row.text })), null, 2));
