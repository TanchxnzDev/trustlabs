/*
 * Shared front-end helpers (no build step, no CDN).
 *   TL.api('/api/jobs', { method: 'POST', body: {...} })  -> JSON, CSRF header added
 *   TL.toast('บันทึกแล้ว', 'success')
 */
(function () {
  'use strict';

  const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.getAttribute('content') || '';
  const basePath = meta('base-path').replace(/\/$/, '');

  function url(path) {
    if (/^https?:\/\//.test(path)) return path;
    return basePath + '/' + String(path).replace(/^\//, '');
  }

  async function api(path, options = {}) {
    const opts = { method: 'GET', credentials: 'same-origin', ...options };
    const headers = new Headers(opts.headers || {});
    headers.set('Accept', 'application/json');
    headers.set('X-Requested-With', 'XMLHttpRequest');
    if (!['GET', 'HEAD'].includes(opts.method.toUpperCase())) {
      headers.set('X-CSRFToken', meta('csrf-token'));
    }
    if (opts.body && !(opts.body instanceof FormData) && typeof opts.body !== 'string') {
      headers.set('Content-Type', 'application/json');
      opts.body = JSON.stringify(opts.body);
    }
    opts.headers = headers;
    const res = await fetch(url(path), opts);
    const isJson = (res.headers.get('Content-Type') || '').includes('application/json');
    const data = isJson ? await res.json() : await res.text();
    if (!res.ok) {
      const err = new Error((isJson && data && data.detail) || `HTTP ${res.status}`);
      err.status = res.status;
      err.data = data;
      throw err;
    }
    // /api/ answers come as {"data": ...} (old EnvelopedJSONRenderer); unwrap like the old workflow().
    return data && typeof data === 'object' && !Array.isArray(data) && 'data' in data ? data.data : data;
  }

  function toast(message, level = 'success') {
    const box = document.getElementById('tl-toasts');
    if (!box || !window.bootstrap) return;
    const el = document.createElement('div');
    el.className = `toast tl-toast tl-toast-${level}`;
    el.setAttribute('role', 'status');
    const body = document.createElement('div');
    body.className = 'toast-body';
    body.textContent = message;
    el.appendChild(body);
    box.appendChild(el);
    const t = new bootstrap.Toast(el, { delay: 3500 });
    el.addEventListener('hidden.bs.toast', () => el.remove());
    t.show();
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.toast[data-autoshow]').forEach((el) => {
      if (window.bootstrap) new bootstrap.Toast(el, { delay: 3500 }).show();
    });
  });

  window.TL = { api, toast, url };
})();
