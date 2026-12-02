/*
 * TrustLab Cam (old app/trustlabcam/*): staff login, bookings of a day, camera workspace that
 * uploads staff photos (max 30 per booking).
 *   data-page="login" | "jobs" | "job"
 * Small difference: "today" is the phone's local date (the old page took the UTC date, which was
 * still yesterday before 07:00 in Thailand).
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-cam');
  if (!root) return;
  const K = TLKit(root);
  const { esc, icon, api } = K;
  const D = root.dataset;

  // ------------------------------------------------------------------ CamToastProvider
  let toastTimer = null;
  function toast(message, type = 'success') {
    let el = document.querySelector('.tl-cam-toast');
    if (toastTimer) clearTimeout(toastTimer);
    if (!el) { el = document.createElement('div'); document.querySelector('.tl-cam').appendChild(el); }
    el.className = 'tl-cam-toast is-' + type;
    el.innerHTML = '<span>●</span><span></span>';
    el.lastChild.textContent = message;
    toastTimer = setTimeout(() => el.remove(), 3000);
  }

  // ------------------------------------------------------------------ login
  if (D.page === 'login') {
    const form = root.querySelector('form');
    const go = form.querySelector('.tl-cl__go');
    const idle = go.innerHTML;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const username = form.username.value; const password = form.password.value;
      if (!username.trim() || !password.trim()) { toast('กรุณากรอกข้อมูลให้ครบถ้วน', 'error'); return; }
      go.disabled = true;
      go.innerHTML = `${icon('loader-2', 16, 'is-spin')}<span>กำลังเข้าสู่ระบบ...</span>`;
      try {
        const res = await api('auth/login', { username: username.trim(), password: password.trim() });
        if (res && res.token) {
          toast('เข้าสู่ระบบสำเร็จ', 'success');
          window.location.href = D.jobsUrl;
          return;
        }
        toast('ไม่ได้รับข้อมูลรับรองความถูกต้อง', 'error');
      } catch (ex) {
        toast(K.errText(ex, 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'), 'error');
      }
      go.disabled = false; go.innerHTML = idle;
    });
    return;
  }

  const pad = (n) => String(n).padStart(2, '0');
  const now = new Date();
  const todayStr = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
  const thaiDay = (s) => {
    try { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d).toLocaleDateString('th-TH', { day: '2-digit', month: 'short', year: 'numeric' }); } catch (e) { return s; }
  };
  const logout = () => {
    const f = document.getElementById('tl-cam-logout');
    toast('ออกจากระบบเรียบร้อย', 'info');
    f.submit();
  };

  // ------------------------------------------------------------------ jobs of a day
  if (D.page === 'jobs') {
    const S = { jobs: [], loading: true, q: '', date: todayStr };

    async function load(date = S.date) {
      S.loading = true; render();
      try { S.jobs = (await api(date ? `bookings/today?date=${date}` : 'bookings/today')) || []; } catch (e) { toast(K.errText(e, 'ไม่สามารถดึงข้อมูลรายการได้'), 'error'); }
      S.loading = false; render();
    }

    function view() {
      const q = S.q.toLowerCase();
      const list = S.jobs.filter((j) => (j.booking_id || '').toLowerCase().includes(q) || (j.customer_name || '').toLowerCase().includes(q)
        || (j.brand || '').toLowerCase().includes(q) || (j.model || '').toLowerCase().includes(q));
      const isToday = S.date === todayStr;
      const day = thaiDay(S.date);
      let body;
      if (S.loading) body = `<div class="tl-cm-load">${icon('refresh-cw', 24, 'is-spin')}<span>กำลังโหลดรายการ...</span></div>`;
      else if (!list.length) {
        body = `<div class="tl-cm-empty"><div>📋</div><p>${isToday ? 'ไม่พบรายการงานตรวจของวันนี้' : `ไม่พบรายการงานตรวจของวันที่ ${esc(day)}`}</p>
          <p>ไม่มีการบันทึกคิวงานเข้ามาในวันที่เลือก หรือลองค้นหาด้วยคำอื่นที่เจาะจงขึ้น</p>
          ${!isToday ? '<button type="button" data-act="today">ดูรายการของวันนี้</button>' : ''}</div>`;
      } else {
        body = `<div class="tl-cm-list">${list.map((job) => {
          const max = job.photo_count >= 30;
          return `<div class="tl-cm-card" data-act="open" data-id="${esc(job.booking_id)}">
            <div class="tl-cm-card__l">
              <div class="tl-cm-card__id"><span>${esc(job.booking_id)}</span></div>
              <div class="tl-cm-card__grid">
                <div><span class="k">ลูกค้า:</span> <span class="v">${esc(job.customer_name || 'ลูกค้าทั่วไป')}</span></div>
                <div class="is-r"><span class="k">ประเภท:</span> <span class="v">${esc(job.category || 'กระเป๋า')}</span></div>
                <div class="is-full">${esc(job.brand)} ${job.model ? esc(`• ${job.model}`) : ''}</div>
              </div>
            </div>
            <div class="tl-cm-card__r">
              <div class="tl-cm-card__badges">
                <span class="tl-cm-count${max ? ' is-max' : job.photo_count > 0 ? ' is-has' : ''}">${icon('camera', 12)}<span>${esc(job.photo_count)}/30</span></span>
                <span class="tl-cm-st${job.status === 'pending' || job.status === 'completed' ? ' is-' + job.status : ''}">${job.status === 'pending' ? 'รอตรวจ' : job.status === 'completed' ? 'ตรวจเสร็จ' : esc(job.status)}</span>
              </div>
              ${icon('chevron-right', 16)}
            </div>
          </div>`;
        }).join('')}</div>`;
      }
      return `<div class="tl-cm">
        <header class="tl-cm-head">
          <div class="tl-cm-head__l"><div class="tl-cm-logo">${icon('camera', 16)}</div>
            <div><h1>TrustLab Cam</h1><div class="tl-cm-who">${icon('user', 12)}<span>${esc(D.staff)}</span></div></div></div>
          <div class="tl-cm-head__r">
            <button type="button" class="tl-cm-ib" data-act="refresh" ${S.loading ? 'disabled' : ''} title="รีเฟรชรายการ">${icon('refresh-cw', 16, S.loading ? 'is-spin' : '')}</button>
            <button type="button" class="tl-cm-ib is-out" data-act="logout" title="ออกจากระบบ">${icon('log-out', 16)}</button>
          </div>
        </header>
        <div class="tl-cm-search"><div><span>${icon('search', 16)}</span><input type="text" data-k="q" value="${esc(S.q)}" placeholder="ค้นหารหัสจอง, ชื่อลูกค้า, แบรนด์..."></div></div>
        <main class="tl-cm-main">
          <div class="tl-cm-bar">
            <div class="tl-cm-bar__l"><span>${isToday ? `รายการคิวจองวันนี้ (${list.length})` : `รายการคิวจองวันที่ ${esc(day)} (${list.length})`}</span>
              ${!isToday ? '<button type="button" class="tl-cm-today" data-act="today">กลับมาวันนี้</button>' : ''}</div>
            <label class="tl-cm-date" data-act="pick">${icon('calendar', 14)}<span>${esc(day)}</span><input type="date" data-k="date" value="${esc(S.date)}"></label>
          </div>
          ${body}
        </main>
      </div>`;
    }
    const render = K.mount(view, '.tl-cm-main');
    root.addEventListener('input', (e) => { if (e.target.dataset.k === 'q') { S.q = e.target.value; render(); } });
    root.addEventListener('change', (e) => { if (e.target.dataset.k === 'date' && e.target.value) { S.date = e.target.value; load(S.date); } });
    root.addEventListener('click', (e) => {
      const b = e.target.closest('[data-act]');
      if (!b) return;
      const act = b.dataset.act;
      if (act === 'refresh') load(S.date);
      else if (act === 'logout') logout();
      else if (act === 'today') { S.date = todayStr; load(S.date); }
      else if (act === 'open') window.location.href = D.jobBase + '/' + encodeURIComponent(b.dataset.id);
      else if (act === 'pick') { const input = b.querySelector('input[type="date"]'); if (input && typeof input.showPicker === 'function') { try { input.showPicker(); } catch (err) { /* native click */ } } }
    });
    render();
    load();
    return;
  }

  // ------------------------------------------------------------------ camera workspace
  const jobId = D.bookingId;
  const S = { job: null, existing: 0, shots: [], loading: true, submitting: false, active: false, camError: null };
  const video = document.createElement('video');
  video.autoplay = true; video.playsInline = true; video.muted = true;
  video.setAttribute('playsinline', '');
  video.style.display = 'none';
  let stream = null;

  async function loadJob() {
    S.loading = true; render();
    try {
      const j = await api(`bookings/${jobId}`);
      if (j) S.job = { booking_id: j.booking_id, status: j.status, model: j.model, brand: j.brand_name || j.brand, customer_name: j.customer_name || (j.customer ? j.customer.full_name : 'ลูกค้าทั่วไป'), category: j.category_name || j.category };
      const photos = await api(`bookings/${jobId}/photos`);
      S.existing = photos && Array.isArray(photos.staff) ? photos.staff.length : 0;
    } catch (e) {
      toast('ไม่สามารถโหลดข้อมูลของงานตรวจนี้ได้', 'error');
      window.location.href = D.jobsUrl;
    }
    S.loading = false; render();
  }

  function stopCamera() {
    if (stream) { stream.getTracks().forEach((t) => t.stop()); stream = null; }
    S.active = false;
  }
  async function startCamera() {
    S.camError = null;
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false });
      video.srcObject = stream; video.play().catch(() => {});
      S.active = true;
    } catch (err) {
      S.camError = err.name === 'NotAllowedError' ? 'กรุณาอนุญาตให้เข้าถึงกล้อง' : err.name === 'NotFoundError' ? 'ไม่พบกล้องบนอุปกรณ์นี้' : `เกิดข้อผิดพลาด: ${err.message}`;
      S.active = false;
    }
    render();
  }
  function capture() {
    const total = S.existing + S.shots.length;
    if (total >= 30) { toast('งานตรวจนี้มีรูปครบ 30 ภาพแล้ว', 'error'); return; }
    const maxDimension = 1280;
    let w = video.videoWidth || 1280; let h = video.videoHeight || 720;
    if (w > maxDimension || h > maxDimension) {
      if (w > h) { h = Math.round((h * maxDimension) / w); w = maxDimension; } else { w = Math.round((w * maxDimension) / h); h = maxDimension; }
    }
    const canvas = document.createElement('canvas');
    canvas.width = w; canvas.height = h;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    ctx.drawImage(video, 0, 0, w, h);
    const b64 = canvas.toDataURL('image/jpeg', 0.80);
    canvas.width = 0; canvas.height = 0;
    S.shots.push(b64);
    render();
    toast(`ถ่ายรูปที่ ${total + 1} เรียบร้อย`, 'success');
  }
  async function uploadAll() {
    if (!S.shots.length) return;
    S.submitting = true; render();
    try {
      const res = await api(`bookings/${jobId}/photos`, { photos: S.shots });
      if (res) {
        toast(`อัปโหลดรูปภาพสำเร็จ ${res.added} ภาพ`, 'success');
        S.shots = []; stopCamera();
        S.submitting = false;
        loadJob();
        return;
      }
    } catch (e) { toast(K.errText(e, 'อัปโหลดรูปภาพล้มเหลว'), 'error'); }
    S.submitting = false; render();
  }
  function readPhoto(file) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 8 * 1024 * 1024) {
      return Promise.reject(new Error('ใช้ภาพ JPG, PNG หรือ WebP ขนาดไม่เกิน 8 MB ต่อภาพ'));
    }
    return new Promise((resolve, reject) => { const r = new FileReader(); r.onload = () => resolve(String(r.result)); r.onerror = () => reject(new Error('อ่านภาพไม่สำเร็จ')); r.readAsDataURL(file); });
  }

  function view() {
    const total = S.existing + S.shots.length;
    const j = S.job || {};
    let body;
    if (S.loading) body = `<div class="tl-cj-loading">${icon('refresh-cw', 32, 'is-spin')}<span>กำลังโหลดข้อมูล...</span></div>`;
    else {
      const live = S.active ? `<div class="tl-cj-grid"></div><div class="tl-cj-cross"><i></i><i></i></div>
        <div class="tl-cj-ctl"><button type="button" class="tl-cj-off" data-act="cam-off">ปิดกล้อง</button>
          <button type="button" class="tl-cj-shoot" data-act="shoot" ${total >= 30 ? 'disabled' : ''}><svg width="48" height="48" viewBox="0 0 24 24" fill="#fff" stroke="#fff" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/></svg></button>
          <span class="tl-cj-plus">+${S.shots.length}</span></div>`
        : `<div class="tl-cj-prompt"><div>
          ${S.camError ? `<div class="tl-cj-err"><span>📷</span><p>${esc(S.camError)}</p><p>ตรวจสอบสิทธิ์การเข้าถึงกล้องของเบราว์เซอร์</p></div>`
            : `<div class="tl-cj-idle"><div class="tl-cj-idle__ic">${icon('camera', 32)}</div><div class="tl-cj-idle__t"><h3>กล้องปิดอยู่</h3><p>${total >= 30 ? 'ครบโควตา 30 ภาพแล้ว ไม่สามารถถ่ายเพิ่มได้' : 'กดเปิดกล้องเพื่อเริ่มถ่ายรูปตรวจสภาพสินค้า'}</p></div></div>`}
          ${total < 30 ? `<button type="button" class="tl-cj-start" data-act="cam-on">${icon('play', 16)}<span>เปิดกล้อง</span></button>` : ''}
        </div></div>`;
      body = `<div class="tl-cj-body">
        <div class="tl-cj-info">
          <div>${icon('user', 16)}<div><small>ลูกค้า</small><b>${esc(j.customer_name || 'ลูกค้าทั่วไป')}</b></div></div>
          <div class="is-r">${icon('package', 16)}<div><small>สินค้า</small><b class="is-blue">${esc(j.brand)} ${j.model ? esc(`• ${j.model}`) : ''}</b></div></div>
        </div>
        <div class="tl-cj-view"><span data-video-slot></span>${live}</div>
        <label class="tl-cj-file">เลือกรูปจากเครื่อง / มือถือ (JPG, PNG, WebP ไม่เกิน 8 MB ต่อภาพ)<input type="file" accept="image/jpeg,image/png,image/webp" multiple ${S.submitting ? 'disabled' : ''} data-files></label>
        ${S.shots.length ? `<div class="tl-cj-strip"><span>${icon('image', 12)}รูปถ่ายใหม่รออัปโหลด (${S.shots.length} รูป)</span>
          <div class="tl-cj-thumbs">${S.shots.map((u, i) => `<div class="tl-cj-thumb"><img src="${u}" alt="Preview ${i + 1}"><span>${i + 1}</span><button type="button" data-act="del" data-i="${i}">${icon('x', 12)}</button></div>`).join('')}</div></div>
          <div class="tl-cj-up"><button type="button" data-act="upload" ${S.submitting ? 'disabled' : ''}>${S.submitting ? `${icon('loader-2', 16, 'is-spin')}<span>กำลังอัปโหลด...</span>` : `${icon('arrow-up', 16)}<span>อัปโหลดรูปภาพ (${S.shots.length} รูป)</span>`}</button></div>` : ''}
      </div>`;
    }
    return `<div class="tl-cm">
      <header class="tl-cm-head">
        <button type="button" class="tl-cj-back" data-act="back">${icon('chevron-left', 20)}</button>
        <div class="tl-cj-title"><span>${esc(jobId)}</span><h1>กล้องตรวจสภาพ</h1></div>
        <div class="tl-cj-count"><span>รูปภาพ</span><span${total >= 30 ? ' class="is-full"' : ''}>${total}/30</span></div>
      </header>
      ${body}
      <footer class="tl-cj-foot"><p>TrustLab Studio • Live Photo Sync</p></footer>
    </div>`;
  }
  const draw = K.mount(view, '.tl-cj-thumbs');
  function render() {
    draw();
    video.style.display = S.active ? 'block' : 'none';
    const slot = root.querySelector('[data-video-slot]');
    if (slot) slot.replaceWith(video);
  }

  root.addEventListener('change', async (e) => {
    if (!e.target.hasAttribute('data-files')) return;
    const files = Array.from(e.target.files || []); e.target.value = '';
    if (files.length + S.existing + S.shots.length > 30) { toast('สูงสุด 30 ภาพต่อชุดเจ้าหน้าที่', 'error'); return; }
    try { const imgs = await Promise.all(files.map(readPhoto)); S.shots.push(...imgs); render(); } catch (err) { toast(err instanceof Error ? err.message : 'อ่านภาพไม่สำเร็จ', 'error'); }
  });
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    switch (b.dataset.act) {
      case 'back': stopCamera(); window.location.href = D.jobsUrl; break;
      case 'cam-on': startCamera(); break;
      case 'cam-off': stopCamera(); render(); break;
      case 'shoot': capture(); break;
      case 'del': S.shots.splice(Number(b.dataset.i), 1); render(); break;
      case 'upload': uploadAll(); break;
      default: break;
    }
  });
  window.addEventListener('pagehide', stopCamera);
  render();
  loadJob();
})();
