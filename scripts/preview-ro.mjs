// From Core root after composer install, npm ci and npm run build:
// node scripts/preview-ro.mjs
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import puppeteer from 'puppeteer';

const output = resolve('storage/app/private/ro-reference');
const html = execFileSync('php', ['-r', String.raw`
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!$app->environment('local', 'testing')) {
        throw new RuntimeException('Local or testing environments only');
    }
    echo view('design.ro-reference')->render();
`], { maxBuffer: 16 * 1024 * 1024 });
mkdirSync(output, { recursive: true });
const file = resolve(output, 'index.html');
writeFileSync(file, html);
console.log(file);
const browser = await puppeteer.launch();
try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setViewport({width: 1600, height: 1250});
    await page.goto(pathToFileURL(file).href);
    const first = '.ark-job-ui';
    const section = key => first + ' [data-job-section="' + key + '"]';
    const state = () => page.$$eval('[data-job-section]', nodes => nodes.map(node => node.open));
    const initial = await state();
    assert.deepEqual(initial, Array(4).fill([false, true, false]).flat());
    assert.ok(await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--ark-primary').trim()));
    await page.screenshot({path: resolve(output, 'estimate.png')});
    assert.ok((await page.$eval(".ro-ledger", el => el.innerText)).includes("$53.56"));
    assert.ok((await page.$eval(".ro-summary", el => el.innerText)).includes("$127.70"));
    await page.click('#expand');
    await page.click(section('details') + ' summary');
    await page.screenshot({path: resolve(output, 'expanded.png')});
    await page.type(first + ' textarea', ' draft');
    await page.click(section('lines') + ' summary');
    await page.click(first + ' [data-add="Part"]');
    assert.deepEqual(await state(), [true, true, false, ...initial.slice(3)]);
    assert.equal(await page.evaluate(() => document.activeElement.closest('[data-draft]')?.dataset.draft), 'Part');
    await page.click(first + ' [data-label="Billing"]');
    await page.click('#policy button:nth-child(2)');
    assert.equal(await page.$eval(first + ' [data-label="Billing"]', el => el.dataset.override), 'true');
    await page.click('#fold');
    await page.click('#fold');
    assert.ok(await page.$eval(first + ' textarea', el => el.value.includes(' draft')));
    await page.click('#defaults');
    await page.click('#pref input[value="activity"]');
    await page.click('#pref button[value="apply"]');
    await page.waitForFunction(() => document.querySelector('[data-job-section="activity"]').open);
    assert.deepEqual(await state(), Array(4).fill([false, true, true]).flat());
    for (const width of [1440, 1280, 768, 390]) {
        await page.setViewport({width, height: 900});
        await page.evaluate(() => window.scrollTo(0, 0));
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Page overflow at ' + width);
        await page.screenshot({path: resolve(output, 'review-' + width + '.png'), fullPage: true});
    }
    assert.deepEqual(errors, []);
} finally {
    await browser.close();
}
