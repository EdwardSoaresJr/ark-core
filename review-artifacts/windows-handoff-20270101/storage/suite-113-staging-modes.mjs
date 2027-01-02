import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-113-staging';
fs.mkdirSync(out, { recursive: true });
const liveCreds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-01-owner.json', 'utf8'));
const modeCreds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const liveTenant = 'bd4c4ea4-00d8-4cad-a0d2-3af39a09d5c0';
const shops = [
    { key: 'twobay', tenant: 'a5e73470-21b3-4fa6-a0c1-d4a9d58dfc19', email: liveCreds.email, password: modeCreds.password },
    { key: 'solo', tenant: '4b01ac32-ebdc-49c8-b4a4-2d0e03e228bd', email: 'owner-a-r25live@example.test', password: modeCreds.password },
    { key: 'fleet', tenant: '66084f22-d38c-42bd-a66c-c63a868571c1', email: 'owner-c-r25live@example.test', password: modeCreds.password },
    { key: 'hybrid', tenant: 'e99155af-ead9-4c3e-b872-cf12ab8921f3', email: 'owner-a-r25live@example.test', password: modeCreds.password },
];
const tunnel = 'http://shop.ark.localhost:8088';
const report = { live: {}, modes: {}, functions: {} };

function ssh(script) {
    const file = 'C:/Users/edwar/AppData/Local/Temp/ark-ss-swap.sh';
    fs.writeFileSync(file, script.replace(/\r\n/g, '\n'));
    return execFileSync('ssh', ['ark-staging-01', 'bash', '-s'], {
        input: fs.readFileSync(file),
        encoding: 'utf8',
    });
}

function mapTunnel(tenantId) {
    ssh(`sudo -u postgres psql -d ark_subscriber -v ON_ERROR_STOP=1 -c "UPDATE domains SET tenant_id = '${tenantId}', updated_at = NOW() WHERE domain = 'shop.ark.localhost';"\n`);
}

async function settle(page) {
    await new Promise((resolve) => setTimeout(resolve, 700));
}

