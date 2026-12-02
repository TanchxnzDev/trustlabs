/*
 * Walk-in / New Sale: port of the old app/authenzs/administator/walk-in/page.tsx.
 * One state object, full re-render on change (focus and caret kept). The camera <video> lives
 * outside the re-rendered markup so the stream survives re-renders.
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-walkin');
  if (!root) return;
  const D = root.dataset;
  const SPRITE = D.sprite;
  const ADMIN = D.adminBase;
  const ROLE = D.role || '';
  const CSRF = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  const categories = ['Bag', 'Clothes', 'Shoes', 'Accessories', 'Watch'];
  const baseBrands = ['Hermes', 'Chanel', 'Dior', 'Louis Vuitton', 'Gucci', 'Prada', 'Celine', 'Loewe', 'Goyard', 'Fendi', 'Balenciaga', 'Rolex', 'Cartier'];
  const serviceNames = { cert_15d: 'ตรวจสินค้า + ใบรับรอง 15 วัน + แท็ก', cert_90d: 'ตรวจสินค้า + ใบรับรอง 90 วัน + แท็ก', photo_review: 'Photo Review — ตรวจผ่านรูปภาพ' };
  const paymentNames = { cash: 'เงินสด', credit_card: 'บัตรเครดิต / EDC', transfer: 'โอนเงิน', promptpay: 'QR PromptPay', wallet: 'เครดิตสะสม', shop: 'รอรับชำระ' };
  const statuses = { pending: 'รอตรวจสอบ', confirmed: 'รับงานแล้ว', in_progress: 'กำลังตรวจสอบ', completed: 'ตรวจเสร็จแล้ว', cancelled: 'ยกเลิกแล้ว', unpaid: 'ยังไม่ชำระ', paid: 'ชำระแล้ว', pending_review: 'รอตรวจสอบสลิป', rejected: 'สลิปไม่ผ่าน', authentic: 'แท้', fake: 'ปลอม', pending_return: 'รอส่งคืน', ready_to_ship: 'พร้อมส่ง', shipped: 'ส่งแล้ว', delivered: 'ลูกค้ารับแล้ว', not_applicable: 'รับที่สาขา' };
  const presets = ['โปรโมชั่นเปิดร้าน (Grand Opening)', 'โปรโมชั่นพิเศษเปิดตัว', 'ราคาพิเศษตามตกลง', 'สินค้ายังไม่มีในตารางราคา'];
  const initial = () => ({ customerName: '', phone: '', email: '', line_id: '', customer_note: '', category: 'Bag', brand: '', model: '', color: '', material: '', serial_number: '', tag_code: '', accessories: '', note: '', expert_instruction: '', service_package: 'cert_15d', branch_id: '', delivery_method: 'self_pickup', return_address_name: '', return_phone: '', return_address_detail: '', return_subdistrict: '', return_district: '', return_province: '', return_postal_code: '', manual_service_amount: '', price_reason: '', promo_code: '', membership_level: 'general' });

  const money = (n) => (n === undefined || n === null ? '—' : Number(n).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
  const message = (e) => (e instanceof Error && e.message ? e.message : 'ทำรายการไม่สำเร็จ');
  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icon = (name, size, cls = '', stroke = 2) => `<svg class="icon ${cls}" width="${size}" height="${size}" stroke-width="${stroke}" aria-hidden="true" focusable="false"><use href="${SPRITE}#i-${name}"></use></svg>`;
  const api = (path, body, method) => TL.api('/api/' + path, body === undefined ? { method: method || 'GET' } : { method: method || 'POST', body });
  const uuid = () => {
    if (crypto.randomUUID) { try { return crypto.randomUUID(); } catch (e) { /* insecure context */ } }
    const b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    const h = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
  };
  function readPhoto(file) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 8 * 1024 * 1024) {
      return Promise.reject(new Error('ใช้ภาพ JPG, PNG หรือ WebP ขนาดไม่เกิน 8 MB ต่อภาพ'));
    }
    return new Promise((resolve, reject) => {
      const r = new FileReader(); r.onload = () => resolve(String(r.result)); r.onerror = () => reject(new Error('อ่านภาพไม่สำเร็จ')); r.readAsDataURL(file);
    });
  }

  const S = {
    form: initial(), customer: null, customerMode: 'new', query: '', matches: [], branches: [], brandOptions: baseBrands.slice(),
    packages: [], photos: [], quote: null, quoteError: '', quoting: false, quoteKey: '', error: '', notice: '', busy: false,
    method: 'cash', paid: false, reference: '', qr: '', sale: null, history: null, uncertain: false, pending: null, evidence: '',
    tax: { name: '', no: '', address: '', branch: 'สำนักงานใหญ่' }, editOpen: false, edit: null,
    cam: { open: false, active: false, error: '', photos: [] },
  };

  // ------------------------------------------------------------------ pricing (debounced like the old useEffect)
  function pricing() {
    const f = S.form;
    const p = { service_package: f.service_package, category: f.category, brand: f.brand, membership_level: f.membership_level, customer_id: S.customer ? S.customer.id : undefined, delivery_method: f.delivery_method };
    if (f.promo_code && f.promo_code.trim()) p.promo_code = f.promo_code.trim();
    if (f.manual_service_amount !== '') { p.manual_service_amount = f.manual_service_amount; p.price_reason = f.price_reason; }
    return p;
  }
  let quoteTimer = null; let quoteSeq = 0;
  function syncQuote() {
    const p = pricing();
    const key = JSON.stringify([p, !!S.sale]);
    if (key === S.quoteKey) return;
    S.quoteKey = key; S.quote = null; S.qr = ''; S.quoteError = '';
    clearTimeout(quoteTimer); const seq = ++quoteSeq;
    if (S.sale || !p.brand.trim()) { S.quoting = false; return; }
    S.quoting = true;
    quoteTimer = setTimeout(() => {
      api('checkout/quote', p).then((q) => { if (seq === quoteSeq) S.quote = q; })
        .catch((e) => { if (seq === quoteSeq) S.quoteError = message(e); })
        .finally(() => { if (seq === quoteSeq) { S.quoting = false; render(); } });
    }, 300);
  }

  // Customer display (old /pos-display page listens on this channel).
  let channel = null;
  try { channel = new BroadcastChannel('trustlab_checkout_v2'); } catch (e) { channel = null; }
  function snapshot() {
    const sale = S.sale; const q = (sale && sale.booking.price_snapshot) || S.quote;
    return q ? {
      version: Date.now(), customerName: (sale && sale.booking.customer_name) || S.form.customerName,
      brand: (sale && sale.booking.brand) || S.form.brand, model: (sale && sale.booking.model) || S.form.model,
      serviceName: serviceNames[(sale && sale.booking.service_package) || S.form.service_package], qr: S.qr,
      paymentStatus: (sale && sale.booking.payment_status) || 'unpaid', quote: q,
    } : null;
  }
  if (channel) channel.onmessage = (e) => { if (e.data && e.data.type === 'request_snapshot') channel.postMessage({ type: 'snapshot', value: snapshot() }); };
  let lastSnap = '';
  function broadcast() {
    if (!channel) return;
    const v = snapshot(); const k = JSON.stringify(v && Object.assign({}, v, { version: 0 }));
    if (k !== lastSnap) { lastSnap = k; channel.postMessage({ type: 'snapshot', value: v }); }
  }

  // ------------------------------------------------------------------ actions
  async function run(action) {
    S.busy = true; S.error = ''; S.notice = ''; render();
    try { await action(); } catch (e) { S.error = message(e); } finally { S.busy = false; render(); }
  }
  function selectSale(v) {
    Object.assign(S, { sale: v, history: null, evidence: '', paid: false, qr: '', reference: '' });
    S.method = v.booking.payment_method === 'shop' ? 'cash' : v.booking.payment_method;
    const b = v.booking;
    S.tax = { name: b.customer_name || '', no: '', branch: 'สำนักงานใหญ่', address: [b.return_address_detail, b.return_subdistrict, b.return_district, b.return_province, b.return_postal_code].filter(Boolean).join(' ') };
  }
  const refresh = async () => { if (S.sale) selectSale(await api('walk-in?booking_id=' + S.sale.booking.id)); };
  const loadHistory = () => run(async () => { S.history = await api('walk-in'); });
  const search = () => run(async () => {
    const rows = await api('customers/search?q=' + encodeURIComponent(S.query));
    S.matches = rows; if (!rows.length) S.notice = 'ไม่พบลูกค้า กรุณาเลือก “ลูกค้าใหม่” และกรอกข้อมูล';
  });
  function chooseCustomer(c) {
    S.customer = c; S.matches = [];
    Object.assign(S.form, { customerName: c.full_name, phone: c.phone_number, email: c.email || '', line_id: c.line_id || '', customer_note: c.note || '', membership_level: (c.membership_level_name || 'general').toLowerCase() });
  }
  function reset() {
    Object.assign(S, {
      sale: null, history: null, form: Object.assign(initial(), { branch_id: S.branches.length === 1 ? String(S.branches[0].id) : '' }), customer: null,
      customerMode: 'new', photos: [], quote: null, error: '', notice: '', paid: false, reference: '', method: 'cash', qr: '', uncertain: false, pending: null,
    });
    window.history.replaceState({}, '', window.location.pathname);
  }
  async function deletePhoto(photoId, index) {
    if (!S.sale || !photoId) return;
    if (!window.confirm(`ยืนยันการลบรูปภาพที่ ${(index || 0) + 1} ออกจากรายการนี้?`)) return;
    await run(async () => { await api(`bookings/${S.sale.booking.id}/photos/${photoId}`, undefined, 'DELETE'); await refresh(); S.notice = 'ลบรูปภาพเรียบร้อยแล้ว'; });
  }

  function openEdit() {
    const s = S.sale; if (!s) return;
    const b = s.booking; const j = s.job || {}; const custom = !!(b.price_snapshot && b.price_snapshot.price_reason);
    S.edit = {
      customer_name: b.customer_name || '', customer_phone: b.customer_phone || '', customer_email: b.customer_email || '',
      brand: b.brand || '', model: b.model || '', category: b.category || 'Bag', color: j.color || '', material: j.material || '',
      serial_number: j.serial_number || '', tag_code: j.tag_code || j.certificate_id || '', accessories: j.accessories || '', note: b.note || '',
      expert_instruction: j.expert_instruction || '', service_package: b.service_package || 'cert_15d', delivery_method: b.delivery_method || 'self_pickup',
      return_address_name: b.return_address_name || '', return_phone: b.return_phone || '', return_address_detail: b.return_address_detail || '',
      return_subdistrict: b.return_subdistrict || '', return_district: b.return_district || '', return_province: b.return_province || '',
      return_postal_code: b.return_postal_code || '', override_price: custom,
      manual_service_amount: custom ? String(b.price_snapshot.service_amount || '') : '', price_reason: (b.price_snapshot && b.price_snapshot.price_reason) || '',
    };
    S.editOpen = true;
  }
  const saveEdit = () => run(async () => {
    if (!S.sale) return;
    const updated = await api('walk-in', Object.assign({ booking_id: S.sale.booking.id, action: 'update_only' }, S.edit));
    selectSale(updated); S.editOpen = false; S.notice = 'บันทึกการแก้ไขข้อมูลเรียบร้อยแล้ว';
  });

  const submit = () => run(async () => {
    const f = S.form;
    if (!S.pending) {
      if (S.customerMode === 'existing' && !S.customer) throw new Error('กรุณาเลือกลูกค้าที่ค้นพบ');
      if (!f.customerName.trim() || !f.phone.trim()) throw new Error('กรุณากรอกชื่อและเบอร์โทรลูกค้าให้ครบถ้วน');
      if (!f.brand.trim()) throw new Error('กรุณาระบุหรือเลือกแบรนด์สินค้า');
      if (!f.model.trim()) throw new Error('กรุณาระบุรุ่น / Model ของสินค้า');
      if (!f.branch_id) throw new Error('กรุณาเลือกสาขารับงานในข้อ 3');
      if (!S.quote) throw new Error('กรุณาเลือกข้อมูลให้ครบเพื่อคำนวณยอดชำระก่อนยืนยัน');
      if (S.method === 'wallet' && (!S.customer || !S.paid)) throw new Error('เลือกสมาชิกและยืนยันชำระแล้วเพื่อหักเครดิต');
      if (S.paid && S.method !== 'cash' && S.method !== 'wallet' && !S.reference.trim()) throw new Error('กรุณากรอกเลขอ้างอิงการรับเงิน');
      if (f.service_package === 'photo_review' && !S.photos.length) throw new Error('กรุณาแนบภาพสินค้า');
      if (f.delivery_method === 'shipping' && (!f.return_address_detail || !f.return_subdistrict || !f.return_district || !f.return_province || !f.return_postal_code)) {
        throw new Error('กรุณากรอกที่อยู่สำหรับจัดส่งพัสดุคืนให้ครบถ้วน');
      }
      const now = new Date();
      S.pending = Object.assign({}, f, pricing(), {
        customer_id: S.customer ? S.customer.id : undefined, photos: S.photos,
        return_address_name: f.return_address_name || f.customerName, return_phone: f.return_phone || f.phone,
        date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Bangkok' }).format(now),
        timeSlot: new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Bangkok', hour: '2-digit', minute: '2-digit', hour12: false }).format(now),
        request_key: uuid(), quote_token: S.quote.quote_token,
        payment_method: S.method, method: S.method, mark_paid: S.paid, amount: S.quote.total,
        reference: S.reference.trim() || (S.method === 'cash' ? 'รับเงินสดที่เคาน์เตอร์' : ''),
      });
    }
    try {
      const value = await api('walk-in', S.pending);
      selectSale(value); S.pending = null; S.uncertain = false; S.notice = 'สร้างงานและรับเข้าคิวเรียบร้อยแล้ว';
      window.location.href = ADMIN + '/jobs';
    } catch (e) {
      if (e.status >= 400 && e.status < 500) { S.pending = null; S.uncertain = false; } else S.uncertain = true;
      throw e;
    }
  });
  const receivePayment = () => run(async () => {
    if (!S.sale) return;
    await api(`bookings/${S.sale.booking.id}/counter-payment`, { method: S.method, amount: S.sale.booking.price_snapshot.total, reference: S.reference.trim() || (S.method === 'cash' ? 'รับเงินสดที่เคาน์เตอร์' : '') });
    await refresh(); S.notice = 'บันทึกชำระแล้วเรียบร้อย';
  });
  const queueAndRedirect = () => run(async () => {
    if (!S.sale) return;
    selectSale(await api('walk-in', { booking_id: S.sale.booking.id }));
    S.notice = 'รับเข้าคิวเรียบร้อยแล้ว กำลังพาไปหน้า Job Registry...';
    setTimeout(() => { window.location.href = ADMIN + '/jobs'; }, 500);
  });
  const createQr = () => run(async () => {
    const data = S.sale ? await api('walk-in/qr', { booking_id: S.sale.booking.id }) : await api('payments/promptpay/generate', { quote_token: S.quote && S.quote.quote_token });
    S.qr = data.qr_image;
  });

  // Tax invoice / 80mm slip (old POST form to public/invoice/preview, opened in a new tab).
  function printInvoice(slip) {
    const s = S.sale; if (!s) return;
    const b = s.booking; const j = s.job || {}; const ps = b.price_snapshot || {};
    const orig = Number(ps.service_amount_before_discount || ps.total || 0);
    const disc = Number(ps.promo_discount_amount || 0) + Number(ps.member_discount_amount || 0);
    const net = Number(ps.total || 0);
    const unit = orig > net ? orig : net + disc;
    const payload = {
      customerData: {
        name: S.tax.name.trim() || b.customer_name, phone: b.customer_phone, email: b.customer_email || '', type: b.member_badge || 'General',
        address: S.tax.address.trim() || (b.return_address_detail ? `${b.return_address_detail} ${b.return_subdistrict || ''} ${b.return_district || ''} ${b.return_province || ''}` : '-'),
        taxId: S.tax.no.trim() || '-', branch: S.tax.branch.trim() || 'สำนักงานใหญ่',
      },
      productData: { brand: j.brand || b.brand, model: j.model || b.model, category: j.category || b.category, serialNumber: j.serial_number || '—' },
      items: [{ name: `บริการตรวจสินค้า (${j.brand || b.brand} ${j.model || b.model})`, quantity: 1, price: unit, discount: disc, amount: net }],
      totalCost: net, discount: disc, paymentMethod: b.payment_method, paymentStatus: b.payment_status,
      jobId: j.job_id || '', queueNo: j.queue_no || b.booking_id, expertNote: j.expert_instruction || b.note || '',
    };
    const form = document.createElement('form');
    form.method = 'POST'; form.target = '_blank';
    form.action = D.invoiceUrl + (slip ? '?slip=1' : '');
    for (const [k, v] of [['data', JSON.stringify(payload)], ['csrfmiddlewaretoken', CSRF]]) {
      const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; form.appendChild(i);
    }
    document.body.appendChild(form); form.submit(); document.body.removeChild(form);
  }

  // ------------------------------------------------------------------ TrustLab Cam
  const video = document.createElement('video');
  video.playsInline = true; video.autoplay = true; video.muted = true; video.setAttribute('playsinline', '');
  let stream = null;
  function stopCam() { if (stream) { stream.getTracks().forEach((t) => t.stop()); stream = null; } S.cam.active = false; }
  async function startCam() {
    S.cam.error = ''; render();
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false });
      video.srcObject = stream; video.play().catch(() => {});
      S.cam.active = true;
    } catch (err) {
      const msg = err instanceof Error ? err.message || err.name : String(err);
      S.cam.error = /Permission|NotAllowed/.test(msg + (err && err.name)) ? 'กรุณาอนุญาตให้ระบบเข้าถึงกล้อง' : `เกิดข้อผิดพลาดในการเปิดกล้อง: ${msg}`;
      S.cam.active = false;
    }
    render();
  }
  function openCam() { S.cam = { open: true, active: false, error: '', photos: [] }; render(); setTimeout(startCam, 100); }
  function closeCam() { stopCam(); S.cam.open = false; render(); }
  function snap() {
    const max = 1280; let w = video.videoWidth || 1280; let h = video.videoHeight || 720;
    if (w > max || h > max) { if (w > h) { h = Math.round((h * max) / w); w = max; } else { w = Math.round((w * max) / h); h = max; } }
    const c = document.createElement('canvas'); c.width = w; c.height = h;
    const ctx = c.getContext('2d'); if (!ctx) return;
    ctx.drawImage(video, 0, 0, w, h);
    const data = c.toDataURL('image/jpeg', 0.85); c.width = 0; c.height = 0;
    if (S.photos.length + S.cam.photos.length >= 20) { S.error = 'แนบรูปภาพได้สูงสุด 20 รูป'; return render(); }
    S.cam.photos.push(data); render();
  }
  function saveCam() {
    const shots = S.cam.photos.slice();
    if (shots.length) {
      if (S.sale) {
        run(async () => { await api(`bookings/${S.sale.booking.id}/photos`, { photos: shots }); await refresh(); S.notice = `อัปโหลดรูปภาพผ่าน TrustLab Cam สำเร็จ (${shots.length} รูป)`; });
      } else {
        S.photos = S.photos.concat(shots); S.notice = `เพิ่มรูปถ่ายด้วย TrustLab Cam เรียบร้อย (${shots.length} รูป)`;
      }
    }
    closeCam();
  }

  // ------------------------------------------------------------------ views
  const card = (title, body, action = '') => `<section class="tl-a-card"><div class="tl-a-card__head"><h2>${title}</h2>${action}</div>${body}</section>`;
  const input = (key, label, required = false, type = 'text') => `<label class="tl-wi-in"><span>${label}${required ? ' *' : ''}</span><input class="tl-a-field" type="${type}" ${required ? 'required' : ''} data-k="f.${key}" value="${esc(S.form[key])}"></label>`;
  const photoUrl = (p) => p.photo;

  function summary(q) {
    const has = q && q.service_amount_before_discount != null && q.member_discount_percent != null && q.member_discount_amount != null;
    const tiers = { general: 'ทั่วไป', silver: 'Silver', gold: 'Gold', platinum: 'Platinum', partner: 'Partner', corporate: 'Corporate' };
    const tier = (q && (tiers[q.member_tier || ''] || q.member_tier)) || '';
    const memberOff = Number((q && q.member_discount_amount) || 0) > 0;
    const promo = (q && q.promo_code) || '';
    const promoOff = Number((q && q.promo_discount_amount) || 0) > 0;
    const vat = q && q.prices_include_vat ? ' (รวม VAT)' : '';
    const row = (cls, dt, dd) => `<div class="tl-wi-sum__row ${cls}"><dt>${dt}</dt><dd>${dd}</dd></div>`;
    return `<dl class="tl-wi-sum">
      ${(q && q.price_reason) || promo ? `<div class="tl-wi-sum__promo"><b>โค้ดส่วนลด / โปรโมชั่น:</b> ${promo ? `โค้ด "${esc(promo)}"` : ''}${q && q.price_reason ? ` (${esc(q.price_reason)})` : ''}</div>` : ''}
      ${has ? row('is-muted', `ค่าบริการก่อนส่วนลด${vat}`, `${money(q.service_amount_before_discount)} บาท`) : ''}
      ${promoOff ? row('is-promo', `ส่วนลดจากโปรโมชั่น (${esc(promo || 'PROMO')})`, `−${money(q.promo_discount_amount)} บาท`) : ''}
      ${row('', `${has ? 'ค่าบริการสุทธิ' : 'ค่าบริการ'}${vat}`, `${money(q && q.service_amount)} บาท`)}
      ${has ? row(memberOff ? 'is-member' : 'is-muted', `ส่วนลดสมาชิก${tier ? ` ${esc(tier)}` : ''} (${Number(q.member_discount_percent)}%)`, `${memberOff ? '−' : ''}${money(q.member_discount_amount)} บาท`) : ''}
      ${row('', 'ค่าจัดส่งคืน', `${money(q && q.shipping_fee)} บาท`)}
      ${row('is-muted', 'ยอดก่อน VAT', `${money(q && q.subtotal)} บาท`)}
      ${row('is-muted', `VAT 7%${q && q.prices_include_vat ? ' (รวมในราคาแล้ว)' : ''}`, `${money(q && q.vat_amount)} บาท`)}
      ${row('is-total', 'รวมทั้งหมด', `${money(q && q.total)} บาท`)}
    </dl>`;
  }

  function paymentControls() {
    const methods = Object.entries(paymentNames).filter(([k]) => k !== 'shop' && (!S.sale || k !== 'wallet'));
    return `<div class="tl-wi-pay">
      <div class="tl-wi-pay__grid">${methods.map(([k, label]) => `<button type="button" class="tl-a-btn ${S.method === k ? 'is-dark' : ''}" data-method="${k}">${icon(k === 'cash' ? 'banknote' : k === 'promptpay' ? 'qr-code' : 'credit-card', 16)}${label}</button>`).join('')}</div>
      ${S.method === 'promptpay' ? `<div class="tl-wi-pay__qr"><button type="button" class="tl-a-btn" data-act="qr" ${S.busy || (!S.quote && !S.sale) ? 'disabled' : ''}>แสดง QR ตามยอดรายการ</button>${S.qr ? `<img src="${S.qr}" alt="QR PromptPay ตามยอดรายการ" width="220" height="220">` : ''}</div>` : ''}
      ${S.method !== 'cash' && S.method !== 'wallet' ? `<label class="tl-wi-ref">เลขอ้างอิงสลิป / EDC<input class="tl-a-field" data-k="reference" value="${esc(S.reference)}"></label>` : ''}
      ${!S.sale ? `<label class="tl-wi-paid"><input type="checkbox" data-k="paid" ${S.paid ? 'checked' : ''}><span>ชำระเงินแล้ว — ยืนยันว่าได้รับเงินจริง${S.method === 'wallet' ? ' (หักเครดิตเมื่อสร้างงาน)' : ''}</span></label>` : ''}
      ${S.method === 'wallet' ? `<p class="tl-wi-muted-sm">เครดิตคงเหลือ ${money(S.customer ? S.customer.credit_balance : undefined)} บาท</p>` : ''}
    </div>`;
  }

  function priceBox(state, prefix, editMode) {
    const on = editMode ? state.override_price : (state.manual_service_amount !== '' || state.price_reason !== '');
    const manual = `<div class="${editMode ? 'tl-wi-ovr__in' : 'tl-wi-price__manual'}">
        <div><label class="tl-wi-price__lbl2">ระบุราคาค่าบริการพิเศษ (บาท) *</label><input class="tl-a-field" type="number" placeholder="${editMode ? 'เช่น 700, 990 หรือ 1500' : 'เช่น 990 หรือ 1500'}" data-k="${prefix}.manual_service_amount" value="${esc(state.manual_service_amount)}"></div>
        <div><label class="tl-wi-price__lbl2">เหตุผล / ชื่อโปรโมชั่น *</label><input class="tl-a-field" placeholder="เช่น โปรโมชั่นเปิดร้าน (Grand Opening)" data-k="${prefix}.price_reason" value="${esc(state.price_reason)}">
          <div class="tl-wi-presets">${presets.map((p) => `<button type="button" class="${state.price_reason === p ? 'is-on' : ''}" data-preset="${prefix}" data-v="${esc(p)}">${p}</button>`).join('')}</div></div>
        ${editMode ? '<p class="tl-wi-ovr__note">เมื่อกดบันทึก ระบบจะนำราคานี้ไปคำนวณภาษีมูลค่าเพิ่มและอัปเดตยอดชำระของใบงานให้อัตโนมัติ</p>' : ''}
      </div>`;
    if (editMode) {
      return `<div class="tl-wi-ovr tl-wi-span2"><div><label><input type="checkbox" data-override="edit" ${on ? 'checked' : ''}><span class="tl-wi-ovr__t">กำหนดราคาพิเศษ / โปรโมชั่น (Price Override)</span></label></div>${on ? manual : ''}</div>`;
    }
    return `<div class="tl-wi-price">
      <div><label class="tl-wi-price__lbl">โค้ดส่วนลด (Promo Code)</label><input class="tl-a-field" placeholder="ใส่โค้ดส่วนลด เช่น SPECIAL700, NEW2026" data-k="f.promo_code" data-upper="1" value="${esc(S.form.promo_code)}"></div>
      <div class="tl-wi-price__chk"><label><input type="checkbox" data-override="form" ${on ? 'checked' : ''}><span><span>หรือกำหนดราคาพิเศษเอง (Manual Price Override)</span></span></label></div>
      ${on ? manual : ''}
    </div>`;
  }

  function viewForm() {
    const f = S.form; const locked = !!S.customer;
    const brandKnown = S.brandOptions.includes(f.brand);
    const confirmation = card('5. ยืนยันการสร้างงาน', `<p class="tl-wi-confirm-p">ตรวจสอบรายการและยอดชำระ ระบบจะสร้างงานพร้อมเลขคิวทันที</p><button type="button" class="tl-a-btn tl-a-btn--primary tl-a-btn--block tl-wi-go" data-act="submit" ${!S.quote || S.quoting ? 'disabled' : ''}>${S.busy ? icon('loader-2', 18, 'tl-a-spin') : icon('check', 18)}${S.paid ? 'สร้างงานและรับชำระเงิน' : 'สร้างงาน / รอชำระเงิน'}</button>`);
    const tierOpts = [['general', 'ทั่วไป (General)'], ['silver', 'สมาชิก Silver'], ['gold', 'สมาชิก Gold'], ['platinum', 'สมาชิก Platinum'], ['partner', 'พาร์ทเนอร์ (Partner)'], ['corporate', 'องค์กร (Corporate)']];
    const c1 = `<div class="tl-wi-radios">${[['existing', 'ลูกค้าเดิม'], ['new', 'ลูกค้าใหม่']].map(([k, l]) => `<label><input type="radio" name="customerMode" data-mode="${k}" ${S.customerMode === k ? 'checked' : ''}>${l}</label>`).join('')}</div>
      ${S.customerMode === 'existing' ? `<div class="tl-wi-search"><div class="tl-wi-flex2"><input class="tl-a-field" placeholder="ค้นหาเบอร์โทรหรือชื่อลูกค้า" data-k="query" value="${esc(S.query)}"><button type="button" class="tl-a-btn" data-act="search" ${S.query.trim() ? '' : 'disabled'}>${icon('search', 16)}ค้นหา</button></div>${S.matches.map((c, i) => `<button type="button" class="tl-wi-match" data-match="${i}">${esc(c.full_name)} · ${esc(c.phone_number)} · ${esc(c.membership_level_name || 'ทั่วไป')}</button>`).join('')}</div>` : ''}
      <div class="tl-wi-fields"><fieldset ${locked ? 'disabled' : ''} class="tl-wi-contents">${input('customerName', 'ชื่อ–นามสกุล', true)}${input('phone', 'เบอร์โทรศัพท์', true, 'tel')}${input('line_id', 'LINE ID')}${input('email', 'อีเมล', false, 'email')}${input('customer_note', 'หมายเหตุลูกค้า')}</fieldset>
        <label class="tl-wi-lbl"><span>ระดับสมาชิก / ราคาตามเกรด</span><select class="tl-a-field" data-k="f.membership_level">${tierOpts.map(([v, t]) => `<option value="${v}" ${f.membership_level === v ? 'selected' : ''}>${t}</option>`).join('')}</select></label></div>`;
    const c2 = `<div class="tl-wi-fields">
        <label class="tl-wi-lbl">ประเภทสินค้า<select class="tl-a-field" data-k="f.category">${categories.map((c) => `<option ${f.category === c ? 'selected' : ''}>${c}</option>`).join('')}</select></label>
        <label class="tl-wi-lbl"><span>แบรนด์ *</span><select required class="tl-a-field" data-brand-select="1"><option value="">-- เลือกแบรนด์ --</option>${S.brandOptions.map((b) => `<option value="${esc(b)}" ${f.brand === b ? 'selected' : ''}>${esc(b)}</option>`).join('')}<option value="__custom__" ${!brandKnown && f.brand ? 'selected' : ''}>+ แบรนด์อื่นๆ (ระบุเอง)</option></select>
          ${!brandKnown || f.brand === '' ? `<input required type="text" placeholder="พิมพ์ชื่อแบรนด์..." class="tl-a-field" data-k="f.brand" value="${esc(f.brand)}">` : ''}</label>
        ${input('model', 'รุ่น / Model', true)}${input('color', 'สี')}${input('material', 'วัสดุ')}${input('serial_number', 'Serial Number / Date Code')}${input('accessories', 'อุปกรณ์ที่มี (ถ้ามี)')}${input('note', 'หมายเหตุเพิ่มเติม')}
      </div>
      <div class="tl-wi-photos"><p>รูปสินค้า (สูงสุด 20 รูป)</p><div class="tl-wi-photos__row">
        ${S.photos.map((p, i) => `<div class="tl-wi-thumb"><img src="${p}" alt="รูปสินค้า ${i + 1}" width="100" height="100"><button type="button" aria-label="ลบรูป ${i + 1}" data-rm-photo="${i}">${icon('x', 16)}</button></div>`).join('')}
        <label class="tl-wi-add">${icon('upload', 18)}เพิ่มรูป<input aria-label="เพิ่มรูปสินค้า" type="file" multiple accept="image/jpeg,image/png,image/webp" data-files="1"></label>
        <button type="button" class="tl-wi-cambtn" data-act="cam">${icon('camera', 20)}<span>ถ่ายด้วย</span><b>TrustLab Cam</b></button>
      </div></div>`;
    const pk = ['cert_15d', 'cert_90d', 'photo_review'].filter((code) => S.packages.some((p) => p.code === code));
    const c3 = `<div class="tl-wi-pkgs">${pk.map((code) => `<label class="tl-wi-pkg ${f.service_package === code ? 'is-on' : ''}"><input type="radio" name="service" data-pkg="${code}" ${f.service_package === code ? 'checked' : ''}><span>${serviceNames[code]}</span><small>${code === 'photo_review' ? '500 บาท · ไม่มีใบรับรองหรือเลขค้นหา' : 'คิดราคาตามประเภท แบรนด์ และสมาชิก'}</small></label>`).join('')}</div>
      ${S.packages.length === 0 ? '<p class="tl-wi-warn">ยังโหลดแพ็กเกจไม่ได้ กรุณาตรวจสอบการเชื่อมต่อหลังบ้าน</p>' : ''}
      <div class="tl-wi-mt5">${input('expert_instruction', 'หมายเหตุสำหรับผู้เชี่ยวชาญ')}</div>
      <div class="tl-wi-two"><label class="tl-wi-plain">สาขารับงาน *<select required class="tl-a-field" data-k="f.branch_id"><option value="">เลือกสาขา</option>${S.branches.map((b) => `<option value="${b.id}" ${String(b.id) === f.branch_id ? 'selected' : ''}>${esc(b.name)}</option>`).join('')}</select></label>
        <label class="tl-wi-plain">วิธีรับคืน<select ${f.service_package === 'photo_review' ? 'disabled' : ''} class="tl-a-field" data-k="f.delivery_method"><option value="self_pickup" ${f.delivery_method === 'self_pickup' ? 'selected' : ''}>รับคืนที่สาขา</option><option value="shipping" ${f.delivery_method === 'shipping' ? 'selected' : ''}>จัดส่งพัสดุคืน</option></select></label></div>
      ${f.delivery_method === 'shipping' ? `<div class="tl-wi-two">${input('return_address_name', 'ชื่อผู้รับ (เว้นว่างใช้ชื่อลูกค้า)')}${input('return_phone', 'เบอร์ผู้รับ (เว้นว่างใช้เบอร์ลูกค้า)')}${input('return_address_detail', 'บ้านเลขที่ / ถนน / ซอย', true)}${input('return_subdistrict', 'แขวง / ตำบล', true)}${input('return_district', 'เขต / อำเภอ', true)}${input('return_province', 'จังหวัด', true)}${input('return_postal_code', 'รหัสไปรษณีย์', true)}</div>` : ''}`;
    const c4 = `${S.quoting ? '<p class="tl-wi-quoting">กำลังคำนวณยอด…</p>' : ''}${S.quoteError ? `<p role="alert" class="tl-wi-qerr">${esc(S.quoteError)}</p>` : ''}${summary(S.quote)}
      ${f.service_package !== 'photo_review' ? priceBox(S.form, 'f', false) : ''}
      <h3 class="tl-wi-payh">การชำระเงิน</h3>${paymentControls()}<p class="tl-wi-foot-note">VAT และค่าจัดส่งคำนวณจากการตั้งค่าราคา ไม่เปลี่ยนยอดเมื่อเลือกช่องทางชำระ</p>`;
    return `<fieldset ${S.busy || S.uncertain ? 'disabled' : ''} class="tl-wi-grid">
      <div class="tl-wi-stack">${card('1. ข้อมูลลูกค้า', c1)}${card('2. รายการตรวจสอบ', c2)}${card('3. เลือกบริการ', c3)}<div class="tl-wi-lg-only">${confirmation}</div></div>
      <div class="tl-wi-stack tl-wi-sticky">${card('4. สรุปรายการและการชำระเงิน', c4)}<div class="tl-wi-sm-only">${confirmation}</div></div>
    </fieldset>`;
  }

  function gallery(photos, big) {
    if (!photos || !photos.length) return `<p class="tl-wi-gal__none">${big ? 'ไม่มีรูปภาพแนบมาจากระบบจอง' : 'ไม่มีรูปสินค้าแนบมาจากระบบจอง'}</p>`;
    return `<div class="tl-wi-gal__row ${big ? 'tl-wi-gal__row--pt' : ''}">${photos.map((p, i) => {
      const url = esc(photoUrl(p));
      return `<div class="tl-wi-tile ${big ? 'tl-wi-tile--lg' : ''}"><a href="${url}" target="_blank" rel="noreferrer"><img src="${url}" alt="รูปสินค้า ${i + 1}" width="${big ? 120 : 100}" height="${big ? 120 : 100}"></a>
        ${p.id ? `<button type="button" class="tl-wi-tile__x" title="ลบรูปที่ ${i + 1}" aria-label="ลบรูปที่ ${i + 1}" data-del-photo="${p.id}" data-i="${i}">${icon('x', 12, '', 3)}</button>` : ''}
        <a href="${url}" target="_blank" rel="noreferrer" class="tl-wi-tile__zoom">ขยายดู</a></div>`;
    }).join('')}</div>`;
  }

  function viewSale() {
    const s = S.sale; const b = s.booking; const j = s.job;
    const edit = `<button type="button" class="tl-wi-edit" data-act="edit">${icon('pencil', 13)} แก้ไขข้อมูล</button>`;
    const c1 = `<p class="tl-wi-fm">${esc(b.customer_name)}</p><p class="tl-wi-t2">${esc(b.customer_phone)} · ${esc(b.customer_email || '—')}</p>
      <p class="tl-wi-t2 is-muted"><span>LINE: ${esc(b.customer_line || '—')}</span><span>·</span><span>ระดับสมาชิก:</span><span class="tl-wi-tier">${esc(b.customer_type || b.member_badge || 'ทั่วไป')}</span></p>`;
    const c2 = `<p class="tl-wi-fm">${esc((j && j.brand) || b.brand)} · ${esc((j && j.model) || b.model)}</p>
      <p class="tl-wi-y3">${esc((j && j.category) || b.category)} · ${esc((j && j.color) || '—')} · ${esc((j && j.material) || '—')}</p>
      <p class="tl-wi-strong">Serial Number: <span class="tl-wi-mono">${esc((j && j.serial_number) || '—')}</span></p>
      <p class="tl-wi-t2">อุปกรณ์ที่รับ: <span class="is-medium">${esc((j && j.accessories) || '—')}</span></p>
      <p class="tl-wi-t2">หมายเหตุ: ${esc(b.note || '—')}</p>
      <p class="tl-wi-t2 is-strong">ถึงผู้เชี่ยวชาญ: <span class="is-normal">${esc((j && j.expert_instruction) || '—')}</span></p>
      <div class="tl-wi-gal"><div class="tl-wi-gal__head"><p>${icon('camera', 14, 'is-inline tl-wi-mr1')} รูปสินค้าที่แนบมา (${b.photos.length} รูป):</p><button type="button" class="tl-wi-gal__cam" data-act="cam">${icon('camera', 14)} ถ่ายรูปเพิ่มด้วย TrustLab Cam</button></div>${gallery(b.photos, false)}</div>`;
    const c3 = `<p class="tl-wi-svc">${esc(serviceNames[b.service_package] || b.service_package)}</p>
      <p class="tl-wi-svc-sub">${b.delivery_method === 'shipping' ? `จัดส่งพัสดุคืน: ${esc(b.return_address_name || b.customer_name)} (${esc(b.return_phone || b.customer_phone)})` : 'ลูกค้ารับคืนที่สาขา'}</p>
      <div class="tl-wi-ops"><span>จัดการจัดส่ง คืนสินค้า พิมพ์ใบปะหน้า และคำขอยกเลิกได้ที่เมนู Operations</span><a href="${ADMIN}/operations">ไปที่หน้า Operations &amp; Delivery →</a></div>`;
    const jsnap = j && j.price_snapshot && Number(j.price_snapshot.total) > 0 ? j.price_snapshot : b.price_snapshot;
    const canPay = b.payment_status !== 'paid' && b.status !== 'cancelled';
    const c4 = `${summary(jsnap)}
      <div class="tl-wi-status"><span>สถานะการชำระเงิน</span><b class="${b.payment_status === 'paid' ? 'is-paid' : ''}">${esc(statuses[b.payment_status] || b.payment_status)}</b></div>
      <p class="tl-wi-chan">ช่องทาง: ${esc(paymentNames[b.payment_method] || b.payment_method)}</p>
      ${canPay ? `<fieldset ${S.busy ? 'disabled' : ''}>${paymentControls()}<button type="button" class="tl-a-btn tl-a-btn--primary tl-a-btn--block tl-wi-mt4" data-act="receive">ยืนยันได้รับเงินแล้ว</button>
        ${ROLE === 'admin' && ['promptpay', 'transfer'].includes(b.payment_method) ? `<div class="tl-wi-admin"><button type="button" class="tl-a-btn" data-act="evidence">ดูสลิปแนบ</button>${S.evidence ? `<img src="${S.evidence}" width="320" height="420" alt="สลิปของรายการนี้">` : ''}<button type="button" class="tl-a-btn" data-act="reject" ${S.reference.trim() ? '' : 'disabled'}>ปฏิเสธสลิป (ระบุเหตุผลในช่องอ้างอิง)</button></div>` : ''}
        ${b.payment_status === 'pending_review' ? '<p class="tl-wi-hint">รายการออนไลน์ที่แนบสลิปต้องให้ผู้ดูแลตรวจสอบก่อน</p>' : ''}</fieldset>` : ''}`;
    const info = [['Job ID', (j && j.job_id) || 'ยังไม่ได้รับเข้าคิว'], ['Queue No.', (j && j.queue_no) || '—'], ['รหัสจอง', b.booking_id], ['สาขา', b.branch_name],
      ['วันที่สร้าง', new Date(b.created_at).toLocaleString('th-TH')], ['สถานะงาน', statuses[(j && j.status) || b.status]],
      ['ผลตรวจ', j && j.result ? statuses[j.result] : 'รอผลตรวจ'], ['Certificate ID', (j && j.certificate_id) || 'ยังไม่ออกใบรับรอง']];
    const t = S.tax;
    const c5 = `<dl class="tl-wi-info">${info.map(([l, v]) => `<div><dt>${l}</dt><dd>${esc(v)}</dd></div>`).join('')}</dl>
      ${!j ? `<button type="button" class="tl-a-btn tl-a-btn--primary tl-a-btn--block tl-wi-mt4" data-act="queue" ${S.busy ? 'disabled' : ''}>รับเข้าคิวรายการนี้</button>` : ''}
      <div class="tl-wi-docs">
        <div class="tl-wi-tax"><div class="tl-wi-tax__head"><span>ข้อมูลออกใบกำกับภาษีเต็มรูป (Tax Invoice Details)</span><span>กรณีลูกค้าขอออกใบกำกับภาษี</span></div>
          <div class="tl-wi-tax__g2"><label><span>ชื่อผู้เสียภาษี / บริษัท</span><input type="text" placeholder="ชื่อ-นามสกุล หรือ บริษัท จำกัด" data-k="tax.name" value="${esc(t.name)}"></label>
            <label><span>เลขประจำตัวผู้เสียภาษี 13 หลัก</span><input type="text" class="is-mono" placeholder="เช่น 0105569150000" data-k="tax.no" value="${esc(t.no)}"></label></div>
          <div class="tl-wi-tax__g3"><label class="tl-wi-span2"><span>ที่อยู่สำหรับออกใบกำกับภาษี</span><input type="text" placeholder="บ้านเลขที่ อาคาร ถนน ตำบล อำเภอ จังหวัด รหัสไปรษณีย์" data-k="tax.address" value="${esc(t.address)}"></label>
            <label><span>สาขา</span><input type="text" placeholder="สำนักงานใหญ่ หรือ สาขา 00001" data-k="tax.branch" value="${esc(t.branch)}"></label></div>
        </div>
        <div class="tl-wi-print-row"><button type="button" class="tl-a-btn tl-a-btn--flex1 tl-a-btn--xs" data-act="invoice">${icon('printer', 14)} ใบกำกับภาษี (A4 2 ชุด)</button><button type="button" class="tl-a-btn tl-a-btn--flex1 tl-a-btn--xs" data-act="slip">${icon('printer', 14)} ใบเสร็จอย่างย่อ (80mm)</button></div>
        <button type="button" class="tl-a-btn tl-a-btn--block" data-act="done">${icon('check', 16)} เสร็จสิ้น → Job List</button>
        <button type="button" class="tl-a-btn tl-a-btn--primary tl-a-btn--block" data-act="reset">${icon('plus', 16)} งานใหม่</button>
      </div>`;
    const td = 'style="padding-bottom:4px;color:#555"';
    const receipt = `<div class="walkin-print"><div class="receipt-header"><div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px"><div><div style="font-size:22px;font-weight:bold;letter-spacing:0.05em">TRUST LAB</div><div style="font-size:12px;color:#555;margin-top:2px">ใบรับสินค้า / ใบแจ้งยอดชำระ</div></div><div style="text-align:right;font-size:11px;color:#555"><div style="font-weight:bold;font-size:14px">${esc((j && j.job_id) || b.booking_id)}</div><div>คิว: ${esc((j && j.queue_no) || '—')}</div><div>${new Date(b.created_at).toLocaleString('th-TH')}</div></div></div>
      <div style="border-top:2px solid #000;margin:8px 0"></div><table style="width:100%;font-size:12px;border-collapse:collapse"><tbody>
      <tr><td style="padding-bottom:4px;color:#555;width:35%">ลูกค้า</td><td style="padding-bottom:4px;font-weight:500">${esc(b.customer_name)}</td></tr>
      <tr><td ${td}>เบอร์โทร</td><td style="padding-bottom:4px">${esc(b.customer_phone)}</td></tr>
      <tr><td ${td}>สินค้า</td><td style="padding-bottom:4px;font-weight:500">${esc(b.brand)} ${esc(b.model)}</td></tr>
      <tr><td ${td}>ประเภท</td><td style="padding-bottom:4px">${esc(b.category)}</td></tr>
      <tr><td ${td}>Serial</td><td style="padding-bottom:4px">${esc((j && j.serial_number) || '—')}</td></tr>
      <tr><td ${td}>อุปกรณ์</td><td style="padding-bottom:4px">${esc((j && j.accessories) || '—')}</td></tr>
      <tr><td ${td}>หมายเหตุ</td><td style="padding-bottom:4px">${esc(b.note || '—')}</td></tr>
      <tr><td ${td}>การชำระเงิน</td><td style="padding-bottom:4px">${esc(paymentNames[b.payment_method] || b.payment_method)} (${esc(statuses[b.payment_status] || b.payment_status)})</td></tr>
      <tr><td ${td}>ยอดรวม</td><td style="padding-bottom:4px;font-weight:bold">${money(b.price_snapshot && b.price_snapshot.total)} บาท</td></tr></tbody></table>
      <div style="border-top:1px dashed #999;margin:12px 0"></div><div style="font-size:11px;display:flex;justify-content:space-between;margin-top:16px"><span>ผู้รับสินค้า _______________</span><span>ลูกค้า _______________</span></div>
      <div style="font-size:10px;color:#888;margin-top:8px;text-align:center">เอกสารรับเงิน/รับสินค้า ไม่ใช่ใบกำกับภาษี · Trust Lab Thailand · โทร. 0640678666</div></div></div>`;
    return `<fieldset ${S.busy ? 'disabled' : ''} class="tl-wi-grid tl-wi-noprint">
      <div class="tl-wi-stack">${card('1. ข้อมูลลูกค้า', c1, edit)}${card('2. รายการตรวจสอบ', c2, edit)}${card('3. บริการและการส่งคืน', c3, edit)}</div>
      <div class="tl-wi-stack">${card('4. สรุปรายการและการชำระเงิน', c4)}${card('ข้อมูลงานที่สร้าง', c5)}</div>
    </fieldset>${receipt}`;
  }

  function viewHistory() {
    const h = S.history;
    return card('ประวัติการขายล่าสุด', `<div class="tl-wi-hist__bar"><button type="button" class="tl-a-btn" data-act="hist-close">กลับรายการปัจจุบัน</button></div>
      ${!h.length ? '<p class="tl-wi-muted-sm">ยังไม่มีรายการ</p>' : ''}
      <div class="tl-wi-hist__list">${h.map((row, i) => `<button type="button" class="tl-wi-hist__row" data-hist="${i}"><span><b>${esc((row.job && row.job.job_id) || row.booking.booking_id)}</b><span>${esc(row.booking.customer_name)} · ${esc(row.booking.brand)} ${esc(row.booking.model)}</span></span><span>${money(row.booking.price_snapshot && row.booking.price_snapshot.total)} บาท<span>${esc(statuses[row.booking.payment_status] || row.booking.payment_status)} · ${esc(statuses[(row.job && row.job.status) || row.booking.status])}</span></span></button>`).join('')}</div>`);
  }

  function viewEdit() {
    const e = S.edit; const b = S.sale.booking;
    const fld = (key, label, attrs = '', cls = '') => `<label class="tl-wi-ef ${cls}"><span>${label}</span><input class="tl-a-field" ${attrs} data-k="edit.${key}" value="${esc(e[key])}"></label>`;
    const codes = { cert_15d: 'ใบรับรอง 15 วัน', cert_90d: 'ใบรับรอง 90 วัน', photo_review: 'ตรวจจากภาพ (ไม่มีใบรับรอง)' };
    return `<div class="tl-wi-modal tl-wi-noprint"><div class="tl-wi-modal__box">
      <div class="tl-wi-modal__head"><div><h3>${icon('pencil', 18, 'is-inline tl-wi-mr2')} แก้ไขข้อมูล Booking / รายการตรวจ</h3><p>แก้ไข Serial Number, อุปกรณ์ที่รับ, รายละเอียดสินค้า และข้อมูลลูกค้า</p></div><button type="button" class="tl-wi-modal__x" data-act="edit-close">${icon('x', 18)}</button></div>
      <div class="tl-wi-modal__body">
        <h4 class="tl-wi-h4">1. ข้อมูลลูกค้า</h4>
        <div class="tl-wi-g2">${fld('customer_name', 'ชื่อ–นามสกุล')}${fld('customer_phone', 'เบอร์โทรศัพท์')}${fld('customer_email', 'อีเมล', 'type="email"')}
          <label class="tl-wi-ef"><span>ระดับสมาชิก (Membership Tier)</span><div class="tl-wi-tierbox">${icon('award', 16, 'tl-wi-mr2')} ${esc(b.customer_type || b.member_badge || 'ทั่วไป (General)')}</div></label></div>
        <h4 class="tl-wi-h4 is-line">2. ข้อมูลสินค้า และ อุปกรณ์ที่รับ</h4>
        <div class="tl-wi-g2">${fld('brand', 'แบรนด์', 'list="walkin-brands"')}${fld('model', 'รุ่น / Model')}
          <label class="tl-wi-ef"><span>ประเภท</span><select class="tl-a-field" data-k="edit.category">${categories.map((c) => `<option ${e.category === c ? 'selected' : ''}>${c}</option>`).join('')}</select></label>
          ${fld('color', 'สี')}${fld('material', 'วัสดุ')}${fld('serial_number', 'Serial Number / Date Code', 'placeholder="เช่น SN12345678"')}
          ${fld('accessories', 'อุปกรณ์ที่รับ (ถุงผ้า, กล่อง, การ์ด ฯลฯ)', 'placeholder="เช่น ถุงผ้า, กล่องเดิม, การ์ดรับประกัน"', 'tl-wi-span2')}${fld('note', 'หมายเหตุเพิ่มเติม', '', 'tl-wi-span2')}
          <label class="tl-wi-ef tl-wi-span2"><span>หมายเหตุถึงผู้เชี่ยวชาญ (Expert Instruction)</span><textarea rows="2" class="tl-a-field" data-k="edit.expert_instruction">${esc(e.expert_instruction)}</textarea></label></div>
        <h4 class="tl-wi-h4 is-line">3. บริการและการส่งคืน</h4>
        <div class="tl-wi-sec"><div><span class="tl-wi-sec__lbl">แพ็กเกจบริการ</span><div class="tl-wi-epkgs">${Object.keys(codes).map((code) => `<label class="tl-wi-epkg ${e.service_package === code ? 'is-on' : ''}"><div><input type="radio" name="edit_service_package" data-epkg="${code}" ${e.service_package === code ? 'checked' : ''}><span>${serviceNames[code]}</span></div><small>${codes[code]}</small></label>`).join('')}</div></div>
          <div class="tl-wi-g2"><label class="tl-wi-ef tl-wi-span2"><span>วิธีรับคืนสินค้า</span><select ${e.service_package === 'photo_review' ? 'disabled' : ''} class="tl-a-field" data-k="edit.delivery_method"><option value="self_pickup" ${e.delivery_method === 'self_pickup' ? 'selected' : ''}>ลูกค้ารับคืนที่สาขา</option><option value="shipping" ${e.delivery_method === 'shipping' ? 'selected' : ''}>จัดส่งพัสดุคืน</option></select></label>
            ${e.delivery_method === 'shipping' ? `<div class="tl-wi-shipbox tl-wi-span2">${fld('return_address_name', 'ชื่อผู้รับ', 'placeholder="ชื่อ–สกุล ผู้รับพัสดุ"')}${fld('return_phone', 'เบอร์โทรผู้รับ', 'placeholder="เบอร์โทรศัพท์ผู้รับ"')}${fld('return_address_detail', 'บ้านเลขที่ / ถนน / ซอย', 'placeholder="ที่อยู่จัดส่ง"', 'tl-wi-span2')}${fld('return_subdistrict', 'แขวง / ตำบล')}${fld('return_district', 'เขต / อำเภอ')}${fld('return_province', 'จังหวัด')}${fld('return_postal_code', 'รหัสไปรษณีย์')}</div>` : ''}
            ${b.payment_status === 'paid' ? `<div class="tl-wi-paidnote tl-wi-span2"><b>สถานะการชำระเงิน:</b> รายการนี้ชำระเงินแล้ว (ยอดชำระ ${money(b.price_snapshot && b.price_snapshot.total)} บาท) ไม่สามารถปรับเปลี่ยนราคาได้</div>` : e.service_package === 'photo_review' ? '' : priceBox(e, 'edit', true)}
          </div></div>
        <div class="tl-wi-ephotos"><h4 class="tl-wi-h4">4. รูปภาพสินค้าที่ลูกค้าแนบมา (${b.photos.length || 0} รูป)</h4>${gallery(b.photos, true)}</div>
      </div>
      <div class="tl-wi-modal__foot"><button type="button" class="tl-a-btn tl-a-btn--flex1" data-act="edit-close">ยกเลิก</button><button type="button" class="tl-a-btn tl-a-btn--primary tl-a-btn--flex1" data-act="edit-save" ${S.busy ? 'disabled' : ''}>${S.busy ? icon('loader-2', 16, 'tl-a-spin') : icon('check', 16)} บันทึกการแก้ไข</button></div>
    </div></div>`;
  }

  function viewCam() {
    const c = S.cam;
    return `<div class="tl-wi-cam tl-wi-noprint"><div class="tl-wi-cam__box">
      <div class="tl-wi-cam__head"><div><span class="tl-wi-cam__logo">${icon('camera', 18)}</span><div><h3>TrustLab Cam — ถ่ายรูปสินค้าหน้าร้าน</h3><p>กล้องถ่ายภาพสินค้าความละเอียดสูง สำหรับเจ้าหน้าที่หน้าร้าน</p></div></div><button type="button" class="tl-wi-cam__x" data-act="cam-close">${icon('x', 20)}</button></div>
      <div class="tl-wi-cam__view"><div data-video-slot></div>
        ${!c.active ? `<div class="tl-wi-cam__wait">${icon('camera', 40, 'tl-a-pulse')}<p>${esc(c.error || 'กำลังเตรียมกล้อง...')}</p>${c.error ? '<button type="button" data-act="cam-retry">ลองเปิดกล้องอีกครั้ง</button>' : ''}</div>` : ''}
        ${c.active ? `<button type="button" class="tl-wi-cam__snap" data-act="snap">${icon('camera', 18)}<span>${icon('camera', 16, 'is-inline tl-wi-mr1')} ถ่ายรูป (${S.photos.length + c.photos.length}/20)</span></button>` : ''}
      </div>
      ${c.photos.length ? `<div class="tl-wi-cam__shots"><p>รูปที่ถ่ายแล้วในรอบนี้ (${c.photos.length} รูป):</p><div class="tl-wi-cam__strip">${c.photos.map((img, i) => `<div><img src="${img}" alt="รูปถ่าย ${i + 1}" width="80" height="80"><button type="button" data-rm-shot="${i}">${icon('x', 14)}</button></div>`).join('')}</div></div>` : ''}
      <div class="tl-wi-cam__foot"><a href="${D.camUrl}" target="_blank">${icon('external-link', 13)} เปิดแอป TrustLab Cam มือถือ</a><div><button type="button" class="tl-wi-cam__cancel" data-act="cam-close">ยกเลิก</button><button type="button" class="tl-wi-cam__use" data-act="cam-save" ${c.photos.length ? '' : 'disabled'}>ใช้รูปภาพที่ถ่าย (${c.photos.length} รูป)</button></div></div>
    </div></div>`;
  }

  function view() {
    const off = S.busy || S.uncertain ? 'disabled' : '';
    const body = S.history !== null ? viewHistory() : S.sale ? viewSale() : viewForm();
    return `<div class="tl-wi">
      <header class="tl-wi-top tl-wi-noprint"><div><h1>Walk-in / New Sale</h1><p>สร้างงานตรวจสำหรับลูกค้าที่เข้ามาหน้าร้าน</p></div>
        <div class="tl-wi-top__actions"><a href="${ADMIN}/operations" class="tl-a-btn">${icon('truck', 16)} การส่งคืน &amp; ยกเลิกรายการ</a><button type="button" class="tl-a-btn" data-act="history" ${off}>${icon('history', 16)} ประวัติการขายล่าสุด</button><button type="button" class="tl-a-btn tl-a-btn--primary" data-act="reset" ${off}>${icon('plus', 16)} งานใหม่</button><a href="${D.posUrl}" target="_blank" class="tl-a-btn">${icon('external-link', 16)} จอลูกค้า</a></div></header>
      ${S.error ? `<div role="alert" class="tl-wi-error tl-wi-noprint">${esc(S.error)}</div>` : ''}
      ${S.notice ? `<div role="status" class="tl-wi-notice tl-wi-noprint">${esc(S.notice)}</div>` : ''}
      ${S.uncertain ? '<p class="tl-wi-uncertain">ยังไม่ได้รับการยืนยันจากเซิร์ฟเวอร์ กด “ตรวจสอบ / ส่งซ้ำรายการเดิม” เพื่อใช้รหัสเดิมและป้องกันการสร้างงานซ้ำ</p>' : ''}
      ${body}
      ${S.uncertain ? `<button type="button" class="tl-a-btn tl-a-btn--primary" data-act="submit" ${S.busy ? 'disabled' : ''}>ตรวจสอบ / ส่งซ้ำรายการเดิม</button>` : ''}
      ${S.editOpen && S.sale ? viewEdit() : ''}
      ${S.cam.open ? viewCam() : ''}
    </div>`;
  }

  function render() {
    syncQuote();
    const a = document.activeElement; let keep = null;
    if (a && root.contains(a) && a.dataset.k) {
      keep = { k: a.dataset.k };
      try { keep.s = a.selectionStart; keep.e = a.selectionEnd; } catch (e) { /* no caret */ }
    }
    const scrolls = Array.from(root.querySelectorAll('.tl-wi-modal__box, .tl-wi-cam__strip')).map((el) => el.scrollTop);
    root.innerHTML = view();
    root.querySelectorAll('.tl-wi-modal__box, .tl-wi-cam__strip').forEach((el, i) => { if (scrolls[i]) el.scrollTop = scrolls[i]; });
    const slot = root.querySelector('[data-video-slot]');
    if (slot) slot.replaceWith(video);
    if (keep) {
      const el = root.querySelector(`[data-k="${keep.k}"]`);
      if (el) { el.focus(); try { if (keep.s != null) el.setSelectionRange(keep.s, keep.e); } catch (e) { /* not text */ } }
    }
    broadcast();
  }

  // ------------------------------------------------------------------ events
  function setPath(path, value) {
    const [scope, key] = path.split('.');
    if (!key) { S[scope] = value; return; }
    const target = scope === 'f' ? S.form : scope === 'tax' ? S.tax : S.edit;
    target[key] = value;
  }
  root.addEventListener('input', (e) => {
    const t = e.target;
    if (!t.dataset.k || t.tagName === 'SELECT' || t.type === 'checkbox') return;
    setPath(t.dataset.k, t.dataset.upper ? t.value.toUpperCase() : t.value);
    render();
  });
  root.addEventListener('change', (e) => {
    const t = e.target; const d = t.dataset;
    if (d.k === 'paid') { S.paid = t.checked; return render(); }
    if (d.k && t.tagName === 'SELECT') { setPath(d.k, t.value); return render(); }
    if (d.brandSelect) { S.form.brand = t.value === '__custom__' ? '' : t.value; return render(); }
    if (d.mode) {
      S.customerMode = d.mode; S.customer = null; S.matches = [];
      Object.assign(S.form, { customerName: '', phone: '', email: '', line_id: '', customer_note: '', membership_level: 'general' });
      return render();
    }
    if (d.pkg) { S.form.service_package = d.pkg; if (d.pkg === 'photo_review') S.form.delivery_method = 'self_pickup'; return render(); }
    if (d.epkg) { S.edit.service_package = d.epkg; if (d.epkg === 'photo_review') S.edit.delivery_method = 'self_pickup'; return render(); }
    if (d.override === 'form') {
      if (!t.checked) { S.form.manual_service_amount = ''; S.form.price_reason = ''; } else S.form.price_reason = 'โปรโมชั่นเปิดร้าน (Grand Opening)';
      return render();
    }
    if (d.override === 'edit') {
      const on = t.checked;
      Object.assign(S.edit, { override_price: on, manual_service_amount: on ? S.edit.manual_service_amount : '', price_reason: on ? (S.edit.price_reason || 'โปรโมชั่นเปิดร้าน (Grand Opening)') : '' });
      return render();
    }
    if (d.files) {
      const files = Array.from(t.files || []); t.value = '';
      run(async () => {
        if (S.photos.length + files.length > 20) throw new Error('แนบภาพได้สูงสุด 20 รูป');
        S.photos = S.photos.concat(await Promise.all(files.map(readPhoto)));
      });
    }
  });
  root.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && e.target.dataset.k === 'query' && S.query.trim()) { e.preventDefault(); search(); }
  });
  root.addEventListener('click', (e) => {
    const t = e.target.closest('button');
    if (!t || !root.contains(t) || t.disabled) return;
    const d = t.dataset;
    if (d.method) { S.method = d.method; S.qr = ''; return render(); }
    if (d.match != null) { chooseCustomer(S.matches[Number(d.match)]); return render(); }
    if (d.rmPhoto != null) { S.photos.splice(Number(d.rmPhoto), 1); return render(); }
    if (d.rmShot != null) { S.cam.photos.splice(Number(d.rmShot), 1); return render(); }
    if (d.hist != null) { selectSale(S.history[Number(d.hist)]); return render(); }
    if (d.preset) { setPath(d.preset + '.price_reason', d.v); return render(); }
    if (d.delPhoto) { e.preventDefault(); e.stopPropagation(); return deletePhoto(Number(d.delPhoto), Number(d.i)); }
    switch (d.act) {
      case 'search': return search();
      case 'submit': return submit();
      case 'qr': return createQr();
      case 'receive': return receivePayment();
      case 'queue': return queueAndRedirect();
      case 'history': return loadHistory();
      case 'hist-close': S.history = null; return render();
      case 'reset': reset(); return render();
      case 'done': window.location.href = ADMIN + '/jobs'; return;
      case 'invoice': return printInvoice(false);
      case 'slip': return printInvoice(true);
      case 'edit': openEdit(); return render();
      case 'edit-close': S.editOpen = false; return render();
      case 'edit-save': return saveEdit();
      case 'evidence': return run(async () => {
        const data = await api(`bookings/${S.sale.booking.id}/payment-review`);
        S.evidence = data.evidence; if (!data.evidence) S.notice = 'รายการนี้ยังไม่มีสลิปแนบ';
      });
      case 'reject': return run(async () => { await api(`bookings/${S.sale.booking.id}/payment-review`, { action: 'reject', reference: S.reference }); await refresh(); });
      case 'cam': return openCam();
      case 'cam-close': return closeCam();
      case 'cam-retry': return startCam();
      case 'cam-save': return saveCam();
      case 'snap': return snap();
      default:
    }
  });

  // ------------------------------------------------------------------ start
  render();
  Promise.all([api('branches'), api('service-packages')]).then(([b, p]) => {
    S.branches = b; S.packages = p;
    S.form.branch_id = S.form.branch_id || (b.length > 0 ? String(b[0].id) : '');
    render();
  }).catch((e) => { S.error = message(e); render(); });
  api('brands').then((rows) => {
    if (Array.isArray(rows)) {
      const names = rows.map((b) => b.brand_name || b.brand || '').filter(Boolean);
      S.brandOptions = Array.from(new Set(baseBrands.concat(names))).sort();
      render();
    }
  }).catch((e) => { S.error = message(e); render(); });
  const params = new URLSearchParams(window.location.search);
  const id = params.get('bookingId') || params.get('bookingNo') || params.get('id');
  if (id) api('walk-in?booking_id=' + encodeURIComponent(id)).then((v) => { selectSale(v); render(); }).catch((e) => { S.error = message(e); render(); });
  else if (params.has('history')) api('walk-in').then((v) => { S.history = v; render(); }).catch((e) => { S.error = message(e); render(); });
})();
