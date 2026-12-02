// Compare the phase 9 back-office pages (old Next.js vs new PHP): Dashboard, Analytics, Reports,
// Customers, Membership (+ top-up modal, slip review), Partners & Contacts (+ modals), Users (+ modal),
// Services & Pricing (+ rate editor), Promo Codes (+ form) and System.
//
//   node tools/ui_parity/admin_more_pages.mjs <oldBase> <newBase> <outDir> <renderedHtmlDir> [only]
//
// <renderedHtmlDir> holds <page>.html from render_admin.php. Both sides get the same mocked /api answers.
// The mocks carry both the field names the old pages read and the ones the API really sends, so the
// pages whose old field names were wrong (contacts) can still be compared.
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
const PATHS = { dashboard: 'dashboard', analytics: 'analytics', reports: 'reports', customers: 'customers', membership: 'membership', contacts: 'contacts', users: 'settings/users', pricing: 'settings/pricing', promos: 'settings/promo-codes', system: 'settings/system' };

const job = (id, o) => ({ id, job_id: `TL2612-B-00${id}`, customer_name: 'Somchai Test', brand: o.brand, brand_name: o.brand, model: o.model || '', category: o.cat, category_name: o.cat, price: '1926.00', ...o });
const jobs = [
  job(42, { brand: 'Chanel', model: 'Classic Flap', cat: 'Bag', status: 'completed', result: 'authentic', payment_status: 'paid', queue_no: '1-003' }),
  job(41, { brand: 'Rolex', model: 'Submariner', cat: 'Watch', status: 'completed', result: 'fake', payment_status: 'unpaid', queue_no: '1-002', customer_name: '' }),
  job(40, { brand: 'Hermes', model: 'Birkin 30', cat: 'Bag', status: 'in_progress', result: null, payment_status: 'paid', queue_no: '1-001' }),
  job(39, { brand: 'Chanel', model: '', cat: 'Shoes', status: 'pending', result: null, payment_status: 'unpaid', queue_no: null, price: '500.00' }),
  job(38, { brand: 'Gucci', model: 'Marmont', cat: 'Bag', status: 'completed', result: 'inconclusive', payment_status: 'paid', queue_no: '1-005' }),
  job(37, { brand: 'Dior', model: 'Lady', cat: 'Accessories', status: 'cancelled', result: null, payment_status: 'unpaid', queue_no: '1-006' }),
];
// total_revenue equals the paid jobs (the old dashboard always showed that sum).
const stats = { total_jobs: 6, completed_jobs: 3, authentic_jobs: 1, fake_jobs: 1, inconclusive_jobs: 1, revenue_cash: 1926, revenue_transfer: 1926.5, revenue_card: 0, revenue_promptpay: 1925.5, revenue_member: 0, total_revenue: 5778, refunds: 1070, shipping_received: 100 };
const report = { date: '01/12/2026', date_from: '2026-12-01', date_to: '2026-12-01', stats };
const cust = (id, name, phone, level, extra) => ({ id, customer_id: id, full_name: name, phone_number: phone, email: extra.email || '', line_id: extra.line || '', membership_level_name: level, credit_balance: extra.credit || '0.00', created_at: '2026-11-01T10:00:00+07:00', first_service_at: extra.first || null });
const customers = [
  cust(7, 'Somchai Test', '0811111111', 'Gold', { email: 'somchai@example.com', line: 'somchai', credit: '4000.00', first: '2026-11-05T09:00:00+07:00' }),
  cust(8, 'Somsri Partner', '0822222222', 'Partner', { credit: '12500.50' }),
  cust(9, 'Anan General', '0833333333', 'general', {}),
  cust(10, 'Mana Platinum', '0844444444', 'Platinum', { credit: '0.00', first: '2026-11-20T09:00:00+07:00' }),
];
const txs = [
  { transaction_id: 'adjust:1', full_name: 'Somchai Test', phone: '0811111111', description: 'เติมเครดิตสะสมหน้าร้าน', amount: '4000.00', type: 'add', created_at: '2026-12-01T10:00:00+07:00' },
  { transaction_id: 'job:2', full_name: 'Somsri Partner', phone: '0822222222', description: 'ชำระค่าบริการ', amount: '1070.00', type: 'deduct', created_at: '2026-12-01T11:00:00+07:00' },
];
const contacts = [
  { id: 3, contact_id: 3, name: 'Khun A', email: 'a@example.com', phone: '0899999999', subject: 'สอบถามบริการ', message: 'สอบถามบริการ\nอยากทราบราคาตรวจกระเป๋า', status: 'unread', created_at: '2026-12-01T10:00:00+07:00' },
  { id: 2, contact_id: 2, name: 'Khun B', email: 'b@example.com', phone: '', subject: 'ขอใบเสนอราคา', message: 'ขอใบเสนอราคา', status: 'read', created_at: '2026-11-30T09:00:00+07:00' },
];
const partners = [
  { id: 5, partner_id: 5, business_name: 'Luxury Shop', company_name: 'Luxury Shop', contact_name: 'Khun C', email: 'c@example.com', phone: '0812345678', message: 'สนใจเป็นพาร์ทเนอร์', status: 'pending', created_at: '2026-12-01T08:00:00+07:00' },
  { id: 4, partner_id: 4, business_name: 'Brand Hub', company_name: 'Brand Hub', contact_name: 'Khun D', email: 'd@example.com', phone: '0823456789', message: '', status: 'approved', created_at: '2026-11-29T08:00:00+07:00' },
  { id: 3, partner_id: 3, business_name: 'Old Store', company_name: 'Old Store', contact_name: 'Khun E', email: 'e@example.com', phone: '0834567890', message: 'x', status: 'rejected', created_at: '2026-11-28T08:00:00+07:00' },
];
const users = [
  { user_id: 1, username: 'admin', email: 'admin@example.com', role: 'admin', branch: null, full_name: 'Dev Admin', phone: '0800000000', is_active: true, line_user_id: '' },
  { user_id: 2, username: 'expert1', email: '', role: 'expert', branch: null, full_name: 'Expert One', phone: null, is_active: true, line_user_id: '' },
];
const config = {
  policy: { approved: true, prices_include_vat: true, shipping_taxable: false, shipping_fee: '100.00' },
  rates: [
    { id: 1, package_id: 'cert_15d', category: 'Bag', brand: 'Chanel', member_tier: 'general', amount: '1200.00' },
    { id: 2, package_id: 'cert_90d', category: 'Bag', brand: 'Chanel', member_tier: 'partner', amount: '1020.00' },
    { id: 3, package_id: 'cert_15d', category: 'Watch', brand: 'Rolex', member_tier: 'gold', amount: '1140.00' },
  ],
  packages: [{ code: 'cert_15d', name: 'Cert 15', validity_days: 15 }],
};
const brands = [{ brand_id: 1, brand_name: 'Chanel' }, { brand_id: 2, brand_name: 'Hermes' }, { brand_id: 3, brand_name: 'Louis Vuitton' }];
const promos = [
  { id: 1, code: 'PROMO1000', description: 'Test 1000 THB discount', discount_type: 'fixed', discount_value: '1000.00', min_spend: '1000.00', max_discount: null, valid_from: null, valid_to: null, usage_limit: null, used_count: 2, is_active: true, created_at: '2026-11-01T10:00:00+07:00' },
  { id: 2, code: 'NEW10', description: '', discount_type: 'percentage', discount_value: '10.00', min_spend: '0.00', max_discount: '500.00', valid_from: '2026-11-01T00:00:00+07:00', valid_to: '2099-01-31T23:59:00+07:00', usage_limit: 100, used_count: 0, is_active: false, created_at: '2026-11-01T10:00:00+07:00' },
  { id: 3, code: 'OLD5', description: 'หมดอายุแล้ว', discount_type: 'fixed', discount_value: '50.00', min_spend: '0.00', max_discount: null, valid_from: null, valid_to: '2020-01-01T00:00:00+07:00', usage_limit: 5, used_count: 5, is_active: true, created_at: '2019-11-01T10:00:00+07:00' },
];
const topups = [{ id: 9, customer__full_name: 'Somchai Test', amount: '2000.00' }];
const slip = 'data:image/png;base64,' + fs.readFileSync(path.join(path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Z]:)/, '$1')), '../../public/logo-trust-lab.png')).toString('base64');