async function login(page, base, email, password) {
    await page.goto(base + '/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
    const emailField = await page.$('input[name="email"]');
    if (!emailField) {
        throw new Error('login missing on ' + page.url() + ' ' + (await page.evaluate(() => document.body?.innerText || '')).slice(0, 180));
    }
    await page.type('input[name="email"]', email);
    await page.type('input[name="password"]', password);
    await Promise.all([
        page.click('button[type="submit"]'),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    if (page.url().includes('/login')) {
        throw new Error('login stayed on ' + page.url() + ' ' + (await page.evaluate(() => document.body?.innerText || '')).slice(0, 180));
    }
}

async function captureShop(page, base, key) {
    const shopReport = {};
    for (const width of [1440, 390]) {
        const height = width === 390 ? 844 : 900;
        await page.setViewport({ width, height, deviceScaleFactor: 1, isMobile: width < 700, hasTouch: width < 700 });
        await page.goto(base + '/app/dashboard', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await settle(page);
        shopReport['dashboard' + width] = await page.evaluate(() => ({
            heading: document.body.innerText.includes('Service Schedule'),
            trucks: /Truck \d/.test(document.body.innerText),
            bays: [...document.querySelectorAll('.ark-shop-dashboard__bay strong')].map((el) => el.textContent.trim()),
            next: document.querySelector('.ark-shop-dashboard__next')?.textContent.trim()
                || (document.body.innerText.match(/The shop is closed[^\n]*|Next opening[^\n]*/)?.[0] ?? ''),
            reminder: document.body.innerText.includes('Finish setting up your shop') || document.body.innerText.includes('Finish shop setup'),
            dismiss: [...document.querySelectorAll('button')].some((el) => el.textContent.trim() === 'Dismiss'),
        }));
        await page.screenshot({ path: path.join(out, key + '-dashboard-' + width + '.png') });

        await page.goto(base + '/app/appointments?view=day', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await settle(page);
        shopReport['day' + width] = await page.evaluate(() => ({
            chips: [...document.querySelectorAll('[data-schedule-lenses] a')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()),
            unassigned: document.body.innerText.includes('Unassigned'),
            hasTrucks: /\bTruck\b/.test(document.body.innerText),
        }));
        await page.screenshot({ path: path.join(out, key + '-day-' + width + '.png') });

        await page.goto(base + '/app/appointments?view=week', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await settle(page);
        shopReport['week' + width] = await page.evaluate(() => ({
            allocate: [...document.querySelectorAll('[aria-label="Week Allocation"] a')].map((el) => el.textContent.trim()),
        }));
        await page.screenshot({ path: path.join(out, key + '-week-' + width + '.png') });

        if ((shopReport['week' + width].allocate || []).includes('Trucks')) {
            await page.goto(base + '/app/appointments?view=week&allocate=truck', { waitUntil: 'domcontentloaded', timeout: 60000 });
            await settle(page);
            shopReport['weekTrucks' + width] = await page.evaluate(() => ({
                unassigned: document.body.innerText.includes('Unassigned'),
                trucks: [...document.body.innerText.matchAll(/Truck \d/g)].map((m) => m[0]),
            }));
            await page.screenshot({ path: path.join(out, key + '-week-trucks-' + width + '.png') });
        }
        if ((shopReport['week' + width].allocate || []).includes('Bays')) {
            await page.goto(base + '/app/appointments?view=week&allocate=workstation', { waitUntil: 'domcontentloaded', timeout: 60000 });
            await settle(page);
            await page.screenshot({ path: path.join(out, key + '-week-bays-' + width + '.png') });
        }
    }

    await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1, isMobile: false });
    await page.goto(base + '/app/settings/shop?section=service-operations', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(page);
    shopReport.settings = await page.evaluate(() => ({
        mode: document.querySelector('select[name="service_operation_mode"] option:checked')?.textContent.trim() || null,
        resourceId: document.body.innerText.includes('Resource id'),
        names: [...document.querySelectorAll('#block-resource-id option')].map((el) => el.textContent.trim()).filter((text) => text && text !== 'Choose a name'),
        types: [...document.querySelectorAll('#block-resource-type option')].map((el) => el.textContent.trim()),
    }));
    await page.screenshot({ path: path.join(out, key + '-settings-1440.png'), fullPage: true });
    return shopReport;
}

const browser = await puppeteer.launch({
    headless: true,
    args: ['--no-sandbox', '--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});

try {
    mapTunnel(liveTenant);
    const liveContext = await browser.createBrowserContext();
    const livePage = await liveContext.newPage();
    await login(livePage, 'https://suite.arksms.com', liveCreds.email, liveCreds.password);
    report.live = await captureShop(livePage, 'https://suite.arksms.com', 'live');
    await livePage.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
    await livePage.goto('https://suite.arksms.com/app/shop-board', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(livePage);
    await livePage.screenshot({ path: path.join(out, 'live-shop-board-390.png') });
    await liveContext.close();

    for (const shop of shops) {
        mapTunnel(shop.tenant);
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        await login(page, tunnel, shop.email, shop.password);
        report.modes[shop.key] = await captureShop(page, tunnel, shop.key);
        report.modes[shop.key].urlAfterLogin = page.url();

        if (shop.key === 'fleet') {
            await page.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1, isMobile: false });
            await page.goto(tunnel + '/app/schedule?customer=1', { waitUntil: 'domcontentloaded', timeout: 60000 });
            await settle(page);
            report.functions.createForm = await page.evaluate(() => ({
                url: location.href,
                hasTruck: !!document.querySelector('#schedule-truck'),
                trucks: [...document.querySelectorAll('#schedule-truck option')].map((el) => el.textContent.trim()),
                hasConcern: !!document.querySelector('#schedule-concern'),
            }));
            await page.screenshot({ path: path.join(out, 'fleet-create-1440.png') });
            if (report.functions.createForm.hasConcern) {
                await page.$eval('#appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); });
                await page.select('#appointment-starts-time', '14:00');
                const truckValue = await page.evaluate(() => {
                    const option = [...document.querySelectorAll('#schedule-truck option')].find((el) => el.textContent.trim() === 'Truck 4');
                    return option ? option.value : '';
                });
                if (truckValue) await page.select('#schedule-truck', truckValue);
                await page.$eval('#schedule-concern', (el) => { el.value = 'Suite 113 Truck 4 create'; });
                await Promise.all([
                    page.evaluate(() => [...document.querySelectorAll('button[type="submit"]')].find((el) => el.textContent.trim() === 'Schedule')?.click()),
                    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
                ]);
                report.functions.afterCreate = { url: page.url(), text: await page.evaluate(() => document.body.innerText.slice(0, 400)) };
                await page.screenshot({ path: path.join(out, 'fleet-created-1440.png') });
            }
            const createdId = (report.functions.afterCreate?.url || '').match(/appointments\/(\d+)/)?.[1] || null;
            report.functions.createdId = createdId;

            await page.goto(tunnel + '/app/schedule?customer=1', { waitUntil: 'domcontentloaded', timeout: 60000 });
            await settle(page);
            if (await page.$('#schedule-concern')) {
                await page.$eval('#appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); });
                await page.select('#appointment-starts-time', '14:00');
                const truckValue = await page.evaluate(() => {
                    const option = [...document.querySelectorAll('#schedule-truck option')].find((el) => el.textContent.trim() === 'Truck 4');
                    return option ? option.value : '';
                });
                if (truckValue) await page.select('#schedule-truck', truckValue);
                await page.$eval('#schedule-concern', (el) => { el.value = 'Suite 113 Truck 4 overlap'; });
                await Promise.all([
                    page.evaluate(() => [...document.querySelectorAll('button[type="submit"]')].find((el) => el.textContent.trim() === 'Schedule')?.click()),
                    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null),
                ]);
                await settle(page);
                report.functions.overlap = await page.evaluate(() => ({
                    url: location.href,
                    error: document.querySelector('.alert-danger, .invalid-feedback, [role="alert"]')?.textContent.trim() || '',
                    textHasOverlap: /overlap|already booked|already/i.test(document.body.innerText),
                    snippet: document.body.innerText.slice(0, 350),
                }));
                await page.screenshot({ path: path.join(out, 'fleet-overlap-1440.png') });
            }

            if (createdId) {
                await page.goto(tunnel + '/app/appointments/' + createdId, { waitUntil: 'domcontentloaded', timeout: 60000 });
                await settle(page);
                const editor = await page.$('[data-appointment-editor] summary');
                if (editor) {
                    await editor.click();
                    await settle(page);
                    await page.$eval('[data-appointment-editor] #appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); });
                    await page.select('[data-appointment-editor] #appointment-starts-time', '15:00');
                    await Promise.all([
                        page.click('[data-appointment-editor] button[type="submit"]'),
                        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
                    ]);
                    report.functions.reschedule = await page.evaluate(() => document.body.innerText.slice(0, 350));
                    await page.screenshot({ path: path.join(out, 'fleet-rescheduled-1440.png') });
                }
                const canceled = await page.evaluate(() => {
                    const button = [...document.querySelectorAll('[data-appointment-status-actions] button')].find((el) => /cancel/i.test(el.textContent));
                    button?.click();
                    return !!button;
                });
                if (canceled) {
                    await page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null);
                    await settle(page);
                }
                report.functions.cancel = {
                    clicked: canceled,
                    text: await page.evaluate(() => document.body.innerText.slice(0, 350)),
                };
                await page.screenshot({ path: path.join(out, 'fleet-canceled-1440.png') });
            }

            await page.goto(tunnel + '/app/settings/shop?section=service-operations', { waitUntil: 'domcontentloaded', timeout: 60000 });
            await settle(page);
            await page.select('#block-resource-type', 'truck');
            await page.evaluate(() => document.querySelector('#block-resource-type')?.dispatchEvent(new Event('change', { bubbles: true })));
            await settle(page);
            const truckOption = await page.evaluate(() => {
                const option = [...document.querySelectorAll('#block-resource-id option')].find((el) => el.textContent.trim() === 'Truck 4');
                return option ? option.value : '';
            });
            if (truckOption) await page.select('#block-resource-id', truckOption);
            await page.$eval('#block-starts', (el) => { el.value = '2026-12-30T08:00'; });
            await page.$eval('#block-ends', (el) => { el.value = '2026-12-30T09:00'; });
            await page.$eval('#block-reason', (el) => { el.value = 'Truck 4 wash'; });
            await Promise.all([
                page.click('form[action*="schedule-blocks"] button[type="submit"]'),
                page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
            ]);
            await settle(page);
            report.functions.blocked = await page.evaluate(() => ({
                named: document.body.innerText.includes('Truck 4') && document.body.innerText.includes('Truck 4 wash'),
                resourceId: document.body.innerText.includes('Resource id'),
            }));
            await page.screenshot({ path: path.join(out, 'fleet-blocked-1440.png'), fullPage: true });
        }

        await context.close();
    }
} finally {
    mapTunnel(liveTenant);
    report.restored = ssh("sudo -u postgres psql -d ark_subscriber -Atc \"SELECT tenant_id FROM domains WHERE domain = 'shop.ark.localhost';\"\n").trim();
}

fs.writeFileSync(path.join(out, 'suite-113.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
