// Compare the phase 6 back-office pages (old Next.js vs new PHP): Job List (+ approval modal),
// Queue, In Progress, Completed, QR Verification and Certificates (list, detail, send/revoke modals).
//
//   node tools/ui_parity/inspection_pages.mjs <oldBase> <newBase> <outDir> <renderedHtmlDir> [only]
//
// <renderedHtmlDir> holds <page>.html from render_admin.php. Both sides get the same mocked /api
// answers (and the same PNG for QR images), so no login or database data is involved.
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';

const require = createRequire(path.join(process.env.PLAYWRIGHT_DIR || process.cwd(), 'package.json'));
const { chromium } = require('playwright');
const { PNG } = require('pngjs');
const pixelmatch = require('pixelmatch').default || require('pixelmatch');

const [oldBase, newBase, outDir, htmlDir, only] = process.argv.slice(2);
fs.mkdirSync(outDir, { recursive: true });
const viewports = { desktop: { width: 1440, height: 900 }, mobile: { width: 375, height: 812 } };
const PATHS = { jobs: 'jobs', queue: 'queue', progress: 'auth/progress', completed: 'auth/completed', qr: 'auth/qr', certificates: 'auth/certificates', operations: 'operations', booking: 'booking' };
const qrPng = fs.readFileSync(path.join(path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Z]:)/, '$1')), '../../public/logo-trust-lab.png'));

