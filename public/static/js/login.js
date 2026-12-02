/* Old app/login/page.tsx: log in through /api/auth/login (session cookie), then go by role. */
(function () {
  'use strict';
  const form = document.getElementById('tl-login');
  if (!form) return;
  const err = form.querySelector('[data-err]');
  const go = form.querySelector('.tl-login__go');
  const inputs = form.querySelectorAll('input[name=username], input[name=password]');
  const setLoading = (on) => {
    go.disabled = on;
    go.querySelector('[data-label]').hidden = on;
    go.querySelector('.tl-login__spin').hidden = !on;
    inputs.forEach((i) => { i.disabled = on; });
  };
  const safeNext = (n) => (n && n.startsWith('/') && !n.startsWith('//') && !n.includes('\\') ? n : '');

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    err.hidden = true;
    setLoading(true);
    try {
      const res = await TL.api('/api/auth/login', { method: 'POST', body: { username: form.username.value, password: form.password.value } });
      if (!res || !res.token) throw new Error('Invalid response payload');
      const next = safeNext(form.next.value);
      window.location.href = next || (res.user && res.user.role === 'expert' ? form.dataset.expertUrl : form.dataset.staffUrl);
    } catch (ex) {
      const d = ex && ex.data;
      err.querySelector('span').textContent = (d && (d.error || d.detail)) || ex.message || 'รหัสผ่านหรือชื่อผู้ใช้ไม่ถูกต้อง';
      err.hidden = false;
      setLoading(false);
    }
  });

  form.querySelector('[data-line]').addEventListener('click', () => {
    const clientId = form.dataset.lineClient || '2006394541';
    const redirectUri = encodeURIComponent(window.location.origin + '/login/line-callback');
    const state = Math.random().toString(36).substring(7);
    try { sessionStorage.setItem('tl_line_state', state); } catch (e) { /* storage blocked */ }
    window.location.href = `https://access.line.me/oauth2/v2.1/authorize?response_type=code&client_id=${clientId}&redirect_uri=${redirectUri}&state=${state}&scope=profile%20openid`;
  });
})();
