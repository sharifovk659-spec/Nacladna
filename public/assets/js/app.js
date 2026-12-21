/* Nakladna Cloud — Main JS */
'use strict';

// Mobile "Ещё" menu toggle (overlay drawer on mobile)
(function () {
  const btn = document.getElementById('moreToggle');
  const sidebar = document.querySelector('.sidebar');
  if (!btn || !sidebar) return;

  function setOpen(open) {
    sidebar.classList.toggle('open', open);
    document.body.classList.toggle('sidebar-open', open);
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    btn.classList.toggle('active', open);
  }

  btn.addEventListener('click', (e) => {
    e.preventDefault();
    setOpen(!sidebar.classList.contains('open'));
  });
  document.addEventListener('click', (e) => {
    if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== btn && !btn.contains(e.target)) {
      setOpen(false);
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && sidebar.classList.contains('open')) setOpen(false);
  });
  const closeBtn = sidebar.querySelector('.sidebar-close');
  if (closeBtn) closeBtn.addEventListener('click', () => setOpen(false));
})();

// Flash message auto-hide
(function () {
  const alerts = document.querySelectorAll('.alert[data-autohide]');
  alerts.forEach(a => {
    setTimeout(() => {
      a.style.opacity = '0';
      a.style.transition = 'opacity .4s';
      setTimeout(() => a.remove(), 400);
    }, 3500);
  });
})();

// CSRF token helper for fetch
function getCsrf() {
  const el = document.querySelector('meta[name="csrf-token"]') || document.querySelector('input[name="_csrf_token"]');
  return el ? (el.content || el.value) : '';
}

// Debounce (preserve this / event target for input handlers)
function debounce(fn, ms = 300) {
  let t;
  return function (...args) {
    const ctx = this;
    clearTimeout(t);
    t = setTimeout(() => fn.apply(ctx, args), ms);
  };
}

// Search with debounce
document.querySelectorAll('[data-search-url]').forEach(input => {
  const url = input.dataset.searchUrl;
  const target = document.querySelector(input.dataset.searchTarget);
  if (!target) return;
  input.addEventListener('input', debounce(async () => {
    const q = input.value.trim();
    if (!q) { target.innerHTML = ''; return; }
    try {
      const res = await fetch(`${url}?q=${encodeURIComponent(q)}`, {
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      const ct = (res.headers.get('content-type') || '').toLowerCase();
      if (ct.includes('application/json')) {
        const data = await res.json();
        if (!res.ok) {
          target.innerHTML = `<div class="muted" style="padding:8px;color:#ef4444;">${String((data && data.error) || 'Ошибка поиска').replace(/</g, '&lt;')}</div>`;
          return;
        }
        const list = Array.isArray(data) ? data : [];
        if (!list.length) {
          target.innerHTML = '<div class="muted" style="padding:8px;">Ничего не найдено</div>';
          return;
        }
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (ch) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
        target.innerHTML = list.map((item) => {
          const name = item.name || item.title || '';
          const sub = item.phone || item.sku || item.unit || '';
          return `<div class="search-hit" data-id="${esc(item.id)}"><strong>${esc(name)}</strong>${sub ? `<br><small class="muted">${esc(sub)}</small>` : ''}</div>`;
        }).join('');
        return;
      }
      const html = await res.text();
      target.innerHTML = html;
    } catch (e) { console.error(e); }
  }, 350));
});

// Confirm dialog
document.querySelectorAll('[data-confirm]').forEach(el => {
  el.addEventListener('click', (e) => {
    if (!confirm(el.dataset.confirm)) e.preventDefault();
  });
});

// Sidebar mobile styles
const style = document.createElement('style');
style.textContent = `
@media (max-width: 767px) {
  .sidebar {
    display: flex !important;
    transform: translateX(-100%);
    transition: transform .25s ease;
    box-shadow: 4px 0 20px rgba(0,0,0,.12);
  }
  .sidebar.open {
    transform: translateX(0);
  }
}`;
document.head.appendChild(style);

// One POST per form: a double click must not send a money or stock operation twice. Forms handled by their own
// script (preventDefault) are left alone; the flag is dropped after a while and when the page is restored.
document.addEventListener('submit', function (e) {
  var form = e.target;
  if (e.defaultPrevented || String(form.method).toLowerCase() !== 'post') return;
  if (form.dataset.sending) { e.preventDefault(); return; }
  form.dataset.sending = '1';
  setTimeout(function () { delete form.dataset.sending; }, 8000);
});
window.addEventListener('pageshow', function () {
  document.querySelectorAll('form[data-sending]').forEach(function (f) { delete f.dataset.sending; });
});
