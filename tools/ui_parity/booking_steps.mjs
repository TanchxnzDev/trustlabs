// Walk the /booking wizard on the old and new site with the same clicks and compare each step.
//
//   node tools/ui_parity/booking_steps.mjs <oldBase> <newBase> <outDir> <photo.jpg>
//
// The quote / booking / QR API answers are mocked with the same JSON on both sides, so the
// screens only differ where the markup or CSS differs. Desktop 1440x900 and mobile 375x812.
import { createRequire } from 'node:module';
import fs from 'node:fs';
import path from 'node:path';

const require = createRequire(path.join(process.env.PLAYWRIGHT_DIR || process.cwd(), 'package.json'));
const { chromium } = require('playwright');
const { PNG } = require('pngjs');
const pixelmatch = require('pixelmatch').default || require('pixelmatch');

const [oldBase, newBase, outDir, photo] = process.argv.slice(2);
fs.mkdirSync(outDir, { recursive: true });
const viewports = { desktop: { width: 1440, height: 900 }, mobile: { width: 375, height: 812 } };

const QUOTE = {
  service_package: 'cert_90d', category: 'Bag', brand: 'Chanel', member_tier: 'general', subtotal: '2803.74', vat_amount: '196.26',
  shipping_fee: '100.00', total: '3100.00', service_amount: '3000.00', service_amount_before_discount: '3000.00',
  promo_code: '', promo_discount_amount: '0.00', prices_include_vat: true, quote_token: 'mock-token', delivery_method: 'shipping',
};
const json = (data, status = 200) => ({ status, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*' }, body: JSON.stringify(data) });

async function walk(base, vpName, vp, side, shots) {
  const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, reducedMotion: 'reduce' });
  await ctx.addInitScript(() => {
    try {
      localStorage.setItem('lang', 'en');
      localStorage.setItem('trustlab_cookie_consent', JSON.stringify({ preferences: { necessary: true }, version: '1.0' }));
    } catch (e) {}
  });
  await ctx.addCookies([{ name: 'lang', value: 'en', url: base }]);
  const page = await ctx.newPage();
  await page.route('**/api/checkout/quote', (r) => r.fulfill(json({ data: QUOTE })));
  await page.route('**/api/bookings', (r) => (r.request().method() === 'POST'
    ? r.fulfill(json({ data: { booking_id: 123, status: 'pending', payment_status: 'pending_review', quote: QUOTE, receipt_token: 'tok' } }, 201))
    : r.continue()));
  await page.goto(base + '/booking', { waitUntil: 'load' });
  await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important} nextjs-portal{display:none!important}' });
  await page.waitForSelector('text=1. SELECT BRANCH');
  await page.waitForTimeout(600);

  const shot = async (name) => {
    await page.mouse.move(0, 0);
    await page.evaluate(() => document.activeElement && document.activeElement.blur());
    await page.waitForTimeout(300);
    const file = path.join(outDir, `${vpName}-${name}-${side}.png`);
    await page.screenshot({ path: file, fullPage: true });
    (shots[`${vpName}-${name}`] ||= {})[side] = file;
  };
  const next = () => page.locator('button', { hasText: 'ขั้นตอนต่อไป' }).click();

  await shot('1-branch');
  await next();
  await page.locator('button', { hasText: 'ใบรับรอง 90 วัน' }).click();
  await shot('2-package');
  await next();
  await shot('3-contact');
  await page.locator('button', { hasText: 'Member Search' }).click();
  await shot('3b-member');
  await page.locator('button', { hasText: 'New Customer' }).click();
  await page.getByPlaceholder('กรอกชื่อ-นามสกุล', { exact: true }).fill('Test Customer');
  await page.getByPlaceholder('เบอร์โทรศัพท์ 10 หลัก').first().fill('0811111111');
  await page.getByText('จัดส่งสินค้าคืน', { exact: true }).click();
  await page.getByPlaceholder('กรอกชื่อ-นามสกุลผู้รับ').fill('Receiver');
  await page.getByPlaceholder('เบอร์โทรศัพท์ 10 หลัก').nth(1).fill('0822222222');
  await page.getByPlaceholder('บ้านเลขที่ อาคาร ชั้น หมู่บ้าน ซอย ถนน').fill('1 Test Road');
  await page.locator('main select').first().selectOption('กรุงเทพมหานคร');
  await page.getByPlaceholder('เลือกอำเภอ / เขต').fill('Pathumwan');
  await page.getByPlaceholder('เลือกตำบล / แขวง').fill('Lumphini');
  await page.getByPlaceholder('รหัสไปรษณีย์ 5 หลัก').fill('10330');
  await shot('3c-shipping');
  await next();
  await page.locator('button', { hasText: /^Chanel$/ }).click();
  await page.getByPlaceholder('เช่น Birkin 30, Submariner').fill('Classic Flap');
  await shot('4-product');
  await next();
  await page.waitForSelector('text=5. UPLOAD PHOTOS');
  await shot('5-photos-empty');
  await page.setInputFiles('input[type=file]', [photo, photo]);
  await page.waitForTimeout(800);
  await shot('5-photos');
  await next();
  await page.fill('input[type=date]', '2027-01-15');
  await page.locator('button', { hasText: '14:00-15:00' }).click();
  await shot('6-date');
  await next();
  await page.waitForSelector('text=ยอดชำระสุทธิ');
  await shot('7-summary');
  await page.locator('main select').first().selectOption('transfer');
  await page.setInputFiles('input[type=file]', photo);
  await page.waitForTimeout(800);
  await page.locator('input[type=checkbox]').check();
  await shot('7b-transfer');
  await page.locator('button', { hasText: 'ยืนยันการจองคิว' }).click();
  await page.waitForSelector('text=BOOKING CONFIRMED');
  await shot('8-done');
  await ctx.close();
}

const browser = await chromium.launch();
const results = [];
for (const [vpName, vp] of Object.entries(viewports)) {
  const shots = {};
  await walk(oldBase, vpName, vp, 'old', shots);
  await walk(newBase, vpName, vp, 'new', shots);
  for (const [key, s] of Object.entries(shots)) {
    const a = PNG.sync.read(fs.readFileSync(s.old));
    const b = PNG.sync.read(fs.readFileSync(s.new));
    const w = Math.max(a.width, b.width);
    const h = Math.max(a.height, b.height);
    const pad = (img) => {
      if (img.width === w && img.height === h) return img;
      const out = new PNG({ width: w, height: h });
      out.data.fill(255);
      PNG.bitblt(img, out, 0, 0, img.width, img.height, 0, 0);
      return out;
    };
    const diff = new PNG({ width: w, height: h });
    const n = pixelmatch(pad(a).data, pad(b).data, diff.data, w, h, { threshold: 0.15 });
    fs.writeFileSync(s.old.replace(/-old\.png$/, '-diff.png'), PNG.sync.write(diff));
    const pct = (n / (w * h)) * 100;
    results.push({ key, pct, oldH: a.height, newH: b.height });
    console.log(`${key.padEnd(26)} ${pct.toFixed(2).padStart(6)}% diff   height old ${a.height} new ${b.height}`);
  }
}
await browser.close();
fs.writeFileSync(path.join(outDir, 'results.json'), JSON.stringify(results, null, 2));
