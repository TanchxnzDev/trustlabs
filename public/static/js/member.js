/*
 * Member portal (old app/(public)/member/*): login, register, dashboard (wallet, top-up, bookings),
 * profile. Logins use the session cookie (the old pages kept a JWT in localStorage).
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-mb');
  if (!root) return;
  const D = root.dataset;
  const K = TLKit(root);
  const { esc, api } = K;
  const thb = (v) => parseFloat(v || '0').toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const spin = (sm) => `<div class="tl-mb-spin${sm ? ' is-sm' : ''}"></div>`;
  const svg = (d, size = 16, sw = 2, cls = '') => `<svg class="${cls}" width="${size}" height="${size}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="${sw}" d="${d}"/></svg>`;

  // ------------------------------------------------------------------ login / register
  if (D.page === 'login' || D.page === 'register') {
    const form = root.querySelector('form');
    const err = root.querySelector('[data-err]');
    const go = form.querySelector('.tl-mb-go');
    const setBusy = (on) => {
      go.disabled = on;
      go.innerHTML = on ? `${spin()}<span>${esc(go.dataset.busy)}</span>` : esc(go.dataset.idle);
      form.querySelectorAll('input').forEach((i) => { i.disabled = on; });
    };
    const showErr = (m) => { err.textContent = m; err.hidden = false; };
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      err.hidden = true;
      const v = Object.fromEntries(new FormData(form).entries());
      if (D.page === 'login') {
        if (!v.username || !v.password) { showErr('กรุณากรอกชื่อผู้ใช้และรหัสผ่าน'); return; }
        setBusy(true);
        try {
          const res = await api('auth/login', { username: v.username, password: v.password });
          if (res && res.token && res.user) {
            window.location.href = res.user.role === 'customer' ? D.memberUrl : D.staffUrl;
            return;
          }
          showErr('เกิดข้อผิดพลาดในการดึงข้อมูลบัญชีผู้ใช้');
        } catch (ex) {
          showErr(ex.status ? K.errText(ex, 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง') : 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้ในขณะนี้');
        }
        setBusy(false);
        return;
      }
      if (!v.username || !v.full_name || !v.phone_number || !v.password) { showErr('กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน'); return; }
      setBusy(true);
      try {
        const res = await api('auth/customer/register', { username: v.username, full_name: v.full_name, phone_number: v.phone_number, email: v.email, password: v.password });
        root.querySelector('[data-ok]').hidden = false;
        go.disabled = true;
        go.innerHTML = esc(go.dataset.idle);
        // The old page meant to log in and open the dashboard after 1.5 s (it read the token from
        // the wrong place and sent people to the login page instead).
        setTimeout(() => { window.location.href = res && res.token ? D.memberUrl : D.loginUrl; }, 1500);
        return;
      } catch (ex) {
        showErr(ex.status ? K.errText(ex, 'เกิดข้อผิดพลาดในการลงทะเบียนสมาชิก') : 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้ในขณะนี้');
      }
      setBusy(false);
    });
    return;
  }

  const S = { data: null, loading: true, error: '' };
  async function load(silent) {
    if (!silent) { S.error = ''; }
    try {
      S.data = await api('customer/dashboard');
    } catch (e) {
      if (e.status === 401) { window.location.href = D.homeUrl + 'member/login'; return; }
      S.error = e.status ? K.errText(e, D.page === 'profile' ? 'เกิดข้อผิดพลาดในการโหลดข้อมูลโปรไฟล์' : 'เกิดข้อผิดพลาดในการโหลดข้อมูล Dashboard')
        : (D.page === 'profile' ? 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์เพื่ออัปเดตประวัติสมาชิกได้' : 'ไม่สามารถเชื่อมต่อระบบหลังบ้านเพื่ออัปเดตข้อมูลได้');
    }
    S.loading = false;
    if (D.page === 'profile' && S.data && !silent) { P.name = S.data.profile.full_name || ''; P.email = S.data.profile.email || ''; }
    render();
  }
  const loadingView = (text) => `<div class="tl-mb-load"><div><div class="tl-mb-spin is-lg"></div><p>${esc(text)}</p></div></div>`;
  const errorView = () => `<div class="tl-mb-err"><h3>เกิดข้อผิดพลาด</h3><p>${esc(S.error)}</p><button type="button" data-act="retry">ลองใหม่อีกครั้ง</button></div>`;

  // ------------------------------------------------------------------ dashboard
  const T = { open: false, amount: '', step: 1, id: null, slip: '', busy: false, error: '' };
  const icons = {
    plus: 'M12 6v6m0 0v6m0-6h6m-6 0H6',
    search: 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
    phone: 'M3 5a2 2 0 012-2h3.28a1 1 0 01.94.725l.548 2.2a1 1 0 01-.321.988l-1.305.98a10.582 10.582 0 004.872 4.872l.98-1.305a1 1 0 01.988-.321l2.2.548a1 1 0 01.725.94V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z',
    chat: 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
    team: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
    cal: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
    x: 'M6 18L18 6M6 6l12 12',
    check: 'M5 13l4 4L19 7',
  };

  function viewTopup() {
    if (!T.open) return '';
    let body = '';
    if (T.step === 1) {
      body = `<div class="tl-md-step"><div class="tl-md-amt">
          <label>จำนวนเงินที่ต้องการเติม (บาท)<input type="number" min="100" step="0.01" data-k="amount" value="${esc(T.amount)}"></label>
          <div class="tl-md-presets">${['1000', '3000', '10000'].map((v) => `<button type="button" data-act="preset" data-v="${v}">${Number(v).toLocaleString()} บาท</button>`).join('')}</div>
          <p>เครดิตเพิ่มหลังผู้ดูแลตรวจสอบยอดและสลิป การเติมเงินไม่เปลี่ยนระดับสมาชิกอัตโนมัติ</p></div>
        <div><span class="tl-md-cap">ช่องทางชำระเงิน</span><div class="tl-md-methods">
          <button type="button" class="is-on"><span>PromptPay QR</span><span>สแกนชำระทันใจ + อัปสลิป</span></button>
          <button type="button" disabled title="ยังไม่เปิดรับบัตรออนไลน์"><span>บัตรเครดิต / เดบิต</span><span>ยังไม่เปิดให้บริการ</span></button>
        </div></div></div>`;
    } else if (T.step === 2) {
      body = `<div class="tl-md-step">
        <div class="tl-md-sum"><div><span>ยอดเงินที่ทำรายการ</span><div>เติมเงินสะสมในระบบ</div></div><div><span>฿${parseFloat(T.amount).toLocaleString('th-TH', { minimumFractionDigits: 2 })}</span></div></div>
        <div class="tl-md-qr"><p>สแกน QR Code ด้านล่างเพื่อทำการโอนชำระเงิน แล้วอัปโหลดรูปภาพสลิปใบเสร็จรับเงิน</p>
          <div class="tl-md-qr__img"><img src="${esc(D.qr)}" alt="PromptPay QR"></div>
          <div class="tl-md-slip"><label>อัปโหลดสลิปหลักฐานการโอนเงิน</label><span data-slip-slot></span></div>
          ${T.slip ? `<div class="tl-md-thumb"><img src="${T.slip}" alt="slip thumbnail"></div>` : ''}
        </div></div>`;
    } else {
      body = `<div class="tl-md-done"><div>${svg(icons.check, 32, 2.5)}</div><h3>รับสลิปเติมเครดิตแล้ว</h3><p>รอผู้ดูแลตรวจสอบสลิปและยอดเงิน เครดิตจะเพิ่มเมื่อได้รับการอนุมัติ</p></div>`;
    }
    const next = T.step === 1
      ? `<button type="button" class="tl-md-btn" data-act="t-next" ${T.busy || !T.amount ? 'disabled' : ''}>${T.busy ? `${spin(true)}<span>กำลังส่งรายการ...</span>` : 'ดำเนินการต่อ'}</button>`
      : T.step === 2 ? `<button type="button" class="tl-md-btn is-green" data-act="t-slip" ${T.busy || !T.slip ? 'disabled' : ''}>${T.busy ? `${spin(true)}<span>กำลังส่งสลิปตรวจ...</span>` : 'ยืนยันและเช็คสลิป'}</button>` : '';
    return `<div class="tl-md-modal"><div class="tl-md-modal__box">
      <div class="tl-md-modal__head"><h2>เติมเครดิตสะสมเข้ากระเป๋า</h2><button type="button" data-act="t-close">${svg(icons.x, 20)}</button></div>
      <div class="tl-md-modal__body">${T.error ? `<div class="tl-md-modal__err">${esc(T.error)}</div>` : ''}${body}</div>
      <div class="tl-md-modal__foot"><button type="button" class="tl-md-btn is-ghost" data-act="t-close" ${T.busy ? 'disabled' : ''}>${T.step === 3 ? 'ปิดหน้าต่าง' : 'ยกเลิก'}</button>${next}</div>
    </div></div>`;
  }

  function viewDashboard() {
    if (S.loading) return loadingView('กำลังอัปเดตข้อมูลคิวและยอดเครดิตของคุณ...');
    if (S.error) return errorView();
    const { wallet = {}, bookings = [] } = S.data || {};
    const badge = (st) => (st === 'completed' ? '<span class="tl-md-st is-completed">ตรวจเสร็จแล้ว</span>'
      : st === 'confirmed' ? '<span class="tl-md-st is-confirmed">ยืนยันคิวแล้ว</span>'
        : st === 'cancelled' ? '<span class="tl-md-st is-cancelled">ยกเลิก</span>' : '<span class="tl-md-st">รอยืนยัน</span>');
    const list = !bookings.length
      ? `<div class="tl-md-empty">${svg(icons.cal, 48, 1.5)}<p>คุณยังไม่มีประวัติการจองคิวในระบบ</p><p>สามารถจองคิวออนไลน์ล่วงหน้าเพื่อนัดวันเวลาตรวจสอบสินค้าแบรนด์เนมของคุณได้อย่างสะดวกรวดเร็ว</p><a href="${esc(D.bookingUrl)}">นัดหมายวันเวลาจองคิว</a></div>`
      : `<div class="tl-md-list">${bookings.map((b) => `<div class="tl-md-item">
          <div class="tl-md-item__l"><div class="tl-md-item__id"><span>${esc(b.booking_id)}</span>${badge(b.status)}</div>
            <p class="tl-md-item__name">${esc(b.brand_name || 'ไม่ระบุแบรนด์')} - ${esc(b.model || 'ไม่ระบุรุ่น')}</p>
            <p class="tl-md-item__svc">บริการ: <span>${esc(b.service_name)}</span> | สาขา: <span>${esc(b.branch_name)}</span></p></div>
          <div class="tl-md-item__r"><div class="tl-md-item__when">
              ${b.inspection_result ? `<p>ผลตรวจ: ${b.inspection_result === 'authentic' ? 'แท้' : b.inspection_result === 'fake' ? 'ปลอม' : 'รอผล'}</p>` : ''}
              <div>วันนัด: <b>${esc(b.booking_date)}</b></div><div>เวลานัด: <b>${esc(b.time_slot || b.booking_time)} น.</b></div></div>
            ${b.status !== 'cancelled' && b.status !== 'completed' ? `<button type="button" class="tl-md-cancel" data-act="cancel" data-id="${esc(b.id || b.booking_id)}" data-no="${esc(b.booking_id)}">ยกเลิกนัดหมาย</button>` : ''}</div>
        </div>`).join('')}</div>`;
    return `<div class="tl-md">
      <div class="tl-md-col">
        <div class="tl-md-wallet"><div class="tl-md-wallet__b1"></div><div class="tl-md-wallet__b2"></div>
          <div class="tl-md-wallet__row"><span>เครดิตสะสมในระบบ</span><span>${esc(wallet.membership_level || 'General')}</span></div>
          <div class="tl-md-wallet__amt"><span>฿${thb(wallet.credit_balance)}</span></div>
          <p>ราคาตรวจสินค้าตามตารางระดับสมาชิก • Photo Review ไม่มีส่วนลดสมาชิก</p>
          <button type="button" class="tl-md-topup" data-act="t-open">${svg(icons.plus)}เติมเครดิตสะสม (Top-up)</button></div>
        <div class="tl-md-box is-verify"><h3>${svg(icons.search)}ตรวจเช็คใบรับรองสินค้า (Certificate Verify)</h3>
          <p>ป้อนหมายเลขใบรับรองสิบหลัก (เช่น TL-H5JK-DPSU) เพื่อดึงประวัติการันตีสินค้าแท้/ปลอมทันที</p>
          <form class="tl-md-verify" data-verify><input type="text" name="id" placeholder="กรอกเลขใบเซอร์..."><button type="submit">ตรวจสอบ</button></form></div>
        <div class="tl-md-box is-help"><h3>${svg(icons.phone)}ศูนย์บริการความช่วยเหลือ</h3>
          <p>หากคุณต้องการความช่วยเหลือ ติดต่อเราผ่านช่องทาง LINE OA หรือ WeChat ได้ตลอดเวลาทำการ</p>
          <div class="tl-md-help">
            <a href="https://line.me" target="_blank" rel="noreferrer" class="is-line">${svg(icons.chat, 20)}<span>LINE OA</span><span>@trustlab</span></a>
            <a href="https://wechat.com" target="_blank" rel="noreferrer" class="is-wechat">${svg(icons.team, 20)}<span>WeChat Work</span><span>TrustLab Support</span></a>
          </div></div>
      </div>
      <div class="tl-md-col is-wide"><div class="tl-md-hist">
        <div class="tl-md-hist__head"><h2>ประวัติการจองและงานตรวจสินค้า</h2><a href="${esc(D.bookingUrl)}">+ จองคิวใหม่</a></div>
        ${list}
      </div></div>
      ${viewTopup()}
    </div>`;
  }

  async function initiateTopup() {
    const amount = parseFloat(T.amount);
    if (!amount || amount < 100) { T.error = 'กรุณากรอกหรือเลือกยอดเงินขั้นต่ำ 100 บาท'; render(); return; }
    T.error = ''; T.busy = true; render();
    try {
      const res = await api('customer/topup/initiate', { amount, payment_method: 'promptpay' });
      T.id = res.topup_id; T.step = 2;
    } catch (e) { T.error = e.status ? K.errText(e, 'เกิดข้อผิดพลาดในการทำรายการ') : 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์เพื่อเริ่มทำรายการได้'; }
    T.busy = false; render();
  }
  async function submitSlip() {
    if (!T.slip) { T.error = 'กรุณาอัปโหลดรูปภาพสลิปการโอนเงิน'; render(); return; }
    T.error = ''; T.busy = true; render();
    try {
      await api('customer/topup/submit-slip', { topup_id: T.id, slip_base64: T.slip });
      T.step = 3;
      load(true);
    } catch (e) { T.error = e.status ? K.errText(e, 'การตรวจสอบสลิปล้มเหลว') : 'เกิดข้อผิดพลาดในการตรวจสอบความถูกต้องของสลิป'; }
    T.busy = false; render();
  }
  async function cancelBooking(id, no) {
    const reason = window.prompt(`กรุณาระบุเหตุผลการขอยกเลิกนัดหมาย (${no}):`, 'ติดธุระ / ต้องการยกเลิกหรือเลื่อนนัดหมาย');
    if (reason === null) return;
    if (!reason.trim()) { alert('กรุณาระบุเหตุผลการยกเลิก'); return; }
    try {
      const res = await api(`bookings/${id}/cancel`, { cancel_reason: reason.trim() }, 'PUT');
      alert((res && res.message) || 'ยกเลิกการจองเรียบร้อยแล้ว');
      load(true);
    } catch (e) { alert(K.errText(e, 'เกิดข้อผิดพลาดในการยกเลิก')); }
  }

  // ------------------------------------------------------------------ profile
  const P = { name: '', email: '', pw: '', pw2: '', busy: false, ok: '', error: '' };
  function viewProfile() {
    if (S.loading) return loadingView('กำลังโหลดรายละเอียดบัตรสมาชิกและประวัติการทำรายการ...');
    if (S.error) return errorView();
    const { profile = {}, wallet = {} } = S.data || {};
    const level = wallet.membership_level || 'General';
    const tier = ['platinum', 'gold', 'silver', 'partner', 'corporate'].includes(level.toLowerCase()) ? ' is-' + level.toLowerCase() : '';
    const dis = P.busy ? 'disabled' : '';
    return `<div class="tl-md">
      <div class="tl-md-col"><div class="tl-mp-left">
        <div class="tl-mp-card${tier}"><div class="tl-mp-card__gloss"></div><div class="tl-mp-card__orb"></div>
          <div class="tl-mp-card__top"><span>TRUST LAB LUXURY</span><div class="tl-mp-chip"><div><div></div><div></div><div></div><div></div><div></div><div></div></div></div></div>
          <div class="tl-mp-card__bal"><span>ยอดเครดิตสะสม</span><div>฿${thb(wallet.credit_balance)}</div></div>
          <div class="tl-mp-card__bot"><div><div>ชื่อผู้ถือบัตร</div><div>${esc(P.name || profile.full_name)}</div></div><div><div>ระดับคลาส</div><div>${esc(level)} MEMBER</div></div></div>
        </div>
        <p class="tl-mp-note">แสดงบัตรสมาชิกจำลองทุกครั้งเมื่อเข้าใช้บริการจองคิวออนไลน์หรือหน้าสาขา</p>
      </div></div>
      <div class="tl-md-col is-wide"><div class="tl-mp-form-card"><h2>ข้อมูลบัญชีและข้อมูลส่วนบุคคล</h2>
        ${P.error ? `<div class="tl-mb-alert">${esc(P.error)}</div>` : ''}${P.ok ? `<div class="tl-mb-alert is-ok">${esc(P.ok)}</div>` : ''}
        <form class="tl-mp-form" data-profile>
          <div class="tl-mp-grid">
            <div><label class="tl-mb-lbl">ชื่อผู้ใช้งาน (ไม่สามารถเปลี่ยนได้)</label><input type="text" class="tl-mb-in is-locked" value="${esc(profile.username || '')}" disabled></div>
            <div><label class="tl-mb-lbl">เบอร์โทรศัพท์ (ไม่สามารถเปลี่ยนได้)</label><input type="text" class="tl-mb-in is-locked" value="${esc(profile.phone || '')}" disabled></div>
          </div>
          <div class="tl-mp-grid">
            <div><label class="tl-mb-lbl">ชื่อ-นามสกุลจริง</label><input type="text" class="tl-mb-in" data-k="name" value="${esc(P.name)}" placeholder="กรอกชื่อและนามสกุลจริงของคุณ" ${dis} required></div>
            <div><label class="tl-mb-lbl">ที่อยู่อีเมล</label><input type="email" class="tl-mb-in" data-k="email" value="${esc(P.email)}" placeholder="name@example.com" ${dis}></div>
          </div>
          <hr>
          <div><h3>เปลี่ยนรหัสผ่านความปลอดภัย (กรอกเฉพาะเมื่อต้องการเปลี่ยน)</h3><div class="tl-mp-grid">
            <div><label class="tl-mb-lbl">รหัสผ่านใหม่</label><input type="password" class="tl-mb-in" data-k="pw" value="${esc(P.pw)}" placeholder="กรอกรหัสผ่านใหม่" ${dis} minlength="6" autocomplete="new-password"></div>
            <div><label class="tl-mb-lbl">ยืนยันรหัสผ่านใหม่</label><input type="password" class="tl-mb-in" data-k="pw2" value="${esc(P.pw2)}" placeholder="กรอกยืนยันรหัสผ่านใหม่" ${dis} minlength="6" autocomplete="new-password"></div>
          </div></div>
          <div class="tl-mp-foot"><div>ระบบสมาชิกความปลอดภัย · TrustLab Version 1.0</div>
            <div><button type="button" class="tl-mp-out" data-act="logout">ออกจากระบบ</button><button type="submit" class="tl-mp-save" ${dis}>${P.busy ? 'กำลังบันทึก...' : 'บันทึกข้อมูล'}</button></div></div>
        </form></div></div>
    </div>`;
  }
  async function saveProfile() {
    P.error = ''; P.ok = '';
    if (!P.name) { P.error = 'กรุณากรอกชื่อ-นามสกุลจริง'; render(); return; }
    if (P.pw && P.pw !== P.pw2) { P.error = 'รหัสผ่านและการยืนยันรหัสผ่านไม่ตรงกัน'; render(); return; }
    P.busy = true; render();
    try {
      await api('customer/profile', { full_name: P.name, email: P.email, ...(P.pw ? { password: P.pw } : {}) }, 'PUT');
      P.ok = 'บันทึกข้อมูลโปรไฟล์ส่วนตัวเรียบร้อยแล้ว'; P.pw = ''; P.pw2 = '';
    } catch (e) { P.error = e.status ? K.errText(e, 'เกิดข้อผิดพลาดในการบันทึกข้อมูล') : 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้ในขณะนี้'; }
    P.busy = false; render();
  }

  // ------------------------------------------------------------------ render + events
  let slipInput = null;
  const draw = K.mount(D.page === 'profile' ? viewProfile : viewDashboard, '.tl-md-list, .tl-md-modal__body');
  function render() {
    draw();
    const slot = root.querySelector('[data-slip-slot]');
    if (slot) {
      if (!slipInput) { slipInput = document.createElement('input'); slipInput.type = 'file'; slipInput.accept = 'image/*'; }
      slot.replaceWith(slipInput);
    }
  }

  root.addEventListener('input', (e) => {
    const k = e.target.dataset.k;
    if (!k) return;
    if (D.page === 'profile') P[k] = e.target.value; else T[k] = e.target.value;
    render();
  });
  root.addEventListener('change', (e) => {
    if (e.target !== slipInput) return;
    const file = e.target.files && e.target.files[0];
    if (!file) return;
    const r = new FileReader();
    r.onloadend = () => { T.slip = String(r.result); render(); };
    r.readAsDataURL(file);
  });
  root.addEventListener('submit', (e) => {
    e.preventDefault();
    if (e.target.hasAttribute('data-verify')) {
      const id = e.target.id.value.trim();
      if (id) window.location.href = `${D.verifyUrl}?id=${encodeURIComponent(id)}`;
    } else if (e.target.hasAttribute('data-profile')) saveProfile();
  });
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    switch (b.dataset.act) {
      case 'retry': S.loading = true; render(); load(); break;
      case 't-open': Object.assign(T, { open: true, step: 1, amount: '', error: '', slip: '', id: null }); slipInput = null; render(); break;
      case 't-close': T.open = false; render(); break;
      case 'preset': T.amount = b.dataset.v; render(); break;
      case 't-next': initiateTopup(); break;
      case 't-slip': submitSlip(); break;
      case 'cancel': cancelBooking(b.dataset.id, b.dataset.no); break;
      case 'logout': document.getElementById('tl-mb-logout').submit(); break;
      default: break;
    }
  });
  render();
  load();
})();
