/*
 * Operations & Delivery (old app/authenzs/administator/operations/page.tsx): return shipping and
 * cancellation / refund requests.
 * Difference from the old page: each job is matched to its booking from the same /api/operations
 * answer. The old page read job.booking.* although the API sends only the booking id there, so the
 * customer, item and address stayed empty and the shipping buttons never appeared.
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-op');
  if (!root) return;
  const K = TLKit(root);
  const { esc, icon, api } = K;
  const toast = (m, t) => TL.adminToast(m, t);
  const statusLabels = {
    pending_return: 'รอส่งคืน', ready_to_ship: 'พร้อมจัดส่ง', shipped: 'จัดส่งแล้ว', delivered: 'ลูกค้ารับสินค้าแล้ว', not_applicable: 'รับคืนที่สาขา',
  };
  const S = { tab: 'shipping', busy: false, loading: true, jobs: [], cancellations: [], search: '', filter: 'all', tracking: {}, sel: null, reason: '', refund: '' };
  const pgShip = K.paginator(10, 'pgs');
  const pgCan = K.paginator(10, 'pgc');

  async function load() {
    S.loading = true; render();
    try {
      const res = await api('operations');
      if (res) {
        const bookings = {};
        (res.bookings || []).forEach((b) => { bookings[b.id] = b; });
        S.jobs = (res.jobs || []).map((j) => ({ ...j, booking: bookings[j.booking] || null }));
        S.cancellations = res.cancellations || [];
        S.tracking = {};
        S.jobs.forEach((j) => { S.tracking[j.id] = j.tracking_number || ''; });
      }
    } catch (e) { toast(K.errText(e, 'ไม่สามารถดึงข้อมูลการส่งคืนได้'), 'error'); }
    S.loading = false; render();
  }

  async function updateShipping(jobId, next) {
    S.busy = true; render();
    try {
      await api(`jobs/${jobId}/shipping`, { shipping_status: next, tracking_number: S.tracking[jobId] || '' });
      toast('อัปเดตสถานะการจัดส่งเรียบร้อยแล้ว', 'success');
      await load();
    } catch (e) { toast(K.errText(e, 'อัปเดตไม่สำเร็จ'), 'error'); }
    S.busy = false; render();
  }

  async function printLabel(jobId, jobCode) {
    try {
      const res = await fetch(TL.url(`/api/jobs/${jobId}/label`), { credentials: 'same-origin' });
      if (!res.ok) throw new Error('ไม่สามารถดาวน์โหลดเอกสาร กรุณาตรวจสอบสิทธิ์และสถานะงาน');
      const url = URL.createObjectURL(await res.blob());
      const a = document.createElement('a'); a.href = url; a.download = `shipping-label-${jobCode}.pdf`; a.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      toast('ดาวน์โหลดใบปะหน้าพัสดุเรียบร้อย', 'success');
    } catch (e) { toast(e.message || 'พิมพ์ใบปะหน้าไม่สำเร็จ', 'error'); }
  }

  async function review(action) {
    const c = S.sel;
    if (!c) return;
    S.busy = true; render();
    try {
      if (action === 'approve') {
        await api(`cancellations/${c.id}/review`, { action: 'approve', refund_amount: S.refund || c.refund_amount });
        toast('อนุมัติการยกเลิกเรียบร้อยแล้ว', 'success');
      } else {
        if (!S.reason.trim()) { toast('กรุณาระบุเหตุผลในการปฏิเสธ', 'warning'); S.busy = false; render(); return; }
        await api(`cancellations/${c.id}/review`, { action: 'reject', reason: S.reason });
        toast('ปฏิเสธคำขอยกเลิกเรียบร้อยแล้ว', 'info');
      }
      S.sel = null; S.reason = '';
      await load();
    } catch (e) { toast(K.errText(e, 'ทำรายการไม่สำเร็จ'), 'error'); }
    S.busy = false; render();
  }

  const thaiWhen = (s) => {
    if (!s) return '-';
    const d = new Date(s);
    if (isNaN(d.getTime())) return s;
    const m = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    const p = (n) => String(n).padStart(2, '0');
    return `${p(d.getDate())} ${m[d.getMonth()]} ${d.getFullYear() + 543} เวลา ${p(d.getHours())}:${p(d.getMinutes())} น.`;
  };

  function viewJob(job) {
    const b = job.booking || {};
    const ship = b.delivery_method === 'shipping';
    const dis = S.busy ? 'disabled' : '';
    const printBtn = (sm) => `<button type="button" class="btn btn-outline-dark btn-sm" data-act="label" data-id="${job.id}" data-code="${esc(job.job_id)}">${icon('printer', 14)}<span>พิมพ์ใบปะหน้า PDF</span></button>`;
    const bottom = job.shipping_status === 'delivered'
      ? `<div class="tl-op-done"><div class="tl-op-done__txt">
          <div class="tl-op-done__row">${icon('check-circle-2', 16)}<span>ลูกค้ารับสินค้าคืนเรียบร้อยแล้ว ${ship && job.tracking_number ? esc(`(เลขพัสดุ: ${job.tracking_number})`) : '(ลูกค้ารับที่สาขา)'}</span></div>
          ${job.delivered_at || job.updated_at ? `<div class="tl-op-done__when"><span>วันที่รับมอบ: ${esc(thaiWhen(job.delivered_at || job.updated_at))}</span>${job.delivered_by ? `<span>ผู้บันทึกส่งมอบ: ${esc(job.delivered_by)}</span>` : ''}</div>` : ''}
        </div>${ship ? printBtn(true) : ''}</div>`
      : `<div class="tl-op-actions">
          ${ship ? `<div class="tl-op-track"><input type="text" placeholder="กรอกเลขพัสดุ (Tracking Number)..." data-k="track.${job.id}" value="${esc(S.tracking[job.id] || '')}"><button type="button" class="btn btn-dark btn-sm" ${dis} data-act="ship" data-id="${job.id}" data-v="${esc(job.shipping_status)}">บันทึกเลขพัสดุ</button></div>`
            : '<div class="tl-op-pickup">รายการนี้เป็นการรับคืนที่สาขา ไม่จำเป็นต้องระบุเลขพัสดุ</div>'}
          <div class="tl-op-btns">
            ${ship ? printBtn(false) : ''}
            ${job.shipping_status === 'pending_return' && ship ? `<button type="button" class="btn btn-outline-primary btn-sm" ${dis} data-act="ship" data-id="${job.id}" data-v="ready_to_ship">เตรียมจัดส่ง</button>` : ''}
            ${['pending_return', 'ready_to_ship'].includes(job.shipping_status) && ship ? `<button type="button" class="btn btn-dark btn-sm" ${dis} data-act="ship" data-id="${job.id}" data-v="shipped">บันทึกส่งพัสดุแล้ว</button>` : ''}
            <button type="button" class="btn btn-success btn-sm" ${dis} data-act="ship" data-id="${job.id}" data-v="delivered">ลูกค้ารับสินค้าแล้ว</button>
          </div>
        </div>`;
    return `<div class="tl-op-card">
      <div class="tl-op-card__head">
        <div><div class="tl-op-card__id"><span>${esc(job.job_id)}</span><span>(คิว: ${esc(job.queue_no || '—')})</span><span class="tl-op-st is-${esc(job.shipping_status)}">${esc(statusLabels[job.shipping_status] || job.shipping_status)}</span></div>
          <p class="tl-op-card__item">${esc(b.brand)} ${esc(b.model)} · <span>${esc(b.category)}</span> (Serial: ${esc(job.serial_number || '—')})</p></div>
        <div class="tl-op-card__who"><span>${esc(b.customer_name)}</span><span>${esc(b.customer_phone)}</span></div>
      </div>
      <div class="tl-op-addr">
        <div><span class="tl-op-addr__lbl">รูปแบบการคืนสินค้า</span>${ship ? `<span class="tl-op-addr__how is-ship">${icon('truck', 14)} จัดส่งพัสดุ (Shipping Return)</span>` : `<span class="tl-op-addr__how">${icon('check-circle-2', 14)} ลูกค้ารับคืนที่สาขา (Self Pickup)</span>`}</div>
        ${ship ? `<div><span class="tl-op-addr__lbl">ที่อยู่จัดส่งคืน</span><p>${esc(b.return_address_name || b.customer_name)} (${esc(b.return_phone || b.customer_phone)})<br>${esc(b.return_address_detail)} ${esc(b.return_subdistrict)} ${esc(b.return_district)} ${esc(b.return_province)} ${esc(b.return_postal_code)}</p></div>` : ''}
      </div>
      ${bottom}
    </div>`;
  }

  function view() {
    const q = S.search.toLowerCase().trim();
    const list = S.jobs.filter((j) => {
      const b = j.booking || {};
      const okStatus = S.filter === 'all' || j.shipping_status === S.filter;
      const okQuery = !q || (j.job_id || '').toLowerCase().includes(q) || (b.customer_name || '').toLowerCase().includes(q) || (b.customer_phone || '').includes(q)
        || (b.brand || '').toLowerCase().includes(q) || (b.model || '').toLowerCase().includes(q) || (j.tracking_number || '').toLowerCase().includes(q);
      return okStatus && okQuery;
    });
    const n = (f) => S.jobs.filter(f).length;
    const pendingCancel = S.cancellations.filter((c) => c.status === 'pending').length;
    const stat = (cls, ic, label, value) => `<div class="tl-op-stat ${cls}"><span>${icon(ic, 14)} ${label}</span><span>${value}</span></div>`;
    let pane;
    if (S.tab === 'shipping') {
      const filters = [['all', 'ทั้งหมด'], ['pending_return', 'รอส่งคืน'], ['ready_to_ship', 'พร้อมส่ง'], ['shipped', 'ส่งแล้ว'], ['delivered', 'ลูกค้ารับแล้ว'], ['not_applicable', 'รับที่สาขา']];
      const meta = pgShip.slice(list);
      pane = `<div class="tl-op-pane">
        <div class="tl-op-bar"><div class="tl-op-search">${icon('search', 16)}<input type="text" data-k="search" value="${esc(S.search)}" placeholder="ค้นหาตาม Job ID, ชื่อลูกค้า, เบอร์โทร, แบรนด์ หรือ เลขพัสดุ..."></div>
          <div class="tl-op-filters">${filters.map(([id, l]) => `<button type="button" class="btn btn-sm ${S.filter === id ? 'btn-dark' : 'btn-outline-secondary'}" data-act="filter" data-v="${id}">${l}</button>`).join('')}</div></div>
        ${S.loading ? '<div class="tl-op-msg">กำลังดึงข้อมูลรายการจัดส่ง...</div>' : !list.length ? '<div class="tl-op-msg is-empty">ไม่พบรายการจัดส่งตามเงื่อนไขที่เลือก</div>' : `<div class="tl-op-list">${meta.items.map(viewJob).join('')}</div>${pgShip.view(meta, { unit: 'รายการ' })}`}
      </div>`;
    } else {
      const metaC = pgCan.slice(S.cancellations);
      pane = `<div class="tl-op-pane">${S.loading ? '<div class="tl-op-msg">กำลังดึงข้อมูลคำขอยกเลิก...</div>' : !S.cancellations.length ? '<div class="tl-op-msg is-empty">ยังไม่มีคำขอยกเลิกรายการในขณะนี้</div>'
        : `<div class="tl-op-list">${metaC.items.map((c) => `<div class="tl-op-cc">
          <div class="tl-op-cc__head"><div><span>คำขอยกเลิก #${esc(c.id)} (Booking #${esc(c.booking_id)})</span><span>ยื่นเมื่อ: ${esc(new Date(c.created_at).toLocaleString('th-TH'))}</span></div>
            <span class="tl-op-cst is-${esc(c.status)}">${c.status === 'pending' ? 'รอพิจารณา' : c.status === 'approved' ? 'อนุมัติแล้ว' : 'ปฏิเสธ'}</span></div>
          <div class="tl-op-cc__body"><span>เหตุผลการขอยกเลิก:</span><p>${esc(c.reason || 'ไม่ได้ระบุเหตุผล')}</p>
            <div class="tl-op-cc__amt"><span>ยอดคืนเงินประเมิน:</span><span>${esc(c.refund_amount)} บาท</span></div></div>
          ${c.status === 'pending' ? `<div class="tl-op-cc__act"><button type="button" class="btn btn-success btn-sm" data-act="consider" data-i="${S.cancellations.indexOf(c)}">พิจารณาอนุมัติ / ปฏิเสธ</button></div>` : ''}
        </div>`).join('')}</div>${pgCan.view(metaC, { unit: 'คำขอ' })}`}</div>`;
    }
    const modal = S.sel ? `<div class="tl-op-modal"><div class="tl-op-modal__box">
        <h3>พิจารณาคำขอยกเลิก #${esc(S.sel.id)}</h3><p>เหตุผล: ${esc(S.sel.reason)}</p>
        <div class="tl-op-modal__fields">
          <label>ยอดเงินที่จะคืนลูกค้า (บาท)<input type="number" data-k="refund" value="${esc(S.refund)}"></label>
          <label>เหตุผล (กรณีปฏิเสธ)<textarea data-k="reason" placeholder="ระบุเหตุผลหากปฏิเสธคำขอยกเลิก...">${esc(S.reason)}</textarea></label>
        </div>
        <div class="tl-op-modal__act">
          <button type="button" class="btn btn-outline-secondary btn-sm" ${S.busy ? 'disabled' : ''} data-act="close">ยกเลิก</button>
          <button type="button" class="btn btn-danger btn-sm" ${S.busy ? 'disabled' : ''} data-act="reject">ปฏิเสธคำขอ</button>
          <button type="button" class="btn btn-success btn-sm" ${S.busy ? 'disabled' : ''} data-act="approve">อนุมัติยกเลิก+คืนเงิน</button>
        </div></div></div>` : '';
    return `<div class="tl-op">
      <header class="tl-op-head"><div><h1>${icon('truck', 28)}Operations &amp; Delivery</h1><p>ศูนย์บริหารจัดการการจัดส่งสินค้าคืนลูกค้า การพิมพ์ใบปะหน้าพัสดุ และคำขอยกเลิกรายการ</p></div>
        <button type="button" class="btn btn-outline-dark btn-sm" data-act="refresh" ${S.loading || S.busy ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 14)}<span>รีเฟรชข้อมูล</span></button></header>
      <div class="tl-op-stats">
        ${stat('is-amber', 'clock', 'รอส่งคืน / รับที่สาขา', `${n((j) => j.shipping_status === 'pending_return' || j.shipping_status === 'not_applicable')} รายการ`)}
        ${stat('is-blue', 'package-check', 'พร้อมแพ็คส่ง', `${n((j) => j.shipping_status === 'ready_to_ship')} รายการ`)}
        ${stat('is-purple', 'send', 'จัดส่งแล้ว', `${n((j) => j.shipping_status === 'shipped')} รายการ`)}
        ${stat('is-green', 'check-circle-2', 'ลูกค้ารับแล้ว', `${n((j) => j.shipping_status === 'delivered')} รายการ`)}
        ${stat('is-red', 'alert-octagon', 'คำขอยกเลิก', `${pendingCancel} คำขอ`)}
      </div>
      <div class="tl-op-tabs">
        <button type="button" class="tl-op-tab${S.tab === 'shipping' ? ' is-on' : ''}" data-act="tab" data-v="shipping">${icon('truck', 16)}จัดส่งคืนสินค้า (${S.jobs.length})</button>
        <button type="button" class="tl-op-tab${S.tab === 'cancellations' ? ' is-on' : ''}" data-act="tab" data-v="cancellations">${icon('shield-alert', 16)}คำขอยกเลิกและคืนเงิน (${S.cancellations.length})${pendingCancel > 0 ? `<b>${pendingCancel}</b>` : ''}</button>
      </div>
      ${pane}
      ${modal}
    </div>`;
  }

  const render = K.mount(view);
  root.addEventListener('input', (e) => {
    const k = e.target.dataset.k;
    if (!k) return;
    if (k.startsWith('track.')) S.tracking[k.slice(6)] = e.target.value;
    else { S[k] = e.target.value; if (k === 'search') pgShip.reset(); }
    render();
  });
  root.addEventListener('change', (e) => {
    if (pgShip.onChange(e.target) || pgCan.onChange(e.target)) render();
  });
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    if (pgShip.onClick(b) || pgCan.onClick(b)) { render(); return; }
    switch (b.dataset.act) {
      case 'refresh': load(); break;
      case 'tab': S.tab = b.dataset.v; render(); break;
      case 'filter': S.filter = b.dataset.v; pgShip.reset(); render(); break;
      case 'ship': updateShipping(Number(b.dataset.id), b.dataset.v); break;
      case 'label': printLabel(b.dataset.id, b.dataset.code); break;
      case 'consider': S.sel = S.cancellations[Number(b.dataset.i)]; S.refund = String(S.sel.refund_amount); render(); break;
      case 'close': S.sel = null; render(); break;
      case 'reject': review('reject'); break;
      case 'approve': review('approve'); break;
      default: break;
    }
  });
  render();
  load();
})();
