// Compare the staff login page, the expert workbench and TrustLab Cam (old Next.js vs new PHP).
//
//   node tools/ui_parity/lab_pages.mjs <oldBase> <newBase> <outDir> <renderedHtmlDir> [only]
//
// <renderedHtmlDir> holds expert.html, cam-jobs.html, cam-job.html from render_lab.php.
// /login and /trustlabcam need no login and are loaded from the running sites.
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';

const require = createRequire(path.join(process.env.PLAYWRIGHT_DIR || process.cwd(), 'package.json'));
const { chromium } = require('playwright');
const { PNG } = require('pngjs');
const pixelmatch = require('pixelmatch').default || require('pixelmatch');

const [oldBase, newBase, outDir, htmlDir, only] = process.argv.slice(2);
fs.mkdirSync(outDir, { recursive: true });
const here = path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Z]:)/, '$1'));
const logo = path.join(here, '../../public/logo-trust-lab.png');
const viewports = { desktop: { width: 1440, height: 900 }, mobile: { width: 375, height: 812 } };
const now = new Date();
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

const job = (o) => ({
  booking: 12, customer: 7, customer_email: '', customer_line: '', category: 'Bag', category_name: 'Bag', color: 'Black', material: 'Caviar', accessories: 'Box',
  notes: 'มีรอยที่มุม', expert_instruction: 'เช็คฮาร์ดแวร์', tag_code: '', expert_source: '', service_package: 'cert_15d', price: '1070.00', price_snapshot: {},
  photos: [{ id: 1, photo: '/logo-trust-lab.png', photo_type: 'staff' }, { id: 2, photo: '/logo-trust-lab.png', photo_type: 'customer' }], ...o,
});
const jobs = [
  job({ id: 42, job_id: 'TL2612-B-0042', queue_no: '1-003', customer_name: 'Somchai Test', brand: 'Chanel', brand_name: 'Chanel', model: 'Classic Flap', serial_number: 'SN123', status: 'pending', result: null }),
  job({ id: 41, job_id: 'TL2612-W-0041', queue_no: '1-002', customer_name: 'Somsri Test', brand: 'Rolex', brand_name: 'Rolex', model: 'Submariner', serial_number: '', status: 'completed', result: 'authentic', category: 'Watch', category_name: 'Watch' }),
  job({ id: 40, job_id: 'TL2612-B-0040', queue_no: '1-001', customer_name: 'Anan Test', brand: 'Hermes', brand_name: 'Hermes', model: 'Birkin', serial_number: 'X9', status: 'in_progress', result: 'fake', photos: [] }),
];
const bookings = [
  { id: 12, booking_id: 'BK-261201-012', status: 'pending', model: 'Classic Flap', color: 'Black', created_at: '2026-12-01T10:00:00+07:00', customer_name: 'Somchai Test', customer_phone: '0811111111', category: 'Bag', brand: 'Chanel', photo_count: 3 },
  { id: 13, booking_id: 'BK-261201-013', status: 'completed', model: 'Submariner', color: '', created_at: '2026-12-01T11:00:00+07:00', customer_name: 'Somsri Test', customer_phone: '', category: 'Watch', brand: 'Rolex', photo_count: 30 },
  { id: 14, booking_id: 'BK-261201-014', status: 'confirmed', model: '', color: '', created_at: '2026-12-01T12:00:00+07:00', customer_name: null, customer_phone: '', category: null, brand: 'Dior', photo_count: 0 },
];
function apiAnswer(url) {
  const p = new URL(url).pathname.replace(/^.*\/api\//, '');
  if (p === 'jobs') return jobs;
  if (p === 'bookings/today') return bookings;
  if (/^bookings\/[^/]+\/photos$/.test(p)) return { customer: ['/logo-trust-lab.png'], staff: ['/logo-trust-lab.png', '/logo-trust-lab.png'] };
  if (/^bookings\/[^/]+$/.test(p)) return { ...bookings[0], brand_name: 'Chanel', category_name: 'Bag' };
  return {};
}

const browser = await chromium.launch();
async function open(side, base, vp, url, html, loggedIn) {
  const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, reducedMotion: 'reduce', serviceWorkers: 'block' });
  await ctx.addInitScript((li) => {
    localStorage.setItem('trustlab_cookie_consent', JSON.stringify({ preferences: { necessary: true }, version: '1.0' }));
    if (li) { localStorage.setItem('token', 'ui-test'); localStorage.setItem('user', JSON.stringify({ role: 'admin', full_name: 'Dev Admin', username: 'ui-test' })); }
  }, loggedIn);
  const page = await ctx.newPage();
  await page.route('**/api/**', (r) => {
    const u = r.request().url();
    if (u.includes('/static/')) return r.continue();
    return r.fulfill({ status: 200, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*' }, body: JSON.stringify({ data: apiAnswer(u) }) });
  });
  if (side === 'new' && html) await page.route(`**${url}`, (r) => r.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: fs.readFileSync(path.join(htmlDir, html), 'utf8') }));
  await page.goto(base + url, { waitUntil: 'load' });
  await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important} nextjs-portal{display:none!important}' });
  await page.waitForTimeout(800);
  return { ctx, page };
}
const shots = {};
async function shot(page, key, side) {
  await page.mouse.move(0, 0);
  await page.evaluate(() => document.activeElement && document.activeElement.blur());
  await page.waitForTimeout(400);
  const file = path.join(outDir, `${key}-${side}.png`);
  await page.screenshot({ path: file, fullPage: true });
  (shots[key] ||= {})[side] = file;
}

