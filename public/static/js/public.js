/*
 * Public site behaviour (ported from the old React components). No dependencies besides Bootstrap.
 */
(function () {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  // ------------------------------------------------------------ language (Header)
  // The old site stored the choice in localStorage("lang"); the server reads the "lang" cookie.
  function setLangCookie(lang) {
    document.cookie = 'lang=' + lang + '; path=/; max-age=31536000; samesite=lax';
  }
  function currentCookieLang() {
    const m = document.cookie.match(/(?:^|;\s*)lang=(th|en)/);
    return m ? m[1] : 'en';
  }
  try {
    const saved = localStorage.getItem('lang');
    if ((saved === 'th' || saved === 'en') && saved !== currentCookieLang()) {
      setLangCookie(saved);
      location.reload();
      return;
    }
  } catch (e) { /* storage blocked */ }

  $$('[data-lang-select]').forEach((sel) => {
    sel.addEventListener('change', () => {
      const value = sel.value === 'th' ? 'th' : 'en';
      try { localStorage.setItem('lang', value); } catch (e) {}
      setLangCookie(value);
      location.reload();
    });
  });

  // ------------------------------------------------------------ mobile menu (Header)
  $$('[data-menu-toggle]').forEach((btn) => {
    const header = btn.closest('.tl-header');
    const menu = header && $('[data-mobile-menu]', header);
    if (!menu) return;
    btn.addEventListener('click', () => {
      const open = menu.hidden;
      menu.hidden = !open;
      header.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', String(open));
    });
    $$('a', menu).forEach((a) => a.addEventListener('click', () => {
      menu.hidden = true;
      header.classList.remove('is-open');
    }));
  });

  // ------------------------------------------------------------ hero slider (HeroBanner)
  $$('[data-hero]').forEach((hero) => {
    const imgs = $$('[data-hero-img]', hero);
    const slides = $$('[data-hero-slide]', hero);
    const dots = $$('[data-hero-dot]', hero);
    const index = $('[data-hero-index]', hero);
    let current = 0;
    const show = (i) => {
      current = (i + slides.length) % slides.length;
      imgs.forEach((el, k) => el.classList.toggle('is-active', k === current));
      slides.forEach((el, k) => { el.hidden = k !== current; });
      dots.forEach((el, k) => el.classList.toggle('is-active', k === current));
      if (index) index.textContent = String(current + 1).padStart(2, '0');
    };
    $('[data-hero-prev]', hero)?.addEventListener('click', () => show(current - 1));
    $('[data-hero-next]', hero)?.addEventListener('click', () => show(current + 1));
    dots.forEach((d) => d.addEventListener('click', () => show(Number(d.dataset.heroDot))));
  });

  // ------------------------------------------------------------ inspection categories (CheckpointsCarousel)
  $$('[data-checkpoints]').forEach((root) => {
    const cards = $$('[data-cp-card]', root);
    const dots = $$('[data-cp-dot]', root);
    let start = 0;
    const show = (s) => {
      start = (s + cards.length) % cards.length;
      cards.forEach((card, i) => {
        const position = (i - start + cards.length) % cards.length;
        card.classList.toggle('is-hidden', position >= 3);
      });
      dots.forEach((d, i) => d.classList.toggle('is-active', i === start));
    };
    $('[data-cp-prev]', root)?.addEventListener('click', () => show(start - 1));
    $('[data-cp-next]', root)?.addEventListener('click', () => show(start + 1));
    dots.forEach((d) => d.addEventListener('click', () => show(Number(d.dataset.cpDot))));
  });

  // ------------------------------------------------------------ brand search (BrandsProducts)
  $$('[data-brand-search]').forEach((input) => {
    const list = input.closest('.tl-brands__panel')?.querySelector('[data-brand-list]');
    if (!list) return;
    const chips = $$('[data-brand]', list);
    const empty = $('[data-brand-empty]', list);
    const more = $('[data-brand-more]', list);
    input.addEventListener('input', () => {
      const q = input.value.toLowerCase();
      let shown = 0;
      chips.forEach((c) => {
        const ok = c.dataset.brand.includes(q);
        c.hidden = !ok;
        shown += ok ? 1 : 0;
      });
      if (empty) empty.hidden = shown > 0;
      if (more) more.hidden = input.value !== '';
    });
  });

  // ------------------------------------------------------------ video review modal (TrusteeSection)
  const videoModal = document.getElementById('tlVideoModal');
  if (videoModal) {
    const frameBox = $('[data-video-frame]', videoModal);
    videoModal.addEventListener('show.bs.modal', () => {
      const iframe = document.createElement('iframe');
      iframe.src = frameBox.dataset.src;
      iframe.title = 'Trust Lab Customer Review Video';
      iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
      iframe.allowFullscreen = true;
      frameBox.replaceChildren(iframe);
    });
    videoModal.addEventListener('hidden.bs.modal', () => frameBox.replaceChildren());
  }

  // ------------------------------------------------------------ cookie consent (CookieConsent)
  const consent = $('[data-cookie-consent]');
  if (consent) {
    const KEY = 'trustlab_cookie_consent';
    let stored = null;
    try { stored = localStorage.getItem(KEY); } catch (e) { stored = null; }
    if (!stored) {
      setTimeout(() => { consent.hidden = false; }, 800);
    }
    const prefs = { necessary: true, analytics: true, marketing: false };
    const settings = $('[data-cookie-settings]', consent);
    const toggleLabel = $('[data-cookie-toggle-label]', consent);
    const save = $('[data-cookie-save]', consent);
    const reject = $('[data-cookie-reject]', consent);
    const down = $('.tl-cookie__chev-down', consent);
    const up = $('.tl-cookie__chev-up', consent);
    const persist = (p) => {
      try {
        localStorage.setItem(KEY, JSON.stringify({ preferences: p, consentedAt: new Date().toISOString(), version: '1.0' }));
      } catch (e) { console.error('Failed to save cookie consent', e); }
      consent.hidden = true;
    };
    $('[data-cookie-toggle]', consent).addEventListener('click', () => {
      const open = settings.hidden;
      settings.hidden = !open;
      toggleLabel.textContent = open ? 'ซ่อนการตั้งค่า' : 'ตั้งค่าความเป็นส่วนตัว';
      down.hidden = open;
      up.hidden = !open;
      save.hidden = !open;
      reject.hidden = open;
    });
    $$('[data-cookie-pref]', consent).forEach((sw) => sw.addEventListener('click', () => {
      const key = sw.dataset.cookiePref;
      prefs[key] = !prefs[key];
      sw.classList.toggle('is-on', prefs[key]);
      sw.setAttribute('aria-checked', String(prefs[key]));
    }));
    $('[data-cookie-accept]', consent).addEventListener('click', () => persist({ necessary: true, analytics: true, marketing: true }));
    reject.addEventListener('click', () => persist({ necessary: true, analytics: false, marketing: false }));
    save.addEventListener('click', () => persist({ ...prefs }));
  }

  // ------------------------------------------------------------ verify page
  $$('[data-verify-form]').forEach((form) => {
    form.addEventListener('submit', () => {
      const btn = $('button', form);
      btn.disabled = true;
      btn.textContent = btn.dataset.loading;
    });
  });
  $$('[data-vphotos]').forEach((box) => {
    const big = $('[data-vbig]', box);
    const thumbs = $$('[data-vthumb]', box);
    thumbs.forEach((t) => t.addEventListener('click', () => {
      thumbs.forEach((x) => x.classList.toggle('is-active', x === t));
      big.src = t.dataset.vthumb;
    }));
  });

  // ------------------------------------------------------------ contact / partner forms
  $$('[data-public-form]').forEach((form) => {
    const button = $('button[type="submit"]', form);
    const label = button.textContent;
    const ok = $('[data-form-success]', form);
    const err = $('[data-form-error]', form);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!form.reportValidity()) return;
      button.disabled = true;
      button.textContent = form.dataset.loading || label;
      ok.hidden = true;
      err.hidden = true;
      try {
        const body = Object.fromEntries(new FormData(form).entries());
        await TL.api(form.dataset.publicForm, { method: 'POST', body });
        form.reset();
        ok.hidden = false;
      } catch (ex) {
        err.textContent = (ex.data && ex.data.detail) || 'ส่งข้อมูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
        err.hidden = false;
      } finally {
        button.disabled = false;
        button.textContent = label;
      }
    });
  });

  // ------------------------------------------------------------ service worker (same sw.js as before)
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register((document.querySelector('meta[name="base-path"]')?.content || '') + '/sw.js').catch(() => {});
    });
  }
})();
