import puppeteer from 'puppeteer';
import { execFileSync } from 'node:child_process';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-49a1f898-e375-45ec-8e8a-7f4016050d7b/files/media/suite-141';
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
await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
await new Promise((resolve) => setTimeout(resolve, 1500));

const before = await page.evaluate(() => {
  const form = document.querySelector('#job-note-description')?.closest('form');
  const dictation = document.querySelector('[data-native-repair-dictation]');
  const add = [...document.querySelectorAll('button, a')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Add note');
  const describe = (el) => {
    if (!el) return null;
    const box = el.getBoundingClientRect();
    const style = getComputedStyle(el);
    return { width: box.width, height: box.height, top: box.top, display: style.display, overflow: style.overflow, className: String(el.className).slice(0, 120) };
  };
  const parents = [];
  let node = form;
  while (node && parents.length < 8) {
    parents.push(describe(node));
    node = node.parentElement;
  }
  return { addNote: Boolean(add), form: describe(form), dictation: describe(dictation), parents };
});

const clicked = await page.evaluate(() => {
  const add = [...document.querySelectorAll('button, a')].find((el) => el.textContent.replace(/\s+/g, ' ').trim() === 'Add note');
  add?.scrollIntoView({ block: 'center' });
  add?.click();
  return Boolean(add);
});
await new Promise((resolve) => setTimeout(resolve, 800));
const after = await page.evaluate(() => {
  const form = document.querySelector('#job-note-description')?.closest('form');
  const dictation = document.querySelector('[data-native-repair-dictation]');
  const describe = (el) => {
    if (!el) return null;
    const box = el.getBoundingClientRect();
    return { width: box.width, height: box.height, top: box.top, text: el.innerText.replace(/\s+/g, ' ').trim().slice(0, 80) };
  };
  dictation?.scrollIntoView({ block: 'center' });
  return { form: describe(form), dictation: describe(dictation), body: document.body.innerText.includes('Dictate repair notes') };
});
await page.screenshot({ path: `${outDir}/job-phone-add-note.png` });
console.log(JSON.stringify({ before, clicked, after }, null, 2));
await browser.close();
