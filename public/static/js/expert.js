/*
 * Expert workbench (old app/authenzs/expert/jobs/page.tsx): job queue with filters, photo
 * lightbox (zoom / rotate), result form that updates the job and issues the certificate.
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-xp');
  if (!root) return;
  const K = TLKit(root);
  const { esc, api } = K;
  const S = {
    jobs: [], loading: true, error: '', filter: 'all', q: '', sel: null,
    photo: null, zoom: 1, rot: 0,
    submitting: false, tag: '', source: '', result: 'pending', status: 'in_progress', notes: '', staffPhoto: '',
  };

  async function fetchJobs() {
    try {
      S.loading = true; S.error = ''; render();
      const data = (await api('jobs')) || [];
      S.jobs = data;
      if (data.length > 0 && !S.sel) {
        S.sel = data[0];
        S.result = data[0].result || 'pending';
        S.status = data[0].status || 'in_progress';
        S.notes = data[0].expert_instruction || '';
      }
    } catch (e) {
      S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลรายการงานตรวจได้');
    } finally { S.loading = false; render(); }
  }

  function selectJob(job) {
    fileEl = null;
    S.sel = job; S.tag = job.tag_code || ''; S.source = job.expert_source || '';
    S.result = job.result || 'pending'; S.status = job.status || 'in_progress'; S.notes = job.expert_instruction || ''; S.staffPhoto = '';
    render();
  }

  async function submit() {
    const j = S.sel;
    if (!j) return;
    try {
      S.submitting = true; render();
      if (S.staffPhoto) {
        try { await api(`jobs/${j.id}/photos`, { photo: S.staffPhoto, photo_type: 'staff' }); } catch (e) { console.warn('Photo upload notice:', e); }
      }
      await api(`jobs/${j.id}`, { tag_code: S.tag, expert_source: S.source, status: S.status, result: S.result, expert_instruction: S.notes }, 'PUT');
      if (S.result === 'authentic' && S.status === 'completed' && j.service_package !== 'photo_review') {
        try { await api('certificates', { job_id: j.id, cert_status: 'authentic' }); } catch (e) { /* may already exist */ }
      }
      alert('บันทึกผลการตรวจวิเคราะห์สำเร็จ!');
      fetchJobs();
    } catch (e) {
      alert(`ไม่สามารถบันทึกผลการตรวจได้: ${K.errText(e)}`);
    } finally { S.submitting = false; render(); }
  }

  const statusLabel = (s) => (s === 'completed' ? 'เสร็จสิ้น' : s === 'in_progress' ? 'กำลังตรวจ' : 'รอดำเนินการ');

  function viewList(list) {
    return `<div class="tl-xp-list"><h2>คิวงานตรวจในระบบ (${list.length} รายการ)</h2>
      ${!list.length ? '<div class="tl-xp-none">ไม่พบคิวงานตามเงื่อนไขที่เลือก</div>' : list.map((job) => {
        const on = S.sel && S.sel.id === job.id;
        const first = job.photos && job.photos.length > 0 ? job.photos[0].photo : null;
        return `<div class="tl-xp-card${on ? ' is-on' : ''}" data-act="sel" data-id="${esc(job.id)}">
          <div class="tl-xp-card__top">
            <div class="tl-xp-thumb">${first ? `<img src="${esc(first)}" alt="${esc(job.model)}" data-hide-broken>` : '<span>NO IMAGE</span>'}${job.photos && job.photos.length > 0 ? `<b>${job.photos.length} รูป</b>` : ''}</div>
            <div class="tl-xp-info">
              <div class="tl-xp-info__r"><span>${esc(job.queue_no || job.job_id || `JOB-${job.id}`)}</span><span class="tl-xp-pill is-${job.status === 'completed' || job.status === 'in_progress' ? job.status : 'pending'}">${statusLabel(job.status)}</span></div>
              <div class="tl-xp-brand">${esc(job.brand_name || job.brand)} <span>${esc(job.model)}</span></div>
              <div class="tl-xp-cust">ลูกค้า: ${esc(job.customer_name || 'ลูกค้าทั่วไป')} | ${esc(job.category_name || job.category || '-')}</div>
            </div>
          </div>
          <div class="tl-xp-card__bot"><span>Serial: ${esc(job.serial_number || '-')}</span><span class="${job.result === 'authentic' ? 'is-authentic' : job.result === 'fake' ? 'is-fake' : ''}">RESULT: ${esc(job.result ? job.result : 'PENDING')}</span></div>
        </div>`;
      }).join('')}</div>`;
  }

  function viewBench() {
    const j = S.sel;
    if (!j) return '<div class="tl-xp-pick">เลือกรายการคิวงานตรวจทางด้านซ้ายเพื่อดำเนินการ</div>';
    const photos = j.photos || [];
    const res = (key, title, sub) => `<button type="button" class="${S.result === key ? 'is-' + key : ''}" data-act="${key === 'inconclusive' ? 'inconclusive' : 'result'}" data-v="${key}"><div>${title}</div><div>${sub}</div></button>`;
    return `<div class="tl-xp-wb">
      <div class="tl-xp-wb__head">
        <div><span class="tl-xp-cap">EXPERT WORKBENCH</span><h2>${esc(j.brand_name || j.brand)} ${esc(j.model)}</h2>
          <p>QUEUE: <span>${esc(j.queue_no || j.job_id)}</span> | SERIAL: <span>${esc(j.serial_number || '-')}</span></p></div>
        <span class="tl-xp-badge ${S.result === 'authentic' ? 'is-authentic' : S.result === 'fake' ? 'is-fake' : ''}">${S.result === 'authentic' ? 'AUTHENTIC (แท้)' : S.result === 'fake' ? 'FAKE (ปลอม)' : 'PENDING REVIEW'}</span>
      </div>
      <div class="tl-xp-gal">
        <div class="tl-xp-gal__head"><span>รูปภาพถ่ายตรวจชิ้นงาน (${photos.length} ภาพ) - คลิกเพื่อขยายดูจุดตรวจ</span></div>
        ${photos.length ? `<div class="tl-xp-tiles">${photos.map((p, i) => `<div class="tl-xp-tile" data-act="zoom" data-url="${esc(p.photo)}"><img src="${esc(p.photo)}" alt="Inspection Photo ${i + 1}"><span>${esc(p.photo_type || 'photo')}</span></div>`).join('')}</div>`
          : '<div class="tl-xp-gal__none">ไม่มีรูปภาพแนบในใบงานนี้ สามารถอัปโหลดรูปถ่ายไมโครสโคปเพิ่มเติมด้านล่างได้ครับ</div>'}
      </div>
      <div class="tl-xp-facts">
        <div><span>ประเภทสินค้า</span><span>${esc(j.category_name || j.category || '-')}</span></div>
        <div><span>วัสดุ &amp; สี</span><span>${esc(j.material || '-')} / ${esc(j.color || '-')}</span></div>
        <div><span>อุปกรณ์ที่มาด้วย</span><span>${esc(j.accessories || '-')}</span></div>
        <div class="is-notes"><span>หมายเหตุจากหน้าร้าน</span><span>${esc(j.notes || 'ไม่มีหมายเหตุเพิ่มเติม')}</span></div>
      </div>
      <form class="tl-xp-form" data-form>
        <div class="tl-xp-tag"><label>เลขแท็ก (งานตรวจจริงที่ผ่าน)<input data-k="tag" value="${esc(S.tag)}"></label><label>ผู้ให้ผลตรวจ / แหล่งอ้างอิง<input data-k="source" value="${esc(S.source)}"></label></div>
        <div class="tl-xp-sec"><label class="tl-xp-lbl">ผลการตรวจวิเคราะห์ความแท้จริง (Authenticity Result) *</label>
          <div class="tl-xp-res">${res('authentic', 'AUTHENTIC', 'ยืนยันเป็นของแท้')}${res('fake', 'FAKE / REPLICA', 'ยืนยันเป็นของปลอม')}${res('inconclusive', 'INCONCLUSIVE', 'ไม่สามารถระบุได้')}</div></div>
        <div class="tl-xp-two">
          <div><label class="tl-xp-lbl">สถานะใบงานในระบบ (Job Status)</label>
            <select data-k="status">${[['in_progress', 'กำลังตรวจวิเคราะห์ (In Progress)'], ['completed', 'เสร็จสิ้นสมบูรณ์ (Completed)'], ['pending', 'รอดำเนินการ (Pending)']].map(([v, l]) => `<option value="${v}"${S.status === v ? ' selected' : ''}>${l}</option>`).join('')}</select></div>
          <div><label class="tl-xp-lbl">แนบภาพซูมไมโครสโคปเพิ่มเติม (Staff Detail Photo)</label><input type="file" accept="image/*" class="tl-xp-file" data-file></div>
        </div>
        <div class="tl-xp-sec is-15"><label class="tl-xp-lbl">บันทึกข้อสรุปการตรวจวิเคราะห์ของผู้เชี่ยวชาญ (Expert Inspection Notes)</label>
          <textarea rows="3" class="tl-xp-notes" data-k="notes" placeholder="บันทึกรายละเอียดจุดตรวจ เช่น ฝีเข็มเย็บ, โลโก้ปั๊ม, Date Code, หัวซิป หรือวัสดุเพื่อลงบันทึกในระบบ...">${esc(S.notes)}</textarea></div>
        <button type="submit" class="tl-xp-go" ${S.submitting ? 'disabled' : ''}>${S.submitting ? '<i></i><span>กำลังบันทึกผลการตรวจ...</span>' : '<span>บันทึกผลการตรวจ &amp; ออกใบรับรอง</span>'}</button>
      </form>
    </div>`;
  }

  function viewLightbox() {
    if (!S.photo) return '';
    return `<div class="tl-xp-lb">
      <div class="tl-xp-lb__bar">
        <div class="tl-xp-lb__l"><span class="tl-xp-lb__t"><i></i>EXPERT PHOTO INSPECTOR</span>
          <span class="tl-xp-lb__v">ZOOM: <strong>${Math.round(S.zoom * 100)}%</strong></span>
          <span class="tl-xp-lb__v">ROTATE: <strong>${((S.rot % 360) + 360) % 360}°</strong></span></div>
        <div class="tl-xp-lb__btns">
          <button type="button" data-act="zin" title="ซูมเข้า (+25%)">🔍+ ซูมเข้า</button>
          <button type="button" data-act="zout" title="ซูมออก (-25%)">🔍- ซูมออก</button>
          <button type="button" data-act="rl" title="หมุนซ้าย 90°">↺ หมุนซ้าย -90°</button>
          <button type="button" data-act="rr" title="หมุนขวา 90°">↻ หมุนขวา +90°</button>
          <button type="button" class="is-reset" data-act="reset" title="รีเซ็ตตำแหน่งภาพ">🔄 รีเซ็ต</button>
          <button type="button" class="is-close" data-act="lb-close">✕ ปิด (Close)</button>
        </div>
      </div>
      <div class="tl-xp-lb__img" data-wheel><img src="${esc(S.photo)}" alt="High-Res Inspection Photo" style="transform: scale(${S.zoom}) rotate(${S.rot}deg)"></div>
      <div class="tl-xp-lb__help">💡 ใช้ลูกกลิ้งเมาส์ (Scroll Wheel) ซูมเข้า-ออกได้อิสระ | กดปุ่มเพื่อหมุนภาพตรวจสอบจุดสำคัญ</div>
    </div>`;
  }

  function view() {
    const q = S.q.toLowerCase().trim();
    const list = S.jobs.filter((j) => (S.filter === 'all' || j.status === S.filter) && (!q
      || (j.queue_no && j.queue_no.toLowerCase().includes(q)) || (j.brand && j.brand.toLowerCase().includes(q))
      || (j.model && j.model.toLowerCase().includes(q)) || (j.customer_name && j.customer_name.toLowerCase().includes(q))
      || (j.serial_number && j.serial_number.toLowerCase().includes(q))));
    const n = (s) => S.jobs.filter((j) => j.status === s).length;
    const f = (key, label) => `<button type="button" class="tl-xp-f${S.filter === key ? ' is-' + key : ''}" data-act="filter" data-v="${key}">${label}</button>`;
    let body;
    if (S.loading) body = '<div class="tl-xp-load"><span></span><p>กำลังโหลดคิวงานตรวจวิเคราะห์จาก SQL Database...</p></div>';
    else if (S.error) body = `<div class="tl-xp-err">เกิดข้อผิดพลาด: ${esc(S.error)}</div>`;
    else body = `<div class="tl-xp-grid">${viewList(list)}<div class="tl-xp-side">${viewBench()}</div></div>`;
    return `<div class="tl-xp">
      <div class="tl-xp-bar">
        <div class="tl-xp-bar__l"><span>สถานะงาน:</span>${f('all', `ทั้งหมด (${S.jobs.length})`)}${f('pending', `รอดำเนินการ (${n('pending')})`)}${f('in_progress', `กำลังตรวจ (${n('in_progress')})`)}${f('completed', `เสร็จสิ้น (${n('completed')})`)}</div>
        <div class="tl-xp-bar__r"><input type="text" data-k="q" value="${esc(S.q)}" placeholder="ค้นหาเลขคิว, แบรนด์, รุ่น, ลูกค้า..."><button type="button" data-act="refresh">อัปเดต</button></div>
      </div>
      ${body}
      ${viewLightbox()}
    </div>`;
  }

  // The chosen file stays in its own <input> across re-renders (React kept the element too).
  let fileEl = null;
  const draw = K.mount(view, '.tl-xp-list');
  function render() {
    draw();
    const slot = root.querySelector('[data-file]');
    if (slot && fileEl && slot !== fileEl) slot.replaceWith(fileEl);
  }

  root.addEventListener('input', (e) => {
    const k = e.target.dataset.k;
    if (!k || e.target.tagName === 'SELECT') return;
    S[k] = e.target.value; render();
  });
  root.addEventListener('change', (e) => {
    if (e.target.dataset.k === 'status') { S.status = e.target.value; render(); return; }
    if (e.target.hasAttribute('data-file')) {
      fileEl = e.target;
      const file = e.target.files && e.target.files[0];
      if (file) { const r = new FileReader(); r.onloadend = () => { S.staffPhoto = r.result; }; r.readAsDataURL(file); }
    }
  });
  root.addEventListener('submit', (e) => { if (e.target.hasAttribute('data-form')) { e.preventDefault(); submit(); } });
  root.addEventListener('error', (e) => { if (e.target.hasAttribute && e.target.hasAttribute('data-hide-broken')) e.target.style.display = 'none'; }, true);
  root.addEventListener('wheel', (e) => {
    if (!e.target.closest('[data-wheel]')) return;
    if (e.deltaY < 0) S.zoom = Math.min(Number((S.zoom + 0.25).toFixed(2)), 4.0);
    else S.zoom = Math.max(Number((S.zoom - 0.25).toFixed(2)), 0.5);
    render();
  });
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    switch (b.dataset.act) {
      case 'filter': S.filter = b.dataset.v; render(); break;
      case 'refresh': fetchJobs(); break;
      case 'sel': selectJob(S.jobs.find((j) => String(j.id) === b.dataset.id)); break;
      case 'result': S.result = b.dataset.v; render(); break;
      case 'inconclusive': window.location.href = root.dataset.bookingUrl; break;
      case 'zoom': S.photo = b.dataset.url; S.zoom = 1; S.rot = 0; render(); break;
      case 'zin': S.zoom = Math.min(Number((S.zoom + 0.25).toFixed(2)), 4.0); render(); break;
      case 'zout': S.zoom = Math.max(Number((S.zoom - 0.25).toFixed(2)), 0.5); render(); break;
      case 'rl': S.rot -= 90; render(); break;
      case 'rr': S.rot += 90; render(); break;
      case 'reset': S.zoom = 1; S.rot = 0; render(); break;
      case 'lb-close': S.photo = null; render(); break;
      default: break;
    }
  });

  render();
  fetchJobs();
})();
