/*
 * Small helpers shared by the back-office, expert and Lab Cam pages (no build step, no CDN).
 *   const K = TLKit(rootElement);   K.esc, K.icon, K.api, K.mount(view) -> render()
 */
(function () {
  'use strict';

  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const thaiMonths = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

  /** "01 ธ.ค. 2569 14:05" in the browser's time zone, like the old formatDateThai(). */
  function thaiDateTime(dt) {
    if (!dt) return '-';
    const d = new Date(dt);
    if (isNaN(d.getTime())) return dt;
    const p = (n) => String(n).padStart(2, '0');
    return `${p(d.getDate())} ${thaiMonths[d.getMonth()]} ${d.getFullYear() + 543} ${p(d.getHours())}:${p(d.getMinutes())}`;
  }

  /** Bangkok calendar day (YYYY-MM-DD) of a value, as RecordFilters' day(). */
  function bangkokDay(value) {
    if (!value) return '';
    const text = String(value);
    if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return text;
    const date = new Date(text);
    if (Number.isNaN(date.getTime())) return '';
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Bangkok', year: 'numeric', month: '2-digit', day: '2-digit' }).format(date);
  }

  /** Old components/workflow/RecordFilters (useRecordFilters + <RecordFilters/>). */
  function recordFilters(dateField) {
    const f = { search: '', brand: '', from: '', to: '' };
    f.matches = (row) => {
      const query = f.search.trim().toLocaleLowerCase();
      const text = ['job_id', 'booking_id', 'certificate_id', 'cert_id', 'customer_name', 'brand_name', 'brand'].map((k) => String(row[k] ?? '')).join(' ').toLocaleLowerCase();
      const date = bangkokDay(row[dateField]);
      return (!query || text.includes(query))
        && (!f.brand.trim() || String(row.brand_name || row.brand || '').toLocaleLowerCase().includes(f.brand.trim().toLocaleLowerCase()))
        && (!f.from || (!!date && date >= f.from)) && (!f.to || (!!date && date <= f.to));
    };
    f.view = (dateLabel, count, total, unit = 'รายการ') => `<section class="tl-rf">
    <div class="tl-rf__grid">
      <label>ค้นหาชื่อลูกค้า / เลข Job, Booking, Certificate<input data-k="rf.search" value="${esc(f.search)}" placeholder="ชื่อหรือเลขรายการ"></label>
      <label>แบรนด์<input data-k="rf.brand" value="${esc(f.brand)}" placeholder="ชื่อแบรนด์"></label>
      <label>${esc(dateLabel)} ตั้งแต่<input type="date" data-k="rf.from" value="${esc(f.from)}"${f.to ? ` max="${esc(f.to)}"` : ''}></label>
      <label>ถึงวันที่<input type="date" data-k="rf.to" value="${esc(f.to)}"${f.from ? ` min="${esc(f.from)}"` : ''}></label>
    </div>
    <div class="tl-rf__foot"><span>พบ ${count.toLocaleString('th-TH')} ${esc(unit)} จากทั้งหมด ${total.toLocaleString('th-TH')} ${esc(unit)}</span><button type="button" class="btn btn-sm btn-outline-secondary" data-act="rf-clear">ล้างการค้นหา</button></div>
    ${f.from && f.to && f.from > f.to ? '<p role="alert" class="tl-rf__err">วันที่เริ่มต้นต้องไม่เกินวันที่สิ้นสุด</p>' : ''}
  </section>`;
    f.clear = () => { f.search = ''; f.brand = ''; f.from = ''; f.to = ''; };
    return f;
  }

  /** Old components/workflow/CustomerContact. */
  function customerContact(c, icon) {
    const phone = c.customer_phone ? `<a href="tel:${esc(String(c.customer_phone).replace(/[^+\d]/g, ''))}">${esc(c.customer_phone)}</a>` : 'ไม่ได้ระบุ';
    const email = c.customer_email ? `<a class="is-break" href="mailto:${esc(c.customer_email)}">${esc(c.customer_email)}</a>` : 'ไม่ได้ระบุ';
    return `<details class="tl-cc"><summary>${icon('user-round', 14, 'tl-cc__i')}${esc(c.customer_name || 'ข้อมูลลูกค้า')} · ดูข้อมูลติดต่อ</summary><dl>
      <div><dt>ชื่อ</dt><dd>${esc(c.customer_name || 'ไม่ได้ระบุ')}</dd></div>
      <div><dt>โทรศัพท์</dt><dd>${phone}</dd></div>
      <div><dt>อีเมล</dt><dd>${email}</dd></div>
      <div><dt>LINE ID</dt><dd class="is-break">${esc(c.customer_line || 'ไม่ได้ระบุ')}</dd></div>
    </dl></details>`;
  }

  /** Old lib/inspection-result.ts */
  function inspectionResult(result, certificateStatus) {
    if (certificateStatus === 'revoked') return { label: 'ระงับ (Revoked)', tone: 'red' };
    if (certificateStatus === 'expired') return { label: 'หมดอายุ (Expired)', tone: 'amber' };
    if (result === 'fake') return { label: 'NOT AUTHENTICATED – ไม่ผ่านเกณฑ์การรับรองความแท้', tone: 'red' };
    if (result === 'inconclusive') return { label: 'UNABLE TO AUTHENTICATE – ข้อมูลหรือผลตรวจไม่เพียงพอที่จะสรุป', tone: 'amber' };
    if (result === 'authentic') return { label: 'AUTHENTIC – ผ่านเกณฑ์', tone: 'green' };
    return { label: 'ยังไม่มีผลตรวจ', tone: 'neutral' };
  }

  /** Error text like the old lib/api.ts (detail, error or message of the JSON answer). */
  function errText(e, fallback) {
    const d = e && e.data;
    if (d && typeof d === 'object') {
      const m = d.detail || d.error || d.message;
      if (typeof m === 'string' && m) return m;
      if (Array.isArray(m)) return m.join(' • ');
    }
    if (typeof d === 'string' && d && !/^\s*</.test(d)) return d;
    return (e && e.message) || fallback || 'ทำรายการไม่สำเร็จ';
  }

  /** Reusable Bootstrap 5.3 paginator for client-side/Ajax lists. */
  function paginator(defaultPerPage = 10, key = 'pg') {
    const p = { page: 1, perPage: defaultPerPage };
    p.reset = () => { p.page = 1; };
    p.slice = (rows) => {
      const list = Array.isArray(rows) ? rows : [];
      const total = list.length;
      const perPage = Math.max(1, Number(p.perPage) || defaultPerPage);
      const totalPages = Math.max(1, Math.ceil(total / perPage));
      if (p.page > totalPages) p.page = totalPages;
      if (p.page < 1) p.page = 1;
      const offset = (p.page - 1) * perPage;
      const items = list.slice(offset, offset + perPage);
      return {
        items,
        page: p.page,
        perPage,
        total,
        totalPages,
        start: total === 0 ? 0 : offset + 1,
        end: Math.min(offset + perPage, total),
      };
    };
    p.pages = (cur, totalPages) => {
      if (totalPages <= 7) return Array.from({ length: totalPages }, (_, i) => i + 1);
      const out = [1];
      const left = Math.max(2, cur - 1);
      const right = Math.min(totalPages - 1, cur + 1);
      if (left > 2) out.push('...');
      for (let i = left; i <= right; i++) out.push(i);
      if (right < totalPages - 1) out.push('...');
      out.push(totalPages);
      return out;
    };
    p.view = (meta, opts = {}) => {
      if (!meta || meta.total === 0) return '';
      const unit = opts.unit || 'รายการ';
      const sizes = opts.sizes || [10, 20, 50, 100];
      const showSize = opts.showSize !== false;
      const compact = !!opts.compact;
      const nums = p.pages(meta.page, meta.totalPages).map((n) => {
        if (n === '...') return '<li class="page-item disabled"><span class="page-link">…</span></li>';
        return `<li class="page-item${n === meta.page ? ' active' : ''}"><button type="button" class="page-link" data-act="${esc(key)}-go" data-page="${n}">${n}</button></li>`;
      }).join('');
      const sizeHtml = showSize ? `<label class="tl-pg-bar__size"><span>แสดง</span><select class="form-select form-select-sm" data-k="${esc(key)}.perPage">${sizes.map((s) => `<option value="${s}"${meta.perPage === s ? ' selected' : ''}>${s}</option>`).join('')}</select><span>${esc(unit)}/หน้า</span></label>` : '';
      return `<div class="tl-pg-bar${compact ? ' is-compact' : ''}">
        <div class="tl-pg-bar__info">
          <span>แสดง <strong>${meta.start.toLocaleString('th-TH')}–${meta.end.toLocaleString('th-TH')}</strong> จาก <strong>${meta.total.toLocaleString('th-TH')}</strong> ${esc(unit)}</span>
          ${sizeHtml}
        </div>
        ${meta.totalPages > 1 ? `<nav aria-label="การแบ่งหน้า"><ul class="pagination pagination-sm">
          <li class="page-item${meta.page <= 1 ? ' disabled' : ''}"><button type="button" class="page-link" data-act="${esc(key)}-go" data-page="${meta.page - 1}" aria-label="ก่อนหน้า" ${meta.page <= 1 ? 'disabled' : ''}>&laquo;</button></li>
          ${nums}
          <li class="page-item${meta.page >= meta.totalPages ? ' disabled' : ''}"><button type="button" class="page-link" data-act="${esc(key)}-go" data-page="${meta.page + 1}" aria-label="ถัดไป" ${meta.page >= meta.totalPages ? 'disabled' : ''}>&raquo;</button></li>
        </ul></nav>` : ''}
      </div>`;
    };
    p.onClick = (b) => {
      if (!b || b.dataset.act !== `${key}-go`) return false;
      const next = Number(b.dataset.page);
      if (!Number.isFinite(next) || next < 1) return true;
      p.page = next;
      return true;
    };
    p.onChange = (el) => {
      if (!el || el.dataset.k !== `${key}.perPage`) return false;
      p.perPage = Number(el.value) || defaultPerPage;
      p.page = 1;
      return true;
    };
    return p;
  }

  window.TLKit = function (root) {
    const sprite = root.dataset.sprite || '';
    const icon = (name, size, cls = '', stroke = 2) => `<svg class="icon ${cls}" width="${size}" height="${size}" stroke-width="${stroke}" aria-hidden="true" focusable="false"><use href="${sprite}#i-${name}"></use></svg>`;
    const api = (path, body, method) => TL.api('/api/' + path, body === undefined ? { method: method || 'GET' } : { method: method || 'POST', body });

    /** Re-render root from view(), keeping the focused field ([data-k]) and its caret. */
    function mount(view, keepScroll = '') {
      return function render() {
        const a = document.activeElement; let keep = null;
        if (a && root.contains(a) && a.dataset.k) {
          keep = { k: a.dataset.k };
          try { keep.s = a.selectionStart; keep.e = a.selectionEnd; } catch (e) { /* no caret */ }
        }
        const scrolls = keepScroll ? Array.from(root.querySelectorAll(keepScroll)).map((el) => [el.scrollTop, el.scrollLeft]) : [];
        const open = Array.from(root.querySelectorAll('details[data-key]')).filter((d) => d.open).map((d) => d.dataset.key);
        root.innerHTML = view();
        if (keepScroll) root.querySelectorAll(keepScroll).forEach((el, i) => { if (scrolls[i]) { el.scrollTop = scrolls[i][0]; el.scrollLeft = scrolls[i][1]; } });
        open.forEach((k) => { const d = root.querySelector(`details[data-key="${k}"]`); if (d) d.open = true; });
        if (keep) {
          const el = root.querySelector(`[data-k="${keep.k}"]`);
          if (el) { el.focus(); try { if (keep.s != null) el.setSelectionRange(keep.s, keep.e); } catch (e) { /* not text */ } }
        }
      };
    }
    return { esc, icon, api, mount, thaiDateTime, bangkokDay, recordFilters, paginator, customerContact: (c) => customerContact(c, icon), inspectionResult, errText };
  };
})();
