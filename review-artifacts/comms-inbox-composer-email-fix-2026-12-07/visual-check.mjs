import { chromium, webkit } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const base = 'https://ark-comms-inbox-fix.test';
const outDir = path.resolve('review-artifacts/comms-inbox-composer-email-fix-2026-12-07/screenshots');
fs.mkdirSync(outDir, { recursive: true });

const cases = [
  {
    name: 'long-history-mark',
    url: `${base}/app/communications/inbox?filter=all&conversation=1`,
    expectEmailEnabled: true,
  },
  {
    name: 'short-history-steven',
    url: `${base}/app/communications/inbox?filter=all&conversation=2`,
    expectEmailEnabled: true,
  },
];

const viewports = [
  { name: 'desktop', width: 1440, height: 900 },
  { name: 'mobile', width: 390, height: 844 },
];

async function login(page) {
  await page.goto(`${base}/app/login`, { waitUntil: 'networkidle' });
  await page.locator('#email').fill('advisor@comms-inbox-fix.test');
  await page.locator('#password').fill('password');
  await page.locator('form button[type="submit"]').last().click();
  await page.waitForTimeout(1500);

  // Workstation presence may require a first-time PIN before the app is usable.
  const pinInput = page.locator('input[name="pin"], input[autocomplete="new-password"]').first();
  if (await pinInput.isVisible().catch(() => false)) {
    await pinInput.fill('1234');
    const confirm = page.locator('input[name="pin_confirmation"], input[name="pin_confirmation"]').first();
    if (await confirm.isVisible().catch(() => false)) {
      await confirm.fill('1234');
    }
    await page.getByRole('button', { name: 'Save PIN' }).click();
    await page.waitForTimeout(1000);
  }

  // Dismiss lock overlay if present.
  const unlock = page.getByRole('button', { name: /Unlock|Continue/i }).first();
  if (await unlock.isVisible().catch(() => false)) {
    await unlock.click().catch(() => {});
  }
}

async function measureComposer(page) {
  return page.evaluate(() => {
    const card = document.querySelector('[data-comms-thread-card]');
    const composer = document.querySelector('[data-comms-composer]');
    const input = document.querySelector('#comms-thread-composer textarea, #comms-sms-unavailable-body, [data-comms-composer] textarea:not([readonly])');
    const send = document.querySelector('[data-comms-composer] button.btn-primary, #comms-thread-composer button.btn-primary');
    const emailTab = document.querySelector('#comms-composer-tab-email');
    const rect = (el) => {
      if (!el) return null;
      const r = el.getBoundingClientRect();
      return { top: r.top, bottom: r.bottom, height: r.height, visible: r.height > 0 && r.bottom > 0 && r.top < window.innerHeight };
    };
    return {
      viewport: { w: window.innerWidth, h: window.innerHeight },
      card: rect(card),
      composer: rect(composer),
      input: rect(input),
      send: rect(send),
      emailTab: emailTab
        ? {
            disabled: emailTab.hasAttribute('disabled'),
            unavailable: emailTab.getAttribute('data-comms-composer-unavailable'),
            text: emailTab.textContent.trim(),
          }
        : null,
      emailComposerPresent: !!document.querySelector('[data-comms-email-composer]'),
    };
  });
}

async function runBrowser(browserType, label) {
  const browser = await browserType.launch({ headless: true });
  const context = await browser.newContext({ ignoreHTTPSErrors: true });
  const page = await context.newPage();
  await login(page);
  const results = [];

  for (const vp of viewports) {
    await page.setViewportSize({ width: vp.width, height: vp.height });
    for (const c of cases) {
      await page.goto(c.url, { waitUntil: 'networkidle' });
      await page.waitForSelector('[data-comms-thread-card]', { timeout: 15000 }).catch(() => {});
      // Dismiss live interrupt / new-message overlays that cover the composer.
      const dismiss = page.getByRole('button', { name: /^Dismiss$/i });
      if (await dismiss.isVisible().catch(() => false)) {
        await dismiss.click().catch(() => {});
        await page.waitForTimeout(300);
      }
      await page.waitForSelector('[data-comms-composer]', { timeout: 15000 });
      // Exercise Email tab eligibility (defect 2).
      const emailTab = page.locator('#comms-composer-tab-email');
      if (await emailTab.isEnabled().catch(() => false)) {
        await emailTab.click();
        await page.waitForTimeout(200);
      }
      const metrics = await measureComposer(page);
      const file = `${label}-${vp.name}-${c.name}.png`;
      await page.screenshot({ path: path.join(outDir, file), fullPage: false });
      // Also capture SMS/internal after email for layout proof.
      const smsTab = page.locator('#comms-composer-tab-reply');
      if (await smsTab.isVisible().catch(() => false)) {
        await smsTab.click().catch(() => {});
        await page.waitForTimeout(150);
        await page.screenshot({
          path: path.join(outDir, `${label}-${vp.name}-${c.name}-sms.png`),
          fullPage: false,
        });
      }
      results.push({ browser: label, viewport: vp.name, case: c.name, file, metrics });
    }
  }

  await browser.close();
  return results;
}

const all = [
  ...(await runBrowser(chromium, 'chromium')),
  ...(await runBrowser(webkit, 'webkit')),
];

const report = {
  generated_at: new Date().toISOString(),
  review_url: base,
  results: all,
  summary: all.map((r) => ({
    id: `${r.browser}/${r.viewport}/${r.case}`,
    composerVisible: r.metrics.composer?.visible ?? false,
    inputVisible: r.metrics.input?.visible ?? false,
    sendVisible: r.metrics.send?.visible ?? false,
    emailEnabled: r.metrics.emailTab ? !r.metrics.emailTab.disabled : false,
    emailUnavailableReason: r.metrics.emailTab?.unavailable ?? null,
    emailComposerPresent: r.metrics.emailComposerPresent,
  })),
};

fs.writeFileSync(
  path.resolve('review-artifacts/comms-inbox-composer-email-fix-2026-12-07/visual-report.json'),
  JSON.stringify(report, null, 2),
);
console.log(JSON.stringify(report.summary, null, 2));
