import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-110-isolation';
fs.mkdirSync(out, { recursive: true });

const browser = await puppeteer.launch({
    headless: true,
    args: ['--no-sandbox'],
});

async function login(page) {
    await page.goto('http://127.0.0.1:8100/app/login', { waitUntil: 'networkidle0' });
    await page.type('input[name="email"]', 'admin@ark.test');
    await page.type('input[name="password"]', 'password');
    await Promise.all([
        page.click('button[type="submit"]'),
        page.waitForNavigation({ waitUntil: 'networkidle0' }),
    ]);
}

async function dismissSetup(page) {
    await page.evaluate(() => {
        const key = Object.keys(localStorage).find((item) => item.startsWith('ark:dashboard-setup-dismissed:'));
        if (key) localStorage.setItem(key, '1');
        document.querySelector('[data-ark-setup-dismiss], #stancl-setup-prompt button, .ark-dashboard-setup button')?.click();
        const prompt = document.getElementById('stancl-setup-prompt');
        if (prompt) prompt.remove();
        const slot = document.getElementById('ark-dashboard-setup');
        if (slot) slot.hidden = true;
    });
}

function rect(el) {
    if (!el) return null;
    const box = el.getBoundingClientRect();
    return { top: Math.round(box.top), bottom: Math.round(box.bottom), height: Math.round(box.height), width: Math.round(box.width) };
}

const page = await browser.newPage();
await login(page);

const report = {};

