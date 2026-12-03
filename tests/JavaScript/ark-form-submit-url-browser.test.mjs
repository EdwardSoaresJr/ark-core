/**
 * Chromium regression: worksheet forms with <input name="action"> must POST to the real route,
 * not /app/repair-orders/[object%20HTMLInputElement].
 *
 * Run: node --test tests/JavaScript/ark-form-submit-url-browser.test.mjs
 */
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { createRequire } from 'node:module';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const require = createRequire(join(root, 'package.json'));
const puppeteer = (() => {
    try {
        return require('puppeteer');
    } catch {
        return createRequire(join(root, '../ark-core/package.json'))('puppeteer');
    }
})();

const helperSource = readFileSync(join(root, 'resources/js/ark-form-submit-url.js'), 'utf8')
    .replace(/^export\s+function\s+formSubmitUrl/m, 'function formSubmitUrl');

const harnessHtml = `<!doctype html>
<html><body>
<form id="warranty" method="POST" action="/app/repair-orders/803/warranty">
  <input type="hidden" name="action" value="assign">
  <input type="hidden" name="organization_id" value="1">
  <button type="submit" id="assign">Assign</button>
</form>
<script>
${helperSource}
window.__ARK_FORM__ = {
  shadowedAction() {
    const form = document.getElementById('warranty');
    // Named control shadowing: property access returns the input, not the URL string.
    return String(form.action);
  },
  attributeAction() {
    return document.getElementById('warranty').getAttribute('action');
  },
  resolvedUrl() {
    return formSubmitUrl(document.getElementById('warranty'), 'https://demo.staging.arksms.com/app/repair-orders/803');
  },
  async submitThroughHelper() {
    const form = document.getElementById('warranty');
    const url = formSubmitUrl(form, window.location.href);
    const response = await fetch(url, {
      method: 'POST',
      body: new FormData(form),
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
    });
    return { status: response.status, url: response.url };
  },
};
</script>
</body></html>`;

async function withBrowser(run) {
    let postedPath = null;
    const server = createServer((req, res) => {
        if (req.method === 'POST' && (req.url ?? '').includes('/warranty')) {
            postedPath = req.url;
            res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
            res.end('ok');

            return;
        }

        res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
        res.end(harnessHtml);
    });

    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const { port } = server.address();
    const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });

    try {
        const page = await browser.newPage();
        await page.goto(`http://127.0.0.1:${port}/`, { waitUntil: 'networkidle0' });
        await page.waitForFunction(() => window.__ARK_FORM__ != null);
        await run(page, () => postedPath);
    } finally {
        await browser.close();
        await new Promise((resolve) => server.close(resolve));
    }
}

test('named action input shadows form.action but formSubmitUrl keeps the route', async () => {
    await withBrowser(async (page, postedPath) => {
        const shadowed = await page.evaluate(() => window.__ARK_FORM__.shadowedAction());
        const attribute = await page.evaluate(() => window.__ARK_FORM__.attributeAction());
        const resolved = await page.evaluate(() => window.__ARK_FORM__.resolvedUrl());
        const result = await page.evaluate(() => window.__ARK_FORM__.submitThroughHelper());

        assert.match(shadowed, /HTMLInputElement|\[object/);
        assert.equal(attribute, '/app/repair-orders/803/warranty');
        assert.equal(resolved, 'https://demo.staging.arksms.com/app/repair-orders/803/warranty');
        assert.equal(result.status, 200);
        assert.equal(postedPath(), '/app/repair-orders/803/warranty');
        assert.doesNotMatch(String(postedPath()), /HTMLInputElement/);
    });
});
