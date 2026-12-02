/*
 * /booking wizard: port of the old components/public/BookingWizard.tsx (7 steps + success).
 * State lives in one object; every change re-renders the wizard (focus and caret are kept),
 * the way the React component re-rendered.
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-booking');
  if (!root) return;
  const SPRITE = root.dataset.sprite;
  const URLS = { partner: root.dataset.partnerUrl, terms: root.dataset.termsUrl, result: root.dataset.resultUrl, bankLogo: root.dataset.bankLogo };

  const THAI_PROVINCES = ['กรุงเทพมหานคร', 'กระบี่', 'กาญจนบุรี', 'กาฬสินธุ์', 'กำแพงเพชร', 'ขอนแก่น', 'จันทบุรี', 'ฉะเชิงเทรา',
    'ชลบุรี', 'ชัยนาท', 'ชัยภูมิ', 'ชุมพร', 'เชียงราย', 'เชียงใหม่', 'ตรัง', 'ตราด', 'ตาก', 'นครนายก',
    'นครปฐม', 'นครพนม', 'นครราชสีมา', 'นครศรีธรรมราช', 'นครสวรรค์', 'นนทบุรี', 'นราธิวาส', 'น่าน',
    'บึงกาฬ', 'บุรีรัมย์', 'ปทุมธานี', 'ประจวบคีรีขันธ์', 'ปราจีนบุรี', 'ปัตตานี', 'พระนครศรีอยุธยา',
    'พะเยา', 'พังงา', 'พัทลุง', 'พิจิตร', 'พิษณุโลก', 'เพชรบุรี', 'เพชรบูรณ์', 'แพร่', 'ภูเก็ต',
    'มหาสารคาม', 'มุกดาหาร', 'แม่ฮ่องสอน', 'ยโสธร', 'ยะลา', 'ร้อยเอ็ด', 'ระนอง', 'ระยอง', 'ราชบุรี',
    'ลพบุรี', 'ลำปาง', 'ลำพูน', 'เลย', 'ศรีสะเกษ', 'สกลนคร', 'สงขลา', 'สตูล', 'สมุทรปราการ',
    'สมุทรสงคราม', 'สมุทรสาคร', 'สระแก้ว', 'สระบุรี', 'สิงห์บุรี', 'สุโขทัย', 'สุพรรณบุรี', 'สุราษฎร์ธานี',
    'สุรินทร์', 'หนองคาย', 'หนองบัวลำภู', 'อ่างทอง', 'อำนาจเจริญ', 'อุดรธานี', 'อุตรดิตถ์', 'อุทัยธานี',
    'อุบลราชธานี'];

  const CATEGORY_BRANDS = {
    Bag: ['Hermes', 'Chanel', 'Delvaux', 'Dior', 'Miu Miu', 'Celine', 'Loewe', 'Goyard', 'Bvlgari', 'Gucci', 'Prada', 'Fendi',
      'Balenciaga', 'YSL', 'Bottega Veneta', 'Louis Vuitton', 'Chloe', 'MCM', 'Burberry', 'Moynat'],
    Clothes: ['Louis Vuitton', 'Gucci', 'Burberry', 'Balenciaga', 'Loewe', 'Hermes', 'Chanel', 'Dior', 'Prada', 'Miu Miu', 'Fendi',
      'Celine', 'YSL', 'Max Mara', 'Canada Goose', 'Moncler'],
    Shoes: ['Louis Vuitton', 'Gucci', 'Burberry', 'Balenciaga', 'Loewe', 'Hermes', 'Chanel', 'Dior', 'Prada', 'Miu Miu', 'Fendi',
      'Celine', 'YSL', 'Max Mara', 'Canada Goose', 'Moncler'],
    Accessories: ['Harry Winston', 'Graff', 'Buccellati', 'Chaumet', 'Van Cleef & Arpels', 'Boucheron', 'Piaget', 'Qeelin', 'Cartier',
      'Bvlgari', 'Chopard', 'Tiffany & Co.', 'Chanel', 'Hermes', 'Dior', 'Louis Vuitton', 'Gucci'],
    Watch: ['Patek Philippe Genève', 'A. Lange & Söhne', 'Vacheron Constantin', 'Roger Dubuis', 'Audemars Piguet', 'Richard Mille',
      'Blancpain', 'Breguet', 'Rolex', 'Jaeger-LeCoultre', 'Girard-Perregaux', 'Van Cleef & Arpels', 'Piaget', 'Glashütte Original',
      'Cartier', 'Omega', 'IWC Schaffhausen', 'Breitling', 'Hublot', 'Panerai', 'Zenith', 'Chopard', 'Franck Muller', 'Longines',
      'Tudor', 'Chanel', 'Hermes'],
  };
  const STEP_TITLES = ['1. เลือกสาขา', '2. เลือกบริการ', '3. ข้อมูลติดต่อ', '4. รายละเอียดสินค้า', '5. แนบรูปถ่ายสินค้า', '6. เลือกวันและเวลา', '7. สรุปและชำระเงิน'];
  const TIME_SLOTS = ['11:30-13:00', '13:00-14:00', '14:00-15:00', '15:00-16:00', '16:00-17:00', '17:00-18:00', '18:00-19:00', '19:00-20:30'];
  const ADDRESS_KEYS = ['return_address_name', 'return_phone', 'return_address_detail', 'return_province', 'return_district', 'return_subdistrict'];

  const initialForm = () => ({
    customer_type: 'new', customer_id: '', customerName: '', phone: '', email: '', member_badge: '',
    branch_id: '', service_package: 'cert_90d', category: 'Bag', brand: '', model: '', note: '',
    date: '', timeSlot: '11:30-13:00', delivery_method: 'self_pickup',
    return_address_name: '', return_phone: '', return_address_detail: '', return_subdistrict: '', return_district: '',
    return_province: '', return_postal_code: '', tax_invoice_no: '', promo_code: '',
  });

  function uuid() {
    if (window.crypto && crypto.randomUUID) {
      try { return crypto.randomUUID(); } catch (e) { /* insecure context */ }
    }
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
    const h = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
  }

  const S = {
    step: 1, form: initialForm(), branches: [], searchPhone: '', searchingMember: false, memberResult: null,
    photos: [], acceptedTerms: false, paymentMethod: 'shop', quote: null, qrCodeImg: '', slipImg: '',
    bankDetails: null, busy: false, error: '', result: null, requestKey: uuid(), autoQuoted: false, quoteSeq: 0,
  };

  // ------------------------------------------------------------------ helpers
  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icon = (name, size, cls = '') => `<svg class="icon ${cls}" width="${size}" height="${size}" stroke-width="2" aria-hidden="true" focusable="false"><use href="${SPRITE}#i-${name}"></use></svg>`;
  const message = (err, fallback) => (err && err.message && !/^HTTP \d+$/.test(err.message) ? err.message : fallback);

  async function api(path, body) {
    return TL.api('/api/' + path, body === undefined ? { method: 'GET' } : { method: 'POST', body });
  }

  function readPhoto(file) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 8 * 1024 * 1024) {
      return Promise.reject(new Error('ใช้ภาพ JPG, PNG หรือ WebP ขนาดไม่เกิน 8 MB ต่อภาพ'));
    }
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(String(reader.result));
      reader.onerror = () => reject(new Error('อ่านภาพไม่สำเร็จ'));
      reader.readAsDataURL(file);
    });
  }

  function todayLocal() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  // ------------------------------------------------------------------ actions
  function updateForm(key, value) {
    S.form[key] = value;
    if (key === 'service_package' && value === 'photo_review') S.form.delivery_method = 'self_pickup';
    S.quote = null; S.qrCodeImg = ''; S.slipImg = ''; S.autoQuoted = false;
  }

  async function handleMemberSearch() {
    if (!S.searchPhone.trim()) { S.error = 'กรุณาระบุเบอร์โทรศัพท์เพื่อค้นหาข้อมูลสมาชิก'; return render(); }
    S.searchingMember = true; S.error = ''; render();
    try {
      const customers = await api('customers/search?query=' + encodeURIComponent(S.searchPhone.trim()));
      if (customers && customers.length > 0) {
        const found = customers[0];
        S.memberResult = found;
        Object.assign(S.form, {
          customer_type: 'member', customer_id: String(found.id), customerName: found.full_name || '',
          phone: found.phone_number || '', email: found.email || '', member_badge: found.membership_level_name || 'General',
        });
      } else {
        S.memberResult = null;
        S.error = 'ไม่พบบัญชีสมาชิกด้วยเบอร์นี้ คุณสามารถกรอกข้อมูลทำรายการในฐานะลูกค้าใหม่ได้';
      }
    } catch (err) {
      // The old page sent visitors to /login here (staff-only search); say so instead.
      S.error = err.status === 401 || err.status === 403
        ? 'การค้นหาบัญชีสมาชิกต้องเข้าสู่ระบบโดยเจ้าหน้าที่ กรุณากรอกข้อมูลในฐานะลูกค้าใหม่'
        : message(err, 'เกิดข้อผิดพลาดในการค้นหาข้อมูลสมาชิก');
    } finally {
      S.searchingMember = false; render();
    }
  }

  async function makeQr() {
    if (!S.quote || !S.quote.quote_token) return;
    try {
      const qr = await api('payments/promptpay/generate', { quote_token: S.quote.quote_token });
      S.qrCodeImg = qr.qr_image;
    } catch (err) {
      S.error = message(err, 'สร้าง QR Code ไม่สำเร็จ');
    }
  }

  async function handleCalculateQuote() {
    const seq = ++S.quoteSeq;
    S.busy = true; S.error = ''; S.autoQuoted = true; render();
    try {
      const calculated = await api('checkout/quote', S.form);
      if (seq !== S.quoteSeq) return;
      S.quote = calculated;
      if (S.paymentMethod === 'promptpay' && calculated && calculated.quote_token) await makeQr();
    } catch (err) {
      if (seq === S.quoteSeq) S.error = message(err, 'เกิดข้อผิดพลาดในการคำนวณราคา');
    } finally {
      if (seq === S.quoteSeq) { S.busy = false; render(); }
    }
  }

  async function handleSubmitBooking() {
    S.busy = true; S.error = ''; render();
    try {
      if (!S.quote) throw new Error('กรุณาคำนวณยอดชำระก่อนยืนยัน');
      const payload = Object.assign({}, S.form, {
        request_key: S.requestKey, quote_token: S.quote.quote_token, payment_method: S.paymentMethod,
        photos: S.photos, slip_base64: S.slipImg,
      });
      S.result = await api('bookings', payload);
      S.step = 8;
      window.scrollTo(0, 0);
    } catch (err) {
      S.error = err.status === 401 ? 'กรุณาเข้าสู่ระบบก่อนใช้เครดิต' : message(err, 'เกิดข้อผิดพลาดในการบันทึกการจอง');
    } finally {
      S.busy = false; render();
    }
  }

  function isStepValid(s) {
    const f = S.form;
    switch (s) {
      case 1: return !!f.branch_id;
      case 2: return !!f.service_package;
      case 3:
        if (f.customer_type === 'member' && !f.customer_id) return false;
        return !!f.customerName.trim() && !!f.phone.trim() && (f.service_package === 'photo_review' || f.delivery_method === 'self_pickup'
          || (ADDRESS_KEYS.every((k) => f[k].trim()) && /^\d{5}$/.test(f.return_postal_code)));
      case 4: return !!f.brand && !!f.category;
      case 5: return S.photos.length >= 1;
      case 6: return !!f.date && !!f.timeSlot;
      case 7: return S.acceptedTerms && !!S.quote && (!['promptpay', 'transfer'].includes(S.paymentMethod) || !!S.slipImg)
        && (S.paymentMethod !== 'transfer' || !!(S.bankDetails && S.bankDetails.enabled));
      default: return true;
    }
  }

  async function nextStep() {
    if (S.step < 7 && isStepValid(S.step)) {
      if (S.step === 4) await handleCalculateQuote();
      S.step += 1;
      render();
    }
  }

  function resetAll() {
    Object.assign(S, {
      result: null, step: 1, form: Object.assign(initialForm(), { branch_id: S.branches.length ? String(S.branches[0].id) : '' }),
      photos: [], quote: null, qrCodeImg: '', slipImg: '', memberResult: null, requestKey: uuid(), autoQuoted: false,
    });
    render();
  }

  // ------------------------------------------------------------------ views
  const field = (label, key, attrs = '', extraClass = '') =>
    `<label class="tl-bk-field ${extraClass}"><span>${label}</span><input ${attrs} data-f="${key}" value="${esc(S.form[key])}" class="tl-bk-input"></label>`;
  const addrField = (label, key, attrs = '', extraClass = '') =>
    `<label class="tl-bk-field ${extraClass}"><span>${label}</span><input ${attrs} data-f="${key}" data-addr="1" value="${esc(S.form[key])}" class="tl-bk-input"></label>`;
  const head = (n, title, lead) => `<div><span class="tl-bk-badge">Step 0${n}/07</span><h2 class="tl-bk-h2">${title}</h2><p class="tl-bk-lead">${lead}</p></div>`;

  function viewStepper() {
    return `<div class="tl-bk-steps"><div class="tl-bk-steps__row">${STEP_TITLES.map((title, idx) => {
      const n = idx + 1; const active = S.step === n; const done = S.step > n;
      const st = done ? 'is-done' : active ? 'is-active' : '';
      return `<div class="tl-bk-steps__item"><button type="button" class="tl-bk-steps__dot ${st}" data-goto="${n}" ${done ? '' : 'disabled'}>${done ? icon('check', 14) : n}</button>`
        + `<span class="tl-bk-steps__label ${st}">${title}</span>`
        + (idx < STEP_TITLES.length - 1 ? `<div class="tl-bk-steps__line ${done ? 'is-done' : ''}"></div>` : '') + '</div>';
    }).join('')}</div></div>`;
  }

  function viewStep1() {
    return `<div class="tl-bk-step">${head(1, '1. SELECT BRANCH', 'เลือกสาขา TRUST LAB ที่สะดวกเข้ารับบริการ')}
      <div class="tl-bk-grid tl-bk-grid--md2">${S.branches.map((b) => {
        const on = S.form.branch_id === String(b.id);
        return `<button type="button" class="tl-bk-branch ${on ? 'is-on' : ''}" data-branch="${b.id}">
          <div class="tl-bk-branch__top"><div class="tl-bk-branch__name">${icon('building-2', 24)}<h3>${esc(b.name)}</h3></div>${on ? icon('check-circle-2', 20, 'tl-bk-branch__check') : ''}</div>
          ${b.address ? `<p class="tl-bk-branch__addr">${esc(b.address)}</p>` : ''}
          <div class="tl-bk-branch__foot"><span>เปิดทำการ: ${esc(b.open_hours || '11:30 - 20:30 น.')}</span><b>เปิดบริการปกติ</b></div>
        </button>`;
      }).join('')}</div></div>`;
  }

  function viewStep2() {
    const p = S.form.service_package; const cert = p === 'cert_15d' || p === 'cert_90d';
    return `<div class="tl-bk-step">
      <div><h2 class="tl-bk-h2 tl-bk-h2--upper">2. SELECT SERVICE PACKAGE</h2><h3 class="tl-bk-h2sub">เลือกแพ็กเกจบริการ</h3>
        <p class="tl-bk-lead">เลือกประเภทบริการที่ต้องการก่อน ราคาสุดท้ายจะคำนวณตามแบรนด์ ประเภทสินค้า และระดับสมาชิกของคุณ</p></div>
      <div class="tl-bk-stack4">
        <label class="tl-bk-pkg ${p === 'photo_review' ? 'is-on' : ''}" data-pkg="photo_review">
          <input type="radio" name="service_pkg" class="tl-bk-pkg__radio" ${p === 'photo_review' ? 'checked' : ''} tabindex="-1">
          <div class="tl-bk-pkg__ico">${icon('search', 22)}</div>
          <div class="tl-bk-pkg__body">
            <div class="tl-bk-pkg__head"><div><h4 class="tl-bk-pkg__title">ตรวจจากรูป</h4><p class="tl-bk-pkg__en">Photo Review Only</p></div>
              <div class="tl-bk-pkg__price"><span>STARTING FROM</span><b>฿500</b></div></div>
            <p class="tl-bk-pkg__desc">ตรวจสอบเบื้องต้นจากรูปภาพที่คุณส่งมา</p>
            <div class="tl-bk-pkg__warn">${icon('alert-circle', 16)}<span>ต้องสามารถถ่ายรูปตรวจได้ครบและชัดเจน และไม่สามารถออกใบรับรองได้ทุกกรณี</span></div>
          </div>
        </label>
        <div class="tl-bk-pkg tl-bk-pkg--cert ${cert ? 'is-on' : ''}" data-pkg-cert="1">
          <div class="tl-bk-pkg__row">
            <input type="radio" name="service_pkg" class="tl-bk-pkg__radio" ${cert ? 'checked' : ''} tabindex="-1">
            <div class="tl-bk-pkg__ico">${icon('shield-check', 22)}</div>
            <div class="tl-bk-pkg__body">
              <div class="tl-bk-pkg__head"><div class="tl-bk-pkg__titles"><h4 class="tl-bk-pkg__title">ตรวจสินค้าพร้อมใบรับรอง</h4><span class="tl-bk-pkg__tag">แนะนำ</span><p class="tl-bk-pkg__en">Authentication + Certificate</p></div>
                <div class="tl-bk-pkg__price"><span>STARTING FROM</span><b>฿1,000</b></div></div>
              <p class="tl-bk-pkg__desc">ตรวจสอบชิ้นงานตัวจริงโดยผู้เชี่ยวชาญ 100+ จุดตรวจ พร้อมออก TRUST LAB Certificate ยืนยันผลออนไลน์</p>
              <div class="tl-bk-validity"><label>เลือกระยะเวลาความคุ้มครองใบรับรอง:</label>
                <div class="tl-bk-validity__grid">
                  <button type="button" class="tl-bk-vbtn ${p === 'cert_15d' ? 'is-on' : ''}" data-pkg="cert_15d"><div><p class="tl-bk-vbtn__t">ใบรับรอง 15 วัน</p><p class="tl-bk-vbtn__s">อายุ 15 วัน นับจากวันออกใบรับรอง</p></div><span class="tl-bk-vbtn__p">฿1,000</span></button>
                  <button type="button" class="tl-bk-vbtn tl-bk-vbtn--90 ${p === 'cert_90d' ? 'is-on' : ''}" data-pkg="cert_90d"><div><div class="tl-bk-vbtn__flex"><p class="tl-bk-vbtn__t">ใบรับรอง 90 วัน</p><span class="tl-bk-vbtn__hot">ยอดนิยม</span></div><p class="tl-bk-vbtn__s">อายุ 90 วัน นับจากวันออกใบรับรอง</p></div><span class="tl-bk-vbtn__p">฿3,000</span></button>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="tl-bk-pkg tl-bk-pkg--partner">
          <div class="tl-bk-pkg__ico">${icon('building-2', 22)}</div>
          <div class="tl-bk-pkg__body">
            <div class="tl-bk-pkg__head"><div><h4 class="tl-bk-pkg__title">สิทธิพิเศษสำหรับ พาร์ทเนอร์และร้านค้า</h4><p class="tl-bk-pkg__en">Enterprise &amp; Partnership</p></div>
              <div class="tl-bk-pkg__price"><span>PARTNER RATE</span><b class="is-sm">ติดต่อสอบถาม</b></div></div>
            <p class="tl-bk-pkg__desc">สิทธิพิเศษสำหรับร้านค้าแบรนด์เนม ร้านรับซื้อ ฝากขาย อัตราค่าบริการพิเศษแบบหักเครดิตสะสมในบัญชี พร้อมช่องทาง Fast Track ด่วนพิเศษ</p>
            <div class="tl-bk-partner__foot"><span>ต้องการสมัครโครงการพาร์ทเนอร์ หรือส่งตรวจด้วยบัญชีร้านค้า</span><a href="${URLS.partner}" target="_blank">ดูรายละเอียดและสมัครพาร์ทเนอร์ ↗</a></div>
          </div>
        </div>
      </div>
      <div class="tl-bk-note">${icon('info', 18)}<span>แสดงราคาเริ่มต้นเท่านั้น ราคาสุดท้ายขึ้นอยู่กับแบรนด์ ประเภทสินค้า และระดับสมาชิกของคุณ</span></div>
    </div>`;
  }

  function viewStep3() {
    const f = S.form; const ship = f.service_package !== 'photo_review';
    const m = S.memberResult;
    return `<div class="tl-bk-step">${head(3, '3. CONTACT INFORMATION', 'ระบุข้อมูลติดต่อของผู้ทำรายการ หรือ ค้นหาบัญชีสมาชิกเดิม')}
      <div class="tl-bk-stack6">
        <div class="tl-bk-switch"><button type="button" data-ctype="new" class="${f.customer_type === 'new' ? 'is-on' : ''}">ลูกค้าใหม่ (New Customer)</button><button type="button" data-ctype="member" class="${f.customer_type === 'member' ? 'is-on' : ''}">ลูกค้าเก่า / สมาชิก (Member Search)</button></div>
        ${f.customer_type === 'member' ? `<div class="tl-bk-search"><h4>ค้นหาบัญชีสมาชิกด้วยเบอร์โทรศัพท์</h4>
          <div class="tl-bk-flex2"><input type="tel" placeholder="ระบุเบอร์โทรศัพท์สมาชิก (เช่น 0812345678)" value="${esc(S.searchPhone)}" data-search="1" class="tl-bk-input tl-bk-input--flex tl-bk-input--white">
          <button type="button" class="tl-bk-btn-dark" data-act="member-search" ${S.searchingMember ? 'disabled' : ''}>${S.searchingMember ? 'ค้นหา...' : 'ค้นหา'}</button></div>
          ${m ? `<div class="tl-bk-member"><div><p>${esc(m.full_name)}</p><p>เบอร์: ${esc(m.phone_number)} • อีเมล: ${esc(m.email || '—')}</p></div><span>${esc(m.membership_level_name || 'Member')}</span></div>` : ''}
        </div>` : ''}
        <div class="tl-bk-grid tl-bk-grid--md2">
          ${field('ชื่อ-นามสกุลผู้ติดต่อ *', 'customerName', 'type="text" placeholder="กรอกชื่อ-นามสกุล"')}
          ${field('เบอร์โทรศัพท์ *', 'phone', 'type="tel" placeholder="เบอร์โทรศัพท์ 10 หลัก"')}
          ${field('อีเมล (รับแจ้งเตือนผลตรวจ)', 'email', 'type="email" placeholder="name@example.com"', 'tl-bk-span2')}
          <label class="tl-bk-field tl-bk-span2"><span>เลขที่ใบกำกับภาษี <small>(กรณีต้องการ)</small></span><input type="text" placeholder="เช่น 0105569150000" data-f="tax_invoice_no" value="${esc(f.tax_invoice_no)}" class="tl-bk-input"></label>
        </div>
        ${ship ? `<div class="tl-bk-delivery"><h3 class="tl-bk-h3">วิธีรับสินค้าคืน</h3>
          <div class="tl-bk-radios"><label><input type="radio" name="returnDelivery" data-delivery="self_pickup" ${f.delivery_method === 'self_pickup' ? 'checked' : ''}>รับด้วยตนเองที่สาขา</label><label><input type="radio" name="returnDelivery" data-delivery="shipping" ${f.delivery_method === 'shipping' ? 'checked' : ''}>จัดส่งสินค้าคืน</label></div>
          ${f.delivery_method === 'shipping' ? '<p class="tl-bk-hint">กรอกข้อมูลผู้รับและที่อยู่ให้ครบ พร้อมรหัสไปรษณีย์ 5 หลัก เพื่อไปขั้นตอนถัดไป</p>' : ''}
        </div>` : ''}
        ${ship && f.delivery_method === 'shipping' ? `<div class="tl-bk-address">
          <div class="tl-bk-address__head"><div class="tl-bk-address__ico">${icon('package', 20)}</div><div><h3 class="tl-bk-h3">ที่อยู่ในการส่งสินค้ากลับ</h3><p class="tl-bk-hint">กรุณาระบุที่อยู่สำหรับจัดส่งสินค้าคืนหลังจากตรวจสอบเสร็จสิ้น</p></div></div>
          <div class="tl-bk-grid tl-bk-grid--md2">
            ${addrField('ชื่อผู้รับ *', 'return_address_name', 'type="text" placeholder="กรอกชื่อ-นามสกุลผู้รับ"')}
            ${addrField('เบอร์โทรศัพท์ผู้รับ *', 'return_phone', 'type="tel" placeholder="เบอร์โทรศัพท์ 10 หลัก"')}
            ${addrField('ที่อยู่ *', 'return_address_detail', 'type="text" placeholder="บ้านเลขที่ อาคาร ชั้น หมู่บ้าน ซอย ถนน"', 'tl-bk-span2')}
          </div>
          <div class="tl-bk-grid tl-bk-grid--1 tl-bk-grid--md3">
            <label class="tl-bk-field"><span>จังหวัด *</span><select data-f="return_province" data-addr="1" class="tl-bk-input tl-bk-input--white"><option value="">เลือกจังหวัด</option>${THAI_PROVINCES.map((p) => `<option value="${p}" ${f.return_province === p ? 'selected' : ''}>${p}</option>`).join('')}</select></label>
            ${addrField('อำเภอ / เขต *', 'return_district', 'type="text" placeholder="เลือกอำเภอ / เขต"')}
            ${addrField('ตำบล / แขวง *', 'return_subdistrict', 'type="text" placeholder="เลือกตำบล / แขวง"')}
          </div>
          <div class="tl-bk-grid tl-bk-grid--1 tl-bk-grid--md3 tl-bk-grid--items-center">
            ${addrField('รหัสไปรษณีย์ *', 'return_postal_code', 'type="text" placeholder="รหัสไปรษณีย์ 5 หลัก"')}
            <div class="tl-bk-ship"><div class="tl-bk-ship__mark">!</div><div class="tl-bk-ship__text"><p>หมายเหตุ : ราคาค่าบริการตรวจสอบ <span>ไม่รวมค่าจัดส่งสินค้ากลับ</span></p><p>โดยลูกค้าจะเป็นผู้รับผิดชอบค่าจัดส่งสินค้าคืนในภายหลัง</p></div></div>
          </div>
        </div>` : ''}
      </div></div>`;
  }

  function viewStep4() {
    const f = S.form; const brands = CATEGORY_BRANDS[f.category] || [];
    const cats = [['Bag', 'กระเป๋า (Bag)'], ['Watch', 'นาฬิกา (Watch)'], ['Clothes', 'เสื้อผ้า (Clothes)'], ['Shoes', 'รองเท้า (Shoes)'], ['Accessories', 'เครื่องประดับ (Accessories)']];
    return `<div class="tl-bk-step">${head(4, '4. PRODUCT DETAILS', 'กรอกข้อมูลรายละเอียดสินค้า (ระบบจะนำข้อมูลแบรนด์ ประเภทสินค้า และแพ็กเกจไปคำนวณราคาจริงในขั้นตอนชำระเงิน)')}
      <div class="tl-bk-stack4">
        <div class="tl-bk-grid tl-bk-grid--md3">
          <label class="tl-bk-field"><span>ประเภทสินค้า *</span><select data-f="category" class="tl-bk-input">${cats.map(([v, t]) => `<option value="${v}" ${f.category === v ? 'selected' : ''}>${t}</option>`).join('')}</select></label>
          <label class="tl-bk-field"><span>แบรนด์ (Brand) *</span><select data-f="brand" class="tl-bk-input tl-bk-input--white tl-bk-input--pointer"><option value="">-- เลือกแบรนด์ (${esc(f.category)}) --</option>${brands.map((b) => `<option value="${esc(b)}" ${f.brand === b ? 'selected' : ''}>${esc(b)}</option>`).join('')}<option value="other" ${f.brand === 'other' ? 'selected' : ''}>-- แบรนด์อื่นๆ (ระบุระบุในหมายเหตุ) --</option></select></label>
          ${field('รุ่น (Model)', 'model', 'type="text" placeholder="เช่น Birkin 30, Submariner"')}
        </div>
        <div class="tl-bk-chips"><span>แบรนด์ยอดนิยมในหมวด ${esc(f.category)}:</span>
          <div class="tl-bk-chips__row">${brands.slice(0, 10).map((b) => `<button type="button" class="tl-bk-chip ${f.brand.toLowerCase() === b.toLowerCase() ? 'is-on' : ''}" data-brand="${esc(b)}">${esc(b)}</button>`).join('')}</div>
        </div>
        <label class="tl-bk-field"><span>หมายเหตุเพิ่มเติม</span><textarea rows="3" data-f="note" placeholder="เช่น ต้องการเน้นตรวจฮาร์ดแวร์ / สภาพใช้งานหนัก / อุปกรณ์ไม่ครบ" class="tl-bk-input">${esc(f.note)}</textarea></label>
      </div></div>`;
  }

  function viewStep5() {
    return `<div class="tl-bk-step">${head(5, '5. UPLOAD PHOTOS', 'อัปโหลดรูปภาพสินค้าจริงมุมต่างๆ (สามารถแนบรูปภาพได้สูงสุด 20 รูป)')}
      <div class="tl-bk-stack4">
        <label class="tl-bk-drop" data-drop="1">${icon('upload', 36)}<b>กดเพื่อเลือกรูปภาพ หรือ ลากไฟล์มาวาง</b><span>รองรับ JPG, PNG, WebP ขนาดไม่เกิน 8MB ต่อรูป (สูงสุด 20 รูป)</span>
          <input type="file" accept="image/jpeg,image/png,image/webp" multiple data-photos="1"></label>
        ${S.photos.length ? `<div class="tl-bk-photos"><h4>รูปภาพที่แนบแล้ว (${S.photos.length}/20)</h4><div class="tl-bk-photos__grid">${S.photos.map((p, i) => `<div class="tl-bk-photo"><img src="${p}" alt="รูปสินค้า ${i + 1}"><button type="button" data-rm-photo="${i}">${icon('trash-2', 18)}</button></div>`).join('')}</div></div>` : ''}
      </div></div>`;
  }

  function viewStep6() {
    return `<div class="tl-bk-step">${head(6, '6. SELECT DATE &amp; TIME', 'เลือกวันที่และช่วงเวลานัดหมายเข้าใช้บริการ')}
      <div class="tl-bk-stack6">
        <label class="tl-bk-field"><span>เลือกวันที่นัดหมาย *</span><input type="date" min="${todayLocal()}" data-f="date" value="${esc(S.form.date)}" class="tl-bk-input tl-bk-input--white"></label>
        <div class="tl-bk-slots"><span>เลือกช่วงเวลา (Time Slots)</span><div class="tl-bk-slots__grid">${TIME_SLOTS.map((t) => `<button type="button" class="tl-bk-slot ${S.form.timeSlot === t ? 'is-on' : ''}" data-slot="${t}">${t} น.</button>`).join('')}</div></div>
      </div></div>`;
  }

  function viewQuote() {
    const q = S.quote; const f = S.form;
    if (!q) {
      return `<div class="tl-bk-quote-empty"><p>${S.busy ? 'กำลังคำนวณสรุปยอดชำระเงิน...' : 'ยังไม่ได้คำนวณยอดชำระเงิน (อาจเกิดจากข้อผิดพลาดก่อนหน้า)'}</p>
        <button type="button" data-act="quote" ${S.busy ? 'disabled' : ''}>${S.busy ? 'กำลังคำนวณ...' : 'กดคำนวณยอดชำระเงินอีกครั้ง'}</button></div>`;
    }
    const pkg = f.service_package === 'cert_90d' ? 'ตรวจสินค้าพร้อมใบรับรอง (90 วัน)' : f.service_package === 'cert_15d' ? 'ตรวจสินค้าพร้อมใบรับรอง (15 วัน)' : 'ตรวจจากรูป (Photo Review)';
    return `<div class="tl-bk-quote">
      <div class="tl-bk-quote__row tl-bk-quote__row--head"><span>แพ็กเกจบริการ</span><span>${pkg}</span></div>
      ${q.service_amount_before_discount && parseFloat(q.service_amount_before_discount) > parseFloat(q.service_amount) ? `<div class="tl-bk-quote__row tl-bk-quote__row--strike"><span>ราคาปกติ</span><span>${esc(q.service_amount_before_discount)} บาท</span></div>` : ''}
      ${q.promo_discount_amount && parseFloat(q.promo_discount_amount) > 0 ? `<div class="tl-bk-quote__row tl-bk-quote__row--promo"><span>ส่วนลดโปรโมชัน (${esc(q.promo_code)})</span><span>-${esc(q.promo_discount_amount)} บาท</span></div>` : ''}
      <div class="tl-bk-quote__row tl-bk-quote__row--plain"><span>ค่าบริการสุทธิ ${q.prices_include_vat ? '(รวม VAT 7%)' : ''}</span><span>${esc(q.service_amount)} บาท</span></div>
      <div class="tl-bk-quote__row tl-bk-quote__row--plain"><span>ค่าจัดส่งคืน</span><span>${esc(q.shipping_fee)} บาท</span></div>
      ${!q.prices_include_vat ? `<div class="tl-bk-quote__row tl-bk-quote__row--muted"><span>VAT 7%</span><span>${esc(q.vat_amount)} บาท</span></div>` : ''}
      <div class="tl-bk-quote__total"><span>ยอดชำระสุทธิ</span><span>${esc(q.total)} บาท</span></div>
    </div>`;
  }

  function viewStep7() {
    const q = S.quote; const pm = S.paymentMethod;
    const slipInput = '<input type="file" accept="image/jpeg,image/png,image/webp" class="tl-bk-file" data-slip="1">';
    return `<div class="tl-bk-step">${head(7, '7. SUMMARY &amp; PAYMENT', 'สรุปยอดชำระสุทธิ เลือกช่องทางชำระเงิน และยืนยันการทำรายการจอง')}
      <div class="tl-bk-promo"><label>โค้ดส่วนลด / Promo Code (Voucher)</label>
        <div class="tl-bk-flex2"><input type="text" placeholder="กรอกโค้ดส่วนลด (เช่น PROMO1000)" data-f="promo_code" data-upper="1" value="${esc(S.form.promo_code)}"><button type="button" data-act="quote" ${S.busy ? 'disabled' : ''}>${S.busy ? 'คำนวณ...' : 'ใช้งาน'}</button></div>
        ${q && q.promo_code && parseFloat(q.promo_discount_amount || '0') > 0 ? `<div class="tl-bk-promo__ok">${icon('check-circle-2', 16)}<span>ใช้โค้ดส่วนลด ${esc(q.promo_code)} สำเร็จ! ประหยัด ${esc(q.promo_discount_amount)} บาท</span></div>` : ''}
      </div>
      ${viewQuote()}
      <div class="tl-bk-paysel"><label>ช่องทางชำระเงิน</label>
        <select data-pay="1" class="tl-bk-input tl-bk-input--white tl-bk-input--semibold">
          ${[['shop', 'ชำระเงินที่สาขา (Pay at Store)'], ['transfer', 'โอนเงินผ่านบัญชีธนาคาร (ธ.กสิกรไทย) และแนบสลิป'], ['promptpay', 'สแกน QR Code PromptPay (โอนเงินและแนบสลิป)'], ['wallet', 'ตัดเครดิตสะสมสมาชิก (ต้องเข้าสู่ระบบ)']].map(([v, t]) => `<option value="${v}" ${pm === v ? 'selected' : ''}>${t}</option>`).join('')}
        </select></div>
      ${['promptpay', 'transfer'].includes(pm) ? `<div class="tl-bk-transfer">
        <div class="tl-bk-bank">
          <div class="tl-bk-bank__head"><span>โอนเงินผ่านธนาคาร / PromptPay</span><span>รอผู้ดูแลตรวจสอบสลิป</span></div>
          <div class="tl-bk-grid tl-bk-bank__grid tl-bk-grid--items-center">
            <div class="tl-bk-bank__info">
              <div class="tl-bk-bank__row"><div class="tl-bk-bank__logo"><img src="${URLS.bankLogo}" alt="KBank Logo" width="40" height="40"></div><div><b>ธนาคารกสิกรไทย (KBANK)</b><small>บจก.เซอร์ติฟิเคชั่น แอนด์ อินสเปคชั่น(ไทยแลนด์)</small></div></div>
              <div class="tl-bk-bank__acc"><div><small>เลขที่บัญชี (ACCOUNT NUMBER)</small><b>238-344-8460</b></div><button type="button" data-act="copy-acc">คัดลอกเลขบัญชี</button></div>
              <p class="tl-bk-bank__fine">* โอนเข้าบัญชีบริษัทข้างต้น หรือสแกน QR Code แล้วแนบสลิปด้านล่างเพื่อยืนยันการจอง</p>
            </div>
            ${pm === 'promptpay' ? (S.qrCodeImg ? `<div class="tl-bk-qr"><img src="${S.qrCodeImg}" alt="QR Code PromptPay" width="180" height="180"><span>สแกนจ่ายผ่าน Mobile Banking</span></div>` : '<div class="tl-bk-qr-wait">กำลังสร้าง QR Code Payment...</div>') : ''}
          </div>
        </div>
        <div class="tl-bk-slip"><div class="tl-bk-slip__head"><span>หลักฐานการโอนเงิน (อัปโหลดสลิป) *</span><span>รองรับไฟล์ JPG, PNG, WEBP</span></div>
          ${S.slipImg ? `<div class="tl-bk-slip__has"><img src="${S.slipImg}" alt="สลิปโอนเงิน" width="60" height="80"><div><span>แนบสลิปแล้ว — ยังไม่ยืนยันการรับเงิน</span><p>สลิปพร้อมสำหรับการยืนยันการจองคิว</p></div><label>เปลี่ยนรูป${slipInput}</label></div>`
            : `<label class="tl-bk-slip__drop">${icon('upload', 24)}<b>คลิกที่นี่เพื่อแนบสลิปการโอนเงิน</b><span>ผู้ดูแลจะตรวจสอบยอดและหลักฐานก่อนยืนยันการรับเงิน</span>${slipInput}</label>`}
        </div>
      </div>` : ''}
      <label class="tl-bk-terms"><input type="checkbox" data-terms="1" ${S.acceptedTerms ? 'checked' : ''}><span>ข้าพเจ้ายอมรับ <a href="${URLS.terms}" target="_blank">เงื่อนไขและข้อตกลงการให้บริการ</a> ของ TRUST LAB THAILAND ในการนำสินค้าเข้าตรวจเช็คความแท้</span></label>
    </div>`;
  }

  function viewDone() {
    const r = S.result; const f = S.form; const q = S.quote;
    const sub = r.payment_status === 'paid' ? 'ระบบตัดชำระด้วยเครดิตสมาชิกเรียบร้อยแล้ว'
      : r.payment_status === 'pending_review' ? 'แนบสลิปเรียบร้อยแล้ว รอเจ้าหน้าที่ตรวจสอบยอดเงิน' : 'รอรับชำระและส่งมอบสินค้า ณ สาขาที่นัดหมาย';
    const no = esc(r.booking_number || r.booking_id);
    return `<div class="tl-bk-done">
      <div class="tl-bk-done__ico">${icon('check-circle-2', 48)}</div>
      <div><p class="tl-bk-done__eyebrow">BOOKING CONFIRMED</p><h1>รับรายการจอง #${no} เรียบร้อยแล้ว</h1><p class="tl-bk-done__sub">${sub}</p></div>
      <div class="tl-bk-done__box">
        <div class="tl-bk-done__row"><span>รหัสอ้างอิงจอง</span><span class="is-mono">#${no}</span></div>
        <div class="tl-bk-done__row"><span>ชื่อผู้จอง</span><span>${esc(f.customerName)} (${esc(f.phone)})</span></div>
        <div class="tl-bk-done__row"><span>สินค้า</span><span>${esc(f.brand)} ${esc(f.model)} (${esc(f.category)})</span></div>
        <div class="tl-bk-done__row"><span>วันเวลานัดหมาย</span><span>${esc(f.date)} ช่วงเวลา ${esc(f.timeSlot)} น.</span></div>
        ${q ? `<div class="tl-bk-done__total"><span>ยอดชำระสุทธิ</span><span>${esc(q.total)} บาท</span></div>` : ''}
      </div>
      <div class="tl-bk-done__actions">
        <a class="tl-bk-done__track" href="${URLS.result}?token=${encodeURIComponent(r.receipt_token)}">ติดตามสถานะและรับผลตรวจออนไลน์ ➔</a>
        <button type="button" class="tl-bk-done__again" data-act="reset">${icon('rotate-ccw', 16)} ทำรายการจองใหม่</button>
      </div>
    </div>`;
  }

  function view() {
    if (S.step === 8 && S.result) return viewDone();
    const steps = [null, viewStep1, viewStep2, viewStep3, viewStep4, viewStep5, viewStep6, viewStep7];
    const nav = `<div class="tl-bk-nav">
      ${S.step > 1 ? '<button type="button" class="tl-bk-back" data-act="prev">&lt; ย้อนกลับ (BACK)</button>' : '<div></div>'}
      ${S.step < 7
        ? `<button type="button" class="tl-bk-next" data-act="next" ${isStepValid(S.step) ? '' : 'disabled'}>ขั้นตอนต่อไป (NEXT) &gt;</button>`
        : `<button type="button" class="tl-bk-next tl-bk-next--submit" data-act="submit" ${S.busy || !isStepValid(7) ? 'disabled' : ''}>${S.busy ? 'กำลังบันทึก...' : 'ยืนยันการจองคิว ➔'}</button>`}
    </div>`;
    return `<div class="tl-bk">${viewStepper()}
      ${S.error ? `<div role="alert" class="tl-bk-alert">${icon('alert-circle', 20)}<span>${esc(S.error)}</span></div>` : ''}
      <div class="tl-bk-card">${steps[S.step]()}${nav}</div></div>`;
  }

  // Re-render, keeping the focused field and caret like React does.
  function render() {
    const a = document.activeElement;
    let keep = null;
    if (a && root.contains(a)) {
      keep = { sel: a.dataset.f ? `[data-f="${a.dataset.f}"]` : a.dataset.search ? '[data-search]' : null };
      try { keep.start = a.selectionStart; keep.end = a.selectionEnd; } catch (e) { /* no caret */ }
    }
    root.innerHTML = view();
    if (keep && keep.sel) {
      const el = root.querySelector(keep.sel);
      if (el) {
        el.focus();
        try { if (keep.start != null) el.setSelectionRange(keep.start, keep.end); } catch (e) { /* not a text field */ }
      }
    }
    // Old useEffect: arriving at step 7 without a quote calculates it once.
    if (S.step === 7 && !S.quote && !S.busy && !S.autoQuoted) handleCalculateQuote();
  }

  // ------------------------------------------------------------------ events
  root.addEventListener('input', (e) => {
    const t = e.target;
    if (t.dataset.f && t.tagName !== 'SELECT' && t.type !== 'date') {
      let v = t.value;
      if (t.dataset.upper) v = v.toUpperCase();
      updateForm(t.dataset.f, v);
      if (t.dataset.addr) S.form.delivery_method = 'shipping';
      render();
    } else if (t.dataset.search) {
      S.searchPhone = t.value;
    }
  });

  root.addEventListener('change', (e) => {
    const t = e.target;
    if (t.dataset.f && (t.tagName === 'SELECT' || t.type === 'date')) {
      updateForm(t.dataset.f, t.value);
      if (t.dataset.addr) S.form.delivery_method = 'shipping';
      render();
    } else if (t.dataset.delivery) {
      updateForm('delivery_method', t.dataset.delivery); render();
    } else if (t.dataset.pay) {
      S.paymentMethod = t.value; S.slipImg = '';
      render();
      if (t.value === 'promptpay' && S.quote && !S.qrCodeImg) makeQr().then(render);
    } else if (t.dataset.terms) {
      S.acceptedTerms = t.checked; render();
    } else if (t.dataset.photos) {
      const files = Array.from(t.files || []);
      t.value = '';
      if (S.photos.length + files.length > 20) { S.error = 'สามารถแนบรูปภาพได้สูงสุด 20 ภาพ'; return render(); }
      Promise.all(files.map(readPhoto)).then((list) => { S.photos = S.photos.concat(list); render(); })
        .catch((err) => { S.error = err.message; render(); });
    } else if (t.dataset.slip) {
      const file = t.files && t.files[0];
      if (file) readPhoto(file).then((v) => { S.slipImg = v; render(); }).catch((err) => { S.error = err.message; render(); });
    }
  });

  root.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && e.target.dataset.search) { e.preventDefault(); handleMemberSearch(); }
  });

  // Drag and drop onto the photo box (its label says "ลากไฟล์มาวาง").
  root.addEventListener('dragover', (e) => { if (e.target.closest('[data-drop]')) e.preventDefault(); });
  root.addEventListener('drop', (e) => {
    if (!e.target.closest('[data-drop]')) return;
    e.preventDefault();
    const files = Array.from(e.dataTransfer.files || []);
    if (S.photos.length + files.length > 20) { S.error = 'สามารถแนบรูปภาพได้สูงสุด 20 ภาพ'; return render(); }
    Promise.all(files.map(readPhoto)).then((list) => { S.photos = S.photos.concat(list); render(); })
      .catch((err) => { S.error = err.message; render(); });
  });

  root.addEventListener('click', (e) => {
    const t = e.target.closest('button, [data-pkg], [data-pkg-cert], label.tl-bk-pkg');
    if (!t || !root.contains(t)) return;
    const d = t.dataset;
    if (d.goto && !t.disabled) { S.step = Number(d.goto); return render(); }
    if (d.branch) { updateForm('branch_id', d.branch); return render(); }
    if (d.pkg) { e.preventDefault(); e.stopPropagation(); updateForm('service_package', d.pkg); return render(); }
    if (d.pkgCert) {
      if (S.form.service_package !== 'cert_15d' && S.form.service_package !== 'cert_90d') { updateForm('service_package', 'cert_15d'); render(); }
      return;
    }
    if (d.ctype === 'new') {
      updateForm('customer_type', 'new'); S.form.customer_id = ''; S.form.member_badge = ''; S.memberResult = null; return render();
    }
    if (d.ctype === 'member') { updateForm('customer_type', 'member'); return render(); }
    if (d.brand) { updateForm('brand', d.brand); return render(); }
    if (d.slot) { updateForm('timeSlot', d.slot); return render(); }
    if (d.rmPhoto != null) { S.photos.splice(Number(d.rmPhoto), 1); return render(); }
    switch (d.act) {
      case 'member-search': return handleMemberSearch();
      case 'quote': return handleCalculateQuote();
      case 'next': return nextStep();
      case 'prev': if (S.step > 1) { S.step -= 1; render(); } return;
      case 'submit': return handleSubmitBooking();
      case 'reset': return resetAll();
      case 'copy-acc':
        if (navigator.clipboard) navigator.clipboard.writeText('238-344-8460').catch(() => { S.error = 'คัดลอกเลขบัญชีไม่สำเร็จ'; render(); });
        else { S.error = 'คัดลอกเลขบัญชีไม่สำเร็จ'; render(); }
        return;
      default:
    }
  });

  // ------------------------------------------------------------------ start
  render();
  api('payments/bank-transfer').then((v) => { S.bankDetails = v; render(); }).catch(() => { S.bankDetails = null; });
  api('branches').then((brs) => {
    S.branches = brs || [];
    if (S.branches.length) S.form.branch_id = String(S.branches[0].id);
    render();
  }).catch((err) => { S.error = message(err, 'ไม่สามารถดึงข้อมูลสาขาได้'); render(); });
})();
