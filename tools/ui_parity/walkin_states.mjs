// Compare the Walk-in back-office page (old Next.js vs new PHP) in several states.
//
//   node tools/ui_parity/walkin_states.mjs <oldBase> <newBase> <outDir> <newPage.html>
//
// Both sides get the same mocked /api answers. The new page HTML is rendered offline
// (see README) and served for the page URL, so no login or database data is involved.
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';

const require = createRequire(path.join(process.env.PLAYWRIGHT_DIR || process.cwd(), 'package.json'));
const { chromium } = require('playwright');
const { PNG } = require('pngjs');
const pixelmatch = require('pixelmatch').default || require('pixelmatch');

const [oldBase, newBase, outDir, newHtmlFile] = process.argv.slice(2);
const newHtml = fs.readFileSync(newHtmlFile, 'utf8');
fs.mkdirSync(outDir, { recursive: true });
const PAGE = '/authenzs/administator/walk-in';
const viewports = { desktop: { width: 1440, height: 900 }, mobile: { width: 375, height: 812 } };

const quote = {
  service_package: 'cert_15d', category: 'Bag', brand: 'Chanel', member_tier: 'gold', service_amount_before_discount: '1070.00',
  member_discount_percent: '10', member_discount_amount: '107.00', service_amount: '963.00', shipping_fee: '0.00', subtotal: '900.00',
  vat_amount: '63.00', total: '963.00', prices_include_vat: true, quote_token: 'tok', promo_code: '', promo_discount_amount: '0.00', price_reason: '',
};
const customer = { id: 7, full_name: 'Somchai Test', phone_number: '0811111111', email: 'somchai@example.com', line_id: 'somchai', membership_level_name: 'Gold', credit_balance: '2500.00', note: 'VIP' };
const booking = {
  id: 12, booking_id: 'BK-261201-012', customer: 7, customer_name: 'Somchai Test', customer_phone: '0811111111', customer_email: 'somchai@example.com',
  customer_line: 'somchai', member_badge: 'gold', customer_type: 'Gold', brand: 'Chanel', model: 'Classic Flap', category: 'Bag', note: 'มีรอยที่มุม',
  branch: 1, branch_name: 'BKK - Siam Square One', service_package: 'cert_15d', payment_method: 'shop', payment_status: 'unpaid', status: 'confirmed',
  price_snapshot: quote, promo_code_str: '', delivery_method: 'shipping', created_at: '2026-12-01T14:30:00+07:00',
  return_address_name: 'Somchai', return_phone: '0811111111', return_address_detail: '1 Test Rd', return_subdistrict: 'Lumphini', return_district: 'Pathumwan',
  return_province: 'กรุงเทพมหานคร', return_postal_code: '10330', photos: [{ id: 1, photo: '/logo-trust-lab.png' }, { id: 2, photo: '/logo-trust-lab.png' }],
};
const job = { id: 42, job_id: 'TL2612-B-0042', queue_no: '1-003', status: 'pending', result: null, serial_number: 'SN123', color: 'Black', material: 'Caviar', accessories: 'Box, card', expert_instruction: 'เช็คฮาร์ดแวร์', certificate_id: null, shipping_status: 'pending_return', tracking_number: '', tag_code: '', expert_source: '', brand: 'Chanel', model: 'Classic Flap', category: 'Bag' };
const sale = { booking, job, cancellation: null };

function apiAnswer(url, method) {
  const p = new URL(url).pathname.replace(/^.*\/api\//, '');
  const q = new URL(url).searchParams;
  if (p === 'branches') return [{ id: 1, name: 'BKK - Siam Square One' }, { id: 2, name: 'BKK - Central Chidlom' }];
  if (p === 'service-packages') return [{ code: 'cert_15d', name: '15d', validity_days: 15 }, { code: 'cert_90d', name: '90d', validity_days: 90 }, { code: 'photo_review', name: 'photo', validity_days: 0 }];
  if (p === 'brands') return [{ brand_id: 1, brand_name: 'Bottega Veneta' }, { brand_id: 2, brand_name: 'Chanel' }];
  if (p === 'checkout/quote') return quote;
  if (p === 'customers/search') return [customer, Object.assign({}, customer, { id: 8, full_name: 'Somsri Test', phone_number: '0822222222', membership_level_name: '' })];
  if (p === 'walk-in' && method === 'GET') return q.get('booking_id') ? sale : [sale, { booking: Object.assign({}, booking, { id: 13, booking_id: 'BK-261201-013', payment_status: 'paid', customer_name: 'Somsri Test' }), job: null }];
  return {};
}

async function open(side, base, vp, query) {
  const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, reducedMotion: 'reduce', serviceWorkers: 'block' });
  await ctx.addInitScript(() => {
    localStorage.setItem('token', 'ui-test');
    localStorage.setItem('trustlab_cookie_consent', JSON.stringify({ preferences: { necessary: true }, version: '1.0' }));
    localStorage.setItem('user', JSON.stringify({ role: 'admin', full_name: 'Dev Admin' }));
  });
  const page = await ctx.newPage();
  await page.route('**/api/**', (r) => {
    if (r.request().url().includes('/static/')) return r.continue();
    return r.fulfill({ status: 200, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*' }, body: JSON.stringify({ data: apiAnswer(r.request().url(), r.request().method()) }) });
  });
  if (side === 'new') await page.route(`**${PAGE}*`, (r) => r.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: newHtml }));
  await page.goto(base + PAGE + (query || ''), { waitUntil: 'load' });
  await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important} nextjs-portal{display:none!important}' });
  await page.waitForSelector('text=Walk-in / New Sale');
  await page.waitForTimeout(700);
  return { ctx, page };
}

