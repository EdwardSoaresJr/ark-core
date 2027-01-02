import puppeteer from 'puppeteer';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';

const outDir = 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-49a1f898-e375-45ec-8e8a-7f4016050d7b/files/media/suite-141';
fs.mkdirSync(outDir, { recursive: true });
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

async function sessionCookies() {
  const page = await browser.newPage();
  await page.goto(`${origin}/app/login`, { waitUntil: 'domcontentloaded', timeout: 60000 });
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
    body: new URLSearchParams({
      _token: token,
      email: 'owner@ark-staging.invalid',
      password,
    }),
    redirect: 'manual',
  });
  const session = [...cookies];
  for (const raw of loginResponse.headers.getSetCookie?.() ?? []) {
    const [pair] = raw.split(';');
    const eq = pair.indexOf('=');
    session.push({ name: pair.slice(0, eq), value: pair.slice(eq + 1), url: origin });
  }
  await page.close();
  return { status: loginResponse.status, location: loginResponse.headers.get('location'), cookies: session };
}

async function visit(cookies, path, name, width, height, extra) {
  const page = await browser.newPage();
  await page.setCookie(...cookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 1200));
  if (extra) await extra(page);
  const metrics = await page.evaluate(() => ({
    url: location.pathname + location.search,
    title: document.title,
    h1: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
    shop: /ARK Staging Auto Repair/i.test(document.body.innerText),
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 2,
    text: document.body.innerText.replace(/\s+/g, ' ').trim().slice(0, 320),
    mediaTab: Boolean(document.querySelector('#ark-media-workspace-tab')),
    mediaReport: Boolean(document.querySelector('[data-ark-media-report]')),
    leftoverMediaNav: Boolean(document.querySelector('#ark-media-page-links')),
    commsTab: Boolean(document.querySelector('#repair-order-workspace-tab-comms')),
    conversationLinks: Boolean(document.querySelector('#ark-conversation-page-links, #repair-order-workspace-panel-comms a[href*="conversation"], #repair-order-workspace-panel-comms a[href*="intelligence"]')),
    dictation: Boolean(document.querySelector('[data-native-repair-dictation], [data-native-repair-dictation-mic], button[aria-label*="Dictat" i]')),
    phoneJobs: Boolean(document.querySelector('[data-ro-phone-jobs]')),
    printMenu: Boolean(document.querySelector('[data-ro-print-menu]')),
  }));
  if (name) await page.screenshot({ path: `${outDir}/${name}.png` });
  await page.close();
  return { status: response?.status() ?? null, ...metrics };
}

