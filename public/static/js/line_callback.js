/*
 * Old app/login/line-callback/page.tsx: send LINE's code to /api/auth/line-login, then open the
 * back office. Added: the "state" value must match the one the login page made (OAuth CSRF check).
 */
(function () {
  'use strict';
  const box = document.getElementById('tl-lc');
  if (!box) return;
  const show = (part) => ['load', 'err', 'ok'].forEach((k) => { box.querySelector(`[data-${k}]`).hidden = k !== part; });
  const fail = (msg) => { box.querySelector('[data-err] span').textContent = msg; show('err'); };
  const q = new URLSearchParams(window.location.search);
  const code = q.get('code');
  if (!code) { fail('ไม่พบ Authorization Code จาก LINE'); return; }
  let expected = null;
  try { expected = sessionStorage.getItem('tl_line_state'); sessionStorage.removeItem('tl_line_state'); } catch (e) { /* storage blocked */ }
  if (!expected || expected !== q.get('state')) { fail('ลิงก์เข้าสู่ระบบ LINE ไม่ถูกต้องหรือหมดอายุ กรุณาลองใหม่'); return; }
  TL.api('/api/auth/line-login', { method: 'POST', body: { code, redirect_uri: window.location.origin + '/login/line-callback' } })
    .then((data) => {
      if (!data || !data.token) throw new Error('ไม่ได้รับข้อมูลสิทธิ์การเข้าสู่ระบบ');
      show('ok');
      window.location.href = box.dataset.staffUrl;
    })
    .catch((e) => {
      const d = e && e.data;
      fail((d && (d.error || d.message || d.detail)) || e.message || 'การเข้าสู่ระบบผ่าน LINE ล้มเหลว');
    });
})();
