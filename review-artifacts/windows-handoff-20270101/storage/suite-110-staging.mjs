import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-110-staging';
fs.mkdirSync(out, { recursive: true });
const creds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const base = 'https://suite.arksms.com';

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();

async function login() {
    await page.goto(base + '/app/login', { waitUntil: 'networkidle0', timeout: 60000 });
    await page.type('input[name="email"]', creds.email);
    await page.type('input[name="password"]', creds.password);
    await Promise.all([
        page.click('button[type="submit"]'),
        page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }),
    ]);
}

async function dismissSetup() {
    await page.evaluate(() => {
        for (const key of Object.keys(localStorage)) {
            if (key.startsWith('ark:dashboard-setup-dismissed:')) localStorage.setItem(key, '1');
        }
        document.querySelector('[data-setup-guide-dismiss], [data-ark-setup-dismiss]')?.click();
        document.getElementById('stancl-setup-prompt')?.remove();
        const slot = document.getElementById('ark-dashboard-setup');
        if (slot) slot.hidden = true;
    });
}

await login();
const report = { url: page.url() };

for (const width of [390, 360]) {
    const height = width === 390 ? 844 : 800;
    await page.setViewport({ width, height, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
    await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
    await dismissSetup();
    await page.reload({ waitUntil: 'networkidle0', timeout: 60000 });
    await dismissSetup();
    report['dashboard' + width] = await page.evaluate(() => {
        const header = document.querySelector('.ark-topbar');
        const customers = [...document.querySelectorAll('.ark-shop-dashboard__attention-customer')].map((el) => el.textContent.trim());
        const titles = [...document.querySelectorAll('.ark-shop-dashboard__attention-title')].map((el) => ({
            text: el.textContent.trim(),
            clamp: getComputedStyle(el).webkitLineClamp,
            whiteSpace: getComputedStyle(el).whiteSpace,
        }));
        const bays = [...document.querySelectorAll('.ark-shop-dashboard__bay strong')].map((el) => el.textContent.trim());
        const bar = document.querySelector('[data-ark-phone-bar]');
        return {
            headerTop: header ? Math.round(header.getBoundingClientRect().top) : null,
            headerBottom: header ? Math.round(header.getBoundingClientRect().bottom) : null,
            customers,
            titles,
            bays,
            barTop: bar ? Math.round(bar.getBoundingClientRect().top) : null,
            bay3Bottom: (() => {
                const rows = [...document.querySelectorAll('.ark-shop-dashboard__bay')];
                const last = rows[rows.length - 1];
                return last ? Math.round(last.getBoundingClientRect().bottom) : null;
            })(),
        };
    });
    await page.screenshot({ path: path.join(out, 'dashboard-' + width + '.png') });

    await page.goto(base + '/app/shop-board?view=cards', { waitUntil: 'networkidle0', timeout: 60000 });
    report['shopBoard' + width] = await page.evaluate(() => {
        const visible = (selector) => {
            const el = document.querySelector(selector);
            if (!el) return false;
            const box = el.getBoundingClientRect();
            const style = getComputedStyle(el);
            return style.display !== 'none' && box.height > 0 && box.width > 0;
        };
        const cards = [...document.querySelectorAll('[data-job-board-kanban-column].is-kanban-column-active .ark-job-board-card')];
        const bar = document.querySelector('[data-ark-phone-bar]');
        const barTop = bar ? bar.getBoundingClientRect().top : window.innerHeight;
        const complete = cards.filter((card) => {
            const box = card.getBoundingClientRect();
            return box.top >= 0 && box.bottom <= barTop + 1;
        });
        return {
            searchVisible: visible('#job-board-search'),
            checkInVisible: visible('.ark-job-board-toolbar-checkin a'),
            filtersVisible: visible('[data-job-board-filter-toggle]'),
            employeeVisible: visible('#job-board-tech'),
            columnSelectVisible: visible('[data-job-board-kanban-column-select]'),
            tabs: [...document.querySelectorAll('[data-job-board-status-tab]')].map((tab) => tab.textContent.replace(/\s+/g, ' ').trim()),
            cardCount: cards.length,
            completeCards: complete.length,
            firstCardTop: cards[0] ? Math.round(cards[0].getBoundingClientRect().top) : null,
            secondCardBottom: cards[1] ? Math.round(cards[1].getBoundingClientRect().bottom) : null,
            barTop: Math.round(barTop),
            firstVehicle: cards[0]?.querySelector('[data-job-board-row-vehicle]')?.textContent?.trim() || null,
            firstStatus: cards[0]?.querySelector('[data-job-board-row-status]')?.textContent?.trim() || null,
            firstTech: cards[0]?.querySelector('[data-job-board-row-technician]')?.textContent?.trim() || null,
            firstNext: cards[0]?.querySelector('[data-job-board-row-attention]')?.textContent?.replace(/\s+/g, ' ').trim() || null,
        };
    });
    await page.screenshot({ path: path.join(out, 'shop-board-' + width + '.png') });
}

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
await page.goto(base + '/app/shop-board?view=cards', { waitUntil: 'networkidle0', timeout: 60000 });
const functions = {};

await page.click('[data-job-board-filter-toggle]');
functions.filters = await page.evaluate(() => ({
    open: document.querySelector('[data-job-board-filter-drawer]')?.classList.contains('is-open') === true,
    employeeVisible: (() => {
        const el = document.querySelector('#job-board-tech');
        return Boolean(el && el.getBoundingClientRect().height > 0);
    })(),
    searchButton: Boolean(document.querySelector('.ark-job-board-toolbar-search-btn button')),
}));
await page.screenshot({ path: path.join(out, 'shop-board-filters-390.png') });
await page.select('#job-board-tech', await page.$eval('#job-board-tech', (el) => el.options[1]?.value || ''));
await page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }).catch(() => null);
functions.filterApplied = page.url();
await page.goto(base + '/app/shop-board?view=cards', { waitUntil: 'networkidle0', timeout: 60000 });

