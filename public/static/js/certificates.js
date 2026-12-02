/*
 * Certificates (old app/authenzs/administator/auth/certificates/page.tsx): list of finished jobs,
 * certificate detail with photo choice, number edit, print / PDF / send / expire / revoke.
 * Differences from the old page: the preview QR comes from our own /api/public/qrcode (the old
 * page loaded api.qrserver.com), print uses the same-origin PDF URL (blob: frames are blocked by
 * our CSP), and the send log list keeps its format after sending (it used to lose type and time).
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-ct');
  if (!root) return;
  const K = TLKit(root);
  const { esc, icon, api } = K;
  const toast = (m, t) => TL.adminToast(m, t);
  const LOGO = root.dataset.logo;
  const PDF = (id) => TL.url('/api/certificates/' + encodeURIComponent(id) + '/pdf');
  const serviceNames = { cert_15d: 'ตรวจสินค้า + ใบรับรอง 15 วัน + แท็ก', cert_90d: 'ตรวจสินค้า + ใบรับรอง 90 วัน + แท็ก', photo_review: 'Photo Review — ตรวจผ่านรูปภาพ' };
  const thb = (n) => Number(n).toLocaleString('th-TH', { minimumFractionDigits: 2 });

  const S = {
    jobs: [], loading: true, error: '', sel: null,
    sendOpen: false, sendMethod: 'Email', recipient: '',
    revokeOpen: false, revokeReason: 'Revoked by administrator',
    logs: [], certPhotos: [], allPhotos: [], picked: [], savingPhotos: false,
    editing: false, newCode: '', savingCode: false,
  };
  let loadedFor = null;
  const pg = K.paginator(10);

  const formatLog = (l) => ({ type: String(l.method || 'email').toUpperCase() === 'LINE' ? 'LINE' : 'Email', recipient: l.recipient, time: K.thaiDateTime(l.sent_at), status: l.status });

  // ------------------------------------------------------------------ data
  async function fetchCerts() {
    try {
      S.loading = true; render();
      const all = (await api('jobs')) || [];
      const rows = all.filter((j) => j.status === 'completed' && !!j.result).map((j) => ({
        ...j,
        cert_id: j.certificate_id || null,
        booking_id: j.booking_id || '',
        queue_no: j.queue_no || '',
        issue_date: (j.updated_at || j.created_at) ? K.thaiDateTime(j.updated_at || j.created_at) : '-',
        material: j.material || '', color: j.color || '', accessories: j.accessories || '',
        expert_name: j.expert_name || 'สถาบันตรวจวิเคราะห์ TRUST LAB (Senior Specialist)',
        location: j.branch_name || 'สาขาหลัก (Headquarters - Bangkok)',
        status: j.cert_status === 'revoked' ? 'revoked' : (j.cert_status === 'expired' ? 'expired' : 'issued'),
        customer_name: j.customer_name || '', customer_phone: j.customer_phone || '', customer_email: j.customer_email || '', customer_line: j.customer_line || '',
      }));
      S.jobs = rows;
      if (S.sel) {
        const fresh = rows.find((c) => c.job_id === S.sel.job_id);
        if (fresh) S.sel = fresh;
      } else if (rows.length > 0) {
        S.sel = rows[0];
      }
    } catch (e) {
      toast(`ไม่สามารถโหลดรายการใบรับรอง: ${K.errText(e)}`, 'error');
    } finally {
      S.loading = false; render();
      loadCertData();
    }
  }

  function applyDetail(d) {
    S.certPhotos = (d.photos || []).filter(Boolean);
    S.allPhotos = d.all_photos || [];
  }

  /** useEffect on selectedCert.cert_id */
  async function loadCertData(force = false) {
    const id = S.sel ? S.sel.cert_id : null;
    if (!force && id === loadedFor) return;
    loadedFor = id;
    if (!id) { S.logs = []; S.certPhotos = []; S.allPhotos = []; S.picked = []; render(); return; }
    try {
      const logs = (await api(`certificates/${id}/send-logs`)) || [];
      S.logs = logs.map(formatLog);
      const d = (await api(`certificates/${id}`)) || {};
      applyDetail(d);
      const selected = S.allPhotos.filter((p) => p.selected_for_cert === 1).sort((a, b) => (a.display_order || 0) - (b.display_order || 0)).map((p) => p.photo_id);
      S.picked = selected.length > 0 ? selected : S.allPhotos.filter((p) => p.source === 'staff').slice(0, 3).map((p) => p.photo_id);
    } catch (e) {
      console.error('Failed to fetch certificate details:', e);
      S.logs = []; S.certPhotos = []; S.allPhotos = []; S.picked = [];
    }
    render();
  }

  function select(row) { S.sel = row; render(); loadCertData(); }

  // ------------------------------------------------------------------ actions
  async function saveCode() {
    if (!S.sel || !S.sel.cert_id) return;
    const trimmed = S.newCode.trim();
    if (!trimmed) { toast('กรุณาระบุเลขใบเซอร์', 'error'); return; }
    if (trimmed === S.sel.cert_id) { S.editing = false; render(); return; }
    S.savingCode = true; render();
    try {
      await api(`certificates/${S.sel.cert_id}`, { cert_code: trimmed }, 'PUT');
      toast('แก้ไขเลขใบเซอร์เรียบร้อยแล้ว', 'success');
      S.editing = false;
      S.sel = { ...S.sel, cert_id: trimmed };
      await fetchCerts();
    } catch (e) {
      toast(K.errText(e, 'ไม่สามารถแก้ไขเลขใบเซอร์ได้'), 'error');
    } finally { S.savingCode = false; render(); }
  }

  function togglePhoto(id) {
    if (S.picked.includes(id)) S.picked = S.picked.filter((x) => x !== id);
    else if (S.picked.length >= 3) toast('สามารถเลือกรูปภาพได้สูงสุด 3 ภาพเท่านั้น', 'error');
    else S.picked = [...S.picked, id];
    render();
  }

  async function uploadPhotos(files) {
    if (!files.length) return;
    const read = (file) => new Promise((resolve) => { const r = new FileReader(); r.onloadend = () => resolve(r.result); r.readAsDataURL(file); });
    try {
      S.savingPhotos = true; render();
      const photos = [];
      for (const f of files) photos.push(await read(f));
      await api(`jobs/${S.sel.job_id}/photos`, { photos, stage: 'inspecting' });
      toast('อัปโหลดรูปภาพใหม่สำเร็จ', 'success');
      const d = (await api(`certificates/${S.sel.cert_id}`)) || {};
      S.allPhotos = d.all_photos || [];
    } catch (e) { toast(`อัปโหลดรูปภาพไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    finally { S.savingPhotos = false; render(); }
  }

  async function savePhotos() {
    if (S.picked.length === 0) { toast('กรุณาเลือกรูปภาพอย่างน้อย 1 ภาพ', 'error'); return; }
    try {
      S.savingPhotos = true; render();
      await api(`certificates/${S.sel.cert_id}/photos`, { photo_ids: S.picked });
      toast('บันทึกการเลือกรูปภาพใบเสร็จเสร็จสมบูรณ์', 'success');
      const d = (await api(`certificates/${S.sel.cert_id}`)) || {};
      S.certPhotos = (d.photos || []).filter(Boolean);
    } catch (e) { toast(`บันทึกไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    finally { S.savingPhotos = false; render(); }
  }

  function print(certId) {
    toast('กำลังจัดเตรียมและดาวน์โหลดหน้าใบเสร็จเพื่อพิมพ์...', 'info');
    let frame = document.getElementById('print-iframe');
    if (!frame) {
      frame = document.createElement('iframe');
      frame.id = 'print-iframe';
      frame.hidden = true;
      document.body.appendChild(frame);
    }
    frame.onload = () => {
      try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
        toast('ส่งออกคำสั่งพิมพ์สำเร็จ!', 'success');
      } catch (e) {
        toast(`พิมพ์ใบงานไม่สำเร็จ: ${e.message}`, 'error');
        window.open(PDF(certId), '_blank');
      }
    };
    frame.src = PDF(certId);
  }

  async function confirmSend() {
    const recipient = S.recipient.trim();
    if (!recipient) { toast('กรุณาระบุที่อยู่ผู้รับเพื่อดำเนินการส่ง', 'warning'); return; }
    try {
      toast('กำลังทำรายการส่งใบรับรอง...', 'info');
      await api(`certificates/${encodeURIComponent(S.sel.cert_id)}/send`, { method: S.sendMethod, recipient });
      const logs = (await api(`certificates/${S.sel.cert_id}/send-logs`)) || [];
      S.logs = logs.map(formatLog);
      S.sendOpen = false; render();
      toast(`ส่งไฟล์ใบรับรองให้ลูกค้าผ่านช่องทาง ${S.sendMethod} สำเร็จ!`, 'success');
    } catch (e) { toast(`เกิดข้อผิดพลาดในการส่ง: ${K.errText(e)}`, 'error'); }
  }

  async function confirmRevoke() {
    try {
      const id = S.sel.cert_id;
      await api(`certificates/${encodeURIComponent(id)}/revoke`, { reason: S.revokeReason || 'Revoked by administrator' });
      toast('ยกเลิกและระงับใบรับรองอิเล็กทรอนิกส์นี้สำเร็จแล้ว!', 'error');
      if (S.sel && S.sel.cert_id === id) S.sel = { ...S.sel, status: 'revoked' };
      S.revokeOpen = false; render();
      fetchCerts();
    } catch (e) { toast(`ทำรายการไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
  }

  async function expire() {
    try {
      if (!S.sel || !S.sel.cert_id) return;
      const id = S.sel.cert_id;
      await api(`certificates/${encodeURIComponent(id)}/expire`, {});
      toast('ปรับปรุงสถานะใบรับรองเป็นหมดอายุ (Expired) เรียบร้อยแล้ว!', 'success');
      if (S.sel && S.sel.cert_id === id) { S.sel = { ...S.sel, status: 'expired' }; render(); }
      fetchCerts();
    } catch (e) { toast(`ทำรายการไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
  }

  async function issueLate() {
    try {
      if (!S.sel || !S.sel.job_id) return;
      toast('กำลังออกใบรับรองผลย้อนหลัง...', 'info');
      const res = await api('certificates', { job_id: S.sel.job_id });
      toast(`ออกใบรับรองผลย้อนหลังสำเร็จ! เลขที่ ${res && res.certificate_id}`, 'success');
      await fetchCerts();
    } catch (e) { toast(`ไม่สามารถออกใบรับรองผลย้อนหลังได้: ${K.errText(e)}`, 'error'); }
  }

  // ------------------------------------------------------------------ views
  function viewList() {
    const meta = pg.slice(S.jobs);
    let body;
    if (S.loading) body = `<div class="tl-ap-box tl-ct-loading">${icon('loader-2', 32, 'tl-a-spin')}<p>กำลังดึงข้อมูลใบรับรอง...</p></div>`;
    else if (S.error) body = `<div class="tl-ap-err is-bold" style="display:flex;align-items:center;gap:.5rem">${icon('alert-triangle', 20)}<span>เกิดข้อผิดพลาด: ${esc(S.error)}</span></div>`;
    else if (!S.jobs.length) body = '<div class="tl-ap-box"><p class="is-bold" style="color:inherit">ไม่มีใบรับรองออกในขณะนี้</p></div>';
    else {
      body = `<div class="tl-ap-table"><div class="tl-ap-table__x"><table>
        <thead class="is-noselect"><tr><th>Certificate ID</th><th>Job ID</th><th>ยี่ห้อ / รุ่นสินค้า</th><th>Serial Number</th><th>ผู้รับตรวจ</th><th>วันที่ออก</th><th class="is-r">การจัดการ</th></tr></thead>
        <tbody>${meta.items.map((job) => {
          const idx = S.jobs.indexOf(job);
          return `<tr>
          <td class="tl-ct-cid">${job.cert_id ? `<div><span>${esc(job.cert_id)}</span><button type="button" class="tl-ct-ib" data-act="list-edit" data-i="${idx}" title="แก้ไขเลขใบเซอร์">${icon('pencil', 14)}</button></div>` : '<span class="tl-ct-nocert">ยังไม่ออกใบรับรอง</span>'}</td>
          <td class="tl-ct-semi">${esc(job.job_id)}</td>
          <td><span class="tl-ap-strong">${esc(job.brand_name || 'Chanel')}</span> ${job.model ? esc(`- ${job.model}`) : ''}</td>
          <td class="tl-ct-serial">${esc(job.serial_number || '-')}</td>
          <td>${esc(job.customer_name || 'คุณอรทัย จันทร์สว่าง')}</td>
          <td class="tl-ap-muted">${esc(job.issue_date)}</td>
          <td class="is-r"><button type="button" class="btn btn-dark btn-sm" data-act="pick" data-i="${idx}">${icon('eye', 14)}<span>เปิดดูใบเซอร์</span></button></td>
        </tr>`;
        }).join('')}</tbody></table></div>${pg.view(meta, { unit: 'ใบรับรอง' })}</div>`;
    }
    return `<div class="tl-ap tl-ct">
      <div class="tl-ap-head"><div><h1 class="tl-ap-h1">Certificates Issued</h1><p class="tl-ap-sub">รายการใบรับรองสินค้าของแท้ที่สถาบันความปลอดภัย TRUST LAB ออกให้</p></div>
        <button type="button" class="btn btn-outline-dark btn-sm" data-act="refresh" ${S.loading ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 14)}<span>รีเฟรช</span></button></div>
      ${body}
    </div>`;
  }

  function viewSendModal(c) {
    return `<div class="tl-ap-modal"><div class="tl-ap-modal__box">
      <div class="tl-ap-modal__head"><h3>${icon('send', 16)}<span>ส่งใบรับรองให้ลูกค้า</span></h3><button type="button" class="tl-ap-modal__x" data-act="send-close">${icon('x', 16)}</button></div>
      <div class="tl-ap-panel">
        <p class="tl-ap-panel__cap">ข้อมูลติดต่อลูกค้า (Customer Details)</p>
        <div class="tl-ap-panel__row"><span>ชื่อลูกค้า:</span><span>${esc(c.customer_name)}</span></div>
        <div class="tl-ap-panel__row"><span>เบอร์โทรศัพท์:</span><span>${esc(c.customer_phone)}</span></div>
        <div class="tl-ap-panel__row"><span>อีเมลลูกค้า:</span><span>${esc(c.customer_email || '-')}</span></div>
        <div class="tl-ap-panel__row"><span>Line ID:</span><span>${esc(c.customer_line || '-')}</span></div>
      </div>
      <div class="tl-ct-sec is-sel"><label class="tl-ap-lbl" style="font-weight:700">ช่องทางการจัดส่ง</label>
        <div class="tl-ct-tabs">
          <button type="button" class="${S.sendMethod === 'Email' ? 'is-on' : ''}" data-act="method" data-v="Email">${icon('mail', 16)}<span>Email</span></button>
          <button type="button" class="${S.sendMethod === 'LINE' ? 'is-on' : ''}" data-act="method" data-v="LINE">${icon('message-circle', 16)}<span>LINE</span></button>
        </div></div>
      <div class="tl-ct-sec"><label class="tl-ap-lbl" style="font-weight:700">${S.sendMethod === 'Email' ? 'ระบุอีเมลผู้รับ' : 'ระบุ Line ID หรือเบอร์ติดต่อ LINE'}</label>
        <input type="text" class="tl-ct-input" data-k="recipient" value="${esc(S.recipient)}" placeholder="${S.sendMethod === 'Email' ? 'name@example.com' : 'Line ID / Phone Number'}"></div>
      <div class="tl-ap-actions"><button type="button" class="btn btn-outline-secondary flex-fill" data-act="send-close">ยกเลิก</button><button type="button" class="btn btn-dark flex-fill" data-act="send-go">${icon('send', 14)}<span>ส่งใบรับรอง</span></button></div>
    </div></div>`;
  }

  function viewRevokeModal(c) {
    return `<div class="tl-ap-modal"><div class="tl-ap-modal__box">
      <div class="tl-ap-modal__head"><h3 class="is-red">${icon('alert-triangle', 24)}<span>ระงับใบรับรองอิเล็กทรอนิกส์</span></h3><button type="button" class="tl-ap-modal__x" data-act="revoke-close">${icon('x', 16)}</button></div>
      <div class="tl-ct-warn">
        <p>คุณกำลังจะดำเนินการ <strong>ยกเลิกและระงับสิทธิ์การใช้งาน</strong> ของใบรับรองสินค้าของแท้รหัสย่อย:</p>
        <div class="tl-ct-warn__code">${esc(c.cert_id)}</div>
        <p>การระงับใบรับรองนี้จะส่งผลให้หน้าตรวจสอบความน่าเชื่อถือสาธารณะ (QR verification) ขึ้นสถานะ "REVOKED / CANCELLED" และตัวไฟล์ PDF จะถือเป็นโมฆะทันที</p>
      </div>
      <div class="tl-ct-sec"><label class="tl-ap-lbl" style="font-weight:700">เหตุผลในการยกเลิกระงับสิทธิ์</label>
        <textarea class="tl-ct-area" rows="3" data-k="revokeReason" placeholder="ระบุเหตุผล เช่น ข้อมูลลูกค้าผิดพลาด หรือพบข้อพิพาทด้านลิขสิทธิ์">${esc(S.revokeReason)}</textarea></div>
      <div class="tl-ap-actions"><button type="button" class="btn btn-outline-secondary flex-fill" data-act="revoke-close">ยกเลิก</button><button type="button" class="btn btn-danger flex-fill" data-act="revoke-go">${icon('ban', 14)}<span>ยืนยันระงับใบรับรอง</span></button></div>
    </div></div>`;
  }

  function viewDetail() {
    const c = S.sel;
    const verifyUrl = `${window.location.origin}/verify?id=${c.cert_id}`;
    const noCert = !c.cert_id;

    const chip = noCert ? '<span class="tl-cd-chip is-none">ยังไม่ออกใบรับรอง</span>'
      : c.status === 'revoked' ? '<span class="tl-cd-chip is-revoked">ระงับใช้งาน</span>'
        : c.status === 'expired' ? '<span class="tl-cd-chip is-expired">หมดอายุ</span>'
          : '<span class="tl-cd-chip is-issued">ออกใบแล้ว</span>';
    const idRow = noCert ? '<h2 class="is-none">ยังไม่ออกใบเซอร์</h2>'
      : S.editing ? `<div class="tl-cd-edit"><input type="text" data-k="newCode" value="${esc(S.newCode)}" placeholder="ระบุเลขใบเซอร์ใหม่">
          <button type="button" class="tl-cd-save" data-act="code-save" ${S.savingCode ? 'disabled' : ''}>${S.savingCode ? icon('loader-2', 14, 'tl-a-spin') : icon('check', 14)}<span>บันทึก</span></button>
          <button type="button" class="tl-cd-cancel" data-act="code-cancel" ${S.savingCode ? 'disabled' : ''}>${icon('x', 14)}<span>ยกเลิก</span></button></div>`
        : `<h2>${esc(c.cert_id)}</h2><button type="button" class="tl-ct-ib is-50" data-act="copy-code" title="คัดลอกเลขใบเซอร์">${icon('copy', 14)}</button><button type="button" class="tl-ct-ib" data-act="code-edit" title="แก้ไขเลขใบเซอร์">${icon('pencil', 14)}</button>`;
    const st = noCert ? '<span class="tl-cd-st is-none">ไม่มีข้อมูล</span>'
      : c.status === 'revoked' ? '<span class="tl-cd-st is-red">ระงับ (Revoked)</span>'
        : c.status === 'expired' ? '<span class="tl-cd-st is-amber">หมดอายุ (Expired)</span>'
          : c.result === 'fake' ? '<span class="tl-cd-st is-red">ปลอม (Fake)</span>'
            : c.result === 'inconclusive' ? '<span class="tl-cd-st is-amber">ตรวจสอบไม่ได้ (Inconclusive)</span>'
              : '<span class="tl-cd-st is-green">แท้ (Authentic)</span>';
    const fact = (ic, label, value) => `<div class="tl-cd-fact">${icon(ic, 14)}<div><p>${label}</p><p>${esc(value)}</p></div></div>`;

    const mainPhoto = S.certPhotos[0];
    const tiles = S.allPhotos.map((p) => {
      const url = p.url || p.photo_url;
      const on = S.picked.includes(p.photo_id);
      return `<div class="tl-cd-tile${on ? ' is-on' : ''}" data-act="tile" data-id="${esc(p.photo_id)}">
        ${url ? `<img src="${esc(url)}" alt="closeup">` : '<div class="tl-cd-tile__blank"></div>'}
        <span class="tl-cd-tile__src">${p.source === 'customer' ? 'C' : 'S'}</span>
        ${on ? `<span class="tl-cd-tile__no">${S.picked.indexOf(p.photo_id) + 1}</span>` : ''}
      </div>`;
    }).join('');

    let result;
    const resBox = (cls, ic, h, p) => `<div class="tl-cd-res ${cls}"><h3 class="tl-cd-h3">ผลการตรวจสอบ</h3><div class="tl-cd-res__row"><div class="tl-cd-res__dot">${icon(ic, 16)}</div><div class="tl-cd-res__txt"><h4>${h}</h4><p>${p}</p></div></div></div>`;
    if (c.status === 'revoked') result = resBox('is-red is-revoked', 'x', 'ถูกระงับ (Revoked)', 'ใบรับรองฉบับนี้ได้รับการระงับและขอยกเลิกสิทธิ์การรับรองโดยผู้ดูแลระบบ');
    else if (c.result === 'fake' || c.cert_status === 'unauthentic') result = resBox('is-red', 'x', 'NOT AUTHENTICATED — ไม่ผ่านเกณฑ์การรับรองว่าเป็นของแท้', 'ไม่ผ่านเกณฑ์การรับรองความแท้ตามมาตรฐานของแบรนด์');
    else if (c.result === 'inconclusive') result = resBox('is-amber', 'alert-triangle', 'UNABLE TO AUTHENTICATE — ยังสรุปผลจากภาพที่ส่งมาไม่ได้', 'รายละเอียดหรือภาพถ่ายที่ได้รับยังไม่เพียงพอต่อการยืนยันผลความแท้ได้อย่างชัดเจน');
    else result = resBox('is-green', 'check', 'AUTHENTIC — ประเมินจากภาพว่าเป็นของแท้', 'จากการตรวจวิเคราะห์และเปรียบเทียบกับข้อมูลของแท้ พบว่ารายละเอียดทั้งหมดตรงตามมาตรฐานของแบรนด์');

    const ps = c.price_snapshot || {};
    const pkgName = serviceNames[c.service_package || ps.service_package || 'cert_90d'] || 'บริการตรวจสอบสินค้า + ใบรับรอง';
    const before = Number(ps.service_amount_before_discount || ps.service_amount || c.price || 0);
    const promo = Number(ps.promo_discount_amount || 0);
    const member = Number(ps.member_discount_amount || 0);
    const ship = Number(ps.shipping_fee || 0);
    const total = Number(ps.total || c.price || (before - promo - member + ship));

    const created = K.thaiDateTime(c.created_at);
    const isPaid = c.payment_status === 'paid';
    const inProg = ['in_progress', 'completed'].includes(c.status);
    const done = c.status === 'completed';
    const issued = !!c.cert_id;
    const certDate = c.issue_date && c.issue_date !== '-' ? c.issue_date : K.thaiDateTime(c.certificate_created_at || c.updated_at);
    const upd = K.thaiDateTime(c.updated_at || c.created_at);
    const steps = [
      { label: 'สร้างงาน', date: created, done: true },
      { label: 'รอการชำระเงิน', date: created, done: true },
      { label: 'ชำระเงินแล้ว', date: isPaid ? upd : '-', done: isPaid },
      { label: 'กำลังตรวจสอบ', date: inProg ? upd : '-', done: inProg },
      { label: 'ตรวจสอบเสร็จสิ้น', date: done ? upd : '-', done },
      { label: 'ออกใบเซอร์แล้ว', date: issued ? certDate : '-', done: issued, final: true },
    ];
    const revoked = c.status === 'revoked';
    const stepHtml = steps.map((s) => {
      let dot;
      if (s.final) dot = revoked ? `<div class="tl-cd-dot is-final is-revoked">${icon('x', 14)}</div>` : s.done ? `<div class="tl-cd-dot is-final is-on">${icon('file-text', 14)}</div>` : `<div class="tl-cd-dot is-final">${icon('file-text', 14)}</div>`;
      else dot = s.done ? `<div class="tl-cd-dot is-done">${icon('check', 12)}</div>` : '<div class="tl-cd-dot"><i></i></div>';
      return `<div class="tl-cd-step">${dot}<div><p${s.done ? ' class="is-done"' : ''}>${s.final && revoked ? 'ใบรับรองถูกระงับ' : s.label}</p><p>${esc(s.date)}</p></div></div>`;
    }).join('');

    const ctl = noCert ? `<div class="tl-cd-issue"><p>คิวงานตรวจนี้ไม่มีการเลือกออกใบรับรองสถาบันในตอนเปิดบิลรับเครื่อง</p><button type="button" data-act="issue">${icon('plus', 16)}<span>ออกใบรับรองผลย้อนหลัง</span></button></div>`
      : `<button type="button" class="tl-cd-cb" data-act="print">${icon('printer', 14)}<span>พิมพ์ใบเซอร์</span></button>
        <button type="button" class="tl-cd-cb" data-act="pdf">${icon('download', 14)}<span>ดาวน์โหลด PDF</span></button>
        <button type="button" class="tl-cd-cb" data-act="send">${icon('send', 14)}<span>ส่งให้ลูกค้า (Email / Line)</span></button>
        <button type="button" class="tl-cd-cb" data-act="copy-link">${icon('link-2', 14)}<span>คัดลอกลิงก์ตรวจสอบ</span></button>
        ${c.status !== 'revoked' && c.status !== 'expired' ? `<button type="button" class="tl-cd-cb is-amber" data-act="expire">${icon('calendar', 14)}<span>เปลี่ยนสถานะเป็นหมดอายุ</span></button>` : ''}
        ${c.status !== 'revoked' ? `<button type="button" class="tl-cd-cb is-red" data-act="revoke">${icon('ban', 14)}<span>ยกเลิกใบเซอร์</span></button>` : ''}`;
    const logs = !S.logs.length ? '<p class="tl-cd-logs__none">ยังไม่มีประวัติการส่งใบเซอร์ให้ลูกค้า</p>'
      : `<div class="tl-cd-logs__list">${S.logs.map((l, i) => `<div class="tl-cd-log${i > 0 ? ' is-sep' : ''}"><div class="tl-cd-log__i">${icon(l.type === 'Email' ? 'mail' : 'message-circle', 14)}</div>
          <div class="tl-cd-log__b"><div><span>ส่งให้ลูกค้า (${esc(l.type)})</span><span>${esc(l.recipient)}</span></div><p>${esc(l.time)}</p></div></div>`).join('')}</div>`;

    return `<div class="tl-ap tl-ct">
      ${S.sendOpen ? viewSendModal(c) : ''}
      ${S.revokeOpen ? viewRevokeModal(c) : ''}
      <div class="tl-cd-top">
        <div class="tl-cd-top__l"><h1 class="tl-ap-h1">Certificate Detail</h1>
          <div class="tl-cd-crumb"><button type="button" data-act="back">Certificate</button><span>&gt;</span><span>${esc(c.cert_id)}</span></div></div>
        <div class="tl-cd-top__r">
          <button type="button" class="tl-cd-tb" data-act="print">${icon('printer', 14)}<span>พิมพ์ใบเซอร์</span></button>
          <button type="button" class="tl-cd-tb" data-act="pdf">${icon('download', 14)}<span>ดาวน์โหลด PDF</span></button>
          <button type="button" class="tl-cd-tb is-dark" data-act="send">${icon('send', 14)}<span>ส่งให้ลูกค้า</span></button>
        </div>
      </div>
      <div class="tl-cd-grid">
        <div class="tl-cd-col is-main">
          <div class="tl-cd-card tl-cd-meta">
            <div class="tl-cd-meta__l">
              ${noCert ? `<div class="tl-cd-seal is-none">${icon('ban', 20)}<span>NO CERT</span></div>` : `<div class="tl-cd-seal">${icon('check', 20)}<span>CERTIFIED</span></div>`}
              <div class="tl-cd-id">
                <div class="tl-cd-id__r1"><span>Certificate ID</span>${chip}</div>
                <div class="tl-cd-id__r2">${idRow}</div>
                <div class="tl-cd-id__r3"><span>Status</span>${st}</div>
              </div>
            </div>
            <div class="tl-cd-facts">
              ${fact('database', 'Job ID', c.job_id)}${fact('calendar', 'วันที่ออกใบเซอร์', c.issue_date)}${fact('user', 'ผู้เชี่ยวชาญผู้ตรวจ', c.expert_name)}${fact('map-pin', 'สาขาที่ตรวจ', c.location)}
            </div>
          </div>
          <div class="tl-cd-card tl-cd-prod">
            <h3 class="tl-cd-h3 is-line">ข้อมูลสินค้า</h3>
            <div class="tl-cd-prod__grid">
              <div class="tl-cd-photo">${mainPhoto ? `<img src="${esc(mainPhoto)}" alt="Product detail">` : `<div class="tl-cd-photo__none">${icon('image-off', 24)}<span>ยังไม่มีรูปถ่ายสินค้า</span></div>`}</div>
              <div class="tl-cd-spec">
                <div><span>ประเภทสินค้า</span><span>${esc(c.category_name || 'กระเป๋า')}</span></div>
                <div><span>Serial Number</span><span class="is-mono">${esc(c.serial_number || '-')}</span></div>
                <div><span>แบรนด์</span><span class="is-brand">${esc(c.brand_name || 'Chanel')}</span></div>
                <div><span>Date Code</span><span class="is-mono">${esc(c.date_code || '-')}</span></div>
                <div><span>รุ่น / Model</span><span class="is-black">${esc(c.model || 'Classic Flap Medium')}</span></div>
                <div><span>อุปกรณ์ที่มี (ถ้ามี)</span><span>${esc(c.accessories)}</span></div>
                <div><span>สี</span><span>${esc(c.color)}</span></div>
                <div><span>หมายเหตุเพิ่มเติม</span><span>-</span></div>
                <div class="is-wide"><span>วัสดุ</span><span>${esc(c.material)}</span></div>
              </div>
            </div>
            <div class="tl-cd-thumbs">
              <div class="tl-cd-thumbs__head"><label>รูปภาพสินค้าใบรับรอง (เลือกเรียงลำดับได้สูงสุด 3 ภาพ)</label>
                <button type="button" class="tl-cd-arr" data-act="photos-save" ${S.savingPhotos || S.picked.length === 0 ? 'disabled' : ''}>${S.savingPhotos ? icon('loader-2', 10, 'tl-a-spin') : ''}<span>บันทึกการจัดเรียงรูปภาพใบรับรอง</span></button></div>
              <div class="tl-cd-tiles">
                ${S.allPhotos.length === 0 ? `<div class="tl-cd-tile is-empty">${icon('image-off', 16)}</div>` : ''}
                ${tiles}
                <label class="tl-cd-add">${icon('plus', 16)}<span>เพิ่มรูป</span><input type="file" accept="image/*" multiple data-act="upload"></label>
              </div>
            </div>
          </div>
          <div class="tl-cd-two">
            ${result}
            <div class="tl-cd-card tl-cd-svc"><h3 class="tl-cd-h3">รายการบริการ</h3>
              <div class="tl-cd-svc__rows">
                <div class="tl-cd-svc__row"><span>${esc(pkgName)}</span><span>${thb(before)} THB</span></div>
                ${promo > 0 ? `<div class="tl-cd-svc__row is-disc"><span>ส่วนลดโปรโมชั่น ${ps.promo_code ? esc(`(${ps.promo_code})`) : ''}</span><span style="font-family:var(--mono)">−${thb(promo)} THB</span></div>` : ''}
                ${member > 0 ? `<div class="tl-cd-svc__row is-disc"><span>ส่วนลดสมาชิก ${ps.member_tier ? esc(`(${ps.member_tier})`) : ''}</span><span style="font-family:var(--mono)">−${thb(member)} THB</span></div>` : ''}
                ${ship > 0 ? `<div class="tl-cd-svc__row"><span>ค่าจัดส่งพัสดุคืน</span><span>${thb(ship)} THB</span></div>` : ''}
                <div class="tl-cd-svc__row is-total"><span>รวมทั้งหมด</span><span>${thb(total)} THB</span></div>
              </div></div>
          </div>
          <div class="tl-cd-card tl-cd-time"><h3 class="tl-cd-h3">สถานะงาน</h3>
            <div class="tl-cd-steps"><div class="tl-cd-steps__line"></div>${stepHtml}</div></div>
        </div>
        <div class="tl-cd-col is-side">
          <div class="tl-cd-card is-p5 tl-cd-prev"><h4 class="tl-cd-h4">ตัวอย่างใบเซอร์ (Preview)</h4>
            <div class="tl-cd-paper"><div class="tl-cd-frame"><div class="tl-cd-frame__in">
              ${c.status === 'revoked' ? '<div class="tl-cd-stamp"><div>REVOKED / CANCELLED</div></div>' : ''}
              ${c.status === 'expired' ? '<div class="tl-cd-stamp is-exp"><div>EXPIRED</div></div>' : ''}
              <div class="tl-cd-logo"><img src="${esc(LOGO)}" alt="Trust Lab Logo"><span>VERIFY • INSPECT • ASSURE</span></div>
              <div class="tl-cd-rule"></div>
              <div class="tl-cd-title"><span>CERTIFICATE</span><span>OF AUTHENTICITY</span><span>PROFESSIONAL LUXURY AUTHENTICATION LABORATORY</span></div>
              <div class="tl-cd-pphoto">${mainPhoto ? `<img src="${esc(mainPhoto)}" alt="product photo">` : `<div class="tl-cd-pphoto__none">${icon('image-off', 16)}</div>`}</div>
              <div class="tl-cd-ptable">
                <div><span>CERTIFICATE ID</span><span class="is-b">${esc(c.cert_id || '-')}</span></div>
                <div><span>BRAND</span><span class="is-u">${esc(c.brand_name || 'Chanel')}</span></div>
                <div><span>MODEL</span><span class="is-bold">${esc(c.model || 'Classic Flap Bag')}</span></div>
                <div><span>SERIAL NUMBER</span><span class="is-mono">${esc(c.serial_number || '-')}</span></div>
                <div><span>CATEGORY</span><span class="is-bold">${esc(c.category || 'Luxury Handbag')}</span></div>
                <div><span>INSPECTION DATE</span><span class="is-semi">${esc(c.issue_date || '-')}</span></div>
              </div>
              <div class="tl-cd-valid">
                <div><span class="tl-cd-v1">VALID FOR 3 MONTHS</span><span class="tl-cd-v2">This certificate is valid for 3 months from inspection date.</span></div>
                <div><span class="tl-cd-v3">VALID UNTIL</span><span class="tl-cd-v4">${esc(c.expires_at || '-')}</span><span class="tl-cd-v5">(ONLINE VERIFICATION)</span></div>
              </div>
              <div class="tl-cd-notice"><p>IMPORTANT NOTICE</p><p>• This result is based on visual and laboratory inspection using current data and reference standards.</p><p>• This certificate confirms the authenticity of the item examined by TRUST LAB THAILAND.</p></div>
              <div class="tl-cd-pfoot"><div><span>www.trustlabthailand.com</span></div><div class="tl-cd-pqr"><img src="${esc(TL.url('/api/public/qrcode') + '?text=' + encodeURIComponent(verifyUrl))}" alt="QR Code"></div></div>
            </div></div></div>
          </div>
          <div class="tl-cd-card is-p5 tl-cd-ctl"><h4 class="tl-cd-h4 is-plain">จัดการใบเซอร์</h4>${ctl}</div>
          <div class="tl-cd-card is-p5 tl-cd-logs"><h4 class="tl-cd-h4 is-plain">ประวัติการส่งใบเซอร์</h4>${logs}</div>
        </div>
      </div>
    </div>`;
  }

  const render = K.mount(() => (S.sel ? viewDetail() : viewList()), '.tl-ap-table__x');

  // ------------------------------------------------------------------ events
  root.addEventListener('input', (e) => {
    const k = e.target.dataset.k;
    if (!k) return;
    S[k] = e.target.value;
    render();
  });
  root.addEventListener('change', (e) => {
    if (pg.onChange(e.target)) { render(); return; }
    if (e.target.dataset.act === 'upload') { const files = Array.from(e.target.files || []); uploadPhotos(files); }
  });
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (!b || b.dataset.act === 'upload') return;
    if (pg.onClick(b)) { render(); return; }
    const c = S.sel;
    switch (b.dataset.act) {
      case 'refresh': fetchCerts(); break;
      case 'pick': select(S.jobs[Number(b.dataset.i)]); break;
      case 'list-edit': { const row = S.jobs[Number(b.dataset.i)]; S.sel = row; S.newCode = row.cert_id; S.editing = true; render(); loadCertData(); break; }
      case 'back': S.sel = null; render(); loadCertData(); break;
      case 'code-edit': S.newCode = c.cert_id; S.editing = true; render(); { const i = root.querySelector('[data-k="newCode"]'); if (i) i.focus(); } break;
      case 'code-cancel': S.editing = false; render(); break;
      case 'code-save': saveCode(); break;
      case 'copy-code': navigator.clipboard.writeText(c.cert_id); toast('คัดลอกรหัสเข้าคลิปบอร์ดแล้ว!', 'success'); break;
      case 'copy-link': navigator.clipboard.writeText(`${window.location.origin}/verify?id=${c.cert_id}`); toast('คัดลอกลิงก์ตรวจสอบของแท้เรียบร้อยแล้ว!', 'success'); break;
      case 'tile': togglePhoto(Number(b.dataset.id)); break;
      case 'photos-save': savePhotos(); break;
      case 'print': print(c.cert_id); break;
      case 'pdf': window.open(PDF(c.cert_id), '_blank'); break;
      case 'send': S.sendMethod = 'Email'; S.recipient = c.customer_email || ''; S.sendOpen = true; render(); break;
      case 'method': S.sendMethod = b.dataset.v; S.recipient = b.dataset.v === 'Email' ? (c.customer_email || '') : (c.customer_line || ''); render(); break;
      case 'send-close': S.sendOpen = false; render(); break;
      case 'send-go': confirmSend(); break;
      case 'revoke': S.revokeReason = 'Revoked by administrator'; S.revokeOpen = true; render(); break;
      case 'revoke-close': S.revokeOpen = false; render(); break;
      case 'revoke-go': confirmRevoke(); break;
      case 'expire': expire(); break;
      case 'issue': issueLate(); break;
      default: break;
    }
  });

  render();
  fetchCerts();
})();
