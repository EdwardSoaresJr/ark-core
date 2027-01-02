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

async function capture(width, height, name) {
  const page = await browser.newPage();
  await page.setCookie(...session);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 1500));
  const handle = await page.$('[data-native-repair-dictation]');
  if (handle) {
    await handle.evaluate((el) => {
      let node = el.parentElement;
      while (node) {
        const style = getComputedStyle(node);
        if (/(auto|scroll)/.test(style.overflowY) && node.scrollHeight > node.clientHeight) {
          node.scrollTop = el.offsetTop - 80;
        }
        node = node.parentElement;
      }
      el.scrollIntoView({ block: 'center' });
    });
    await new Promise((resolve) => setTimeout(resolve, 400));
    await handle.screenshot({ path: `${outDir}/${name}-control.png` });
  }
  const box = await page.evaluate(() => {
    const dictation = document.querySelector('[data-native-repair-dictation]');
    const note = document.querySelector('#job-note-description, [data-job-note-add]');
    const d = dictation?.getBoundingClientRect();
    const n = note?.getBoundingClientRect();
    return {
      dictationTop: d?.top ?? null,
      noteTop: n?.top ?? null,
      visible: Boolean(d && d.top >= 0 && d.top < window.innerHeight),
    };
  });
  await page.screenshot({ path: `${outDir}/${name}.png` });
  await page.close();
  return box;
}

console.log(JSON.stringify({
  desktop: await capture(1440, 1100, 'job-desktop-dictation'),
  phone: await capture(390, 844, 'job-phone-dictation'),
}, null, 2));
await browser.close();