const browser = await chromium.launch();
const shots = {};
async function shot(page, key, side) {
  await page.mouse.move(0, 0);
  await page.evaluate(() => document.activeElement && document.activeElement.blur());
  await page.waitForTimeout(400);
  const file = path.join(outDir, `${key}-${side}.png`);
  await page.screenshot({ path: file, fullPage: true });
  (shots[key] ||= {})[side] = file;
}
const brandSelect = (page) => page.locator('select', { has: page.locator('option', { hasText: '-- เลือกแบรนด์ --' }) });

for (const [vpName, vp] of Object.entries(viewports)) {
  for (const [side, base] of [['old', oldBase], ['new', newBase]]) {
    let { ctx, page } = await open(side, base, vp);
    await shot(page, `${vpName}-1-form-empty`, side);
    await brandSelect(page).selectOption('Chanel');
    await page.locator('label', { hasText: 'รุ่น / Model' }).locator('input').fill('Classic Flap');
    await page.waitForSelector('text=963.00');
    await page.locator('label', { hasText: 'ชำระเงินแล้ว' }).locator('input').check();
    await shot(page, `${vpName}-2-form-quote`, side);
    await page.locator('label', { hasText: 'หรือกำหนดราคาพิเศษเอง' }).locator('input').check();
    await page.locator('button', { hasText: /^โอนเงิน$/ }).click();
    await shot(page, `${vpName}-3-form-override`, side);
    await page.locator('label', { hasText: 'ลูกค้าเดิม' }).locator('input').check();
    await page.getByPlaceholder('ค้นหาเบอร์โทรหรือชื่อลูกค้า').fill('somchai');
    await page.locator('button', { hasText: 'ค้นหา' }).click();
    await page.waitForSelector('text=Somsri Test');
    await shot(page, `${vpName}-4-form-search`, side);
    await ctx.close();

    ({ ctx, page } = await open(side, base, vp, '?bookingId=12'));
    await page.waitForSelector('text=TL2612-B-0042');
    await shot(page, `${vpName}-5-sale`, side);
    await page.locator('button', { hasText: 'แก้ไขข้อมูล' }).first().click();
    await page.waitForSelector('text=แก้ไขข้อมูล Booking / รายการตรวจ');
    await shot(page, `${vpName}-6-edit`, side);
    await ctx.close();

    ({ ctx, page } = await open(side, base, vp, '?history=1'));
    await page.waitForSelector('text=BK-261201-013');
    await shot(page, `${vpName}-7-history`, side);
    await ctx.close();
  }
}
await browser.close();

for (const [key, s] of Object.entries(shots)) {
  const a = PNG.sync.read(fs.readFileSync(s.old));
  const b = PNG.sync.read(fs.readFileSync(s.new));
  const w = Math.max(a.width, b.width); const h = Math.max(a.height, b.height);
  const pad = (img) => { if (img.width === w && img.height === h) return img; const o = new PNG({ width: w, height: h }); o.data.fill(255); PNG.bitblt(img, o, 0, 0, img.width, img.height, 0, 0); return o; };
  const diff = new PNG({ width: w, height: h });
  const n = pixelmatch(pad(a).data, pad(b).data, diff.data, w, h, { threshold: 0.15 });
  fs.writeFileSync(s.old.replace(/-old\.png$/, '-diff.png'), PNG.sync.write(diff));
  console.log(`${key.padEnd(24)} ${((n / (w * h)) * 100).toFixed(2).padStart(6)}% diff   height old ${a.height} new ${b.height}`);
}
