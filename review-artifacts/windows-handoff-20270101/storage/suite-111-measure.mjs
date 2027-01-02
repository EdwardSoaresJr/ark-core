import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-111-staging';
fs.mkdirSync(out, { recursive: true });
const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const base = 'https://suite.arksms.com';
const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();

await page.goto(base + '/app/login', { waitUntil: 'networkidle0', timeout: 60000 });
await page.type('input[name="email"]', creds.email);
await page.type('input[name="password"]', creds.password);
await Promise.all([
    page.click('button[type="submit"]'),
    page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }),
]);

async function dismissSetup() {
    await page.evaluate(() => {
        const buttons = [...document.querySelectorAll('button, a')];
        const dismiss = buttons.find((el) => /^dismiss$/i.test((el.textContent || '').trim()));
        dismiss?.click();
        document.getElementById('stancl-setup-prompt')?.remove();
        document.querySelector('.ark-dashboard-setup')?.remove();
    });
    await new Promise((resolve) => setTimeout(resolve, 300));
}

function measureDashboard() {
    const bar = document.querySelector('.ark-phone-bar, nav.ark-bottom-bar, [data-ark-phone-bar]');
    const header = document.querySelector('.ark-topbar');
    const bays = [...document.querySelectorAll('.ark-shop-dashboard__bay')].map((el) => ({
        name: el.querySelector('strong')?.textContent.trim() || '',
        top: Math.round(el.getBoundingClientRect().top),
        bottom: Math.round(el.getBoundingClientRect().bottom),
        text: el.innerText.replace(/\s+/g, ' ').trim().slice(0, 120),
    }));
    const appointments = document.querySelector('[aria-label="Today\'s appointments"]');
    const headerStyle = header ? getComputedStyle(header) : null;
    return {
        heading: [...document.querySelectorAll('h2')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter((text) => /schedule/i.test(text)),
        customers: [...document.querySelectorAll('.ark-shop-dashboard__attention-customer')].map((el) => el.textContent.trim()),
        titles: [...document.querySelectorAll('.ark-shop-dashboard__attention-title, .ark-shop-dashboard__attention-concern')].map((el) => el.textContent.trim()),
        headerTop: header ? Math.round(header.getBoundingClientRect().top) : null,
        headerBottom: header ? Math.round(header.getBoundingClientRect().bottom) : null,
        headerBg: headerStyle ? headerStyle.backgroundColor : null,
        setupVisible: !!document.querySelector('#stancl-setup-prompt, .ark-dashboard-setup') && getComputedStyle(document.querySelector('#stancl-setup-prompt, .ark-dashboard-setup')).display !== 'none',
        shopBoardHeaderButton: [...document.querySelectorAll('a, button')].some((el) => {
            const text = (el.textContent || '').replace(/\s+/g, ' ').trim();
            const box = el.getBoundingClientRect();
            return text === 'Shop Board' && box.width > 0 && box.top < 200;
        }),
        bays,
        barTop: bar ? Math.round(bar.getBoundingClientRect().top) : null,
        appointmentsTop: appointments ? Math.round(appointments.getBoundingClientRect().top) : null,
        nextOpening: document.querySelector('.ark-shop-dashboard__next')?.textContent.trim() || '',
        viewport: { width: window.innerWidth, height: window.innerHeight },
    };
}

const report = {};
for (const width of [390, 360]) {
    const height = width === 390 ? 844 : 740;
    await page.setViewport({ width, height, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
    await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
    await dismissSetup();
    report['dashboard' + width] = await page.evaluate(measureDashboard);
    await page.screenshot({ path: path.join(out, 'dashboard-' + width + '-dismissed.png') });
    await page.evaluate(() => {
        const appointments = document.querySelector('[aria-label="Today\'s appointments"]');
        appointments?.scrollIntoView({ block: 'start' });
    });
    await new Promise((resolve) => setTimeout(resolve, 200));
    report['dashboard' + width + 'scrolled'] = await page.evaluate(measureDashboard);
    await page.screenshot({ path: path.join(out, 'dashboard-' + width + '-appointments.png') });
}

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
await page.goto(base + '/app/workboard', { waitUntil: 'networkidle0', timeout: 60000 });
report.shopBoard390 = await page.evaluate(() => ({
    url: location.href,
    search: !!document.querySelector('input[type="search"], input[name="q"]'),
    checkIn: [...document.querySelectorAll('a, button')].some((el) => /check in/i.test(el.textContent || '') && el.getBoundingClientRect().width > 0),
    filters: [...document.querySelectorAll('button, a')].some((el) => /^filters$/i.test((el.textContent || '').trim()) && el.getBoundingClientRect().width > 0),
    tabs: [...document.querySelectorAll('[data-board-status-tab], .ark-board-status-tab, [role="tab"]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter(Boolean),
}));
await page.screenshot({ path: path.join(out, 'shop-board-390.png') });

await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1, isMobile: false, hasTouch: false });
await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
report.dashboard1440 = await page.evaluate(measureDashboard);
await page.screenshot({ path: path.join(out, 'dashboard-1440-dismissed.png') });

await page.goto(base + '/app/settings/shop?section=service-operations', { waitUntil: 'networkidle0', timeout: 60000 });
report.settings = await page.evaluate(() => ({
    url: location.href,
    mode: document.querySelector('select[name="service_operation_mode"]')?.value || null,
    modeLabel: document.querySelector('select[name="service_operation_mode"] option:checked')?.textContent.trim() || null,
    trucks: [...document.querySelectorAll('[name="truck_name"], .service-truck, [data-service-truck]')].map((el) => el.textContent || el.value),
    bodyHasServiceOperations: document.body.innerText.includes('Service Operations'),
    bodyHasTraditional: document.body.innerText.includes('Traditional bay shop'),
}));
await page.screenshot({ path: path.join(out, 'settings-service-operations-1440.png') });

await page.goto(base + '/app/appointments?view=day', { waitUntil: 'networkidle0', timeout: 60000 });
report.day1440 = await page.evaluate(() => ({
    url: location.href,
    text: document.body.innerText.slice(0, 800),
    hasDay: /\bDay\b/.test(document.body.innerText),
    hasWeek: /\bWeek\b/.test(document.body.innerText),
    resources: [...document.querySelectorAll('a, button, [role="tab"]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter((text) => /bay|truck|agenda|technician/i.test(text)).slice(0, 20),
}));
await page.screenshot({ path: path.join(out, 'appointments-day-1440.png') });

await page.goto(base + '/app/appointments?view=week', { waitUntil: 'networkidle0', timeout: 60000 });
report.week1440 = await page.evaluate(() => ({
    url: location.href,
    hasWeek: /\bWeek\b/.test(document.body.innerText),
    resources: [...document.querySelectorAll('a, button, [role="tab"]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter((text) => /bay|truck|agenda|technician/i.test(text)).slice(0, 20),
}));
await page.screenshot({ path: path.join(out, 'appointments-week-1440.png') });

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
await page.goto(base + '/app/appointments?view=day', { waitUntil: 'networkidle0', timeout: 60000 });
report.day390 = await page.evaluate(() => ({
    url: location.href,
    headerTop: document.querySelector('.ark-topbar') ? Math.round(document.querySelector('.ark-topbar').getBoundingClientRect().top) : null,
    resources: [...document.querySelectorAll('a, button, [role="tab"]')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter((text) => /bay|truck|agenda|technician|day|week/i.test(text)).slice(0, 20),
}));
await page.screenshot({ path: path.join(out, 'appointments-day-390.png') });

fs.writeFileSync(path.join(out, 'measure.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
