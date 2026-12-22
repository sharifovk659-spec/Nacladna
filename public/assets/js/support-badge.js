/* PHASE 18.1 — tenant-side (CRM + Telegram Mini App) support unread badge and new-reply popup.
   Lightweight polling only: one small JSON request, paused while the tab/page is hidden. */
(function () {
  'use strict';
  var ENDPOINT = '/support/unread';
  var SEEN_KEY = 'sf_support_seen_id';
  var MIN_MS = 3000, MAX_MS = 5000;
  var timer = null;
  var inFlight = false;
  var seenId = parseInt(sessionStorage.getItem(SEEN_KEY) || '0', 10) || 0;
  var primed = false;

  function render(total) {
    var badges = document.querySelectorAll('[data-support-badge]');
    for (var i = 0; i < badges.length; i++) {
      if (total > 0) {
        badges[i].textContent = total > 99 ? '99+' : String(total);
        badges[i].hidden = false;
      } else {
        badges[i].hidden = true;
      }
    }
  }

  function toastHost() {
    var el = document.getElementById('sfToastWrap');
    if (!el) {
      el = document.createElement('div');
      el.id = 'sfToastWrap';
      el.className = 'sf-toast-wrap';
      document.body.appendChild(el);
    }
    return el;
  }

  function popup(latest) {
    var host = toastHost();
    var a = document.createElement('a');
    a.className = 'sf-toast';
    a.href = '/support/' + latest.ticket_id;
    a.innerHTML = '<span class="sf-toast-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7M12 17h.01"/></svg></span>' +
      '<span><p class="sf-toast-title">Поддержка SAVFIN ответила на ваше обращение</p><p class="sf-toast-body">№' + latest.no + '</p></span>';
    host.appendChild(a);
    setTimeout(function () { a.remove(); }, 8000);
  }

  function tick() {
    if (document.hidden || inFlight) { return; }
    inFlight = true;
    fetch(ENDPOINT, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || !d.ok) { return; }
        render(d.total || 0);
        if (!primed) {
          primed = true;
          if (d.latest_id > seenId) { seenId = d.latest_id; sessionStorage.setItem(SEEN_KEY, String(seenId)); }
          return;
        }
        if (d.latest_id && d.latest_id > seenId) {
          seenId = d.latest_id;
          sessionStorage.setItem(SEEN_KEY, String(seenId));
          if (d.latest) { popup(d.latest); }
        }
      })
      .catch(function () {})
      .finally(function () { inFlight = false; });
  }

  function schedule() {
    clearTimeout(timer);
    timer = setTimeout(function () { tick(); schedule(); }, MIN_MS + Math.random() * (MAX_MS - MIN_MS));
  }

  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) { tick(); }
  });

  if (document.querySelector('[data-support-badge]')) {
    tick();
    schedule();
  }
})();
