// Full-page screenshots of the same paths on two sites, plus a pixel diff.
//
//   node tools/ui_parity/shoot.mjs <oldBase> <newBase> <outDir> <path> [<path> ...]
//
// Uses the Playwright package from a scratch folder (set PLAYWRIGHT_DIR) so the PHP project
// itself has no Node dependency. Desktop 1440x900 and mobile 375x812, language "en" and "th".
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';

const require = createRequire(path.join(process.env.PLAYWRIGHT_DIR || process.cwd(), 'package.json'));
const { chromium } = require('playwright');
const { PNG } = require('pngjs');
const pixelmatch = require('pixelmatch').default || require('pixelmatch');

const [oldBase, newBase, outDir, ...paths] = process.argv.slice(2);
fs.mkdirSync(outDir, { recursive: true });
const viewports = { desktop: { width: 1440, height: 900 }, mobile: { width: 375, height: 812 } };
const langs = (process.env.LANGS || 'en,th').split(',');

const browser = await chromium.launch();
const results = [];
for (const lang of langs) {
  for (const [vpName, vp] of Object.entries(viewports)) {
    for (const p of paths) {
      const shots = {};
      for (const [side, base] of [['old', oldBase], ['new', newBase]]) {
        const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, reducedMotion: 'reduce' });
        await ctx.addInitScript((l) => {
          try {
            localStorage.setItem('lang', l);
            localStorage.setItem('trustlab_cookie_consent', JSON.stringify({ preferences: { necessary: true }, version: '1.0' }));
          } catch (e) {}
        }, lang);
        await ctx.addCookies([{ name: 'lang', value: lang, url: base }]);
        const page = await ctx.newPage();
        await page.goto(base + p, { waitUntil: 'load' });
        await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
        await page.waitForTimeout(800);
        await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important} nextjs-portal{display:none!important}' });
        await page.waitForTimeout(400);
        const file = path.join(outDir, `${lang}-${vpName}-${p.replace(/[^a-z0-9]+/gi, '_') || 'home'}-${side}.png`);
        await page.screenshot({ path: file, fullPage: true });
        shots[side] = file;
        await ctx.close();
      }
      const a = PNG.sync.read(fs.readFileSync(shots.old));
      const b = PNG.sync.read(fs.readFileSync(shots.new));
      const w = Math.max(a.width, b.width);
      const h = Math.max(a.height, b.height);
      const pad = (img) => {
        if (img.width === w && img.height === h) return img;
        const out = new PNG({ width: w, height: h });
        out.data.fill(255);
        PNG.bitblt(img, out, 0, 0, img.width, img.height, 0, 0);
        return out;
      };
      const pa = pad(a);
      const pb = pad(b);
      const diff = new PNG({ width: w, height: h });
      const n = pixelmatch(pa.data, pb.data, diff.data, w, h, { threshold: 0.15 });
      const diffFile = shots.old.replace(/-old\.png$/, '-diff.png');
      fs.writeFileSync(diffFile, PNG.sync.write(diff));
      const pct = (n / (w * h)) * 100;
      results.push({ lang, vp: vpName, path: p, pct, oldH: a.height, newH: b.height });
      console.log(`${lang} ${vpName.padEnd(7)} ${p.padEnd(26)} ${pct.toFixed(2).padStart(6)}% diff   height old ${a.height} new ${b.height}`);
    }
  }
}
await browser.close();
fs.writeFileSync(path.join(outDir, 'results.json'), JSON.stringify(results, null, 2));
