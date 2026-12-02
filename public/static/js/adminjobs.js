/*
 * Back-office job pages (ports of the old Next.js pages under app/authenzs/administator/):
 *   data-page="jobs"       jobs/page.tsx         Job Registry + approval modal
 *   data-page="queue"      queue/page.tsx        Queue Management (polls every 20 s)
 *   data-page="progress"   auth/progress/page.tsx
 *   data-page="completed"  auth/completed/page.tsx
 *   data-page="qr"         auth/qr/page.tsx
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-ap');
  if (!root) return;
  const K = TLKit(root);
  const { esc, icon, api } = K;
  const PAGE = root.dataset.page;
  const ADMIN = root.dataset.adminBase;
  const toast = (m, t) => TL.adminToast(m, t);
  const S = { jobs: [], loading: true, error: '', experts: [], modal: null };
  const rf = K.recordFilters(PAGE === 'completed' ? 'updated_at' : 'created_at');
  const pg = K.paginator(10);

  const loadingBox = (text) => `<div class="tl-ap-box"><span class="tl-ap-spin"></span><p>${esc(text)}</p></div>`;
  const emptyBox = (text, bold) => `<div class="tl-ap-box"><p${bold ? ' class="is-bold"' : ''}>${esc(text)}</p></div>`;
  const errBox = (text, bold, warn = true) => `<div class="tl-ap-err${bold ? ' is-bold' : ''}">${warn ? '⚠ ' : ''}เกิดข้อผิดพลาด: ${esc(text)}</div>`;
  const brandModel = (j, fallback = '') => `<span class="tl-ap-strong">${esc(j.brand_name || fallback)}</span> ${j.model ? esc(`- ${j.model}`) : ''}`;

  // ------------------------------------------------------------------ Job List
  function resultBadge(result) {
    if (result === 'authentic') return { label: 'AUTHENTIC – ผ่านเกณฑ์', cls: 'is-green' };
    if (result === 'fake') return { label: 'NOT AUTHENTICATED – ไม่ผ่านเกณฑ์การรับรองความแท้', cls: 'is-red' };
    if (result === 'inconclusive') return { label: 'UNABLE TO AUTHENTICATE – ข้อมูลหรือผลตรวจไม่เพียงพอที่จะสรุป', cls: 'is-amber' };
    return { label: '-', cls: 'is-neutral' };
  }
  const statusCls = (s) => (s === 'completed' ? 'is-green' : s === 'in_progress' ? 'is-sky' : 'is-amber');

  function viewJobs() {
    const visible = S.jobs.filter(rf.matches);
    const meta = pg.slice(visible);
    let body;
    if (S.loading) body = loadingBox('กำลังดึงข้อมูลใบงานจาก SQL...');
    else if (S.error) body = errBox(S.error);
    else if (!visible.length) body = emptyBox('ไม่พบงานตามเงื่อนไขที่เลือก');
    else {
      body = `<div class="tl-ap-table"><div class="tl-ap-table__x"><table>
        <thead class="is-noselect"><tr><th>Job ID</th><th>ลูกค้า</th><th>ยี่ห้อ / รุ่น</th><th>คิวตรวจ</th><th>ผู้ตรวจ</th><th>ช่องทาง</th><th>สถานะ</th><th>ผลการตรวจ</th><th class="is-r">จัดการ</th></tr></thead>
        <tbody>${meta.items.map((job) => {
          const rb = resultBadge(job.result);
          return `<tr>
            <td class="tl-ap-strong">${esc(job.job_id)}</td>
            <td>${esc(job.customer_name || `ID: ${job.customer_id}`)}</td>
            <td>${brandModel(job, 'แบรนด์จำลอง')}</td>
            <td class="tl-ap-muted">${esc(job.queue_no || '-')}</td>
            <td class="tl-ap-medium" style="color:var(--n700)">${esc(job.expert_name || job.expert_source || '—')}</td>
            <td><span class="tl-ap-cap">${job.source === 'walk_in' ? 'Walk-in' : 'Booking'}</span></td>
            <td><span class="tl-ap-pill ${statusCls(job.status)}">${esc(job.status)}</span></td>
            <td>${job.status === 'completed' ? `<span class="tl-ap-pill ${rb.cls}">${esc(rb.label)}</span>` : '<span class="tl-ap-italic">อยู่ระหว่างตรวจ</span>'}</td>
            <td class="is-r"><button type="button" class="btn btn-dark btn-sm" data-act="open" data-i="${S.jobs.indexOf(job)}">${icon('clipboard-list', 13)}<span>${job.status === 'completed' ? 'ดู / แก้ไขผลตรวจ' : 'จัดการตรวจสอบ'}</span></button></td>
          </tr>`;
        }).join('')}</tbody></table></div>${pg.view(meta, { unit: 'งาน' })}</div>`;
    }
    return `<div class="tl-ap">
      <div class="tl-ap-head"><div><h1 class="tl-ap-h1">Job Registry</h1><p class="tl-ap-sub">รายการและประวัติใบสั่งงานตรวจแบรนด์เนมทั้งหมดในระบบ</p></div>
        <button type="button" class="btn btn-outline-dark btn-sm" data-act="refresh" ${S.loading ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 14)}<span>ดึงข้อมูลล่าสุด</span></button></div>
      ${rf.view('วันที่สร้างงาน', visible.length, S.jobs.length, 'งาน')}
      ${body}
      ${S.modal ? viewModal() : ''}
    </div>`;
  }

  function viewModal() {
    const M = S.modal; const j = M.job;
    const photos = M.loadingPhotos
      ? `<div class="tl-ap-loading">${icon('loader-2', 16, 'tl-a-spin')}<span>กำลังดึงรูปภาพ...</span></div>`
      : !M.photos.length ? '<p class="tl-ap-none">ไม่มีรูปถ่ายสินค้าอัปโหลดในใบงานนี้</p>'
        : `<div class="tl-ap-photos">${M.photos.map((p) => `<a href="${esc(p.photo_url)}" target="_blank" rel="noreferrer"><img src="${esc(p.photo_url)}" alt="product photo"></a>`).join('')}</div>`;
    const res = (key, cls, ic, label) => `<button type="button" class="tl-ap-res ${cls}${M.result === key ? ' is-on' : ''}" data-act="result" data-v="${key}">${icon(ic, 16)}<span>${label}</span></button>`;
    return `<div class="tl-ap-modal"><div class="tl-ap-modal__box is-scroll">
      <div class="tl-ap-modal__head"><h3>${icon('clipboard-list', 16)}<span>ตรวจสอบสินค้า</span></h3><button type="button" class="tl-ap-modal__x" data-act="close">${icon('x', 16)}</button></div>
      <div class="tl-ap-panel">
        <p class="tl-ap-panel__cap">รายละเอียดใบงาน</p>
        <div class="tl-ap-panel__row"><span>Job ID:</span><span>${esc(j.job_id)}</span></div>
        <div class="tl-ap-panel__row"><span>ลูกค้า:</span><span>${esc(j.customer_name || `ID: ${j.customer_id}`)}</span></div>
        <div class="tl-ap-panel__row"><span>ยี่ห้อ / รุ่น:</span><span>${esc(j.brand_name || 'แบรนด์จำลอง')} ${j.model ? esc(`- ${j.model}`) : ''}</span></div>
        <div class="tl-ap-panel__row"><span>คิวตรวจ:</span><span>${esc(j.queue_no || '-')}</span></div>
        <div class="tl-ap-panel__row is-split"><span>ผู้ตรวจ:</span><span class="is-green">${esc(j.expert_name || j.expert_source || 'ยังไม่ได้ระบุผู้ตรวจ')}</span></div>
      </div>
      <div class="tl-ap-sec is-top"><label class="tl-ap-lbl">รูปถ่ายสินค้าที่อัปโหลดไว้</label>${photos}</div>
      <div class="tl-ap-sec">
        <label class="tl-ap-lbl">ขั้นตอนปัจจุบัน</label>
        <div class="tl-ap-grid2">
          <button type="button" class="tl-ap-opt${M.stage === 'pending' ? ' is-on' : ''}" data-act="stage" data-v="pending">อยู่ในคิว</button>
          <button type="button" class="tl-ap-opt${M.stage === 'in_progress' ? ' is-on' : ''}" data-act="stage" data-v="in_progress">อยู่ในขั้นตอนตรวจสอบ</button>
        </div>
        <button type="button" class="btn btn-outline-dark btn-sm w-100 mt-1" data-act="save-stage" ${M.savingStage ? 'disabled' : ''}>${M.savingStage ? '<span class="spinner-border spinner-border-sm"></span>' : ''}<span>บันทึกขั้นตอน (ยังไม่ Final)</span></button>
      </div>
      <div class="tl-ap-sec is-top">
        <label class="tl-ap-lbl">ผลการตรวจสอบ (Final)</label>
        <div class="tl-ap-grid3">
          ${res('authentic', 'is-green', 'shield-check', 'AUTHENTIC – ผ่านเกณฑ์')}
          ${res('fake', 'is-red', 'shield-x', 'NOT AUTHENTICATED – ไม่ผ่านเกณฑ์การรับรองความแท้')}
          ${res('inconclusive', 'is-amber', 'shield-question', 'UNABLE TO AUTHENTICATE – ข้อมูลหรือผลตรวจไม่เพียงพอที่จะสรุป')}
        </div>
      </div>
      <div class="tl-ap-sec is-top">
        <label class="tl-ap-lbl is-flex">${icon('user-cog', 12)}ผู้เชี่ยวชาญผู้ตรวจสอบ</label>
        <select class="tl-ap-select" data-k="expert">
          <option value="">-- เลือกผู้เชี่ยวชาญ --</option>
          ${S.experts.map((ex) => { const v = ex.user_id || ex.id; return `<option value="${esc(v)}"${String(v) === M.expertId ? ' selected' : ''}>${esc(ex.full_name && ex.full_name.trim() !== '' ? `${ex.full_name} (${ex.username})` : (ex.username || `User #${ex.user_id}`))}</option>`; }).join('')}
        </select>
      </div>
      <div class="tl-ap-actions">
        <button type="button" class="btn btn-outline-secondary flex-fill" data-act="close">ยกเลิก</button>
        <button type="button" class="btn btn-dark flex-fill" data-act="approve" ${M.approving ? 'disabled' : ''}>${M.approving ? '<span class="spinner-border spinner-border-sm"></span>' : icon('shield-check', 14)}<span>Approve</span></button>
      </div>
    </div></div>`;
  }

  async function openModal(job) {
    const me = root.dataset.userId || '';
    const match = S.experts.find((ex) => ex.user_id === job.result_recorded_by || ex.full_name === job.expert_name || ex.username === job.expert_name);
    S.modal = {
      job,
      expertId: job.result_recorded_by ? String(job.result_recorded_by) : match ? String(match.user_id) : (job.expert_id ? String(job.expert_id) : me),
      stage: job.status === 'in_progress' || job.status === 'completed' ? 'in_progress' : 'pending',
      result: job.result === 'fake' || job.result === 'inconclusive' ? job.result : 'authentic',
      photos: [], loadingPhotos: true, savingStage: false, approving: false,
    };
    render();
    const M = S.modal;
    try { M.photos = (await api(`jobs/${job.job_id}/photos`)) || []; } catch (e) { console.error('Failed to fetch job photos:', e); }
    M.loadingPhotos = false; render();
  }

  async function saveStage() {
    const M = S.modal;
    if (!M) return;
    if (!M.expertId) { toast('กรุณาเลือกผู้เชี่ยวชาญก่อนบันทึก', 'error'); return; }
    M.savingStage = true; render();
    try {
      await api(`jobs/${M.job.job_id}`, { expert_id: Number(M.expertId), status: M.stage }, 'PUT');
      toast('บันทึกขั้นตอนตรวจสอบเรียบร้อย', 'success');
      await fetchJobs();
      if (S.modal) S.modal.job = { ...S.modal.job, status: M.stage, expert_id: Number(M.expertId) };
    } catch (e) { toast(`บันทึกขั้นตอนไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    M.savingStage = false; render();
  }

  async function approve() {
    const M = S.modal;
    if (!M) return;
    if (!M.expertId) { toast('กรุณาเลือกผู้เชี่ยวชาญก่อน Approve', 'error'); return; }
    M.approving = true; render();
    try {
      await api(`jobs/${M.job.job_id}`, { expert_id: Number(M.expertId), status: 'completed', result: M.result, checked_at: new Date().toISOString().slice(0, 19).replace('T', ' ') }, 'PUT');
      toast('บันทึกผลตรวจสอบลงใบรับรองเรียบร้อย!', 'success');
      S.modal = null; render();
      fetchJobs();
      return;
    } catch (e) { toast(`บันทึกผลไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    M.approving = false; render();
  }

  // ------------------------------------------------------------------ Queue Management
  function viewQueue() {
    const active = S.jobs.filter((j) => ['pending', 'in_progress'].includes(j.status));
    let body;
    if (S.loading) body = loadingBox('กำลังดึงข้อมูลตารางคิว...');
    else if (S.error) body = errBox(S.error, false, false);
    else if (!active.length) body = emptyBox('ไม่มีคิวตรวจงานคงค้างประจำวันในขณะนี้');
    else {
      const testing = active.find((j) => j.status === 'in_progress');
      const next = active.find((j) => j.status === 'pending');
      body = `<div class="tl-q">
        <div class="tl-q__list">
          <h3 class="tl-q__h3">คิวตรวจรอเรียกและกำลังตรวจ (${active.length} คิว)</h3>
          <div class="tl-q__items">${active.map((job, index) => `<div class="tl-q__item">
            <div class="tl-q__l"><div class="tl-q__no">${esc(job.queue_no || `A${String(10 + index)}`)}</div>
              <div><h4>${esc(job.brand_name)} ${job.model ? esc(`- ${job.model}`) : ''}</h4><p>รหัสใบสั่งงาน: ${esc(job.job_id)} | ลูกค้า: ${esc(job.customer_name)}</p></div></div>
            <div class="tl-q__r"><span class="tl-ap-pill is-big ${job.status === 'in_progress' ? 'is-sky is-pulse' : 'is-amber'}">${job.status === 'in_progress' ? 'กำลังตรวจ (Testing)' : 'รอเรียกคิว (Waiting)'}</span></div>
          </div>`).join('')}</div>
        </div>
        <div class="tl-q__side"><div class="tl-q__board">
          <div><h4>กระดานประกาศคิว</h4><p>สถานะคิวเคาน์เตอร์แล็บวิเคราะห์</p></div>
          <div class="tl-q__rows">
            <div class="tl-q__row"><span>คิวกำลังตรวจล่าสุด</span><span>${esc((testing && testing.queue_no) || '-')}</span></div>
            <div class="tl-q__row"><span>คิวถัดไปในระบบ</span><span>${esc((next && next.queue_no) || '-')}</span></div>
          </div>
        </div></div>
      </div>`;
    }
    return `<div class="tl-ap">
      <div class="tl-ap-head"><div><h1 class="tl-ap-h1">Queue Management</h1><p class="tl-ap-sub">ตารางคิวนำสินค้าเข้าตรวจสอบและห้องปฏิบัติการประจำวัน</p></div>
        <button type="button" class="btn btn-outline-dark btn-sm" data-act="refresh" ${S.loading ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 14)}<span>อัปเดตตารางคิว</span></button></div>
      ${body}
    </div>`;
  }

  // ------------------------------------------------------------------ In Progress
  S.stage = 'in_progress';
  function viewProgress() {
    const visible = S.jobs.filter((j) => j.status === S.stage);
    const meta = pg.slice(visible);
    let body;
    if (S.loading) body = loadingBox('กำลังดึงข้อมูล...');
    else if (S.error) body = errBox(S.error, true);
    else if (!visible.length) body = emptyBox('ไม่มีงานในสถานะที่เลือก', true);
    else {
      body = `<div class="tl-ap-table"><div class="tl-ap-table__x"><table>
        <thead><tr><th>Job ID</th><th>ลูกค้า</th><th>ยี่ห้อ / รุ่น</th><th>หมายเลขคิว</th><th>Serial Number</th><th>ช่องทาง</th><th>สถานะ</th></tr></thead>
        <tbody>${meta.items.map((job) => `<tr>
          <td class="tl-ap-strong">${esc(job.job_id)}</td>
          <td>${esc(job.customer_name)}</td>
          <td>${brandModel(job)}</td>
          <td class="tl-ap-gold">${esc(job.queue_no)}</td>
          <td class="tl-ap-mono">${esc(job.serial_number || '-')}</td>
          <td class="tl-ap-cap">${esc(job.source)}</td>
          <td><span class="tl-ap-pill is-sky is-pulse">${job.status === 'in_progress' ? 'กำลังตรวจ' : 'รอตรวจ'}</span></td>
        </tr>`).join('')}</tbody></table></div>${pg.view(meta, { unit: 'งาน' })}</div>`;
    }
    const n = (s) => S.jobs.filter((j) => j.status === s).length;
    return `<div class="tl-ap">
      <div><h1 class="tl-ap-h1">In Progress Jobs</h1><p class="tl-ap-sub is-bold">ใบสั่งงานที่อยู่ในห้องปฏิบัติการตรวจสอบความแท้จริงในขณะนี้</p></div>
      <div class="tl-pg-info">
        <p>งานใหม่อยู่ในสถานะรอตรวจ เมื่อเลือกผู้เชี่ยวชาญและบันทึกขั้นตอนเป็นกำลังตรวจใน Job List งานจะแสดงในหน้านี้ งานที่ยืนยันผลแล้วจะย้ายไป Completed</p>
        <div class="tl-pg-info__row"><label>สถานะ <select class="form-select form-select-sm d-inline-block w-auto" data-k="stage"><option value="in_progress"${S.stage === 'in_progress' ? ' selected' : ''}>กำลังตรวจ (${n('in_progress')})</option><option value="pending"${S.stage === 'pending' ? ' selected' : ''}>รอตรวจ (${n('pending')})</option></select></label><a href="${esc(ADMIN)}/jobs" class="btn btn-outline-dark btn-sm">จัดการงานใน Job List</a><button type="button" class="btn btn-dark btn-sm" data-act="refresh" ${S.loading ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 13)}<span>รีเฟรช</span></button></div>
      </div>
      ${body}
    </div>`;
  }

  // ------------------------------------------------------------------ Completed
  function viewCompleted() {
    const visible = S.jobs.filter(rf.matches);
    const meta = pg.slice(visible);
    let body;
    if (S.loading) body = loadingBox('กำลังดึงข้อมูล...');
    else if (S.error) body = errBox(S.error, true);
    else if (!visible.length) body = emptyBox('ไม่พบงานที่เสร็จสิ้นตามเงื่อนไขที่เลือก', true);
    else {
      body = `<div class="tl-ap-table"><div class="tl-ap-table__x"><table>
        <thead><tr><th>Job ID</th><th>ลูกค้า</th><th>ยี่ห้อ / รุ่น</th><th>Serial Number</th><th>วันที่ตรวจ</th><th>ผลการตรวจ</th></tr></thead>
        <tbody>${meta.items.map((job) => `<tr>
          <td class="tl-ap-strong">${esc(job.job_id)}</td>
          <td>${K.customerContact(job).replace('<details', `<details data-key="${esc(job.job_id)}"`)}</td>
          <td>${brandModel(job)}</td>
          <td class="tl-ap-mono">${esc(job.serial_number || '-')}</td>
          <td class="tl-ap-muted tl-ap-medium">${esc(job.updated_at || job.created_at)}</td>
          <td><span class="tl-ap-pill is-wide ${job.result === 'authentic' ? 'is-green' : job.result === 'inconclusive' ? 'is-amber' : 'is-red'}">${esc(K.inspectionResult(job.result).label)}</span></td>
        </tr>`).join('')}</tbody></table></div>${pg.view(meta, { unit: 'งาน' })}</div>`;
    }
    return `<div class="tl-ap">
      <div class="tl-ap-head"><div><h1 class="tl-ap-h1">Completed Jobs</h1><p class="tl-ap-sub is-bold">รายการประวัติการตรวจสอบผลเสร็จสิ้นและออกใบเซอร์เรียบร้อยแล้ว</p></div>
        <div class="d-flex align-items-center gap-2"><a href="${esc(ADMIN)}/walk-in?history=1" class="btn btn-outline-dark btn-sm">จัดส่งคืน / พิมพ์ใบปะหน้า</a><button type="button" class="btn btn-outline-dark btn-sm" data-act="refresh" ${S.loading ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 14)}<span>รีเฟรช</span></button></div></div>
      ${rf.view('วันที่อัปเดตงาน', visible.length, S.jobs.length, 'งาน')}
      ${body}
    </div>`;
  }

  // ------------------------------------------------------------------ QR Verification
  S.certId = ''; S.copied = false;
  function viewQr() {
    const verifyUrl = `${window.location.origin}/verify?id=${S.certId}`;
    const img = S.certId
      ? `<img src="${esc(TL.url('/api/public/qrcode') + '?text=' + encodeURIComponent(verifyUrl))}" alt="${esc(`QR verify ${S.certId}`)}">`
      : '<span>กรอกเลขที่ใบรับรองเพื่อสร้าง QR</span>';
    return `<div class="tl-ap">
      <div><h1 class="tl-ap-h1">QR Verification</h1><p class="tl-ap-sub is-bold">ออกฉลาก QR Code ติดป้ายสินค้าของแท้เพื่อการรับรองภายนอก</p></div>
      <div class="tl-qr">
        <div class="tl-qr__card">
          <h3>ตัวสร้างรหัสคิวอาร์โค้ด</h3>
          <div class="tl-qr__form">
            <div class="tl-qr__field"><label>กรอกเลขที่ใบรับรอง (Certificate ID)</label><input type="text" data-k="certId" value="${esc(S.certId)}"></div>
            <div class="tl-qr__field is-pt"><label class="is-block">ตัวอย่างลิงก์ปลายทาง</label><code>${esc(verifyUrl)}</code></div>
            <button type="button" class="btn btn-dark w-100" data-act="copy">${S.copied ? '✓ คัดลอกลิงก์สำเร็จ' : '📋 คัดลอกลิงก์ตรวจสอบ'}</button>
          </div>
        </div>
        <div class="tl-qr__prev">
          <div class="tl-qr__tag"><div class="tl-qr__tag-h">TRUST LAB CERTIFIED</div><div class="tl-qr__img">${img}</div><div class="tl-qr__foot">SECURE NFC &amp; QR INTEGRITY</div></div>
          <button type="button" class="btn btn-outline-dark w-100" data-act="print">🖨️ พิมพ์สติกเกอร์การันตีสินค้า</button>
        </div>
      </div>
    </div>`;
  }

  // ------------------------------------------------------------------ data + events
  const views = { jobs: viewJobs, queue: viewQueue, progress: viewProgress, completed: viewCompleted, qr: viewQr };
  const render = K.mount(views[PAGE], '.tl-ap-modal__box, .tl-ap-table__x');

  async function fetchJobs(silent = false) {
    try {
      if (!silent) { S.loading = true; render(); }
      const all = (await api('jobs')) || [];
      S.jobs = PAGE === 'progress' ? all.filter((j) => ['pending', 'in_progress'].includes(j.status))
        : PAGE === 'completed' ? all.filter((j) => j.status === 'completed') : all;
      if (PAGE === 'progress') S.error = '';
    } catch (e) {
      if (!silent) S.error = K.errText(e, PAGE === 'jobs' ? 'ไม่สามารถดึงข้อมูลประวัติการทำงานได้' : PAGE === 'queue' ? 'ไม่สามารถดึงข้อมูลรายการคิวได้' : PAGE === 'progress' ? 'ไม่สามารถดึงข้อมูลงานที่อยู่ระหว่างตรวจได้' : 'ไม่สามารถดึงข้อมูลงานที่ตรวจสอบเสร็จสิ้นได้');
    } finally {
      if (!silent) S.loading = false;
      render();
    }
  }

  root.addEventListener('input', (e) => {
    const k = e.target.dataset.k;
    if (!k || e.target.tagName === 'SELECT') return;
    if (k.startsWith('rf.')) { rf[k.slice(3)] = e.target.value; pg.reset(); }
    else if (k === 'certId') S.certId = e.target.value;
    render();
  });
  root.addEventListener('change', (e) => {
    if (pg.onChange(e.target)) { render(); return; }
    const k = e.target.dataset.k;
    if (k === 'expert' && S.modal) S.modal.expertId = e.target.value;
    else if (k === 'stage') { S.stage = e.target.value; pg.reset(); }
    else if (k && k.startsWith('rf.')) { rf[k.slice(3)] = e.target.value; pg.reset(); }
    else return;
    render();
  });
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    if (pg.onClick(b)) { render(); return; }
    const act = b.dataset.act;
    if (act === 'refresh') fetchJobs();
    else if (act === 'rf-clear') { rf.clear(); pg.reset(); render(); }
    else if (act === 'open') openModal(S.jobs[Number(b.dataset.i)]);
    else if (act === 'close') { if (S.modal && !S.modal.savingStage && !S.modal.approving) { S.modal = null; render(); } }
    else if (act === 'stage') { S.modal.stage = b.dataset.v; render(); }
    else if (act === 'result') { S.modal.result = b.dataset.v; render(); }
    else if (act === 'save-stage') saveStage();
    else if (act === 'approve') approve();
    else if (act === 'copy') {
      navigator.clipboard.writeText(`${window.location.origin}/verify?id=${S.certId}`);
      S.copied = true; render();
      setTimeout(() => { S.copied = false; render(); }, 2000);
    } else if (act === 'print') window.print();
  });

  if (PAGE === 'qr') { S.loading = false; render(); return; }
  render();
  fetchJobs();
  if (PAGE === 'jobs') {
    api('users').then((u) => { S.experts = (u || []).filter((x) => x.is_active !== false); }).catch((e) => console.error('Failed to load experts:', e));
  }
  if (PAGE === 'queue' || PAGE === 'progress') setInterval(() => fetchJobs(true), 20000);
})();