async function inspectRo(cookies, width, height, prefix) {
  const page = await browser.newPage();
  await page.setCookie(...cookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}/app/repair-orders/1`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 1500));
  const commsBtn = await page.$('#repair-order-workspace-tab-comms');
  if (commsBtn) {
    await commsBtn.click();
    await new Promise((resolve) => setTimeout(resolve, 1500));
  }
  const printBtn = await page.$('[data-ro-print-menu] button, [data-ro-print-menu] .dropdown-toggle');
  if (printBtn) {
    await printBtn.click().catch(() => {});
    await new Promise((resolve) => setTimeout(resolve, 400));
  }
  const metrics = await page.evaluate(() => {
    const comms = document.querySelector('#repair-order-workspace-panel-comms');
    const printItems = [...document.querySelectorAll('[data-ro-print-menu] .dropdown-item, [data-ro-print-menu] a')].map((el) => el.textContent.replace(/\s+/g, ' ').trim());
    return {
      url: location.pathname,
      h1: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
      maria: document.body.innerText.includes('Maria Sanchez'),
      odyssey: /Odyssey|Honda/.test(document.body.innerText),
      mediaTab: Boolean(document.querySelector('#ark-media-workspace-tab')),
      mediaTabText: document.querySelector('#ark-media-workspace-tab')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
      mediaReport: Boolean(document.querySelector('[data-ark-media-report]')),
      leftoverMediaNav: Boolean(document.querySelector('#ark-media-page-links')),
      leftoverConversationNav: Boolean(document.querySelector('main > #ark-conversation-page-links, main + #ark-conversation-page-links')),
      commsPanelText: comms?.innerText?.replace(/\s+/g, ' ').trim().slice(0, 280) ?? null,
      conversationInComms: Boolean(comms && /conversation|recording|call|dictation/i.test(comms.innerText)),
      printItems,
      phoneJobsVisible: (() => {
        const el = document.querySelector('[data-ro-phone-jobs]');
        if (!el) return false;
        const style = getComputedStyle(el);
        return style.display !== 'none' && style.visibility !== 'hidden';
      })(),
      overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 2,
    };
  });
  await page.screenshot({ path: `${outDir}/${prefix}-ro.png` });
  await page.close();
  return { status: response?.status() ?? null, ...metrics };
}

async function inspectJob(cookies, width, height, prefix) {
  const page = await browser.newPage();
  await page.setCookie(...cookies);
  await page.setViewport({ width, height, deviceScaleFactor: 1 });
  const response = await page.goto(`${origin}/app/repair-orders/1/jobs/1`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await new Promise((resolve) => setTimeout(resolve, 1500));
  const metrics = await page.evaluate(() => {
    const note = document.querySelector('#job-note-description, [data-job-note-add]');
    const dictation = document.querySelector('[data-native-repair-dictation]');
    const mic = document.querySelector('[data-native-repair-dictation-mic], button[aria-label*="Dictat" i], [data-native-repair-dictation] summary');
    let beside = false;
    if (note && dictation) {
      beside = note.compareDocumentPosition(dictation) & Node.DOCUMENT_POSITION_FOLLOWING
        || Boolean(note.closest('form, .card, .mb-3')?.contains(dictation) === false && dictation.previousElementSibling);
    }
    return {
      url: location.pathname,
      h1: document.querySelector('h1')?.textContent?.replace(/\s+/g, ' ').trim() ?? null,
      noteEditor: Boolean(note),
      dictation: Boolean(dictation),
      mic: Boolean(mic),
      dictationText: dictation?.innerText?.replace(/\s+/g, ' ').trim().slice(0, 160) ?? null,
      besideNotes: Boolean(dictation && note),
      overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 2,
    };
  });
  await page.screenshot({ path: `${outDir}/${prefix}-job.png` });
  await page.close();
  return { status: response?.status() ?? null, ...metrics };
}

const first = await sessionCookies();
const desktop = {
  today: await visit(first.cookies, '/app/today', 'today-desktop', 1440, 1100),
  board: await visit(first.cookies, '/app/shop-board', 'shop-board-desktop', 1440, 1100),
  appointments: await visit(first.cookies, '/app/appointments', 'appointments-desktop', 1440, 1100),
  appointment: await visit(first.cookies, '/app/appointments/9', 'appointment-desktop', 1440, 1100),
  appointmentArrived: await visit(first.cookies, '/app/appointments/8', 'appointment-arrived-desktop', 1440, 1100),
  customer: await visit(first.cookies, '/app/customers/1', 'customer-desktop', 1440, 1100),
  vehicle: await visit(first.cookies, '/app/vehicles/1', 'vehicle-desktop', 1440, 1100),
  workspace: await inspectRo(first.cookies, 1440, 1100, 'workspace-desktop'),
  builder: await visit(first.cookies, '/app/repair-orders/1?view=builder', 'builder-desktop', 1440, 1100),
  inspection: await visit(first.cookies, '/app/repair-orders/1/inspection', 'inspection-desktop', 1440, 1100),
  job: await inspectJob(first.cookies, 1440, 1100, 'job-desktop'),
  recommendations: await visit(first.cookies, '/app/repair-orders/1/jobs/1/recommendations', 'recommendations-desktop', 1440, 1100),
  estimateReview: await visit(first.cookies, '/app/repair-orders/1/estimate-review', 'estimate-review-desktop', 1440, 1100),
  release: await visit(first.cookies, '/app/repair-orders/1/release', 'release-desktop', 1440, 1100),
  inbox: await visit(first.cookies, '/app/communications/inbox', 'inbox-desktop', 1440, 1100),
  media: await visit(first.cookies, '/app/ark-media', 'media-desktop', 1440, 1100),
};
const tablet = {
  today: await visit(first.cookies, '/app/today', 'today-tablet', 768, 1024),
  workspace: await inspectRo(first.cookies, 768, 1024, 'workspace-tablet'),
};
const phone = {
  today: await visit(first.cookies, '/app/today', 'today-phone', 390, 844),
  board: await visit(first.cookies, '/app/shop-board', 'shop-board-phone', 390, 844),
  appointment: await visit(first.cookies, '/app/appointments/9', 'appointment-phone', 390, 844),
  customer: await visit(first.cookies, '/app/customers/1', 'customer-phone', 390, 844),
  vehicle: await visit(first.cookies, '/app/vehicles/1', 'vehicle-phone', 390, 844),
  workspace: await inspectRo(first.cookies, 390, 844, 'workspace-phone'),
  builder: await visit(first.cookies, '/app/repair-orders/1?view=builder', 'builder-phone', 390, 844),
  inspection: await visit(first.cookies, '/app/repair-orders/1/inspection', 'inspection-phone', 390, 844),
  job: await inspectJob(first.cookies, 390, 844, 'job-phone'),
  release: await visit(first.cookies, '/app/repair-orders/1/release', 'release-phone', 390, 844),
  inbox: await visit(first.cookies, '/app/communications/inbox', 'inbox-phone', 390, 844),
};

const isolationPage = await browser.newPage();
await isolationPage.setCookie(...first.cookies);
await isolationPage.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const isolation = await isolationPage.evaluate(() => ({
  stagingShop: /ARK Staging Auto Repair/i.test(document.body.innerText),
  foreignShop: /LugsNPlugs|lugsnplugs/i.test(document.body.innerText),
}));
const foreign = ['Pat History', 'Two Bay', 'Hybrid Fixture'];
const searches = {};
for (const q of [...foreign, 'Maria Sanchez']) {
  const response = await isolationPage.goto(`${origin}/app/customers/search?q=${encodeURIComponent(q)}`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  searches[q] = await isolationPage.evaluate((status) => ({
    status,
    hasMaria: document.body.innerText.includes('Maria Sanchez'),
    snippet: document.body.innerText.replace(/\s+/g, ' ').slice(0, 220),
  }), response?.status() ?? null);
}
const token = await isolationPage.$eval('meta[name="csrf-token"]', (el) => el.content).catch(() => '');
const cookieHeader = first.cookies.map((cookie) => `${cookie.name}=${cookie.value}`).join('; ');
const logoutResponse = await fetch(`${origin}/app/logout`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    Cookie: cookieHeader,
    Referer: `${origin}/app/today`,
  },
  body: new URLSearchParams({ _token: token }),
  redirect: 'manual',
});
await isolationPage.close();

const loggedOut = await browser.newPage();
const loggedOutResponse = await loggedOut.goto(`${origin}/app/today`, { waitUntil: 'domcontentloaded', timeout: 60000 });
const loggedOutUrl = loggedOut.url();
await loggedOut.close();

const second = await sessionCookies();
const afterRelogin = await visit(second.cookies, '/app/today', 'today-relogin', 1440, 1100);
const persist = await visit(second.cookies, '/app/repair-orders/1', 'workspace-relogin', 1440, 1100);

const report = {
  loginStatus: first.status,
  loginLocation: first.location,
  desktop,
  tablet,
  phone,
  isolation,
  searches,
  logoutStatus: logoutResponse.status,
  logoutLocation: logoutResponse.headers.get('location'),
  loggedOutStatus: loggedOutResponse?.status() ?? null,
  loggedOutUrl,
  reloginStatus: second.status,
  reloginLocation: second.location,
  afterRelogin,
  persistMaria: persist.text?.includes('Maria Sanchez') || persist.h1,
};
fs.writeFileSync(`${outDir}/verify.json`, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
