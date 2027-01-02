import fs from 'node:fs';
import puppeteer from 'puppeteer';

const ref = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/ref-92-shop-board.png';
const shot = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-117-staging/shop-board-390.png';
const out = 'C:/Users/edwar/AppData/Local/Temp/ark-design-system/suite-117-staging/shop-board-390-vs-ref-92.png';

const browser = await puppeteer.launch({ headless: true });
const page = await browser.newPage();
await page.setViewport({ width: 820, height: 900, deviceScaleFactor: 1 });
await page.setContent(`<!doctype html>
<html>
  <body style="margin:0;background:#fff;font-family:sans-serif">
    <div style="display:flex;gap:16px;padding:12px;align-items:flex-start">
      <figure style="margin:0">
        <figcaption style="font-size:12px;margin-bottom:6px">Reference 92 at 390 px</figcaption>
        <img src="data:image/png;base64,${fs.readFileSync(ref).toString('base64')}" width="390" />
      </figure>
      <figure style="margin:0">
        <figcaption style="font-size:12px;margin-bottom:6px">Suite 119 Shop Board at 390 px</figcaption>
        <img src="data:image/png;base64,${fs.readFileSync(shot).toString('base64')}" width="390" />
      </figure>
    </div>
  </body>
</html>`);
await page.screenshot({ path: out, fullPage: true });
await browser.close();
console.log(out);