for (const width of [390, 360]) {
    const height = width === 390 ? 844 : 800;
    await page.setViewport({ width, height, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
    await page.goto('http://127.0.0.1:8100/app/dashboard', { waitUntil: 'networkidle0' });
    await dismissSetup(page);
    await page.reload({ waitUntil: 'networkidle0' });
    await dismissSetup(page);

    report[`dashboard${width}`] = await page.evaluate(() => {
        const header = document.querySelector('.ark-phone-bar, [data-ark-phone-header], header, .navbar');
        const topbar = document.querySelector('[data-ark-phone-bar]')?.previousElementSibling
            || document.querySelector('.ark-topbar, .page-header, header.navbar');
        const dark = [...document.querySelectorAll('header, .navbar, [class*="topbar"]')].map((el) => {
            const box = el.getBoundingClientRect();
            return { cls: el.className, top: Math.round(box.top), bottom: Math.round(box.bottom), height: Math.round(box.height) };
        }).filter((item) => item.height > 0 && item.top < 120);
        const titles = [...document.querySelectorAll('.ark-shop-dashboard__attention-title')].map((el) => ({
            text: el.textContent.trim(),
            lines: Math.round(el.getBoundingClientRect().height / parseFloat(getComputedStyle(el).lineHeight || '18')),
            clamp: getComputedStyle(el).webkitLineClamp,
            whiteSpace: getComputedStyle(el).whiteSpace,
        }));
        const customers = [...document.querySelectorAll('.ark-shop-dashboard__attention-customer')].map((el) => ({
            text: el.textContent.trim(),
            visible: el.getBoundingClientRect().height > 0 && getComputedStyle(el).display !== 'none',
            overflow: getComputedStyle(el).textOverflow,
            whiteSpace: getComputedStyle(el).whiteSpace,
        }));
        const bays = [...document.querySelectorAll('.ark-shop-dashboard__bay')].map((el) => ({
            name: el.querySelector('strong')?.textContent?.trim() || '',
            top: Math.round(el.getBoundingClientRect().top),
            bottom: Math.round(el.getBoundingClientRect().bottom),
        }));
        const bar = document.querySelector('[data-ark-phone-bar]');
        return {
            dark,
            titles,
            customers,
            bays,
            barTop: bar ? Math.round(bar.getBoundingClientRect().top) : null,
            bodyTop: Math.round(document.body.getBoundingClientRect().top),
        };
    });
    await page.screenshot({ path: path.join(out, `dashboard-${width}.png`) });

    await page.goto('http://127.0.0.1:8100/app/shop-board?view=cards', { waitUntil: 'networkidle0' });
    report[`shopBoard${width}`] = await page.evaluate(() => {
        const visible = (selector) => {
            const el = document.querySelector(selector);
            if (!el) return false;
            const style = getComputedStyle(el);
            const box = el.getBoundingClientRect();
            return style.display !== 'none' && style.visibility !== 'hidden' && box.height > 0 && box.width > 0;
        };
        const cards = [...document.querySelectorAll('.ark-job-board-kanban-column.is-kanban-column-active .ark-job-board-card, [data-job-board-kanban-column].is-kanban-column-active .ark-job-board-card')];
        const bar = document.querySelector('[data-ark-phone-bar]');
        const barTop = bar ? bar.getBoundingClientRect().top : window.innerHeight;
        const complete = cards.filter((card) => {
            const box = card.getBoundingClientRect();
            return box.top >= 0 && box.bottom <= barTop + 1 && box.height > 40;
        });
        const first = cards[0];
        return {
            searchVisible: visible('#job-board-search'),
            checkInVisible: visible('[data-ark-workspace="off"], .ark-job-board-toolbar-checkin a'),
            filtersVisible: visible('[data-job-board-filter-toggle]'),
            employeeVisible: visible('#job-board-tech'),
            columnSelectVisible: visible('[data-job-board-kanban-column-select]'),
            statusTabs: [...document.querySelectorAll('[data-job-board-status-tab]')].map((tab) => tab.textContent.replace(/\s+/g, ' ').trim()),
            listVisible: visible('[data-job-board-layout-option="list"]'),
            cardsVisible: visible('[data-job-board-layout-option="cards"]'),
            cardCount: cards.length,
            completeCards: complete.length,
            firstCardTop: first ? Math.round(first.getBoundingClientRect().top) : null,
            secondCardBottom: cards[1] ? Math.round(cards[1].getBoundingClientRect().bottom) : null,
            barTop: Math.round(barTop),
            vehicleFirst: first ? first.querySelector('[data-job-board-row-vehicle]')?.textContent?.trim() : null,
            status: first ? first.querySelector('[data-job-board-row-status]')?.textContent?.trim() : null,
            tech: first ? first.querySelector('[data-job-board-row-technician]')?.textContent?.trim() : null,
            next: first ? first.querySelector('[data-job-board-row-attention]')?.textContent?.replace(/\s+/g, ' ').trim() : null,
        };
    });
    await page.screenshot({ path: path.join(out, `shop-board-${width}.png`) });
}

await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
await page.goto('http://127.0.0.1:8100/app/shop-board?view=cards', { waitUntil: 'networkidle0' });

const functions = {};
await page.click('[data-job-board-filter-toggle]');
functions.filtersOpen = await page.evaluate(() => {
    const drawer = document.querySelector('[data-job-board-filter-drawer]');
    return {
        open: drawer?.classList.contains('is-open') === true,
        employee: Boolean(document.querySelector('#job-board-tech')),
        employeeVisible: (() => {
            const el = document.querySelector('#job-board-tech');
            if (!el) return false;
            const box = el.getBoundingClientRect();
            return box.height > 0 && getComputedStyle(el).display !== 'none';
        })(),
        searchButton: Boolean(document.querySelector('.ark-job-board-toolbar-search-btn button')),
    };
});
await page.screenshot({ path: path.join(out, 'shop-board-filters-390.png') });
await page.click('[data-job-board-filter-close]');

const tabs = await page.$$eval('[data-job-board-status-tab]', (nodes) => nodes.map((node) => node.getAttribute('data-job-board-status-tab')));
functions.tabs = [];
for (const key of tabs) {
    await page.click(`[data-job-board-status-tab="${key}"]`);
    const state = await page.evaluate((tabKey) => {
        const active = document.querySelector('[data-job-board-kanban-column].is-kanban-column-active');
        return {
            key: tabKey,
            active: active?.getAttribute('data-job-board-kanban-column') || null,
            selected: document.querySelector(`[data-job-board-status-tab="${tabKey}"]`)?.getAttribute('aria-selected'),
        };
    }, key);
    functions.tabs.push(state);
}

await page.click('[data-job-board-layout-option="list"]');
await page.waitForNetworkIdle({ idleTime: 400 }).catch(() => {});
await new Promise((resolve) => setTimeout(resolve, 800));
functions.list = await page.evaluate(() => ({
    layout: document.querySelector('[data-job-board]')?.getAttribute('data-job-board-effective-layout')
        || document.querySelector('[data-job-board]')?.getAttribute('data-job-board-layout'),
    listVisible: Boolean(document.querySelector('[data-job-board-view="list"]')),
    laneTabs: document.querySelectorAll('.ark-job-board-lane-tabs__tab').length,
}));
await page.screenshot({ path: path.join(out, 'shop-board-list-390.png') });

await page.click('[data-job-board-layout-option="cards"]');
await new Promise((resolve) => setTimeout(resolve, 800));
functions.cards = await page.evaluate(() => document.querySelector('[data-job-board]')?.getAttribute('data-job-board-effective-layout')
    || document.querySelector('[data-job-board]')?.getAttribute('data-job-board-layout'));

await page.type('#job-board-search', 'RO');
await Promise.all([
    page.keyboard.press('Enter'),
    page.waitForNavigation({ waitUntil: 'networkidle0' }).catch(() => null),
]);
functions.search = await page.evaluate(() => ({
    url: location.href,
    query: document.querySelector('#job-board-search')?.value || '',
}));

await page.goto('http://127.0.0.1:8100/app/shop-board?view=cards', { waitUntil: 'networkidle0' });
const checkIn = await page.$('.ark-job-board-toolbar-checkin a');
functions.checkInHref = checkIn ? await page.evaluate((el) => el.getAttribute('href'), checkIn) : null;
if (checkIn) {
    await Promise.all([
        checkIn.click(),
        page.waitForNavigation({ waitUntil: 'networkidle0' }),
    ]);
    functions.checkInUrl = page.url();
}

await page.goto('http://127.0.0.1:8100/app/shop-board?view=cards', { waitUntil: 'networkidle0' });
const roHref = await page.evaluate(() => {
    const link = document.querySelector('.ark-job-board-kanban-column.is-kanban-column-active [data-job-board-row-vehicle], .ark-job-board-kanban-column.is-kanban-column-active [data-job-board-row-ro]');
    return link?.getAttribute('href') || null;
});
if (roHref) {
    await page.goto(new URL(roHref, 'http://127.0.0.1:8100').href, { waitUntil: 'networkidle0' });
    await new Promise((resolve) => setTimeout(resolve, 1000));
}
functions.openRo = {
    url: page.url(),
    title: await page.title(),
    hasRo: await page.evaluate(() => /repair order|RO #/i.test(document.body.innerText)),
};
await page.screenshot({ path: path.join(out, 'shop-board-open-ro-390.png') });

await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1 });
await page.goto('http://127.0.0.1:8100/app/dashboard', { waitUntil: 'networkidle0' });
report.desktopDashboard = await page.evaluate(() => ({
    phoneBar: Boolean(document.querySelector('[data-ark-phone-bar]') && getComputedStyle(document.querySelector('[data-ark-phone-bar]')).display !== 'none'),
    shopBoardButton: [...document.querySelectorAll('a, button')].some((el) => /shop board/i.test(el.textContent || '') && el.getBoundingClientRect().height > 0),
    attentionLink: Boolean(document.querySelector('.ark-shop-dashboard__attention-link') && getComputedStyle(document.querySelector('.ark-shop-dashboard__attention-link')).display !== 'none'),
    phoneAttention: document.querySelector('.ark-shop-dashboard__attention-phone')
        ? getComputedStyle(document.querySelector('.ark-shop-dashboard__attention-phone')).display
        : null,
    sidebar: (() => {
        const side = document.querySelector('.navbar-vertical');
        if (!side) return null;
        const box = side.getBoundingClientRect();
        return { width: Math.round(box.width), height: Math.round(box.height) };
    })(),
}));
await page.screenshot({ path: path.join(out, 'dashboard-1440.png') });

await page.goto('http://127.0.0.1:8100/app/shop-board?view=cards', { waitUntil: 'networkidle0' });
report.desktopBoard = await page.evaluate(() => ({
    employeeVisible: (() => {
        const el = document.querySelector('#job-board-tech');
        if (!el) return false;
        const box = el.getBoundingClientRect();
        return box.height > 0 && getComputedStyle(el).visibility !== 'hidden';
    })(),
    filtersToggle: (() => {
        const el = document.querySelector('[data-job-board-filter-toggle]');
        if (!el) return false;
        return getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 0;
    })(),
    statusTabs: (() => {
        const el = document.querySelector('[data-job-board-status-tabs]');
        if (!el) return false;
        return getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 0;
    })(),
    columns: document.querySelectorAll('[data-job-board-kanban-column]').length,
    searchButton: (() => {
        const el = document.querySelector('.ark-job-board-toolbar-search-btn');
        if (!el) return false;
        return el.getBoundingClientRect().height > 0;
    })(),
}));
await page.screenshot({ path: path.join(out, 'shop-board-1440.png') });

report.functions = functions;
fs.writeFileSync(path.join(out, 'isolation.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
