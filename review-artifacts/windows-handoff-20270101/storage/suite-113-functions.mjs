import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-113-staging';
const modeCreds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const liveTenant = 'bd4c4ea4-00d8-4cad-a0d2-3af39a09d5c0';
const fleetTenant = '66084f22-d38c-42bd-a66c-c63a868571c1';
const tunnel = 'http://shop.ark.localhost:8088';
const report = {};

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

const browser = await puppeteer.launch({
    headless: true,
    args: ['--no-sandbox', '--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'],
});

try {
    mapTunnel(fleetTenant);
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    await page.setViewport({ width: 1440, height: 900 });
    await page.goto(tunnel + '/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.type('input[name="email"]', 'owner-c-r25live@example.test');
    await page.type('input[name="password"]', modeCreds.password);
    await Promise.all([
        page.click('button[type="submit"]'),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    if (page.url().includes('/login')) throw new Error('fleet login failed');

    await page.goto(tunnel + '/app/appointments?view=day', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(page);
    report.dayChips = await page.evaluate(() => [...document.querySelectorAll('a, button')].map((el) => el.textContent.replace(/\s+/g, ' ').trim()).filter((text) => /^(Agenda|Unassigned|Truck)/.test(text)));
    await page.screenshot({ path: path.join(out, 'fleet-day-1440.png') });

    await page.goto(tunnel + '/app/schedule?customer=1', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(page);
    await page.screenshot({ path: path.join(out, 'fleet-create-1440.png') });
    await page.$eval('#appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.select('#appointment-starts-time', '14:00');
    const truckValue = await page.evaluate(() => [...document.querySelectorAll('#schedule-truck option')].find((el) => el.textContent.trim() === 'Truck 4')?.value || '');
    if (truckValue) await page.select('#schedule-truck', truckValue);
    await page.$eval('#schedule-concern', (el) => { el.value = 'Suite 113 Truck 4 create'; });
    await Promise.all([
        page.evaluate(() => [...document.querySelectorAll('button[type="submit"]')].find((el) => el.textContent.trim() === 'Schedule')?.click()),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    report.afterCreate = { url: page.url(), text: await page.evaluate(() => document.body.innerText.slice(0, 400)) };
    await page.screenshot({ path: path.join(out, 'fleet-created-1440.png') });
    const createdId = (report.afterCreate.url || '').match(/appointments\/(\d+)/)?.[1] || null;
    report.createdId = createdId;

    await page.goto(tunnel + '/app/schedule?customer=1', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(page);
    await page.$eval('#appointment-starts-date', (el) => { el.value = '2026-12-30'; el.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.select('#appointment-starts-time', '14:00');
    if (truckValue) await page.select('#schedule-truck', truckValue);
    await page.$eval('#schedule-concern', (el) => { el.value = 'Suite 113 Truck 4 overlap'; });
    await Promise.all([
        page.evaluate(() => [...document.querySelectorAll('button[type="submit"]')].find((el) => el.textContent.trim() === 'Schedule')?.click()),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null),
    ]);
    await settle(page);
    report.overlap = await page.evaluate(() => ({
        url: location.href,
        error: document.querySelector('.alert-danger, .invalid-feedback, [role="alert"]')?.textContent.trim() || '',
        text: document.body.innerText.slice(0, 400),
    }));
    await page.screenshot({ path: path.join(out, 'fleet-overlap-1440.png') });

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
        }
        report.reschedule = await page.evaluate(() => document.body.innerText.slice(0, 400));
        await page.screenshot({ path: path.join(out, 'fleet-rescheduled-1440.png') });
        const canceled = await page.evaluate(() => {
            const button = [...document.querySelectorAll('[data-appointment-status-actions] button')].find((el) => /cancel/i.test(el.textContent));
            button?.click();
            return !!button;
        });
        if (canceled) {
            await page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => null);
            await settle(page);
        }
        report.cancel = { clicked: canceled, text: await page.evaluate(() => document.body.innerText.slice(0, 400)) };
        await page.screenshot({ path: path.join(out, 'fleet-canceled-1440.png') });
    }

    await page.goto(tunnel + '/app/settings/shop?section=service-operations', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(page);
    await page.select('#block-resource-type', 'truck');
    await page.evaluate(() => document.querySelector('#block-resource-type')?.dispatchEvent(new Event('change', { bubbles: true })));
    await settle(page);
    const truckOption = await page.evaluate(() => [...document.querySelectorAll('#block-resource-id option')].find((el) => el.textContent.trim() === 'Truck 4')?.value || '');
    if (truckOption) await page.select('#block-resource-id', truckOption);
    await page.$eval('#block-starts', (el) => { el.value = '2026-12-30T08:00'; });
    await page.$eval('#block-ends', (el) => { el.value = '2026-12-30T09:00'; });
    await page.$eval('#block-reason', (el) => { el.value = 'Truck 4 wash'; });
    await Promise.all([
        page.click('form[action*="schedule-blocks"] button[type="submit"]'),
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    await settle(page);
    report.blocked = await page.evaluate(() => ({
        named: document.body.innerText.includes('Truck 4') && document.body.innerText.includes('Truck 4 wash'),
        resourceId: document.body.innerText.includes('Resource id'),
        text: document.body.innerText.slice(0, 500),
    }));
    await page.screenshot({ path: path.join(out, 'fleet-blocked-1440.png'), fullPage: true });
    await context.close();

    mapTunnel('a5e73470-21b3-4fa6-a0c1-d4a9d58dfc19');
    const bay = await browser.createBrowserContext();
    const bayPage = await bay.newPage();
    await bayPage.setViewport({ width: 1440, height: 900 });
    await bayPage.goto(tunnel + '/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await bayPage.type('input[name="email"]', 'owner@ark-staging.invalid');
    await bayPage.type('input[name="password"]', modeCreds.password);
    await Promise.all([
        bayPage.click('button[type="submit"]'),
        bayPage.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    await bayPage.goto(tunnel + '/app/dashboard', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(bayPage);
    report.bayNext = await bayPage.evaluate(() => document.body.innerText.match(/Next opening[^\n]*|The shop is closed[^\n]*/)?.[0] || '');
    await bayPage.goto(tunnel + '/app/appointments?view=day', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(bayPage);
    await bayPage.screenshot({ path: path.join(out, 'twobay-day-1440.png') });
    await bay.close();

    mapTunnel('4b01ac32-ebdc-49c8-b4a4-2d0e03e228bd');
    const solo = await browser.createBrowserContext();
    const soloPage = await solo.newPage();
    await soloPage.setViewport({ width: 1440, height: 900 });
    await soloPage.goto(tunnel + '/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await soloPage.type('input[name="email"]', 'owner-a-r25live@example.test');
    await soloPage.type('input[name="password"]', modeCreds.password);
    await Promise.all([
        soloPage.click('button[type="submit"]'),
        soloPage.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    await soloPage.goto(tunnel + '/app/appointments?view=day', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(soloPage);
    report.soloDay = await soloPage.evaluate(() => document.body.innerText.includes('Unassigned') && /Truck 1/.test(document.body.innerText));
    await soloPage.screenshot({ path: path.join(out, 'solo-day-1440.png') });
    await solo.close();

    mapTunnel('e99155af-ead9-4c3e-b872-cf12ab8921f3');
    const hybrid = await browser.createBrowserContext();
    const hybridPage = await hybrid.newPage();
    await hybridPage.setViewport({ width: 1440, height: 900 });
    await hybridPage.goto(tunnel + '/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await hybridPage.type('input[name="email"]', 'owner-a-r25live@example.test');
    await hybridPage.type('input[name="password"]', modeCreds.password);
    await Promise.all([
        hybridPage.click('button[type="submit"]'),
        hybridPage.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
    ]);
    await hybridPage.goto(tunnel + '/app/appointments?view=day', { waitUntil: 'domcontentloaded', timeout: 60000 });
    await settle(hybridPage);
    report.hybridDay = await hybridPage.evaluate(() => ({
        unassigned: document.body.innerText.includes('Unassigned'),
        bay: document.body.innerText.includes('Bay 1'),
        truck: document.body.innerText.includes('Truck 1'),
    }));
    await hybridPage.screenshot({ path: path.join(out, 'hybrid-day-1440.png') });
    await hybrid.close();
} finally {
    mapTunnel(liveTenant);
    report.restored = ssh("sudo -u postgres psql -d ark_subscriber -Atc \"SELECT tenant_id FROM domains WHERE domain = 'shop.ark.localhost';\"\n").trim();
}

fs.writeFileSync(path.join(out, 'functions.json'), JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, null, 2));
await browser.close();