const scenarios = {
  login: { url: '/login', async run(page, k, side) {
    await shot(page, `${k}-login`, side);
  } },
  expert: { url: '/authenzs/expert/jobs', html: 'expert.html', loggedIn: true, async run(page, k, side) {
    await page.waitForSelector('text=EXPERT WORKBENCH');
    await shot(page, `${k}-expert`, side);
    await page.locator('text=1-001').first().click();
    await page.locator('button', { hasText: 'กำลังตรวจ (' }).click();
    await shot(page, `${k}-expert-filter`, side);
    await page.locator('button', { hasText: 'ทั้งหมด (' }).click();
    await page.locator('text=1-003').first().click();
    await page.locator('img[alt="Inspection Photo 1"]').click();
    await page.locator('button', { hasText: 'หมุนขวา' }).click();
    await shot(page, `${k}-expert-lightbox`, side);
  } },
  camLogin: { url: '/trustlabcam', async run(page, k, side) { await shot(page, `${k}-cam-login`, side); } },
  camJobs: { url: '/trustlabcam/jobs', html: 'cam-jobs.html', loggedIn: true, async run(page, k, side) {
    await page.waitForSelector('text=BK-261201-013');
    await shot(page, `${k}-cam-jobs`, side);
    await page.locator('input[type="date"]').fill('2026-11-30');
    await page.waitForTimeout(600);
    await shot(page, `${k}-cam-jobs-day`, side);
  } },
  camJob: { url: '/trustlabcam/jobs/BK-261201-012', html: 'cam-job.html', loggedIn: true, async run(page, k, side) {
    await page.waitForSelector('text=กล้องปิดอยู่');
    await shot(page, `${k}-cam-job`, side);
    await page.locator('input[type="file"]').setInputFiles([logo, logo]);
    await page.waitForSelector('text=รูปถ่ายใหม่รออัปโหลด');
    await shot(page, `${k}-cam-job-shots`, side);
  } },
};

for (const [vpName, vp] of Object.entries(viewports)) {
  for (const [name, sc] of Object.entries(scenarios)) {
    if (only && !only.split(',').includes(name)) continue;
    for (const [side, base] of [['old', oldBase], ['new', newBase]]) {
      const { ctx, page } = await open(side, base, vp, sc.url, sc.html, !!sc.loggedIn);
      try { await sc.run(page, vpName, side); } catch (e) { console.log(`${vpName} ${name} ${side}: ${e.message.split('\n')[0]}`); }
      await ctx.close();
    }
  }
}
await browser.close();

for (const [key, s] of Object.entries(shots)) {
  if (!s.old || !s.new) { console.log(`${key} missing a side`); continue; }
  const a = PNG.sync.read(fs.readFileSync(s.old));
  const b = PNG.sync.read(fs.readFileSync(s.new));
  const w = Math.max(a.width, b.width); const h = Math.max(a.height, b.height);
  const pad = (img) => { if (img.width === w && img.height === h) return img; const o = new PNG({ width: w, height: h }); o.data.fill(255); PNG.bitblt(img, o, 0, 0, img.width, img.height, 0, 0); return o; };
  const diff = new PNG({ width: w, height: h });
  const n = pixelmatch(pad(a).data, pad(b).data, diff.data, w, h, { threshold: 0.15 });
  fs.writeFileSync(s.old.replace(/-old\.png$/, '-diff.png'), PNG.sync.write(diff));
  console.log(`${key.padEnd(28)} ${((n / (w * h)) * 100).toFixed(2).padStart(6)}% diff   height old ${a.height} new ${b.height}`);
}
