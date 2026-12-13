/**
 * R6 browser recording: RO #16 lines 76/77 financial dropdown dismissal matrix.
 * Login: admin@ark.test / password on http://ark-ro-financial.test
 */
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const outDir = __dirname;
mkdirSync(outDir, { recursive: true });

const base = 'http://ark-ro-financial.test';

async function dismissMatrix(page, label) {
  await page.waitForFunction(
    () => document.querySelector('#workspace-modal-host')?.getAttribute('data-workspace-modal-open') === '1',
    null,
    { timeout: 20000 },
  );
  // Prefer the visible controls inside the open authoring panel.
  const fin = page.locator('#workspace-modal-host [data-line-financial-controls]').locator('visible=true').first();
  await fin.waitFor({ state: 'visible', timeout: 20000 });
  await fin.scrollIntoViewIfNeeded();
  const tax = fin.locator('[id$="-tax-trigger"]');
  const fee = fin.locator('[id$="-fee-trigger"]');

  await tax.click();
  await page.waitForTimeout(200);
  await tax.click(); // re-click dismiss
  await page.waitForTimeout(200);

  await tax.click();
  await page.waitForTimeout(150);
  await page.locator('#ops-workspace-modal-title').click({ position: { x: 8, y: 8 } });
  await page.waitForTimeout(200);

  await tax.click();
  await page.waitForTimeout(150);
  await page.keyboard.press('Escape');
  await page.waitForTimeout(200);

  await tax.click();
  await page.waitForTimeout(150);
  await fee.click(); // switch closes tax
  await page.waitForTimeout(250);
  await page.screenshot({ path: join(outDir, `r6-${label}-fee-open.png`) });
  await fee.click(); // re-click dismiss
  await page.waitForTimeout(200);

  // Cancel — must not confirm when values unchanged
  let confirmSeen = false;
  page.once('dialog', async (dialog) => {
    confirmSeen = true;
    await dialog.dismiss();
  });
  await page.locator('#workspace-modal-host .modal-footer button:has-text("Cancel")').click();
  await page.waitForTimeout(400);
  const modalOpen = await page.locator('#workspace-modal-host').getAttribute('data-workspace-modal-open');
  return { label, confirmSeen, modalOpen };
}

const browser = await chromium.launch({ headless: true });
const context = await browser.newContext({
  recordVideo: { dir: outDir, size: { width: 1400, height: 900 } },
  viewport: { width: 1400, height: 900 },
});
const page = await context.newPage();

await page.goto(`${base}/app/login`);
await page.fill('input[name="email"]', 'admin@ark.test');
await page.fill('input[name="password"]', 'password');
await page.click('button[type="submit"]');
await page.waitForURL(/\/app\//, { timeout: 20000 });

await page.goto(`${base}/app/repair-orders/16?editing_line=77`);
const part = await dismissMatrix(page, 'part77');

await page.goto(`${base}/app/repair-orders/16?editing_line=76`);
const labor = await dismissMatrix(page, 'labor76');

await page.goto(`${base}/app/repair-orders/16`);
await page.locator('[data-concern-financial-controls] > button').first().click();
await page.waitForTimeout(300);
const concernFin = page.locator('[data-concern-financial-controls] [data-line-financial-controls]');
await concernFin.locator('[id$="-tax-trigger"]').click();
await page.waitForTimeout(200);
await concernFin.locator('[id$="-fee-trigger"]').click();
await page.waitForTimeout(250);
await page.screenshot({ path: join(outDir, 'r6-concern-fee-open.png') });
await page.keyboard.press('Escape');
await page.waitForTimeout(200);

const videoPath = await page.video()?.path();
await context.close();
await browser.close();

console.log(JSON.stringify({ part, labor, videoPath }, null, 2));