function apiAnswer(url) {
  const u = new URL(url);
  const p = u.pathname.replace(/^.*\/api\//, '');
  if (p === 'jobs') return jobs;
  if (p === 'reports/daily') return report;
  if (p === 'customers/search') return u.searchParams.get('phone') ? [customers[0]] : customers;
  if (p === 'members') return customers;
  if (p === 'members/transactions') return txs;
  if (p === 'operations') return { role: 'admin', bookings: [], jobs: [], cancellations: [], topups };
  if (/^topups\/\d+\/review$/.test(p)) return { evidence: slip };
  if (p === 'contacts') return contacts;
  if (p === 'partners') return partners;
  if (p === 'users') return users;
  if (p === 'settings/checkout') return config;
  if (p === 'brands') return brands;
  if (p === 'promo-codes') return promos;
  return {};
}

const browser = await chromium.launch();
async function open(side, baseUrl, vp, page) {
  const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, reducedMotion: 'reduce', serviceWorkers: 'block', timezoneId: 'Asia/Bangkok', locale: 'th-TH' });
  await ctx.addInitScript(() => {
    localStorage.setItem('token', 'ui-test');
    localStorage.setItem('trustlab_cookie_consent', JSON.stringify({ preferences: { necessary: true }, version: '1.0' }));
    localStorage.setItem('user', JSON.stringify({ role: 'admin', full_name: 'Dev Admin' }));
  });
  const pg = await ctx.newPage();
  await pg.route('**/api/**', (r) => {
    const u = r.request().url();
    if (u.includes('/static/')) return r.continue();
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
  async dashboard(page, k, side) { await page.waitForSelector('text=Classic Flap'); await shot(page, `${k}-dashboard`, side); },
  async analytics(page, k, side) { await page.waitForSelector('text=Accessories'); await shot(page, `${k}-analytics`, side); },
  async reports(page, k, side) {
    await page.waitForSelector('text=TRUST LAB THAILAND');
    await shot(page, `${k}-reports`, side);
    await page.locator('select').first().selectOption('month');
    await shot(page, `${k}-reports-month`, side);
  },
  async customers(page, k, side) { await page.waitForSelector('text=Somsri Partner'); await shot(page, `${k}-customers`, side); },
  async membership(page, k, side) {
    await page.waitForSelector('text=Mana Platinum');
    await page.waitForSelector('text=รายการเติมเครดิตรอตรวจสอบ');
    await shot(page, `${k}-membership`, side);
    await page.locator('button', { hasText: 'ดูสลิปและตรวจสอบ' }).click();
    await page.waitForSelector('img[alt="สลิปเติมเครดิต"]');
    await page.locator('input[placeholder^="เลขอ้างอิง"]').fill('REF123');
    await shot(page, `${k}-membership-slip`, side);
    await page.locator('button', { hasText: '+ เติมเงินเครดิตสะสม' }).click();
    await page.locator('input[placeholder^="ป้อนเบอร์"]').fill('0811111111');
    await page.locator('button', { hasText: /^ค้นหา$/ }).click();
    await page.waitForSelector('text=ลูกค้าที่เลือก');
    await shot(page, `${k}-membership-modal`, side);
  },
  async contacts(page, k, side) {
    await page.waitForSelector('text=Khun A');
    await shot(page, `${k}-contacts`, side);
    await page.locator('button', { hasText: 'เปิดอ่าน' }).first().click();
    await shot(page, `${k}-contacts-modal`, side);
    await page.locator('button', { hasText: '✕' }).click();
    await page.locator('button', { hasText: 'ใบสมัครพาร์ทเนอร์' }).click();
    await shot(page, `${k}-partners`, side);
    await page.locator('button', { hasText: 'ตรวจสอบ' }).first().click();
    await shot(page, `${k}-partners-modal`, side);
  },
  async users(page, k, side) {
    await page.waitForSelector('text=Expert One');
    await shot(page, `${k}-users`, side);
    await page.locator('button', { hasText: '+ เพิ่มพนักงาน' }).click();
    await shot(page, `${k}-users-modal`, side);
  },
  async pricing(page, k, side) {
    await page.waitForSelector('text=Louis Vuitton');
    await shot(page, `${k}-pricing`, side);
    await page.locator('button', { hasText: 'แก้ไข' }).first().click();
    await shot(page, `${k}-pricing-edit`, side);
  },
  async promos(page, k, side) {
    await page.waitForSelector('text=PROMO1000');
    await shot(page, `${k}-promos`, side);
    await page.locator('button', { hasText: 'แก้ไข' }).nth(1).click();
    await shot(page, `${k}-promos-edit`, side);
  },
  async system(page, k, side) { await page.waitForSelector('text=Cloaked Slug'); await shot(page, `${k}-system`, side); },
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
