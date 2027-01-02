import puppeteer from 'puppeteer';
import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';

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

async function inspect(width, height) {
  const page = await browser.newPage();
  await page.setCookie(...session);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'networkidle2', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 1500));
  const info = await page.evaluate(() => {
    const nodes = [...document.querySelectorAll('[data-native-repair-dictation], [data-job-note-add], #job-note-description')];
    return nodes.map((el) => {
      const style = getComputedStyle(el);
      const box = el.getBoundingClientRect();
      const hiddenAncestor = [];
      let node = el;
      while (node && node !== document.body) {
        const s = getComputedStyle(node);
        if (s.display === 'none' || s.visibility === 'hidden' || Number(s.opacity) === 0) {
          hiddenAncestor.push({
            tag: node.tagName,
            className: String(node.className).slice(0, 100),
            display: s.display,
            visibility: s.visibility,
          });
        }
        node = node.parentElement;
      }
      return {
        tag: el.tagName,
        className: String(el.className).slice(0, 120),
        text: el.innerText.replace(/\s+/g, ' ').trim().slice(0, 120),
        display: style.display,
        visibility: style.visibility,
        hiddenAncestor,
        box: { top: box.top, left: box.left, width: box.width, height: box.height },
      };
    });
  });
  await page.close();
  return info;
}

const report = {
  phone: await inspect(390, 844),
  desktop: await inspect(1440, 1100),
};
writeFileSync(`${outDir}/dictation-visibility.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
