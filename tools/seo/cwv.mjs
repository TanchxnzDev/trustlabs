// Lab measurement of Core Web Vitals (LCP, CLS, TBT-ish long tasks) and bytes per page,
// on a mid-range phone profile (375x812, 4x CPU slowdown, ~1.6 Mbps / 150 ms "Slow 4G").
//
//   node tools/seo/cwv.mjs <baseUrl> [path ...]        (PLAYWRIGHT_DIR points at a folder with playwright)
//
// Lab numbers are a guide only; real-user numbers come from Search Console / PageSpeed Insights after launch.
import { createRequire } from 'node:module';
import path from 'node:path';

const require = createRequire(path.join(process.env.PLAYWRIGHT_DIR || process.cwd(), 'package.json'));
const { chromium } = require('playwright');
const [base, ...paths] = process.argv.slice(2);
const pages = paths.length ? paths : ['/', '/about', '/services', '/authentication-process', '/verify', '/contact', '/partner', '/booking'];

const browser = await chromium.launch();
for (const p of pages) {
  const ctx = await browser.newContext({ viewport: { width: 375, height: 812 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
  await ctx.addInitScript(() => {
    localStorage.setItem('trustlab_cookie_consent', JSON.stringify({ preferences: { necessary: true }, version: '1.0' }));
    window.__cwv = { lcp: 0, cls: 0, longTasks: 0, lcpEl: '' };
    new PerformanceObserver((l) => { for (const e of l.getEntries()) { window.__cwv.lcp = e.startTime; window.__cwv.lcpEl = (e.element && (e.element.tagName + '.' + e.element.className)) || e.url || ''; } }).observe({ type: 'largest-contentful-paint', buffered: true });
    new PerformanceObserver((l) => { for (const e of l.getEntries()) if (!e.hadRecentInput) window.__cwv.cls += e.value; }).observe({ type: 'layout-shift', buffered: true });
    new PerformanceObserver((l) => { for (const e of l.getEntries()) window.__cwv.longTasks += Math.max(0, e.duration - 50); }).observe({ type: 'longtask', buffered: true });
  });
  const page = await ctx.newPage();
  const cdp = await ctx.newCDPSession(page);
  await cdp.send('Network.enable');
  await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 150, downloadThroughput: 1.6 * 1024 * 1024 / 8, uploadThroughput: 750 * 1024 / 8 });
  await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
  let bytes = 0; let imgBytes = 0; let reqs = 0;
  cdp.on('Network.loadingFinished', (e) => { bytes += e.encodedDataLength; reqs++; });
  const imgIds = new Set();
  cdp.on('Network.responseReceived', (e) => { if (e.type === 'Image') imgIds.add(e.requestId); });
  cdp.on('Network.loadingFinished', (e) => { if (imgIds.has(e.requestId)) imgBytes += e.encodedDataLength; });
  const t0 = Date.now();
  await page.goto(base + p, { waitUntil: 'load', timeout: 120000 });
  const loadMs = Date.now() - t0;
  await page.waitForTimeout(1500);
  await page.mouse.click(5, 400); // input ends LCP recording
  const m = await page.evaluate(() => window.__cwv);
  console.log(`${p.padEnd(24)} LCP ${(m.lcp / 1000).toFixed(2)}s  CLS ${m.cls.toFixed(3)}  TBT~${Math.round(m.longTasks)}ms  load ${(loadMs / 1000).toFixed(1)}s  ${reqs} req  ${(bytes / 1024).toFixed(0)} KB (img ${(imgBytes / 1024).toFixed(0)} KB)  LCP el: ${m.lcpEl.slice(0, 60)}`);
  await ctx.close();
}
await browser.close();
