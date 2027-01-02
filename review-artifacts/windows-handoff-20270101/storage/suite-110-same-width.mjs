import puppeteer from 'puppeteer';
import fs from 'node:fs';

const pairs = [
    {
        left: 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/ref-91-dashboard.png',
        right: 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-110-staging/dashboard-390.png',
        out: 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-49a1f898-e375-45ec-8e8a-7f4016050d7b/files/media/design-system/phone-reference-91-and-suite110-same-width.png',
        leftLabel: 'Reference 91',
        rightLabel: 'Suite 110',
    },
    {
        left: 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/ref-92-shop-board.png',
        right: 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-110-staging/shop-board-390.png',
        out: 'C:/Users/edwar/AppData/Local/Cursor/AgentStores/cursor_agent_stores/bc-49a1f898-e375-45ec-8e8a-7f4016050d7b/files/media/design-system/phone-reference-92-and-suite110-same-width.png',
        leftLabel: 'Reference 92',
        rightLabel: 'Suite 110',
    },
];

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();

for (const pair of pairs) {
    const left = fs.readFileSync(pair.left).toString('base64');
    const right = fs.readFileSync(pair.right).toString('base64');
    await page.setViewport({ width: 820, height: 920, deviceScaleFactor: 1 });
    await page.setContent(`<!doctype html><html><body style="margin:0;background:#111;color:#fff;font:14px sans-serif">
      <div style="display:flex;gap:16px;padding:12px">
        <figure style="margin:0"><figcaption>${pair.leftLabel}</figcaption><img src="data:image/png;base64,${left}" width="390"></figure>
        <figure style="margin:0"><figcaption>${pair.rightLabel}</figcaption><img src="data:image/png;base64,${right}" width="390"></figure>
      </div>
    </body></html>`);
    await page.screenshot({ path: pair.out, fullPage: true });
}

await browser.close();
console.log('wrote same-width comparisons');
