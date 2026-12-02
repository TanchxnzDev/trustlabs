// Compare the member portal (old Next.js vs new PHP): /member/login, /member/register (+ error),
// /member (+ top-up steps), /member/profile and /login/line-callback.
//
//   node tools/ui_parity/member_pages.mjs <oldBase> <newBase> <outDir> <renderedHtmlDir> [only]
//
// <renderedHtmlDir> holds dashboard.html and profile.html from render_member.php (stand-in customer).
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

const bookings = [
  { id: 12, booking_id: 'BK-261201-012', status: 'pending', brand_name: 'Chanel', model: 'Classic Flap', service_name: 'Authentication + Certificate', branch_name: 'BKK - Siam Square One', booking_date: '2026-12-05', time_slot: '10:30:00', inspection_result: null },
  { id: 11, booking_id: 'BK-261130-011', status: 'completed', brand_name: 'Rolex', model: '', service_name: 'Authentication', branch_name: 'BKK - Siam Square One', booking_date: '2026-11-30', time_slot: '14:00:00', inspection_result: 'authentic' },
  { id: 10, booking_id: 'BK-261129-010', status: 'cancelled', brand_name: '', model: 'Lady', service_name: 'Authentication', branch_name: 'BKK - Siam Square One', booking_date: '2026-11-29', time_slot: null, booking_time: '09:00:00', inspection_result: null },
  { id: 9, booking_id: 'BK-261128-009', status: 'confirmed', brand_name: 'Dior', model: 'Saddle', service_name: 'Authentication', branch_name: 'BKK - Central', booking_date: '2026-11-28', time_slot: '11:00:00', inspection_result: 'fake' },
];
const dashboard = { profile: { id: 7, username: 'somchai', role: 'customer', full_name: 'Somchai Test', phone: '0811111111', email: 'somchai@example.com' }, wallet: { credit_balance: '2500.50', membership_level: 'Gold', discount_pct: 10 }, bookings };

const browser = await chromium.launch();
async function open(side, base, vp, url, html, loggedIn, answers = {}) {
  const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, reducedMotion: 'reduce', serviceWorkers: 'block' });
  await ctx.addInitScript((li) => {
    localStorage.setItem('trustlab_cookie_consent', JSON.stringify({ preferences: { necessary: true }, version: '1.0' }));
    if (li) { localStorage.setItem('token', 'ui-test'); localStorage.setItem('user', JSON.stringify({ role: 'customer', full_name: 'Somchai Test', username: 'somchai' })); }
  }, loggedIn);
  const page = await ctx.newPage();
  await page.route('**/api/**', (r) => {
    const u = r.request().url();
    if (u.includes('/static/')) return r.continue();
    const p = new URL(u).pathname.replace(/^.*\/api\//, '');
    const [status, body] = answers[p] || [200, { data: p === 'customer/dashboard' ? dashboard : {} }];
    return r.fulfill({ status, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*' }, body: JSON.stringify(body) });
  });
  if (side === 'new' && html) await page.route(`**${url}`, (r) => r.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: fs.readFileSync(path.join(htmlDir, html), 'utf8') }));
  await page.goto(base + url, { waitUntil: 'load' });
  await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  await page.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important} nextjs-portal{display:none!important}' });
  await page.waitForTimeout(900);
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
  login: { url: '/member/login', answers: { 'auth/login': [401, { error: 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง' }] }, async run(page, k, side) {
    await shot(page, `${k}-login`, side);
    await page.locator('form input').nth(0).fill('nobody');
    await page.locator('input[type="password"]').fill('wrong');
    await page.locator('form button').click();
    await page.waitForSelector('text=ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
    await shot(page, `${k}-login-error`, side);
  } },
  register: { url: '/member/register', answers: { 'auth/customer/register': [400, { error: 'เบอร์โทรศัพท์นี้ถูกใช้งานในระบบแล้ว' }] }, async run(page, k, side) {
    await shot(page, `${k}-register`, side);
    const ins = page.locator('form input');
    await ins.nth(0).fill('somchai'); await ins.nth(1).fill('Somchai Test'); await ins.nth(2).fill('0811111111'); await ins.nth(4).fill('secret12');
    await page.locator('form button').click();
    await page.waitForSelector('text=เบอร์โทรศัพท์นี้ถูกใช้งานในระบบแล้ว');
    await shot(page, `${k}-register-error`, side);
  } },
  dashboard: { url: '/member', html: 'dashboard.html', loggedIn: true, answers: { 'customer/topup/initiate': [201, { data: { topup_id: 5, amount: '1000.00', payment_method: 'promptpay' } }] }, async run(page, k, side) {
    await page.waitForSelector('text=BK-261201-012');
    await shot(page, `${k}-dashboard`, side);
    await page.locator('button', { hasText: 'เติมเครดิตสะสม' }).click();
    await page.locator('button', { hasText: '1,000 บาท' }).click();
    await shot(page, `${k}-topup-1`, side);
    await page.locator('button', { hasText: 'ดำเนินการต่อ' }).click();
    await page.waitForSelector('text=อัปโหลดสลิปหลักฐานการโอนเงิน');
    await page.locator('.fixed input[type="file"], .tl-md-modal input[type="file"]').setInputFiles(logo);
    await page.waitForTimeout(600);
    await shot(page, `${k}-topup-2`, side);
  } },
  profile: { url: '/member/profile', html: 'profile.html', loggedIn: true, async run(page, k, side) {
    await page.waitForSelector('text=ข้อมูลบัญชีและข้อมูลส่วนบุคคล');
    await shot(page, `${k}-profile`, side);
    await page.locator('input[type="password"]').nth(0).fill('abcdef');
    await page.locator('input[type="password"]').nth(1).fill('abcdeg');
    await page.locator('button', { hasText: 'บันทึกข้อมูล' }).click();
    await page.waitForSelector('text=ไม่ตรงกัน');
    await shot(page, `${k}-profile-error`, side);
  } },
  callback: { url: '/login/line-callback', async run(page, k, side) {
    await page.waitForSelector('text=ไม่พบ Authorization Code');
    await shot(page, `${k}-line-callback`, side);
  } },
};

for (const [vpName, vp] of Object.entries(viewports)) {
  for (const [name, sc] of Object.entries(scenarios)) {
    if (only && !only.split(',').includes(name)) continue;
    for (const [side, base] of [['old', oldBase], ['new', newBase]]) {
      const { ctx, page } = await open(side, base, vp, sc.url, sc.html, !!sc.loggedIn, sc.answers || {});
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
