/*
 * Back office shell: mobile drawer and the old useToast() (3 second toasts, top right).
 *   TL.adminToast('บันทึกแล้ว', 'success' | 'error' | 'info' | 'warning')
 */
(function () {
  'use strict';

  const drawer = document.getElementById('tl-adm-drawer');
  const shade = document.querySelector('.tl-adm-shade');
  const burger = document.querySelector('[data-drawer-toggle]');
  function setDrawer(open) {
    if (!drawer) return;
    drawer.hidden = !open;
    shade.hidden = !open;
    burger.innerHTML = open
      ? burger.dataset.x || ''
      : '<span>☰</span>';
  }
  if (burger) {
    const x = document.querySelector('.tl-adm-drawer__x svg');
    burger.dataset.x = x ? x.outerHTML.replace('width="14" height="14"', 'width="16" height="16"') : '✕';
    burger.addEventListener('click', () => setDrawer(drawer.hidden));
  }
  document.querySelectorAll('[data-drawer-close]').forEach((el) => el.addEventListener('click', () => setDrawer(false)));
  document.querySelectorAll('.tl-adm-drawer a').forEach((a) => a.addEventListener('click', () => setDrawer(false)));

  const sprite = (document.querySelector('.tl-adm-logo use') || { getAttribute: () => '' }).getAttribute('href').split('#')[0];
  const icons = { success: 'check-circle-2', error: 'alert-triangle', warning: 'alert-triangle', info: 'info' };
  window.TL = window.TL || {};
  window.TL.adminToast = function (message, type = 'success') {
    const box = document.getElementById('tl-adm-toasts');
    if (!box) return;
    const el = document.createElement('div');
    el.className = 'tl-adm-toast tl-adm-toast--' + type;
    const color = type === 'info' ? ' style="color:#3b82f6"' : '';
    el.innerHTML = `<svg class="icon" width="18" height="18" stroke-width="2"${color} aria-hidden="true"><use href="${sprite}#i-${icons[type] || 'info'}"></use></svg><span></span>`;
    el.querySelector('span').textContent = message;
    box.appendChild(el);
    setTimeout(() => el.remove(), 3000);
  };
})();