const snap = { service_package: 'cert_90d', service_amount_before_discount: '2140.00', member_discount_amount: '214.00', member_tier: 'gold', promo_code: 'OPEN10', promo_discount_amount: '100.00', shipping_fee: '100.00', total: '1926.00' };
const base = {
  booking: 12, customer: 7, customer_email: 'somchai@example.com', customer_line: 'somchai', category: 'Bag', category_name: 'Bag', sub_category: null,
  color: 'Black', material: 'Caviar', accessories: 'Box, card', notes: 'มีรอยที่มุม', expert_instruction: '', payment_method: 'cash', price: '1926.00',
  express_service: false, price_snapshot: snap, vat_amount: '126.00', tag_code: '', shipping_status: 'not_applicable', tracking_number: null,
  photos: [{ id: 1, photo: '/logo-trust-lab.png', photo_type: 'staff' }], branch_name: 'BKK - Siam Square One', delivered_at: null, delivered_by: null,
};
const jobs = [
  { ...base, id: 42, job_id: 'TL2612-B-0042', booking_id: 'BK-0012', customer_name: 'Somchai Test', customer_phone: '0811111111', brand: 'Chanel', brand_name: 'Chanel', model: 'Classic Flap', serial_number: 'SN123', status: 'completed', result: 'authentic', queue_no: '1-003', payment_status: 'paid', created_at: '2026-11-30T10:15:00+07:00', updated_at: '2026-12-01T14:30:00+07:00', service_package: 'cert_90d', expert_source: 'Dev Admin', expert_name: 'Dev Admin', certificate_id: 'TL-ABC123DEF456', certificate_created_at: '2026-12-01T14:30:00+07:00', cert_status: 'authentic' },
  { ...base, id: 41, job_id: 'TL2612-W-0041', booking_id: 'BK-0011', customer_name: 'Somsri Test', customer_phone: '0822222222', brand: 'Rolex', brand_name: 'Rolex', model: 'Submariner', serial_number: '', status: 'completed', result: 'fake', queue_no: '1-002', payment_status: 'unpaid', created_at: '2026-11-29T09:00:00+07:00', updated_at: '2026-11-30T16:00:00+07:00', service_package: 'cert_15d', expert_source: '', expert_name: 'สถาบันตรวจวิเคราะห์ TRUST LAB (Senior Specialist)', certificate_id: 'TL-REVOKED0001', certificate_created_at: '2026-11-30T16:00:00+07:00', cert_status: 'revoked', category: 'Watch', category_name: 'Watch' },
  { ...base, id: 40, job_id: 'TL2612-B-0040', booking_id: 'BK-0010', customer_name: 'Anan Test', customer_phone: '0833333333', brand: 'Hermes', brand_name: 'Hermes', model: 'Birkin 30', serial_number: 'X9', status: 'in_progress', result: null, queue_no: '1-001', payment_status: 'paid', created_at: '2026-12-01T09:00:00+07:00', updated_at: '2026-12-01T10:00:00+07:00', service_package: 'cert_15d', expert_source: 'Dev Admin', expert_name: 'Dev Admin', certificate_id: null, certificate_created_at: null, cert_status: null },
  { ...base, id: 39, job_id: 'TL2612-B-0039', booking_id: 'BK-0009', customer_name: 'Mana Test', customer_phone: '0844444444', brand: 'Dior', brand_name: 'Dior', model: '', serial_number: null, status: 'pending', result: null, queue_no: '1-004', payment_status: 'unpaid', created_at: '2026-12-01T11:00:00+07:00', updated_at: '2026-12-01T11:00:00+07:00', service_package: 'photo_review', expert_source: '', expert_name: 'สถาบันตรวจวิเคราะห์ TRUST LAB (Senior Specialist)', certificate_id: null, certificate_created_at: null, cert_status: null },
  { ...base, id: 38, job_id: 'TL2612-B-0038', booking_id: 'BK-0008', customer_name: 'Chai Test', customer_phone: '0855555555', brand: 'Gucci', brand_name: 'Gucci', model: 'Marmont', serial_number: 'G1', status: 'completed', result: 'inconclusive', queue_no: '1-005', payment_status: 'paid', created_at: '2026-11-28T09:00:00+07:00', updated_at: '2026-11-28T12:00:00+07:00', service_package: 'photo_review', expert_source: 'X', expert_name: 'X', certificate_id: null, certificate_created_at: null, cert_status: null },
];
const users = [{ user_id: 1, username: 'admin', email: '', role: 'admin', branch: null, full_name: 'Dev Admin', phone: null, is_active: true }, { user_id: 2, username: 'expert1', email: '', role: 'expert', branch: null, full_name: '', phone: null, is_active: true }];
const certDetail = (code) => ({
  id: 5, certificate_id: code, photos: ['/logo-trust-lab.png'], all_photos: [
    { photo_id: 1, url: '/logo-trust-lab.png', source: 'staff', selected_for_cert: 1, display_order: 0 },
    { photo_id: 2, url: '/logo-trust-lab.png', source: 'customer', selected_for_cert: 0, display_order: 99 },
  ],
});
const cancellations = [{ id: 3, booking_id: 12, reason: 'ลูกค้าขอยกเลิก', status: 'pending', refund_amount: 1070, refund_status: 'not_required', refund_reference: '', created_at: '2026-12-01T07:00:00.123456Z' }, { id: 2, booking_id: 11, reason: '', status: 'approved', refund_amount: 0, refund_status: 'not_required', refund_reference: '', created_at: '2026-11-30T07:00:00Z' }];
const bookingRows = [
  { id: 12, booking_id: 'BK-261201-012', customer_name: 'Somchai Test', customer_phone: '0811111111', member_badge: 'corporate', brand: 'Chanel', brand_name: 'Chanel', model: 'Classic', category: 'Bag', service_type: 'authentication', booking_date: '2026-12-01', time_slot: '10:30:00', status: 'pending', delivery_method: 'self_pickup', cancel_reason: null },
  { id: 11, booking_id: 'BK-261130-011', customer_name: 'Somsri Test', customer_phone: '0822222222', member_badge: 'gold', brand: 'Rolex', brand_name: 'Rolex', model: '', category: 'Watch', service_type: 'auth_certificate', booking_date: '2026-11-30', time_slot: '14:00:00', status: 'completed', delivery_method: 'shipping', cancel_reason: null },
  { id: 10, booking_id: 'BK-261129-010', customer_name: 'Anan Test', customer_phone: '0833333333', member_badge: 'general', brand: 'Dior', brand_name: 'Dior', model: 'Lady', category: 'Bag', service_type: '', booking_date: '2026-11-29', time_slot: null, status: 'cancelled', delivery_method: 'self_pickup', cancel_reason: 'ลูกค้าขอยกเลิกเพราะติดธุระด่วนมากๆ' },
  { id: 9, booking_id: 'BK-261128-009', customer_name: 'Mana Test', customer_phone: '0844444444', member_badge: 'partner', brand: 'Gucci', brand_name: 'Gucci', model: '', category: '', service_type: 'certificate_only', booking_date: '2026-11-28', time_slot: '09:00:00', status: 'confirmed', delivery_method: 'self_pickup', cancel_reason: null },
];
const logs = [{ id: 1, certificate: 5, method: 'email', recipient: 'somchai@example.com', sent_at: '2026-12-01T15:00:00+07:00' }, { id: 2, certificate: 5, method: 'line', recipient: 'somchai', sent_at: '2026-12-01T15:05:00+07:00' }];

