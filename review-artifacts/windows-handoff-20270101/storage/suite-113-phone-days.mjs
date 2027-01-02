import puppeteer from 'puppeteer';
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';

const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-113-staging';
const modeCreds = JSON.parse(fs.readFileSync('C:/Users/edwar/.ark-native-secrets/ark-staging-ss-modes.json', 'utf8'));
const liveTenant = 'bd4c4ea4-00d8-4cad-a0d2-3af39a09d5c0';
const shops = [
    { key: 'twobay', tenant: 'a5e73470-21b3-4fa6-a0c1-d4a9d58dfc19', email: 'owner@ark-staging.invalid' },
    { key: 'solo', tenant: '4b01ac32-ebdc-49c8-b4a4-2d0e03e228bd', email: 'owner-a-r25live@example.test' },
    { key: 'fleet', tenant: '66084f22-d38c-42bd-a66c-c63a868571c1', email: 'owner-c-r25live@example.test' },
    { key: 'hybrid', tenant: 'e99155af-ead9-4c3e-b872-cf12ab8921f3', email: 'owner-a-r25live@example.test' },
];
const tunnel = 'http://shop.ark.localhost:8088';

function ssh(script) {
    const file = 'C:/Users/edwar/AppData/Local/Temp/ark-ss-swap.sh';
    fs.writeFileSync(file, script.replace(/\r\n/g, '\n'));
    return execFileSync('ssh', ['ark-staging-01', 'bash', '-s'], { input: fs.readFileSync(file), encoding: 'utf8' });
}
function mapTunnel(tenantId) {
    ssh(`sudo -u postgres psql -d ark_subscriber -v ON_ERROR_STOP=1 -c "UPDATE domains SET tenant_id = '${tenantId}', updated_at = NOW() WHERE domain = 'shop.ark.localhost';"\n`);
}

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox', '--host-resolver-rules=MAP shop.ark.localhost 127.0.0.1'] });
try {
    for (const shop of shops) {
        mapTunnel(shop.tenant);
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        await page.setViewport({ width: 390, height: 844, deviceScaleFactor: 1, isMobile: true, hasTouch: true });
        await page.goto(tunnel + '/app/login', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await page.type('input[name="email"]', shop.email);
        await page.type('input[name="password"]', modeCreds.password);
        await Promise.all([
            page.click('button[type="submit"]'),
            page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }),
        ]);
        await page.goto(tunnel + '/app/appointments?view=day', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await new Promise((resolve) => setTimeout(resolve, 700));
        await page.screenshot({ path: path.join(out, shop.key + '-day-390.png') });
        await page.goto(tunnel + '/app/appointments?view=week', { waitUntil: 'domcontentloaded', timeout: 60000 });
        await new Promise((resolve) => setTimeout(resolve, 700));
        await page.screenshot({ path: path.join(out, shop.key + '-week-390.png') });
        await context.close();
    }
} finally {
    mapTunnel(liveTenant);
}
await browser.close();
console.log('phone recapture done');
