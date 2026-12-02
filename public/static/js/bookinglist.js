/* Booking List (old app/authenzs/administator/booking/page.tsx): bookings, filters, check-in and cancel. */
(function () {
  'use strict';

  const root = document.getElementById('tl-bl');
  if (!root) return;
  const K = TLKit(root);
  const { esc, api } = K;
  const ADMIN = root.dataset.adminBase;
  const BADGE = {
    corporate: ['Corporate', 1], partner: ['Partner', 2], gold: ['Gold', 3], platinum: ['Platinum', 4], silver: ['Silver', 5], general: ['General', 6],
  };
  const SERVICE = { cert_15d: 'Cert 15 วัน', cert_90d: 'Cert 90 วัน', photo_review: 'Photo Review', auth_certificate: 'Auth + Cert', certificate_only: 'Cert Only', authentication: 'Auth Only' };
  const S = { rows: [], loading: true, error: '', member: 'all', status: 'all', prio: false, modal: null, reason: '', cancelling: false };
  const rf = K.recordFilters('booking_date');
  const pg = K.paginator(10);
  const toast = (m, t) => (window.TL && TL.adminToast ? TL.adminToast(m, t) : alert(m));

  async function load() {
    try {
      S.loading = true; render();
      S.rows = (await api('bookings')) || [];
    } catch (e) { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลรายการจองได้'); }
    S.loading = false; render();
  }

  async function confirmCancel() {
    if (!S.reason.trim()) { toast('กรุณาระบุเหตุผลการยกเลิก', 'warning'); return; }
    S.cancelling = true; render();
    try {
      const res = await api(`bookings/${S.modal.id}/cancel`, { cancel_reason: S.reason, direct_cancel: true }, 'PUT');
      S.modal = null;
      S.cancelling = false; render();
      toast((res && res.message) || 'ยกเลิกรายการเรียบร้อยแล้ว', 'success');
      load();
      return;
    } catch (e) { toast('เกิดข้อผิดพลาด: ' + K.errText(e, 'ยกเลิกไม่สำเร็จ'), 'error'); }
    S.cancelling = false; render();
  }

  function view() {
    let list = S.rows.filter((b) => rf.matches(b) && (S.member === 'all' || (b.member_badge || 'general') === S.member) && (S.status === 'all' || b.status === S.status));
    if (S.prio) {
      const pr = (b) => (BADGE[b.member_badge || 'general'] || [0, 6])[1];
      list = list.map((b, i) => [b, i]).sort((a, b) => pr(a[0]) - pr(b[0]) || a[1] - b[1]).map((x) => x[0]);
    }
    const corp = S.rows.filter((b) => b.member_badge === 'corporate').length;
    const partner = S.rows.filter((b) => b.member_badge === 'partner').length;
    const meta = pg.slice(list);
    let body;
    if (S.loading) body = '<div class="tl-ap-box"><span class="tl-ap-spin"></span><p>กำลังดึงข้อมูล...</p></div>';
    else if (S.error) body = `<div class="tl-ap-err">⚠ เกิดข้อผิดพลาด: ${esc(S.error)}</div>`;
    else if (!list.length) body = '<div class="tl-ap-box"><p>ไม่พบรายการจองที่ตรงกับเงื่อนไข</p></div>';
    else {
      body = `<div class="tl-ap-table"><div class="tl-ap-table__x"><table>
        <thead class="is-noselect"><tr><th>Booking ID</th><th>ลูกค้า / ระดับ</th><th>สินค้า</th><th>บริการ</th><th>นัดหมาย</th><th>สถานะ</th><th class="is-r">การกระทำ</th></tr></thead>
        <tbody>${meta.items.map((b) => {
          const badge = b.member_badge || 'general';
          const cfg = BADGE[badge] ? badge : 'general';
          const prio = badge === 'corporate' || badge === 'partner';
          const svc = b.service_type || '';
          const st = ['confirmed', 'completed', 'cancelled'].includes(b.status) ? b.status : 'other';
          const act = b.status === 'pending'
            ? `<button type="button" class="btn btn-dark btn-sm" data-act="in" data-id="${esc(b.id || b.booking_id)}">รับเครื่อง ➔</button><button type="button" class="btn btn-outline-danger btn-sm" data-act="cancel" data-i="${S.rows.indexOf(b)}">ยกเลิก</button>`
            : b.status === 'cancelled' ? '<span class="tl-bl-tag is-x">ยกเลิกแล้ว</span>' : '<span class="tl-bl-tag">รับเรื่องแล้ว ✓</span>';
          return `<tr class="${prio ? 'is-prio' : ''}">
            <td><div class="tl-bl-id">${prio ? '<i></i>' : ''}<span>${esc(b.booking_id)}</span></div></td>
            <td><div class="tl-bl-name">${esc(b.customer_name)}</div><div class="tl-bl-sub">${esc(b.customer_phone)}</div><span class="tl-bl-badge is-${cfg}">${BADGE[cfg][0]}</span></td>
            <td><span class="tl-ap-strong">${esc(b.brand_name || b.brand)}</span>${b.model ? `<span class="tl-bl-model"> — ${esc(b.model)}</span>` : ''}${b.category ? `<div class="tl-bl-sub">${esc(b.category)}</div>` : ''}</td>
            <td><span class="tl-bl-pill${SERVICE[svc] ? ' is-' + svc : ''}">${esc(SERVICE[svc] || svc || 'N/A')}</span></td>
            <td class="tl-bl-when"><span>${esc(b.booking_date)}</span><span>${b.time_slot ? esc(b.time_slot.slice(0, 5) + ' น.') : ''}</span></td>
            <td><span class="tl-bl-pill st-${st}">${esc(b.status)}</span>
              ${b.delivery_method === 'shipping' && b.status === 'completed' ? '<span class="tl-bl-ship">📦 รอส่งพัสดุคืน</span>' : ''}
              ${b.cancel_reason ? `<div class="tl-bl-why" title="${esc(b.cancel_reason)}">ยกเลิก: ${esc(b.cancel_reason)}</div>` : ''}</td>
            <td class="is-r"><div class="tl-bl-acts">${act}</div></td>
          </tr>`;
        }).join('')}</tbody></table></div>${pg.view(meta, { unit: 'รายการ' })}</div>`;
    }
    const sel = (k, opts) => `<select class="form-select form-select-sm d-inline-block w-auto" data-k="${k}">${opts.map(([v, l]) => `<option value="${v}"${S[k] === v ? ' selected' : ''}>${l}</option>`).join('')}</select>`;
    return `<div class="tl-ap tl-bl">
      <div class="tl-bl-head"><div><h1 class="tl-ap-h1">Booking List</h1><p class="tl-ap-sub">รายการจองคิวออนไลน์ส่งมาจากหน้าบ้าน</p></div>
        <div class="tl-bl-head__r">${corp > 0 ? `<span class="tl-bl-chip is-corp">${corp} Corporate</span>` : ''}${partner > 0 ? `<span class="tl-bl-chip is-partner">${partner} Partner</span>` : ''}
          <button type="button" class="btn btn-outline-dark btn-sm" data-act="refresh" ${S.loading ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : '↻'}<span>รีเฟรช</span></button></div></div>
      ${rf.view('วันที่จอง', list.length, S.rows.length)}
      <div class="tl-bl-filters"><span>กรอง:</span>
        ${sel('member', [['all', 'ทุกระดับสมาชิก'], ['corporate', 'Corporate'], ['partner', 'Partner'], ['gold', 'Gold'], ['platinum', 'Platinum'], ['silver', 'Silver'], ['general', 'General']])}
        ${sel('status', [['all', 'ทุกสถานะ'], ['pending', 'Pending'], ['confirmed', 'Confirmed'], ['completed', 'Completed'], ['cancelled', 'Cancelled']])}
        <button type="button" class="btn btn-sm ${S.prio ? 'btn-dark' : 'btn-outline-dark'}" data-act="prio">⬆ ${S.prio ? 'Priority ON' : 'Priority Sort'}</button>
        <span class="tl-bl-count">${list.length} รายการ</span></div>
      ${body}
      ${S.modal ? `<div class="tl-bl-modal"><div class="tl-bl-modal__box">
        <div><h3>ยืนยันการยกเลิก Booking</h3><p>Booking ID: <span>${esc(S.modal.num)}</span></p></div>
        <div class="tl-bl-modal__f"><label>เหตุผลการยกเลิก *</label><textarea rows="4" data-k="reason" placeholder="เช่น ลูกค้าขอยกเลิก / ตรวจสอบไม่ได้ / สินค้าไม่เข้าเงื่อนไข...">${esc(S.reason)}</textarea></div>
        <div class="tl-bl-warn"><p>⚠ สถานะจะอัปเดตเป็น Cancelled และบันทึกเหตุผลในระบบ</p></div>
        <div class="tl-bl-modal__act"><button type="button" class="btn btn-danger flex-fill" data-act="go" ${S.cancelling || !S.reason.trim() ? 'disabled' : ''}>${S.cancelling ? '<span class="spinner-border spinner-border-sm"></span> กำลังยกเลิก...' : 'ส่งคำขอยกเลิกให้ Admin'}</button>
          <button type="button" class="btn btn-outline-secondary" data-act="close">ปิด</button></div>
      </div></div>` : ''}
    </div>`;
  }

  const render = K.mount(view, '.tl-ap-table__x');
  root.addEventListener('input', (e) => {
    const k = e.target.dataset.k;
    if (!k || e.target.tagName === 'SELECT') return;
    if (k.startsWith('rf.')) { rf[k.slice(3)] = e.target.value; pg.reset(); } else S[k] = e.target.value;
    render();
  });
  root.addEventListener('change', (e) => {
    if (pg.onChange(e.target)) { render(); return; }
    const k = e.target.dataset.k;
    if (!k) return;
    if (k.startsWith('rf.')) rf[k.slice(3)] = e.target.value; else S[k] = e.target.value;
    pg.reset();
    render();
  });
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    if (pg.onClick(b)) { render(); return; }
    switch (b.dataset.act) {
      case 'refresh': load(); break;
      case 'rf-clear': rf.clear(); pg.reset(); render(); break;
      case 'prio': S.prio = !S.prio; pg.reset(); render(); break;
      case 'in': window.location.href = `${ADMIN}/walk-in?bookingId=${encodeURIComponent(b.dataset.id)}`; break;
      case 'cancel': { const row = S.rows[Number(b.dataset.i)]; S.modal = { id: row.id, num: row.booking_id }; S.reason = ''; render(); break; }
      case 'close': S.modal = null; render(); break;
      case 'go': confirmCancel(); break;
      default: break;
    }
  });
  render();
  load();
})();