function apiAnswer(url) {
  const p = new URL(url).pathname.replace(/^.*\/api\//, '');
  if (p === 'operations') return { role: 'admin', bookings: [], jobs: jobs.map((j, i) => ({ ...j, shipping_status: ['pending_return', 'delivered', 'not_applicable', 'ready_to_ship', 'shipped'][i], tracking_number: i === 1 ? 'TH123' : '', delivered_at: i === 1 ? '2026-12-01T15:00:00+07:00' : null, delivered_by: i === 1 ? 'Dev Admin' : null })), cancellations };
  if (p === 'bookings') return bookingRows;
  if (p === 'jobs') return jobs;
  if (p === 'users') return users;
  if (/^jobs\/[^/]+\/photos$/.test(p)) return [{ photo_id: 1, photo_url: '/logo-trust-lab.png' }, { photo_id: 2, photo_url: '/logo-trust-lab.png' }];
  let m;
  if ((m = p.match(/^certificates\/([^/]+)\/send-logs$/))) return logs;
  if ((m = p.match(/^certificates\/([^/]+)$/))) return certDetail(decodeURIComponent(m[1]));
  return {};
}

const browser = await chromium.launch();
async function open(side, baseUrl, vp, page) {
  const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, reducedMotion: 'reduce', serviceWorkers: 'block' });
  await ctx.addInitScript(() => {
    localStorage.setItem('token', 'ui-test');
    localStorage.setItem('trustlab_cookie_consent', JSON.stringify({ preferences: { necessary: true }, version: '1.0' }));
    localStorage.setItem('user', JSON.stringify({ role: 'admin', full_name: 'Dev Admin' }));
  });
  const pg = await ctx.newPage();
  await pg.route('https://api.qrserver.com/**', (r) => r.fulfill({ status: 200, contentType: 'image/png', body: qrPng }));
  await pg.route('**/api/**', (r) => {
    const u = r.request().url();
    if (u.includes('/static/')) return r.continue();
    if (u.includes('/public/qrcode')) return r.fulfill({ status: 200, contentType: 'image/png', body: qrPng });
    return r.fulfill({ status: 200, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*' }, body: JSON.stringify({ data: apiAnswer(u) }) });
  });
  const url = '/authenzs/administator/' + PATHS[page];
  if (side === 'new') {
    const html = fs.readFileSync(path.join(htmlDir, page + '.html'), 'utf8');
    await pg.route(`**${url}`, (r) => r.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: html }));
  }
  await pg.goto(baseUrl + url, { waitUntil: 'load' });
  await pg.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  await pg.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important} nextjs-portal{display:none!important}' });
  await pg.waitForTimeout(800);
  return { ctx, page: pg };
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
  async operations(page, k, side) {
    await page.waitForSelector('text=TL2612-B-0042');
    await shot(page, `${k}-ops`, side);
    await page.locator('button', { hasText: 'คำขอยกเลิกและคืนเงิน' }).click();
    await shot(page, `${k}-ops-cancel`, side);
    await page.locator('button', { hasText: 'พิจารณาอนุมัติ' }).click();
    await shot(page, `${k}-ops-modal`, side);
  },
  async booking(page, k, side) {
    await page.waitForSelector('text=BK-261201-012');
    await shot(page, `${k}-booking`, side);
    await page.locator('button', { hasText: 'Priority Sort' }).click();
    await page.locator('button', { hasText: /^ยกเลิก$/ }).first().click();
    await shot(page, `${k}-booking-cancel`, side);
  },
  async jobs(page, k, side) {
    await page.waitForSelector('text=TL2612-B-0042');
    await shot(page, `${k}-jobs`, side);
    await page.locator('button', { hasText: 'ดู / แก้ไขผลตรวจ' }).first().click();
    await page.waitForSelector('text=รูปถ่ายสินค้าที่อัปโหลดไว้');
    await page.waitForTimeout(500);
    await shot(page, `${k}-jobs-modal`, side);
  },
  async queue(page, k, side) { await page.waitForSelector('text=TL2612-B-0040'); await shot(page, `${k}-queue`, side); },
  async progress(page, k, side) {
    await page.waitForSelector('text=TL2612-B-0040');
    await shot(page, `${k}-progress`, side);
    await page.locator('select').last().selectOption('pending');
    await shot(page, `${k}-progress-pending`, side);
  },
  async completed(page, k, side) {
    await page.waitForSelector('text=TL2612-B-0042');
    await page.locator('summary').first().click();
    await shot(page, `${k}-completed`, side);
  },
  async qr(page, k, side) {
    await shot(page, `${k}-qr-empty`, side);
    await page.locator('input').last().fill('TL-ABC123DEF456');
    await page.waitForTimeout(500);
    await shot(page, `${k}-qr`, side);
  },
  async certificates(page, k, side) {
    await page.waitForSelector('text=Certificate Detail');
    await page.waitForSelector('text=ส่งให้ลูกค้า (Line)');
    await shot(page, `${k}-cert-detail`, side);
    await page.locator('button', { hasText: /^ส่งให้ลูกค้า$/ }).click();
    await shot(page, `${k}-cert-send`, side);
    await page.locator('button', { hasText: 'ยกเลิก' }).first().click();
    await page.locator('button', { hasText: 'ยกเลิกใบเซอร์' }).click();
    await shot(page, `${k}-cert-revoke`, side);
    await page.locator('button', { hasText: /^ยกเลิก$/ }).first().click();
    await page.locator('button', { hasText: /^Certificate$/ }).click();
    await page.waitForSelector('text=Certificates Issued');
    await shot(page, `${k}-cert-list`, side);
    await page.locator('button', { hasText: 'เปิดดูใบเซอร์' }).nth(1).click();
    await page.waitForSelector('text=ถูกระงับ (Revoked)');
    await page.waitForTimeout(500);
    await shot(page, `${k}-cert-revoked`, side);
    await page.locator('button', { hasText: /^Certificate$/ }).click();
    await page.locator('button', { hasText: 'เปิดดูใบเซอร์' }).nth(2).click();
    await page.waitForSelector('text=ออกใบรับรองผลย้อนหลัง');
    await shot(page, `${k}-cert-nocert`, side);
  },
};

for (const [vpName, vp] of Object.entries(viewports)) {
  for (const name of Object.keys(scenarios)) {
    if (only && !only.split(',').includes(name)) continue;
    for (const [side, url] of [['old', oldBase], ['new', newBase]]) {
      const { ctx, page } = await open(side, url, vp, name);
      try { await scenarios[name](page, vpName, side); } catch (e) { console.log(`${vpName} ${name} ${side}: ${e.message.split('\n')[0]}`); }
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
