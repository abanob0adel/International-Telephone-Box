import { chromium } from 'playwright';
import { execSync } from 'node:child_process';
const exe = execSync("find ~/Library/Caches/ms-playwright/chromium_headless_shell-1223 -name chrome-headless-shell -type f | head -1").toString().trim();
const dir = process.argv[2];
const b = await chromium.launch({ executablePath: exe, args: ['--allow-file-access-from-files'] });
async function shot(file, w, h, scale, out) {
  const p = await (await b.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: scale })).newPage();
  await p.goto(`file://${dir}/${file}`); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);
  await p.screenshot({ path: `${dir}/${out}`, type: out.endsWith('.jpg') ? 'jpeg' : 'png', quality: out.endsWith('.jpg') ? 92 : undefined });
}
await shot('banner.html', 772, 250, 1, 'banner-772x250.png');
await shot('banner.html', 772, 250, 2, 'banner-1544x500.png');
await shot('icon.html', 256, 256, 1, 'icon-256x256.png');
await shot('icon.html', 256, 256, 0.5, 'icon-128x128.png');
await b.close();
