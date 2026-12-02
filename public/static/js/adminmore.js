/*
 * Back-office pages of phase 9 (old app/authenzs/administator/...): dashboard, analytics, reports,
 * customers, membership, contacts, settings/users, settings/pricing, settings/promo-codes,
 * settings/system. One page per load, picked by data-page on #tl-am.
 */
(function () {
  'use strict';

  const root = document.getElementById('tl-am');
  if (!root) return;
  const K = TLKit(root);
  const { esc, api, icon } = K;
  const PAGE = root.dataset.page;
  const ROLE = root.dataset.role || '';
  const toast = (m, t) => (window.TL && TL.adminToast ? TL.adminToast(m, t) : alert(m));
  const money2 = (v) => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const moneyMin2 = (v) => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2 });
  const bangkokToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Bangkok', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
  const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
  }));
  const S = {};
  const pgs = [];
  const usePg = (perPage = 10, key = 'pg') => { const p = K.paginator(perPage, key); pgs.push(p); return p; };
  let render = () => {};

  /** Two-way binding: inputs with data-k="path" write into S (dots walk objects). */
  function setPath(path, value) {
    const keys = path.split('.'); let o = S;
    keys.slice(0, -1).forEach((k) => { o = o[k]; });
    o[keys[keys.length - 1]] = value;
  }
  root.addEventListener('input', (e) => {
    const el = e.target;
    if (!el.dataset.k || el.type === 'checkbox' || el.tagName === 'SELECT') return;
    setPath(el.dataset.k, el.dataset.upper ? el.value.toUpperCase() : el.value);
    if (el.dataset.upper) { const p = el.selectionStart; el.value = el.value.toUpperCase(); try { el.setSelectionRange(p, p); } catch (x) { /* */ } }
    if (el.dataset.live) render();
  });
  root.addEventListener('change', (e) => {
    const el = e.target;
    if (pgs.some((p) => p.onChange(el))) { render(); return; }
    if (!el.dataset.k) return;
    if (el.type === 'checkbox') setPath(el.dataset.k, el.checked);
    else if (el.tagName === 'SELECT') setPath(el.dataset.k, el.value);
    else return;
    render();
  });
  const handlers = {};
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-act]');
    if (!b || !root.contains(b) || b.disabled) return;
    if (pgs.some((p) => p.onClick(b))) { e.preventDefault(); render(); return; }
    const h = handlers[b.dataset.act];
    if (h) { e.preventDefault(); h(b, e); }
  });
  root.addEventListener('submit', (e) => {
    const h = handlers['submit:' + e.target.dataset.form];
    if (h) { e.preventDefault(); h(e.target); }
  });

  const bigLoad = (text) => `<div class="tl-big-load"><span></span><p>${esc(text)}</p></div>`;
  const bigErr = (text) => `<div class="tl-big-err"><span>${esc(text)}</span><button type="button" class="btn btn-danger btn-sm" data-act="reload">ลองใหม่อีกครั้ง</button></div>`;
  const listLoad = '<div class="tl-ap-box"><span class="tl-ap-spin"></span><p class="is-bold">กำลังดึงข้อมูล...</p></div>';
  const listErr = (e) => `<div class="tl-ap-err is-bold">⚠ เกิดข้อผิดพลาด: ${esc(e)}</div>`;
  const bar = (label, count, percent, fill) => `<div class="tl-bar"><div class="tl-bar__line"><span>${esc(label)}</span><span>${count} ชิ้น (${percent}%)</span></div><div class="tl-bar__track"><div class="tl-bar__fill${fill || ''}" style="width: ${percent}%;"></div></div></div>`;
  const tally = (rows, key) => Object.entries(rows.reduce((acc, j) => { const k = key(j); if (!k) return acc; acc[k] = (acc[k] || 0) + 1; return acc; }, {})).sort((a, b) => b[1] - a[1]);

  /* ---------------- Dashboard ---------------- */
  function dashboard() {
    Object.assign(S, { jobs: [], report: null, loading: true, error: '' });
    const load = async () => {
      S.loading = true; S.error = ''; render();
      try {
        const [jobs, report] = await Promise.all([api('jobs'), api('reports/daily').catch(() => null)]);
        S.jobs = Array.isArray(jobs) ? jobs : [];
        if (report) S.report = report;
      } catch (e) { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลแดชบอร์ดจากระบบได้'); }
      S.loading = false; render();
    };
    handlers.reload = load;
    render = K.mount(() => {
      const jobs = S.jobs;
      const total = jobs.length;
      const count = (f) => jobs.filter(f).length;
      const active = count((j) => ['pending', 'in_progress'].includes(j.status));
      const auth = count((j) => j.result === 'authentic');
      const fake = count((j) => j.result === 'fake');
      const inc = count((j) => j.result === 'inconclusive');
      const ratio = total > 0 ? Math.round((auth / total) * 100) : 0;
      const fromJobs = jobs.reduce((s, j) => (j.payment_status === 'paid' ? s + (parseFloat(j.price || j.total_amount) || 0) : s), 0);
      // The old page read stats from the wrong level of the answer and always fell back to the
      // all-time paid total; the card is labelled "today", so today's report figure is used.
      const revenue = S.report && S.report.stats && S.report.stats.total_revenue !== undefined ? parseFloat(S.report.stats.total_revenue) : fromJobs;
      const brands = tally(jobs, (j) => j.brand_name || j.brand).slice(0, 5);
      const cats = tally(jobs, (j) => j.category_name || j.category || 'ไม่ระบุประเภท');
      const pct = (c) => (total > 0 ? Math.round((c / total) * 100) : 0);
      let body;
      if (S.loading) body = bigLoad('กำลังประมวลผลข้อมูลแดชบอร์ดจาก SQL Database...');
      else if (S.error) body = bigErr('เกิดข้อผิดพลาดในการโหลดแดชบอร์ด: ' + S.error);
      else {
        body = `<div class="is-8">
          <div class="tl-kpis">
            <div class="tl-kpi is-dark"><span class="tl-kpi__lbl">รายได้รวมวันนี้ (ชำระแล้ว)</span><div><div class="tl-kpi__val">฿${money2(revenue)}</div><span class="tl-kpi__sub is-green">รวมยอดโอน บัตรเครดิต &amp; เครดิตสมาชิก</span></div></div>
            <div class="tl-kpi"><span class="tl-kpi__lbl">จำนวนงานรับตรวจสะสม</span><div><div class="tl-kpi__val">${total} <small>ใบงาน</small></div><span class="tl-kpi__sub">อัปเดตเรียลไทม์จากระบบ SQL</span></div></div>
            <div class="tl-kpi"><span class="tl-kpi__lbl">คิวค้างรอดำเนินการ</span><div><div class="tl-kpi__val is-amber">${active} <small>คิว</small></div><span class="tl-kpi__sub is-amber">กำลังดำเนินการตรวจสอบในแล็บ</span></div></div>
            <div class="tl-kpi"><span class="tl-kpi__lbl">สัดส่วนตรวจผ่าน (Authentic)</span><div><div class="tl-kpi__val">${ratio}%</div><span class="tl-kpi__sub is-grey">แท้ ${auth} | ปลอม ${fake} | ไม่ระบุ ${inc}</span></div></div>
          </div>
          <div class="tl-dgrid">
            <div class="tl-dcard is-span2"><div class="tl-dcard__head"><h3>ยี่ห้อยอดนิยมส่งเข้าตรวจสอบ (Top Brands)</h3><span class="is-mono">SQL COUNT</span></div>
              <div class="tl-bars">${brands.map(([b, c], i) => bar(`${i + 1}. ${b}`, c, pct(c))).join('')}${brands.length === 0 ? '<p class="tl-bars__none">ยังไม่มีข้อมูลแบรนด์ในระบบ SQL</p>' : ''}</div></div>
            <div class="tl-dcard"><div class="tl-dcard__head"><h3>สถานะใบงานตรวจหน้าร้าน</h3></div>
              <div class="tl-dstat">
                <div><span>รอดำเนินการ (Pending)</span><span class="is-amber">${count((j) => j.status === 'pending')} รายการ</span></div>
                <div><span>กำลังตรวจสอบ (In Progress)</span><span class="is-blue">${count((j) => j.status === 'in_progress')} รายการ</span></div>
                <div><span>เสร็จสมบูรณ์ (Completed)</span><span class="is-green">${count((j) => j.status === 'completed')} รายการ</span></div>
                <div><span>ยกเลิกรายการ (Cancelled)</span><span class="is-grey">${count((j) => j.status === 'cancelled')} รายการ</span></div>
              </div></div>
          </div>
          <div class="tl-dcard"><div class="tl-dcard__head"><h3>สรุปตามประเภทสินค้า (Category Breakdown)</h3></div>
            <div class="tl-bars is-grid">${cats.map(([c, n]) => bar(c, n, pct(n), ' is-800')).join('')}${total === 0 ? '<p class="tl-bars__none is-span">ยังไม่มีข้อมูลงานตรวจในระบบ</p>' : ''}</div></div>
          <div class="tl-dcard"><div class="tl-dcard__head"><h3>รายการใบสั่งงานตรวจล่าสุดในระบบ SQL</h3><span>${jobs.length} รายการล่าสุด</span></div>
            <div class="tl-dtable"><table><thead><tr><th>เลขคิว / Job ID</th><th>ลูกค้า</th><th>แบรนด์ &amp; รุ่น</th><th>ประเภท</th><th class="is-r">ค่าบริการ</th><th class="is-c">สถานะชำระเงิน</th><th class="is-c">ผลการตรวจ</th></tr></thead>
              <tbody>${jobs.slice(0, 8).map((j) => {
                const paid = j.payment_status === 'paid';
                const res = j.result === 'authentic' ? ['is-amber', 'แท้'] : j.result === 'fake' ? ['is-red', 'ปลอม'] : ['is-n700', 'รอยืนยัน'];
                return `<tr><td class="tl-mono" style="font-weight:900;color:var(--n950)">${esc(j.queue_no || j.job_id || `JOB-${j.id}`)}</td>
                  <td>${esc(j.customer_name || 'ลูกค้าทั่วไป')}</td>
                  <td style="color:var(--n900)">${esc(j.brand_name || j.brand)} <span style="font-weight:400;color:var(--n500)">${esc(j.model)}</span></td>
                  <td style="color:var(--n600);font-weight:500">${esc(j.category_name || j.category || '-')}</td>
                  <td class="is-r tl-mono" style="color:var(--n950)">฿${Number(j.price || 0).toLocaleString()}</td>
                  <td class="is-c"><span class="tl-pill2 ${paid ? 'is-green' : 'is-amber'}">${paid ? 'ชำระแล้ว' : 'ค้างชำระ'}</span></td>
                  <td class="is-c"><span class="tl-pill2 ${res[0]}">${res[1]}</span></td></tr>`;
              }).join('')}${jobs.length === 0 ? '<tr><td colspan="7" class="is-empty">ไม่พบข้อมูลใบสั่งงานในฐานข้อมูล SQL</td></tr>' : ''}</tbody></table></div></div>
        </div>`;
      }
      return `<div class="tl-ap is-8 is-w6">
        <div class="tl-dh"><div><div class="tl-dh__tags"><span>SQL Analytics</span><span>Live Database</span></div>
          <h1 class="tl-ap-h1">Admin Dashboard</h1><p>ภาพรวมข้อมูลทางธุรกิจ สถิติจำนวนงานตรวจ และรายได้จริงจากฐานข้อมูล PostgreSQL</p></div>
          <button type="button" class="tl-ap-refresh" data-act="reload">อัปเดตข้อมูล</button></div>
        ${body}</div>`;
    });
    render(); load();
  }

  /* ---------------- Analytics ---------------- */
  function analytics() {
    Object.assign(S, { jobs: [], loading: true, error: '' });
    render = K.mount(() => {
      const total = S.jobs.length;
      let body;
      if (S.loading) body = '<div class="tl-an__load"><span></span></div>';
      else if (S.error) body = `<div class="tl-an__err">⚠ เกิดข้อผิดพลาด: ${esc(S.error)}</div>`;
      else if (total === 0) body = '<p class="tl-an__none">ยังไม่มีข้อมูลงานตรวจในระบบ</p>';
      else {
        body = `<div class="tl-bars">${tally(S.jobs, (j) => j.category_name || 'ไม่ระบุประเภท').map(([c, n], i) => {
          const p = Math.round((n / total) * 100);
          return `<div><div class="tl-bar__line"><span>${i + 1}. ${esc(c)}</span><span>${n} ชิ้น (${p}%)</span></div><div class="tl-bar__track"><div class="tl-bar__fill" style="width: ${p}%;"></div></div></div>`;
        }).join('')}</div>`;
      }
      return `<div class="tl-ap"><div><h1 class="tl-ap-h1">Analytics</h1><p class="tl-ap-sub">ข้อมูลสถิติเชิงลึกเกี่ยวกับการตรวจสอบและการกระจายแบรนด์สินค้า</p></div>
        <div class="tl-an"><h3>สัดส่วนหมวดหมู่สินค้าในฐานข้อมูล</h3>${body}</div></div>`;
    });
    render();
    api('jobs').then((r) => { S.jobs = r || []; }).catch((e) => { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลสถิติได้'); }).then(() => { S.loading = false; render(); });
  }

  /* ---------------- Reports ---------------- */
  function reports() {
    const today = bangkokToday();
    Object.assign(S, { report: null, loading: true, error: '', printing: false, mode: 'range', from: today, to: today, month: today.slice(0, 7) });
    const load = async () => {
      S.loading = true; S.error = ''; render();
      try {
        if (S.mode === 'month' ? !S.month : (!S.from || !S.to || S.from > S.to)) throw new Error('กรุณาระบุช่วงวันที่ให้ถูกต้อง');
        const q = new URLSearchParams();
        if (S.mode === 'month') q.set('month', S.month); else { q.set('date_from', S.from); q.set('date_to', S.to); }
        S.report = await api(`reports/daily?${q}`);
      } catch (e) { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลรายงานประจำวันได้'); }
      S.loading = false; render();
    };
    handlers.reload = load;
    handlers.pdf = async () => {
      S.printing = true; render();
      try {
        if (!S.report || !S.report.date_from || !S.report.date_to) throw new Error('กรุณาโหลดรายงานก่อนดาวน์โหลด');
        const q = new URLSearchParams({ date_from: S.report.date_from, date_to: S.report.date_to });
        const res = await fetch(`/api/reports/daily/pdf?${q}`, { credentials: 'same-origin' });
        if (!res.ok) throw new Error('ไม่สามารถดาวน์โหลดไฟล์ PDF รายงานได้');
        window.open(URL.createObjectURL(await res.blob()), '_blank');
      } catch (e) { alert(e.message || 'ดาวน์โหลดไม่สำเร็จ'); }
      S.printing = false; render();
    };
    render = K.mount(() => {
      const st = (S.report && S.report.stats) || {};
      const r = S.report;
      const filter = `<section class="tl-rp-filter tl-print-hide"><div class="tl-rp-filter__row">
        <label>รูปแบบ<select data-k="mode"><option value="range"${S.mode === 'range' ? ' selected' : ''}>ช่วงวันที่</option><option value="month"${S.mode === 'month' ? ' selected' : ''}>สรุปรายเดือน</option></select></label>
        ${S.mode === 'month' ? `<label>เดือน<input type="month" data-k="month" data-live="1" value="${esc(S.month)}"></label>`
        : `<label>ตั้งแต่<input type="date" data-k="from" data-live="1" value="${esc(S.from)}"${S.to ? ` max="${esc(S.to)}"` : ''}></label><label>ถึง<input type="date" data-k="to" data-live="1" value="${esc(S.to)}"${S.from ? ` min="${esc(S.from)}"` : ''}></label>`}
        <button type="button" data-act="reload"${S.loading ? ' disabled' : ''}>แสดงรายงาน</button>
      </div><p>ยอดรับเงินอ้างอิงวันที่บันทึกชำระ ส่วนจำนวนงานอ้างอิงวันที่สร้างงาน ข้อมูลเก่าที่ไม่มีประวัติรับชำระอาจไม่ครบถ้วน</p></section>`;
      const info = r ? `<section class="tl-rp-info"><p>ช่วงรายงาน: ${esc(r.date)}</p><p>ค่าขนส่งที่รวมอยู่ในยอดรับเงิน: ${Number(st.shipping_received || 0).toLocaleString('th-TH', { minimumFractionDigits: 2 })} บาท</p><p>ยอดนี้รวมอยู่ในยอดรับเงินแล้ว ไม่ใช่ยอดบวกเพิ่ม และยังไม่รวมค่าขนส่งที่รอเรียกเก็บภายหลัง</p></section>` : '';
      const head = `<div class="tl-dh"><div><div class="tl-dh__tags"><span>Financial &amp; Analytics</span><span>SQL Live Report</span></div>
          <h1 class="tl-ap-h1">Daily Summary Report</h1><p>รายงานสรุปงานตรวจวิเคราะห์และรายได้ประจำวันในรูปแบบทางการ</p></div>
        <div class="tl-dh__btns"><button type="button" class="tl-ap-refresh" style="box-shadow:var(--sh-sm)" data-act="reload">อัปเดตข้อมูล</button>
          <button type="button" class="tl-pdf-btn" data-act="pdf"${S.printing || S.loading ? ' disabled' : ''}>${S.printing ? '<i></i><span>กำลังเตรียม PDF...</span>' : '<span>พิมพ์รายงาน PDF (A4)</span>'}</button></div></div>`;
      let body;
      if (S.loading) body = bigLoad('กำลังประมวลผลรายงานจาก SQL Database...');
      else if (S.error) body = bigErr('เกิดข้อผิดพลาด: ' + S.error);
      else {
        const n = (k) => st[k] || 0;
        const row = (label, k, cls) => `<tr><td class="${cls[0]}">${label}</td><td class="is-r is-num ${cls[1]}">${n(k)}</td><td class="is-r is-unit">รายการ</td></tr>`;
        const pay = (label, k) => `<tr><td class="is-label">${label}</td><td class="is-r is-amt">฿${moneyMin2(st[k])}</td></tr>`;
        body = `<div class="is-8">
          <div class="tl-rp-sum">
            <div class="tl-rp-card is-dark"><div class="tl-rp-card__baht">฿</div><span class="tl-kpi__lbl">รายได้รวมวันนี้ (Total Revenue)</span><div class="tl-kpi__val" style="letter-spacing:-.025em;color:#fff">฿${money2(st.total_revenue)}</div><p>รวมการชำระทุกช่องทางและเครดิตสมาชิก</p></div>
            <div class="tl-rp-card"><span class="tl-kpi__lbl">งานตรวจรับใหม่วันนี้ (Total Jobs)</span><div class="tl-kpi__val">${n('total_jobs')} <small>รายการ</small></div><div class="tl-rp-done"><span>ตรวจเสร็จสิ้น ${n('completed_jobs')} รายการ</span></div></div>
            <div class="tl-rp-card"><span class="tl-kpi__lbl">ผลตรวจวิเคราะห์ (Authenticity)</span><div class="tl-rp-auth"><span>แท้ ${n('authentic_jobs')}</span><span>ปลอม ${n('fake_jobs')}</span></div><p>ไม่สามารถระบุได้ ${n('inconclusive_jobs')} รายการ</p></div>
          </div>
          <p class="tl-rp-refund">ยอดคืนเงินจริงวันนี้: ${Number(st.refunds || 0).toFixed(2)} บาท • ยอดสุทธิหักคืนเงินแล้ว • รายการใหม่อ้างอิงวันที่รับชำระ รายการเดิมอ้างอิงวันรับงาน</p>
          <div class="tl-rp-doc">
            <div class="tl-rp-doc__head"><div><h2>TRUST LAB THAILAND</h2><p>Professional Luxury Authentication Laboratory</p><p>รายงานสรุปผลการดำเนินงานและรายได้ประจำวัน (Daily Summary Report)</p></div>
              <div class="tl-rp-date"><div>DATE: <span>${esc((r && r.date) || new Date().toISOString().split('T')[0])}</span></div><div>REF: DSR-${esc((r && r.date && r.date.replace(/-/g, '')) || 'LIVE')}</div></div></div>
            <div class="tl-rp-sec"><div class="tl-rp-sec__t"><i></i><h3>1. สถิติจำนวนงานตรวจวิเคราะห์ (Workload &amp; Inspection Metrics)</h3></div>
              <div class="tl-rp-tbl"><table><thead><tr><th>รายการตัววัด (Metric Item)</th><th class="is-r">จำนวน (Quantity)</th><th class="is-r">หน่วย (Unit)</th></tr></thead><tbody>
                ${row('ใบสั่งงานรับตรวจทั้งหมด (Total Jobs Received)', 'total_jobs', ['c-900', 'c-950'])}
                ${row('ตรวจเสร็จสิ้นสะสมวันนี้ (Completed Inspections)', 'completed_jobs', ['c-green', 'c-green'])}
                ${row('ยืนยันผลเป็นของแท้ (Authentic Results)', 'authentic_jobs', ['c-gold', 'c-gold'])}
                ${row('ยืนยันผลเป็นของปลอม (Counterfeit Results)', 'fake_jobs', ['c-red', 'c-red'])}
                ${row('ผลลัพธ์ไม่สามารถระบุได้ (Inconclusive Results)', 'inconclusive_jobs', ['c-500', 'c-600'])}
              </tbody></table></div></div>
            <div class="tl-rp-sec is-pt"><div class="tl-rp-sec__t"><i></i><h3>2. รายได้จำแนกตามช่องทางชำระเงิน (Revenue Breakdown)</h3></div>
              <div class="tl-rp-tbl"><table><thead><tr><th>ช่องทางการชำระเงิน (Payment Method)</th><th class="is-r">จำนวนเงิน (Amount THB)</th></tr></thead><tbody>
                ${pay('เงินสด (Cash)', 'revenue_cash')}${pay('โอนเงินผ่านธนาคาร (Bank Transfer)', 'revenue_transfer')}${pay('บัตรเครดิต (Credit Card)', 'revenue_card')}${pay('พร้อมเพย์ QR (PromptPay)', 'revenue_promptpay')}${pay('หักจากเครดิตสะสมสมาชิก (Member Credit)', 'revenue_member')}
              </tbody><tfoot><tr><td>รายได้รวมทั้งสิ้น (Total Revenue)</td><td>฿${moneyMin2(st.total_revenue)}</td></tr></tfoot></table></div></div>
            <div class="tl-rp-sign"><div>
              <div><i></i><div><p>เจ้าหน้าที่ผู้รายงาน (Reported By)</p><p>Trust Lab System Staff</p></div></div>
              <div><i></i><div><p>ผู้จัดการผู้ตรวจสอบ (Verified By)</p><p>Laboratory Manager</p></div></div>
            </div></div>
            <div class="tl-rp-foot">Auto-compiled live report from PostgreSQL database | TRUST LAB THAILAND</div>
          </div></div>`;
      }
      return `<div class="tl-ap is-8 is-w5">${filter}${info}${head}${body}</div>`;
    });
    render(); load();
  }

  /* ---------------- CustomerDates (old components/workflow/CustomerDates) ---------------- */
  function fmtDate(v) {
    if (!v) return 'ยังไม่มีข้อมูล';
    const d = new Date(v);
    if (Number.isNaN(d.getTime())) return 'ยังไม่มีข้อมูล';
    return d.toLocaleDateString('th-TH', { timeZone: 'Asia/Bangkok', day: 'numeric', month: 'short', year: 'numeric' });
  }
  function customerDates(c) {
    const member = c.membership_level_name && c.membership_level_name.toLowerCase() !== 'general';
    return `<dl class="tl-cdates">
      <div><dt>วันที่สร้างข้อมูลลูกค้า</dt><dd>${esc(fmtDate(c.created_at))}</dd></div>
      <div><dt>วันที่รับงานครั้งแรก (ไม่นับงานยกเลิก)</dt><dd>${esc(c.first_service_at ? fmtDate(c.first_service_at) : 'ยังไม่มีประวัติรับงาน')}</dd></div>
      <div><dt>วันที่เริ่มสมาชิก</dt><dd>${member ? 'ยังไม่มีข้อมูลวันที่เริ่มสมาชิก' : 'ไม่ได้ระบุสมาชิก'}</dd></div>
      <div><dt>วันหมดอายุสมาชิก</dt><dd>${member ? 'รอยืนยันวันเริ่มและเงื่อนไขอายุสมาชิก' : '—'}</dd></div>
    </dl>`;
  }

  /* ---------------- Customers ---------------- */
  function customers() {
    Object.assign(S, { rows: [], loading: true, error: '' });
    const pg = usePg(10, 'pgc');
    const load = () => {
      S.loading = true; S.error = ''; render();
      api('customers/search').then((r) => { S.rows = r || []; }).catch((e) => { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลลูกค้ารายนี้ได้'); }).then(() => { S.loading = false; render(); });
    };
    handlers.reload = load;
    render = K.mount(() => {
      const meta = pg.slice(S.rows);
      let body;
      if (S.loading) body = listLoad;
      else if (S.error) body = listErr(S.error);
      else {
        body = `<div class="tl-ap-table"><div class="tl-ap-table__x"><table>
          <thead><tr><th>Customer ID</th><th>ชื่อ-นามสกุล</th><th>เบอร์โทรศัพท์</th><th>อีเมล</th><th>LINE ID</th><th>ระดับสมาชิก</th><th>วันที่ลูกค้า / สมาชิก</th></tr></thead>
          <tbody>${meta.items.map((c) => {
            const type = c.membership_level_name || 'ทั่วไป';
            return `<tr><td class="tl-ap-strong">#${esc(c.id)}</td><td>${esc(c.full_name)}</td><td class="tl-ap-muted tl-ap-medium">${esc(c.phone_number)}</td>
              <td class="tl-mono">${esc(c.email || '-')}</td><td>${esc(c.line_id || '-')}</td>
              <td><span class="tl-pill2${type === 'Partner' ? ' is-purple' : ''}">${esc(type)}</span></td><td>${customerDates(c)}</td></tr>`;
          }).join('')}</tbody></table></div>${pg.view(meta, { unit: 'คน' })}</div>`;
      }
      return `<div class="tl-ap"><div class="tl-ap-head"><div><h1 class="tl-ap-h1">Customer Directory</h1><p class="tl-ap-sub">ข้อมูลประวัติและระดับสมาชิกลูกค้าทั้งหมดในฐานข้อมูล SQL</p></div>
        <button type="button" class="btn btn-outline-dark btn-sm" data-act="reload" ${S.loading ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 14)}<span>รีเฟรช</span></button></div>${body}</div>`;
    }, '.tl-ap-table__x');
    load();
  }

  /* ---------------- Membership ---------------- */
  function membership() {
    const pgM = usePg(10, 'pgm');
    const pgT = usePg(10, 'pgt');
    Object.assign(S, {
      members: [], txs: [], loading: true, error: '', modal: false, phone: '', cust: null, searching: false,
      form: { amount: 4000, description: 'เติมเครดิตสะสมหน้าร้าน' }, key: '',
      tops: [], topErr: '', sel: null, slip: '', ref: '', busy: false,
    });
    const load = async () => {
      S.loading = true; render();
      try {
        const m = await api('members');
        const t = await api('members/transactions');
        S.members = (m || []).map((x) => ({ ...x, phone: x.phone_number, tier: x.membership_level_name || 'ทั่วไป' }));
        S.txs = t || [];
      } catch (e) { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลเครดิตสมาชิกได้'); }
      S.loading = false; render();
    };
    handlers.open = () => { S.cust = null; S.phone = ''; S.modal = true; render(); };
    handlers.close = () => { S.modal = false; render(); };
    handlers.lookup = async () => {
      const phone = S.phone.trim();
      if (!phone) return;
      S.searching = true; render();
      try {
        const rows = await api('customers/search?' + new URLSearchParams({ phone }));
        if (!Array.isArray(rows) || !rows.length) throw new Error('ไม่พบลูกค้า');
        S.cust = { ...rows[0], customer_id: rows[0].id };
      } catch (e) { alert('ไม่พบรายชื่อลูกค้ารายนี้ กรุณากรอกเบอร์โทรที่ถูกต้อง'); S.cust = null; }
      S.searching = false; render();
    };
    handlers['submit:topup'] = async () => {
      if (!S.cust) { alert('กรุณาเลือกสมาชิกลูกค้าก่อนทำรายการ'); return; }
      try {
        await api('members/credit', {
          request_key: S.key || (S.key = uuid()), reason: S.form.description, customer_id: S.cust.customer_id,
          amount: Number(S.form.amount), type: 'add', description: S.form.description,
        });
        S.key = '';
        alert('เติมเครดิตสะสมให้ลูกค้าสำเร็จ!');
        S.modal = false; render();
        load();
      } catch (e) { alert(`เติมเงินไม่สำเร็จ: ${K.errText(e)}`); }
    };
    // TopupReview (admin only): pending slip top-ups from the operations feed.
    handlers.topPick = async (b) => {
      const row = S.tops.find((x) => String(x.id) === b.dataset.id);
      S.busy = true; S.topErr = ''; S.sel = row; S.ref = ''; S.slip = ''; render();
      try { S.slip = (await api(`topups/${row.id}/review`)).evidence; } catch (e) { S.topErr = K.errText(e, 'โหลดสลิปไม่สำเร็จ'); }
      S.busy = false; render();
    };
    const review = async (action) => {
      if (!S.sel) return;
      S.busy = true; S.topErr = ''; render();
      try {
        await api(`topups/${S.sel.id}/review`, { action, amount: S.sel.amount, reference: S.ref });
        S.tops = S.tops.filter((r) => r.id !== S.sel.id); S.sel = null; S.slip = '';
      } catch (e) { S.topErr = K.errText(e, 'บันทึกไม่สำเร็จ'); }
      S.busy = false; render();
    };
    handlers.topOk = () => review('approve');
    handlers.topNo = () => review('reject');
    const topupReview = () => {
      if (!S.tops.length && !S.topErr) return '';
      const sel = S.sel;
      return `<section class="tl-tr"><h2>รายการเติมเครดิตรอตรวจสอบ</h2>${S.topErr ? `<p role="alert" class="tl-tr__err">${esc(S.topErr)}</p>` : ''}
        ${S.tops.map((r) => `<button type="button" class="tl-tr__row" data-act="topPick" data-id="${esc(r.id)}"${S.busy ? ' disabled' : ''}>${esc(r.customer__full_name)} · ${esc(r.amount)} บาท · ดูสลิปและตรวจสอบ</button>`).join('')}
        ${sel ? `<div class="tl-tr__sel"><p>รายการ #${esc(sel.id)} · ${esc(sel.customer__full_name)} · ${esc(sel.amount)} บาท</p>
          ${S.slip ? `<img src="${esc(S.slip)}" alt="สลิปเติมเครดิต" width="280" height="380">` : '<p class="is-sm">ยังไม่มีสลิปแนบ</p>'}
          <input data-k="ref" data-live="1" placeholder="เลขอ้างอิงการโอน / เหตุผลไม่อนุมัติ" value="${esc(S.ref)}">
          <div class="tl-tr__btns"><button type="button" data-act="topOk"${S.busy || !S.slip || !S.ref.trim() ? ' disabled' : ''}>ตรวจยอดแล้ว อนุมัติเติมเครดิต</button><button type="button" data-act="topNo"${S.busy || !S.ref.trim() ? ' disabled' : ''}>ไม่อนุมัติ</button></div></div>` : ''}
      </section>`;
    };
    render = K.mount(() => {
      let body;
      if (S.loading) body = listLoad;
      else if (S.error) body = listErr(S.error);
      else {
        const tierCls = (t) => (t === 'Platinum' ? ' is-blue' : t === 'Gold' ? ' is-amber' : '');
        const metaM = pgM.slice(S.members);
        const metaT = pgT.slice(S.txs);
        body = `<div class="tl-ms-grid">
          <div class="tl-ms-col is-7"><h3>รายชื่อยอดเงินสะสมสมาชิก (${S.members.length} รายการ)</h3>
            <div class="tl-ap-table tl-ms-tbl"><table><thead><tr><th>ลูกค้า</th><th>เบอร์โทรศัพท์</th><th>ระดับสมาชิก</th><th>วันที่ลูกค้า / สมาชิก</th><th class="is-r">ยอดเครดิตคงเหลือ</th></tr></thead>
              <tbody>${metaM.items.map((m) => `<tr><td class="tl-ap-strong">${esc(m.full_name)}</td><td class="tl-ap-medium">${esc(m.phone)}</td>
                <td><span class="tl-pill2 is-wide${tierCls(m.tier)}">${esc(m.tier)}</span></td><td>${customerDates(m)}</td>
                <td class="tl-ms-credit">฿${Number(m.credit_balance).toLocaleString()}</td></tr>`).join('')}</tbody></table>${pgM.view(metaM, { unit: 'คน', compact: true })}</div></div>
          <div class="tl-ms-col is-5"><h3>ประวัติการใช้/เติมเครดิตล่าสุด</h3>
            <div class="tl-ms-tx">${S.txs.length === 0 ? '<p class="tl-ms-tx__none">ไม่มีประวัติการทำธุรกรรมเครดิต</p>' : metaT.items.map((t) => {
              // The ledger answers "topup" for money in; the old page only knew "add" and showed every row as minus.
              const plus = t.type === 'add' || t.type === 'topup';
              return `<div class="tl-ms-tx__row"><div><span>${esc(t.full_name)} (${esc(t.phone)})</span><p>${esc(t.description)} | ${esc(t.created_at)}</p></div>
                <span class="${plus ? 'is-plus' : ''}">${plus ? '+' : '-'}฿${Number(t.amount).toLocaleString()}</span></div>`;
            }).join('')}${pgT.view(metaT, { unit: 'รายการ', showSize: false, compact: true })}</div></div>
        </div>`;
      }
      const modal = S.modal ? `<div class="tl-m2"><div class="tl-m2__box">
        <button type="button" class="tl-m2__x" data-act="close">✕</button>
        <h2>เติมเครดิตสะสมพรีเมียม</h2>
        <form class="tl-m2__form" data-form="topup">
          <div class="tl-m2__f"><label class="is-block">ค้นหาเบอร์สมาชิกลูกค้า *</label>
            <div class="tl-m2__row"><input type="text" required class="tl-m2__in" data-k="phone" value="${esc(S.phone)}" placeholder="ป้อนเบอร์โทรศัพท์ลูกค้า...">
              <button type="button" data-act="lookup"${S.searching ? ' disabled' : ''}>${S.searching ? '⏳' : 'ค้นหา'}</button></div></div>
          ${S.cust ? `<div class="tl-m2__picked"><span>✓ ลูกค้าที่เลือก: คุณ ${esc(S.cust.full_name)}</span><span>เบอร์ติดต่อ: ${esc(S.cust.phone_number)} | ระดับสมาชิก: ${esc(S.cust.membership_level_name || 'ทั่วไป')}</span></div>` : ''}
          <div class="tl-m2__grid">
            <div class="tl-m2__f"><label>ยอดซื้อเครดิตสะสม (บาท) *</label><input type="number" required class="tl-m2__in is-mono" data-k="form.amount" value="${esc(S.form.amount)}"></div>
            <div class="tl-m2__f"><label>หมายเหตุบิล</label><input type="text" class="tl-m2__in" data-k="form.description" value="${esc(S.form.description)}"></div>
          </div>
          <button type="submit" class="tl-m2__go"${S.cust ? '' : ' disabled'}>ยืนยันการเติมเงิน</button>
        </form></div></div>` : '';
      return `<div class="tl-ap is-8">
        <div class="tl-ap-head"><div><h1 class="tl-ap-h1">Membership &amp; Credits</h1><p class="tl-ap-sub">ข้อมูลยอดเงินเครดิตคงเหลือและประวัติธุรกรรมสมาชิกทั้งหมดใน SQL</p></div>
          <button type="button" class="btn btn-dark btn-sm" data-act="open">+ เติมเงินเครดิตสะสม</button></div>
        ${topupReview()}${body}${modal}</div>`;
    }, '.tl-ms-tbl, .tl-ms-tx');
    render(); load();
    if (ROLE === 'admin') api('operations').then((d) => { S.tops = (d && d.topups) || []; render(); }).catch((e) => { S.topErr = K.errText(e); render(); });
  }

  /* ---------------- Partners & Contacts ---------------- */
  function contacts() {
    const pgC = usePg(10, 'pgc');
    const pgP = usePg(10, 'pgp');
    Object.assign(S, { tab: 'contacts', contacts: [], partners: [], loading: true, error: '', selC: null, selP: null });
    // The old page read contact_id / subject / company_name / partner_id / business_type, which the
    // API never sent (ids were undefined, so read/approve/delete failed). The real fields are used here.
    const subject = (c) => c.subject || String(c.message || '').split('\n')[0];
    const load = async () => {
      S.loading = true; S.error = ''; render();
      try { S.contacts = (await api('contacts')) || []; S.partners = (await api('partners')) || []; } catch (e) { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลพาร์ทเนอร์และผู้ติดต่อได้'); }
      S.loading = false; render();
    };
    handlers.reload = load;
    handlers.tab = (b) => { S.tab = b.dataset.tab; render(); };
    handlers.openC = (b) => { S.selC = S.contacts.find((c) => String(c.id) === b.dataset.id); render(); };
    handlers.openP = (b) => { S.selP = S.partners.find((c) => String(c.id) === b.dataset.id); render(); };
    handlers.closeC = () => { S.selC = null; render(); };
    handlers.closeP = () => { S.selP = null; render(); };
    handlers.readC = async (b) => {
      const id = b.dataset.id;
      try {
        await api(`contacts/${id}`, { status: 'read' }, 'PUT');
        toast('ทำเครื่องหมายอ่านแล้วสำเร็จ', 'success');
        if (S.selC && String(S.selC.id) === id) S.selC = { ...S.selC, status: 'read' };
        load();
      } catch (e) { toast(`ทำรายการไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    };
    handlers.delC = async (b) => {
      if (!confirm('ยืนยันที่จะลบข้อความติดต่อนี้นออกจากระบบถาวร?')) return;
      try { await api(`contacts/${b.dataset.id}`, undefined, 'DELETE'); toast('ลบข้อความเรียบร้อย', 'success'); S.selC = null; load(); } catch (e) { toast(`ลบไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    };
    handlers.statusP = async (b) => {
      const id = b.dataset.id; const status = b.dataset.status;
      try {
        await api(`partners/${id}`, { status }, 'PUT');
        toast(`ปรับปรุงสถานะเป็น ${status === 'approved' ? 'อนุมัติ' : 'ปฏิเสธ'} เรียบร้อย`, 'success');
        if (S.selP && String(S.selP.id) === id) S.selP = { ...S.selP, status };
        load();
      } catch (e) { toast(`ปรับปรุงสถานะไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    };
    handlers.delP = async (b) => {
      if (!confirm('ยืนยันที่จะลบใบสมัครพาร์ทเนอร์นี้ออกจากระบบถาวร?')) return;
      try { await api(`partners/${b.dataset.id}`, undefined, 'DELETE'); toast('ลบใบสมัครเรียบร้อย', 'success'); S.selP = null; load(); } catch (e) { toast(`ลบไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    };
    const when = (v) => esc(new Date(v).toLocaleString('th-TH'));
    const pPill = (s, long) => (s === 'pending' ? `<span class="tl-ct2-pill is-amber">${long ? 'กำลังรอการตรวจสอบ' : 'PENDING'}</span>`
      : s === 'approved' ? `<span class="tl-ct2-pill is-green">${long ? 'อนุมัติเข้าร่วม' : 'APPROVED'}</span>` : `<span class="tl-ct2-pill is-red">${long ? 'ปฏิเสธใบสมัคร' : 'REJECTED'}</span>`);
    const field = (cap, val, cls) => `<div><p class="tl-m2__cap">${cap}</p><p class="tl-m2__v${cls ? ' ' + cls : ''}">${val}</p></div>`;
    render = K.mount(() => {
      let body;
      if (S.loading) body = `<div class="tl-ct2-load">${icon('loader-2', 32, 'tl-spin')}<p>กำลังดึงข้อมูล...</p></div>`;
      else if (S.error) body = `<div class="tl-ct2-err">⚠ เกิดข้อผิดพลาด: ${esc(S.error)}</div>`;
      else if (S.tab === 'contacts') {
        const metaC = pgC.slice(S.contacts);
        body = `<div class="tl-ap-table">${S.contacts.length === 0 ? `<div class="tl-ct2-empty">${icon('mail', 32)}<p>ไม่มีข้อความติดต่อเข้ามาในขณะนี้</p></div>` : `<table>
          <thead class="is-noselect"><tr><th>สถานะ</th><th>ผู้ติดต่อ</th><th>ช่องทางติดต่อ</th><th>หัวข้อ</th><th>ส่งเมื่อ</th><th class="is-r">การจัดการ</th></tr></thead>
          <tbody>${metaC.items.map((c) => `<tr class="${c.status === 'unread' ? 'is-unread' : ''}">
            <td>${c.status === 'unread' ? '<span class="tl-ct2-pill is-amber">UNREAD</span>' : '<span class="tl-ct2-pill is-grey">READ</span>'}</td>
            <td style="color:var(--n900)">${esc(c.name)}</td>
            <td class="tl-ct2-contact">${esc(c.email)} ${c.phone ? `<span>${esc(c.phone)}</span>` : ''}</td>
            <td class="tl-ct2-subj">${esc(subject(c))}</td>
            <td class="tl-ct2-date">${when(c.created_at)}</td>
            <td class="is-r tl-ct2-acts"><button type="button" class="btn btn-dark btn-sm" data-act="openC" data-id="${esc(c.id)}">เปิดอ่าน</button><button type="button" class="btn btn-outline-danger btn-sm" data-act="delC" data-id="${esc(c.id)}">ลบ</button></td></tr>`).join('')}</tbody></table>${pgC.view(metaC, { unit: 'ข้อความ' })}`}</div>`;
      } else {
        const metaP = pgP.slice(S.partners);
        body = `<div class="tl-ap-table">${S.partners.length === 0 ? `<div class="tl-ct2-empty">${icon('building-2', 32)}<p>ไม่มีใบสมัครพาร์ทเนอร์ส่งเข้ามาในขณะนี้</p></div>` : `<table>
          <thead class="is-noselect"><tr><th>สถานะ</th><th>ชื่อธุรกิจ / ร้านค้า</th><th>ผู้ติดต่อ</th><th>ช่องทางติดต่อ</th><th>ส่งเมื่อ</th><th class="is-r">การจัดการ</th></tr></thead>
          <tbody>${metaP.items.map((p) => `<tr>
            <td>${pPill(p.status)}</td><td class="tl-ct2-biz">${esc(p.business_name)}</td><td>${esc(p.contact_name)}</td>
            <td class="tl-ct2-contact">${esc(p.email)} <span>${esc(p.phone)}</span></td><td class="tl-ct2-date">${when(p.created_at)}</td>
            <td class="is-r tl-ct2-acts"><button type="button" class="btn btn-dark btn-sm" data-act="openP" data-id="${esc(p.id)}">ตรวจสอบ</button><button type="button" class="btn btn-outline-danger btn-sm" data-act="delP" data-id="${esc(p.id)}">ลบ</button></td></tr>`).join('')}</tbody></table>${pgP.view(metaP, { unit: 'ใบสมัคร' })}`}</div>`;
      }
      const c = S.selC; const p = S.selP;
      const modalC = c ? `<div class="tl-m2 is-45"><div class="tl-m2__box is-lg"><button type="button" class="tl-m2__x" data-act="closeC">✕</button>
        <h3>${icon('mail', 16)}<span>รายละเอียดการติดต่อ</span></h3>
        <div class="tl-m2__body">
          <div class="tl-m2__two">${field('ชื่อผู้ส่งติดต่อ', esc(c.name), 'is-lg')}<div><p class="tl-m2__cap">สถานะเรื่อง</p><p class="tl-m2__pillrow">${c.status === 'unread' ? '<span class="tl-ct2-pill is-amber">ยังไม่ได้อ่าน</span>' : '<span class="tl-ct2-pill is-grey">เปิดอ่านแล้ว</span>'}</p></div></div>
          <div class="tl-m2__two">${field('อีเมลติดต่อ', esc(c.email), 'is-mono')}${field('เบอร์โทรศัพท์', esc(c.phone || '-'), 'is-mono')}</div>
          <div class="tl-m2__one">${field('หัวข้อการติดต่อ', esc(subject(c)), 'is-black')}</div>
          <div class="tl-m2__one"><p class="tl-m2__cap">ข้อความ / รายละเอียด</p><div class="tl-m2__msg">${esc(c.message)}</div></div>
          <div class="tl-m2__acts">${c.status === 'unread' ? `<button type="button" class="is-dark" data-act="readC" data-id="${esc(c.id)}">ทำเครื่องหมายอ่านแล้ว</button>` : ''}<button type="button" class="is-line" data-act="delC" data-id="${esc(c.id)}">ลบข้อความนี้</button></div>
        </div></div></div>` : '';
      const modalP = p ? `<div class="tl-m2 is-45"><div class="tl-m2__box is-lg"><button type="button" class="tl-m2__x" data-act="closeP">✕</button>
        <h3>${icon('building-2', 16)}<span>รายละเอียดคำสมัครพาร์ทเนอร์</span></h3>
        <div class="tl-m2__body">
          <div class="tl-m2__two">${field('ชื่อร้านค้า / ธุรกิจ', esc(p.business_name), 'is-lg is-up')}<div><p class="tl-m2__cap">สถานะใบสมัคร</p><p class="tl-m2__pillrow">${pPill(p.status, true)}</p></div></div>
          <div class="tl-m2__two">${field('ผู้ติดต่อประสานงาน', esc(p.contact_name))}${field('เบอร์โทรศัพท์ติดต่อ', esc(p.phone), 'is-mono')}</div>
          <div class="tl-m2__two">${field('อีเมลสำหรับพาร์ทเนอร์', esc(p.email), 'is-mono')}${field('ลิงก์เว็บไซต์ / เพจร้านค้า', '-', 'is-mono is-cut')}</div>
          <div class="tl-m2__one"><p class="tl-m2__cap">ข้อเสนอหรือความต้องการอื่นเพิ่มเติม</p><div class="tl-m2__msg">${esc(p.message || 'ไม่มีโน้ตเพิ่มเติม')}</div></div>
          <div class="tl-m2__acts">${p.status === 'pending' ? `<button type="button" class="is-green" data-act="statusP" data-status="approved" data-id="${esc(p.id)}">อนุมัติพาร์ทเนอร์</button><button type="button" class="is-line is-red2" data-act="statusP" data-status="rejected" data-id="${esc(p.id)}">ปฏิเสธใบสมัคร</button>` : ''}<button type="button" class="is-ghost" data-act="delP" data-id="${esc(p.id)}">ลบใบสมัครนี้</button></div>
        </div></div></div>` : '';
      return `<div class="tl-ap tl-ct2">
        <div class="tl-ap-head"><div><h1 class="tl-ap-h1">Inquiries &amp; Applications</h1><p class="tl-ap-sub" style="font-weight:700">ข้อมูลการติดต่อทั่วไปและใบสมัครเข้าร่วมเป็นพาร์ทเนอร์ร้านค้า</p></div>
          <button type="button" class="btn btn-outline-dark btn-sm" data-act="reload" ${S.loading ? 'disabled' : ''}>${S.loading ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 14)}<span>รีเฟรชข้อมูล</span></button></div>
        <div class="tl-ct2-tabs"><button type="button" class="${S.tab === 'contacts' ? 'is-on' : ''}" data-act="tab" data-tab="contacts">${icon('message-square', 16)}<span>ข้อความติดต่อทั่วไป (${S.contacts.length})</span></button>
          <button type="button" class="${S.tab === 'partners' ? 'is-on' : ''}" data-act="tab" data-tab="partners">${icon('building-2', 16)}<span>ใบสมัครพาร์ทเนอร์ (${S.partners.length})</span></button></div>
        ${body}${modalC}${modalP}</div>`;
    }, '.tl-ap-table');
    render(); load();
  }

  /* ---------------- Settings: Users ---------------- */
  function users() {
    const pg = usePg(10, 'pgu');
    const blank = () => ({ username: '', password: '', full_name: '', email: '', phone: '', role: 'front', line_user_id: '' });
    Object.assign(S, { rows: [], loading: true, error: '', modal: false, edit: false, id: null, form: blank() });
    const load = async () => {
      S.loading = true; render();
      try { S.rows = (await api('users')) || []; } catch (e) { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลพนักงานขายได้'); }
      S.loading = false; render();
    };
    handlers.add = () => { S.edit = false; S.id = null; S.form = blank(); S.modal = true; render(); };
    handlers.edit = (b) => {
      const u = S.rows.find((x) => String(x.user_id) === b.dataset.id);
      S.edit = true; S.id = u.user_id;
      S.form = { username: u.username, password: '', full_name: u.full_name, email: u.email || '', phone: u.phone || '', role: u.role, line_user_id: u.line_user_id || '' };
      S.modal = true; render();
    };
    handlers.close = () => { S.modal = false; render(); };
    handlers.del = async (b) => {
      if (!confirm('คุณแน่ใจว่าต้องการลบพนักงานรายนี้ออกจากระบบ?')) return;
      try { await api(`users/${b.dataset.id}`, undefined, 'DELETE'); toast('ลบข้อมูลเรียบร้อย!', 'success'); load(); } catch (e) { toast(`ลบไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    };
    handlers['submit:user'] = async () => {
      try {
        if (S.edit && S.id) { await api(`users/${S.id}`, S.form, 'PUT'); toast('แก้ไขข้อมูลพนักงานสำเร็จ!', 'success'); }
        else { await api('users', S.form); toast('เพิ่มพนักงานสำเร็จ!', 'success'); }
        S.modal = false; render(); load();
      } catch (e) { toast(`ทำรายการไม่สำเร็จ: ${K.errText(e)}`, 'error'); }
    };
    render = K.mount(() => {
      const meta = pg.slice(S.rows);
      let body;
      if (S.loading) body = listLoad;
      else if (S.error) body = listErr(S.error);
      else {
        body = `<div class="tl-ap-table"><div class="tl-ap-table__x"><table><thead><tr><th>ID</th><th>ชื่อพนักงาน</th><th>ตำแหน่ง</th><th>Username</th><th>อีเมล</th><th>สถานะ</th><th class="is-r">การกระทำ</th></tr></thead>
          <tbody>${meta.items.map((u) => `<tr><td style="color:var(--n950)">#${esc(u.user_id)}</td><td>${esc(u.full_name)}</td><td class="tl-ap-medium tl-ap-muted tl-ap-cap">${esc(u.role)}</td>
            <td>${esc(u.username)}</td><td class="tl-mono">${esc(u.email || '-')}</td>
            <td><span class="tl-ap-pill is-green">${esc(u.status)}</span></td>
            <td class="is-r tl-us-acts"><button type="button" class="btn btn-outline-dark btn-sm" data-act="edit" data-id="${esc(u.user_id)}">แก้ไข</button><button type="button" class="btn btn-outline-danger btn-sm" data-act="del" data-id="${esc(u.user_id)}">ลบ</button></td></tr>`).join('')}</tbody></table></div>${pg.view(meta, { unit: 'คน' })}</div>`;
      }
      const f = S.form;
      const opt = (v, l) => `<option value="${v}"${f.role === v ? ' selected' : ''}>${l}</option>`;
      const modal = S.modal ? `<div class="tl-m2"><div class="tl-m2__box"><button type="button" class="tl-m2__x" data-act="close">✕</button>
        <h2>${S.edit ? 'แก้ไขพนักงาน' : 'เพิ่มพนักงานใหม่'}</h2>
        <form class="tl-m2__form" data-form="user">
          <div class="tl-m2__f"><label>ชื่อ-นามสกุล *</label><input type="text" required class="tl-m2__in" data-k="form.full_name" value="${esc(f.full_name)}"></div>
          <div class="tl-m2__grid">
            <div class="tl-m2__f"><label>Username *</label><input type="text" required class="tl-m2__in" data-k="form.username" value="${esc(f.username)}"${S.edit ? ' disabled' : ''}></div>
            <div class="tl-m2__f"><label>${S.edit ? 'รหัสผ่านใหม่ (ว่างไว้ถ้าไม่แก้)' : 'รหัสผ่าน *'}</label><input type="password" class="tl-m2__in" data-k="form.password" value="${esc(f.password)}"${S.edit ? '' : ' required'} autocomplete="new-password"></div>
          </div>
          <div class="tl-m2__grid">
            <div class="tl-m2__f"><label>อีเมล</label><input type="email" class="tl-m2__in" data-k="form.email" value="${esc(f.email)}"></div>
            <div class="tl-m2__f"><label>ตำแหน่ง (Role)</label><select class="tl-m2__in is-bold" data-k="form.role">${opt('front', 'Front Counter (ฝ่ายขาย)')}${opt('expert', 'Expert Specialist (นักตรวจ)')}${opt('manager', 'Manager (ผู้จัดการ)')}${opt('admin', 'System Admin (ผู้ดูแลระบบ)')}</select></div>
          </div>
          <div class="tl-m2__f"><label>เบอร์โทรศัพท์</label><input type="text" class="tl-m2__in" data-k="form.phone" value="${esc(f.phone)}"></div>
          <div class="tl-m2__f"><label>LINE User ID (รับแจ้งเตือนงานทาง LINE)</label><input type="text" class="tl-m2__in is-mono" data-k="form.line_user_id" value="${esc(f.line_user_id)}" placeholder="Uxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"></div>
          <button type="submit" class="tl-m2__go">${S.edit ? 'บันทึกการแก้ไข' : 'สร้างบัญชีพนักงาน'}</button>
        </form></div></div>` : '';
      return `<div class="tl-ap"><div class="tl-ap-head"><div><h1 class="tl-ap-h1">User Management</h1><p class="tl-ap-sub">จัดการข้อมูลพนักงานขายและเจ้าหน้าที่วิเคราะห์ระบบหน้าร้าน</p></div>
        <button type="button" class="btn btn-dark btn-sm" data-act="add">+ เพิ่มพนักงาน</button></div>${body}${modal}</div>`;
    });
    render(); load();
  }

  /* ---------------- Settings: Services & Pricing ---------------- */
  function pricing() {
    const pg = usePg(10, 'pgr');
    const NAMES = { cert_15d: 'ใบรับรอง 15 วัน + แท็ก', cert_90d: 'ใบรับรอง 90 วัน + แท็ก', photo_review: 'Photo Review' };
    const empty = () => ({ package: 'cert_15d', category: 'Bag', brand: '', member_tier: 'general', amount: '' });
    Object.assign(S, { config: null, rate: empty(), busy: false, error: '', notice: '', editing: false, brands: [], brandName: '' });
    const save = async (body) => {
      S.busy = true; S.error = ''; S.notice = ''; render();
      try { S.config = await api('settings/checkout', body, 'PUT'); S.notice = 'บันทึกแล้ว ราคาใหม่นี้ใช้กับรายการใหม่เท่านั้น'; S.editing = false; } catch (e) { S.error = K.errText(e, 'บันทึกไม่สำเร็จ'); }
      S.busy = false; render();
    };
    handlers.addRate = () => { S.rate = empty(); S.editing = true; render(); };
    handlers.editRate = (b) => {
      const r = S.config.rates.find((x) => String(x.id) === b.dataset.id);
      S.rate = { package: r.package_id, category: r.category, brand: r.brand, member_tier: r.member_tier, amount: r.amount }; S.editing = true; render();
    };
    handlers.delRate = async (b) => {
      const r = S.config.rates.find((x) => String(x.id) === b.dataset.id);
      if (!window.confirm(`ต้องการลบราคาของ ${r.brand} (${r.category}) ออกจากระบบ?`)) return;
      await save({ delete_rate_id: r.id });
    };
    handlers.saveRate = () => save({ rate: S.rate });
    handlers.cancelRate = () => { S.editing = false; render(); };
    handlers.savePolicy = () => save(S.config.policy);
    handlers.addBrand = async () => {
      S.busy = true; S.error = ''; render();
      try { await api('brands', { brand_name: S.brandName.trim() }); S.brands = await api('brands'); S.brandName = ''; S.notice = 'เพิ่มแบรนด์เรียบร้อย'; } catch (e) { S.error = K.errText(e, 'บันทึกไม่สำเร็จ'); }
      S.busy = false; render();
    };
    handlers.delBrand = async (b) => {
      const name = b.dataset.name;
      if (!window.confirm(`ลบแบรนด์ ${name} จากรายชื่อรับตรวจ?`)) return;
      S.busy = true; S.error = ''; S.notice = ''; render();
      try { await api(`brands/${b.dataset.id}`, undefined, 'DELETE'); S.brands = await api('brands'); S.notice = `ลบแบรนด์ ${name} เรียบร้อย`; } catch (e) { S.error = K.errText(e, 'ลบไม่สำเร็จ'); }
      S.busy = false; render();
    };
    root.addEventListener('change', (e) => {
      // Policy selects/inputs are bound by hand: VAT select maps to a boolean.
      if (e.target.dataset.vat !== undefined) { S.config.policy.prices_include_vat = e.target.value === 'inclusive'; render(); }
    });
    render = K.mount(() => {
      const c = S.config; const r = S.rate;
      const sel = (k, opts) => `<select class="tl-pr-in" data-k="rate.${k}">${opts.map(([v, l]) => `<option value="${esc(v)}"${r[k] === v ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`;
      let sets = '';
      if (c) {
        const rows = c.rates.filter((x) => !['silver', 'gold', 'platinum', '5pct', '15pct'].includes(String(x.member_tier).toLowerCase()));
        const metaR = pg.slice(rows);
        sets = `<fieldset class="tl-pr-set"${S.busy ? ' disabled' : ''}>
          <section class="tl-pr-sec"><div class="tl-pr-sec__head"><h2>ราคาบริการตามประเภท แบรนด์ และสมาชิก</h2><button type="button" class="btn btn-dark btn-sm" data-act="addRate">+ เพิ่มราคา</button></div>
            <p class="tl-pr-sec__note">ทั่วไปและ Silver ราคาเท่ากัน · Gold ลด 5% · Platinum ลด 15% จากราคาทั่วไป · Partner ใช้ราคาแยกตามเดิม · Photo Review 500 บาท ไม่หักส่วนลดสมาชิก</p>
            <div class="tl-pr-tbl"><table><thead><tr>${['บริการ', 'ประเภท', 'แบรนด์', 'สมาชิก', 'ราคา (บาท)', 'จัดการ'].map((x) => `<th>${x}</th>`).join('')}</tr></thead>
              <tbody>${metaR.items.map((x) => `<tr><td>${esc(NAMES[x.package_id] || x.package_id)}</td><td>${esc(x.category)}</td><td>${esc(x.brand)}</td><td>${esc(x.member_tier)}</td>
                <td>${Number(x.amount).toLocaleString('th-TH', { minimumFractionDigits: 2 })}</td>
                <td class="is-acts"><button type="button" class="btn btn-outline-primary btn-sm" data-act="editRate" data-id="${esc(x.id)}">แก้ไข</button><button type="button" class="btn btn-outline-danger btn-sm" data-act="delRate" data-id="${esc(x.id)}">ลบ</button></td></tr>`).join('')}</tbody></table>
              ${pg.view(metaR, { unit: 'รายการ' })}
              ${!c.rates.length ? '<p>ยังไม่มีตารางราคา กดเพิ่มราคาเพื่อให้ระบบคำนวณอัตโนมัติ</p>' : ''}</div>
            ${S.editing ? `<div class="tl-pr-edit"><h3>เพิ่ม / แก้ไขราคา</h3><div class="tl-pr-grid">
              <label>บริการ${sel('package', [['cert_15d', 'ใบรับรอง 15 วัน + แท็ก'], ['cert_90d', 'ใบรับรอง 90 วัน + แท็ก']])}</label>
              <label>ประเภท${sel('category', ['Bag', 'Clothes', 'Shoes', 'Accessories', 'Watch'].map((x) => [x, x]))}</label>
              <label>แบรนด์<input class="tl-pr-in" data-k="rate.brand" data-live="1" value="${esc(r.brand)}"></label>
              <label>ระดับสมาชิก${sel('member_tier', ['general', 'partner', 'corporate'].map((x) => [x, x]))}</label>
              <label>ราคาตามระดับสมาชิก<input class="tl-pr-in" type="number" min="0" step="0.01" data-k="rate.amount" data-live="1" value="${esc(r.amount)}"></label>
            </div><p class="tl-pr-note">กรอกราคาทั่วไปเป็นฐาน ระบบคำนวณ Silver, Gold และ Platinum ให้อัตโนมัติ ส่วน Partner และ Corporate ใช้ราคาที่กำหนดแยก</p>
            <div class="tl-pr-acts"><button type="button" class="tl-pr-btn" data-act="saveRate"${!String(r.brand).trim() || !String(r.member_tier).trim() || r.amount === '' ? ' disabled' : ''}>บันทึกราคา</button><button type="button" data-act="cancelRate">ยกเลิก</button></div></div>` : ''}
          </section>
          <section class="tl-pr-sec is-sp"><h2>การคำนวณยอดที่เคาน์เตอร์และออนไลน์</h2><div class="tl-pr-two">
            <label>ราคาบริการในตาราง<select class="tl-pr-in" data-vat="1"><option value="inclusive"${c.policy.prices_include_vat ? ' selected' : ''}>รวม VAT 7% แล้ว</option><option value="exclusive"${c.policy.prices_include_vat ? '' : ' selected'}>ยังไม่รวม VAT 7% (บวกเพิ่มตอนสรุปยอด)</option></select></label>
            <label>ค่าจัดส่งคืนมาตรฐาน (บาท)<input class="tl-pr-in" type="number" min="0" step="0.01" data-k="config.policy.shipping_fee" value="${esc(c.policy.shipping_fee)}"></label></div>
            <label class="tl-pr-check"><input type="checkbox" data-k="config.policy.shipping_taxable"${c.policy.shipping_taxable ? ' checked' : ''}>คำนวณ VAT บนค่าจัดส่งด้วย</label>
            <label class="tl-pr-check"><input type="checkbox" data-k="config.policy.approved"${c.policy.approved ? ' checked' : ''}>เปิดใช้ราคาที่ตรวจสอบแล้วสำหรับรับงาน</label>
            <p class="tl-pr-note">รับคืนที่สาขาและ Photo Review ไม่มีค่าจัดส่ง ไม่เปลี่ยนยอดของงานที่บันทึกแล้ว</p>
            <button type="button" class="tl-pr-btn" data-act="savePolicy">บันทึกการคำนวณราคา</button></section>
          <section class="tl-pr-sec is-sp"><h2>แบรนด์รับตรวจ</h2><div class="tl-pr-brand"><input aria-label="ชื่อแบรนด์ใหม่" class="tl-pr-in" data-k="brandName" data-live="1" value="${esc(S.brandName)}" placeholder="ชื่อแบรนด์">
              <button type="button" class="tl-pr-btn" data-act="addBrand"${S.brandName.trim() ? '' : ' disabled'}>เพิ่มแบรนด์</button></div>
            <div class="tl-pr-chips">${S.brands.map((b) => `<span>${esc(b.brand_name)}<button type="button" aria-label="ลบแบรนด์ ${esc(b.brand_name)}" data-act="delBrand" data-id="${esc(b.brand_id)}" data-name="${esc(b.brand_name)}">×</button></span>`).join('')}</div></section>
        </fieldset>`;
      }
      return `<div class="tl-ap is-5 is-max6"><header class="tl-pr-head"><h1>Services &amp; Pricing</h1><p>ตารางราคาที่ใช้ร่วมกันใน Walk-in และจองออนไลน์</p></header>
        ${S.error ? `<p role="alert" class="tl-pr-alert">${esc(S.error)}</p>` : ''}${S.notice ? `<p role="status" class="tl-pr-alert is-ok">${esc(S.notice)}</p>` : ''}${sets}</div>`;
    }, '.tl-pr-tbl');
    render();
    api('brands').then((b) => { S.brands = b || []; render(); }).catch((e) => { S.error = K.errText(e); render(); });
    api('settings/checkout').then((d) => { S.config = d; render(); }).catch((e) => { S.error = K.errText(e); render(); });
  }

  /* ---------------- Settings: Promo Codes ---------------- */
  function promos() {
    const pg = usePg(10, 'pgpr');
    const empty = () => ({ code: '', description: '', discount_type: 'fixed', discount_value: '', min_spend: '0.00', max_discount: '', valid_from: '', valid_to: '', usage_limit: '', is_active: true });
    Object.assign(S, { promos: [], busy: false, error: '', notice: '', editingId: null, show: false, form: empty() });
    const load = async () => {
      S.busy = true; S.error = ''; render();
      try { S.promos = (await api('promo-codes')) || []; } catch (e) { S.error = K.errText(e, 'ไม่สามารถดึงข้อมูลโค้ดส่วนลดได้'); }
      S.busy = false; render();
    };
    handlers.reload = load;
    handlers.new = () => { S.editingId = null; S.form = empty(); S.show = true; render(); };
    handlers.first = () => { S.show = true; render(); };
    handlers.close = () => { S.show = false; render(); };
    handlers.save = async () => {
      const f = S.form;
      if (!f.code.trim()) { S.error = 'กรุณาระบุรหัสโค้ดส่วนลด'; render(); return; }
      if (!f.discount_value || parseFloat(f.discount_value) <= 0) { S.error = 'กรุณาระบูลดราคา/มูลค่าส่วนลดให้ถูกต้อง'; render(); return; }
      S.busy = true; S.error = ''; S.notice = ''; render();
      const payload = {
        ...f, code: f.code.trim().toUpperCase(), discount_value: parseFloat(f.discount_value),
        min_spend: f.min_spend ? parseFloat(f.min_spend) : 0, max_discount: f.max_discount ? parseFloat(f.max_discount) : null,
        usage_limit: f.usage_limit ? parseInt(f.usage_limit, 10) : null,
        valid_from: f.valid_from ? new Date(f.valid_from).toISOString() : null, valid_to: f.valid_to ? new Date(f.valid_to).toISOString() : null,
      };
      try {
        if (S.editingId) { await api(`promo-codes/${S.editingId}`, payload, 'PUT'); S.notice = `อัปเดตโค้ดส่วนลด ${payload.code} สำเร็จ`; }
        else { await api('promo-codes', payload, 'POST'); S.notice = `สร้างโค้ดส่วนลด ${payload.code} ใหม่เรียบร้อยแล้ว`; }
        S.show = false; S.editingId = null; S.form = empty();
        S.busy = false; await load();
      } catch (e) { S.error = K.errText(e, 'บันทึกข้อมูลไม่สำเร็จ'); }
      S.busy = false; render();
    };
    const find = (b) => S.promos.find((x) => String(x.id) === b.dataset.id);
    handlers.edit = (b) => {
      const p = find(b);
      S.editingId = p.id;
      S.form = {
        code: p.code, description: p.description || '', discount_type: p.discount_type, discount_value: p.discount_value, min_spend: p.min_spend || '0.00',
        max_discount: p.max_discount || '', valid_from: p.valid_from ? p.valid_from.substring(0, 16) : '', valid_to: p.valid_to ? p.valid_to.substring(0, 16) : '',
        usage_limit: p.usage_limit !== null ? String(p.usage_limit) : '', is_active: p.is_active,
      };
      S.show = true; render();
    };
    handlers.del = async (b) => {
      const p = find(b);
      const what = p.used_count > 0 ? 'ยกเลิกการใช้งาน (Deactivate)' : 'ลบรายการ';
      if (!window.confirm(`คุณต้องการ${what} โค้ดส่วนลด "${p.code}" หรือไม่?`)) return;
      S.busy = true; S.error = ''; S.notice = ''; render();
      try { const res = await api(`promo-codes/${p.id}`, undefined, 'DELETE'); S.notice = (res && res.message) || 'ดำเนินการเรียบร้อย'; S.busy = false; await load(); } catch (e) { S.error = K.errText(e, 'เกิดข้อผิดพลาดในการลบโค้ดส่วนลด'); }
      S.busy = false; render();
    };
    handlers.toggle = async (b) => {
      const p = find(b);
      S.busy = true; S.error = ''; S.notice = ''; render();
      try {
        await api(`promo-codes/${p.id}`, { is_active: !p.is_active }, 'PUT');
        S.notice = `เปลี่ยนสถานะโค้ดส่วนลด ${p.code} เป็น ${!p.is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'} แล้ว`;
        S.busy = false; await load();
      } catch (e) { S.error = K.errText(e, 'เกิดข้อผิดพลาดในการเปลี่ยนสถานะ'); }
      S.busy = false; render();
    };
    render = K.mount(() => {
      const f = S.form;
      const inp = (k, attrs, cls) => `<input class="tl-pc-in${cls || ''}" data-k="form.${k}" value="${esc(f[k])}" ${attrs}>`;
      const form = S.show ? `<div class="tl-pc-form"><div class="tl-pc-form__head"><h3>${S.editingId ? `แก้ไขโค้ดส่วนลด: ${esc(f.code)}` : 'สร้างโค้ดส่วนลดใหม่ (Create Promo Code)'}</h3><button type="button" data-act="close">✕ ปิด</button></div>
        <div class="tl-pc-grid">
          <label><span>รหัสส่วนลด (Promo Code) *</span>${inp('code', 'type="text" data-upper="1" placeholder="เช่น PROMO1000, WELCOME100" data-live="1"', ' is-code')}</label>
          <label><span>ประเภทส่วนลด (Discount Type) *</span><select class="tl-pc-in" data-k="form.discount_type"><option value="fixed"${f.discount_type === 'fixed' ? ' selected' : ''}>จำนวนเงินคงที่ (Fixed THB)</option><option value="percentage"${f.discount_type === 'percentage' ? ' selected' : ''}>เปอร์เซ็นต์ (Percentage %)</option></select></label>
          <label><span>มูลค่าส่วนลด (${f.discount_type === 'fixed' ? 'บาท' : '%'}) *</span>${inp('discount_value', `type="number" min="0" step="0.01" placeholder="${f.discount_type === 'fixed' ? '1000' : '15'}"`)}</label>
          <label><span>ยอดขั้นต่ำที่ใช้ได้ (Min Spend THB)</span>${inp('min_spend', 'type="number" min="0" step="0.01" placeholder="0.00"')}</label>
          ${f.discount_type === 'percentage' ? `<label><span>ส่วนลดสูงสุด (Max Discount THB)</span>${inp('max_discount', 'type="number" min="0" step="0.01" placeholder="เช่น 2000"')}</label>` : ''}
          <label><span>จำกัดจำนวนสิทธิ์รวม (Usage Limit)</span>${inp('usage_limit', 'type="number" min="1" placeholder="ไม่จำกัด (เว้นว่างไว้)"')}</label>
          <label class="is-wide"><span>คำอธิบาย / รายละเอียดโปรโมชัน</span>${inp('description', 'type="text" placeholder="เช่น ส่วนลดพิเศษ 1,000 บาท สำหรับโปรออนไลน์"')}</label>
          <label><span>เริ่มใช้งาน (Valid From)</span>${inp('valid_from', 'type="datetime-local"')}</label>
          <label><span>หมดอายุ (Valid To)</span>${inp('valid_to', 'type="datetime-local"')}</label>
          <label class="is-check"><input type="checkbox" data-k="form.is_active"${f.is_active ? ' checked' : ''}><span>เปิดใช้งานโค้ดส่วนลดนี้ทันที (Active)</span></label>
        </div>
        <div class="tl-pc-form__foot"><button type="button" class="btn btn-outline-secondary btn-sm" data-act="close">ยกเลิก</button><button type="button" class="btn btn-dark btn-sm" data-act="save"${S.busy ? ' disabled' : ''}>${S.busy ? '<span class="spinner-border spinner-border-sm"></span> กำลังบันทึก...' : S.editingId ? 'บันทึกการแก้ไข' : 'สร้างโค้ดส่วนลด'}</button></div></div>` : '';
      const now = new Date();
      const meta = pg.slice(S.promos);
      const rows = meta.items.map((p) => {
        const expired = p.valid_to && new Date(p.valid_to) < now;
        const st = expired ? `<span class="tl-pc-st">${icon('x-circle', 12)} หมดอายุ</span>` : p.is_active ? `<span class="tl-pc-st is-on">${icon('check-circle-2', 12)} เปิดใช้งาน</span>` : `<span class="tl-pc-st is-off">${icon('x-circle', 12)} ปิดใช้งาน</span>`;
        const val = p.discount_type === 'fixed' ? `฿${parseFloat(p.discount_value).toLocaleString('th-TH', { minimumFractionDigits: 2 })}`
          : `${esc(p.discount_value)}% ${p.max_discount ? `(สูงสุด ฿${parseFloat(p.max_discount).toLocaleString()})` : ''}`;
        return `<tr><td class="tl-pc-code"><div><span>${esc(p.code)}</span>${p.description ? `<p>${esc(p.description)}</p>` : ''}</div></td>
          <td class="tl-pc-type">${p.discount_type === 'fixed' ? 'บาท (Fixed)' : 'เปอร์เซ็นต์ (%)'}</td><td class="tl-pc-val">${val}</td>
          <td class="tl-pc-min">${parseFloat(p.min_spend) > 0 ? `฿${parseFloat(p.min_spend).toLocaleString()}` : 'ไม่มีขั้นต่ำ'}</td>
          <td class="tl-pc-use"><b>${esc(p.used_count)}</b><span> / ${p.usage_limit !== null ? esc(p.usage_limit) : '∞'}</span></td><td>${st}</td>
          <td class="is-r tl-pc-acts"><button type="button" class="btn btn-outline-secondary btn-sm" data-act="toggle" data-id="${esc(p.id)}">${p.is_active ? 'ปิด' : 'เปิด'}</button><button type="button" class="btn btn-outline-primary btn-sm" data-act="edit" data-id="${esc(p.id)}">แก้ไข</button><button type="button" class="btn btn-outline-danger btn-sm" data-act="del" data-id="${esc(p.id)}">ลบ</button></td></tr>`;
      }).join('');
      return `<div class="tl-ap is-max6">
        <header class="tl-pc-head"><div><div class="tl-pc-head__t">${icon('tag', 24)}<h1>จัดการโค้ดส่วนลด / Promo Codes</h1></div><p>ระบบจัดการคูปองและโค้ดส่วนลด (Vouchers) สำหรับการจองคิวออนไลน์และบริการ Walk-in</p></div>
          <button type="button" class="btn btn-dark btn-sm" data-act="new">${icon('plus', 15)}<span>สร้างโค้ดส่วนลดใหม่</span></button></header>
        ${S.error ? `<div class="tl-pc-alert">${icon('alert-circle', 18)}<span>${esc(S.error)}</span></div>` : ''}
        ${S.notice ? `<div class="tl-pc-alert is-ok">${icon('check-circle-2', 18)}<span>${esc(S.notice)}</span></div>` : ''}
        ${form}
        <section class="tl-pc-list"><div class="tl-pc-list__head"><h2>รายการโค้ดส่วนลดทั้งหมด (${S.promos.length})</h2><button type="button" class="btn btn-outline-dark btn-sm" data-act="reload"${S.busy ? ' disabled' : ''}>${S.busy ? '<span class="spinner-border spinner-border-sm"></span>' : icon('refresh-cw', 14)}<span>รีเฟรช</span></button></div>
          <div class="tl-pc-tbl"><table><thead><tr><th>รหัสโค้ด</th><th>ประเภท</th><th>มูลค่าส่วนลด</th><th>ยอดขั้นต่ำ</th><th>การใช้งาน (ใช้แล้ว / จำกัด)</th><th>สถานะ</th><th class="is-r">จัดการ</th></tr></thead><tbody>${rows}</tbody></table>
          ${pg.view(meta, { unit: 'โค้ด' })}
          ${!S.promos.length && !S.busy ? `<div class="tl-pc-empty">${icon('tag', 32)}<p>ยังไม่มีรายการโค้ดส่วนลดในระบบ</p><button type="button" class="btn btn-dark btn-sm" data-act="first">+ สร้างโค้ดส่วนลดแรก</button></div>` : ''}</div></section>
      </div>`;
    }, '.tl-pc-tbl');
    render(); load();
  }

  /* ---------------- Settings: System ---------------- */
  function system() {
    root.innerHTML = `<div class="tl-ap"><div><h1 class="tl-ap-h1">System Settings</h1><p class="tl-ap-sub">ข้อมูลการกำหนดค่าเซิร์ฟเวอร์ระบบความปลอดภัยและการจัดการพิกัดความลับ</p></div>
      <div class="tl-sys"><h3>ความปลอดภัยและเครือข่าย</h3><div class="tl-sys__rows">
        <div><span>การปกป้องเส้นทางหลังบ้าน (Admin Path Cloaking)</span><span class="tl-sys__pill">เปิดใช้งาน (Active)</span></div>
        <div><span>พิกัดความปลอดภัยที่เปิดใช้อยู่ (Cloaked Slug)</span><code>/authenzs/administator</code></div>
        <div><span>การสื่อสารระบบ API หลังบ้าน (PHP MVC XAMPP)</span><code>${esc(root.dataset.apiBase || '')}</code></div>
      </div></div></div>`;
  }

  ({ dashboard, analytics, reports, customers, membership, contacts, users, pricing, promos, system }[PAGE] || (() => {}))();
})();