const tabs = await page.$$eval('[data-job-board-status-tab]', (nodes) => nodes.map((node) => node.getAttribute('data-job-board-status-tab')));
functions.tabs = [];
for (const key of tabs) {
    await page.click('[data-job-board-status-tab="' + key + '"]');
    functions.tabs.push(await page.evaluate((tabKey) => ({
        key: tabKey,
        active: document.querySelector('[data-job-board-kanban-column].is-kanban-column-active')?.getAttribute('data-job-board-kanban-column') || null,
    }), key));
}
await page.screenshot({ path: path.join(out, 'shop-board-tab-390.png') });

await page.click('[data-job-board-layout-option="list"]');
await new Promise((resolve) => setTimeout(resolve, 1200));
functions.list = await page.evaluate(() => document.querySelector('[data-job-board]')?.getAttribute('data-job-board-effective-layout') || document.querySelector('[data-job-board]')?.getAttribute('data-job-board-layout'));
await page.screenshot({ path: path.join(out, 'shop-board-list-390.png') });
await page.click('[data-job-board-layout-option="cards"]');
await new Promise((resolve) => setTimeout(resolve, 1200));
functions.cards = await page.evaluate(() => document.querySelector('[data-job-board]')?.getAttribute('data-job-board-effective-layout') || document.querySelector('[data-job-board]')?.getAttribute('data-job-board-layout'));

const query = await page.$eval('[data-job-board-row-vehicle]', (el) => el.textContent.trim().split(' ').slice(-1)[0] || 'Ford').catch(() => 'a');
await page.click('#job-board-search', { clickCount: 3 });
await page.type('#job-board-search', query);
await Promise.all([
    page.keyboard.press('Enter'),
    page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }).catch(() => null),
]);
functions.search = { query, url: page.url() };
await page.screenshot({ path: path.join(out, 'shop-board-search-390.png') });

await page.goto(base + '/app/shop-board?view=cards', { waitUntil: 'networkidle0', timeout: 60000 });
const checkIn = await page.$('.ark-job-board-toolbar-checkin a');
functions.checkInHref = checkIn ? await page.evaluate((el) => el.href, checkIn) : null;
if (checkIn) {
    await Promise.all([
        checkIn.click(),
        page.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }),
    ]);
    functions.checkInUrl = page.url();
    await page.screenshot({ path: path.join(out, 'shop-board-checkin-390.png') });
}

await page.goto(base + '/app/shop-board?view=cards', { waitUntil: 'networkidle0', timeout: 60000 });
const roHref = await page.evaluate(() => document.querySelector('[data-job-board-kanban-column].is-kanban-column-active [data-job-board-row-vehicle]')?.getAttribute('href') || null);
if (roHref) {
    await page.goto(new URL(roHref, base).href, { waitUntil: 'networkidle0', timeout: 60000 });
    await new Promise((resolve) => setTimeout(resolve, 1500));
}
functions.openRo = {
    url: page.url(),
    hasRo: await page.evaluate(() => /RO #|Repair order/i.test(document.body.innerText)),
};
await page.screenshot({ path: path.join(out, 'shop-board-open-ro-390.png') });

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
await page.click('.ark-topbar-hamburger, [data-bs-toggle="collapse"]');
await new Promise((resolve) => setTimeout(resolve, 600));
report.more = await page.evaluate(() => {
    const header = document.querySelector('.ark-topbar');
    const menu = document.querySelector('#ark-sidebar-menu');
    return {
        headerTop: header ? Math.round(header.getBoundingClientRect().top) : null,
        menuTop: menu ? Math.round(menu.getBoundingClientRect().top) : null,
        menuShown: menu ? menu.classList.contains('show') : false,
    };
});
await page.screenshot({ path: path.join(out, 'header-more-390.png') });

await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1 });
await page.goto(base + '/app/dashboard', { waitUntil: 'networkidle0', timeout: 60000 });
report.desktopDashboard = await page.evaluate(() => ({
    shopBoardButton: [...document.querySelectorAll('a, button')].some((el) => /shop board/i.test(el.textContent || '') && el.getBoundingClientRect().width > 0),
    phoneBarHidden: !document.querySelector('[data-ark-phone-bar]') || getComputedStyle(document.querySelector('[data-ark-phone-bar]')).display === 'none',
}));
await page.screenshot({ path: path.join(out, 'dashboard-1440.png') });
await page.goto(base + '/app/shop-board?view=cards', { waitUntil: 'networkidle0', timeout: 60000 });
report.desktopBoard = await page.evaluate(() => ({
    employeeVisible: Boolean(document.querySelector('#job-board-tech')?.getBoundingClientRect().height),
    filtersToggleVisible: (() => {
        const el = document.querySelector('[data-job-board-filter-toggle]');
        return Boolean(el && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 0);
    })(),
    columns: document.querySelectorAll('[data-job-board-kanban-column]').length,
}));
await page.screenshot({ path: path.join(out, 'shop-board-1440.png') });

report.functions = functions;
fs.writeFileSync(path.join(out, 'staging.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
