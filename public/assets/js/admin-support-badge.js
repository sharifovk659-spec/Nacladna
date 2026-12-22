/* PHASE 18.1 — Super Admin global support unread badge (sidebar + bell) and new-message popup.
   Loaded on every admin page except /admin/support itself where support-center.js already polls
   the fuller endpoint; both are cheap, so no conflict, but we skip the global one there to save a request. */
(function () {
  'use strict';
  if (location.pathname === '/admin/support' || location.pathname.indexOf('/admin/support/') === 0) { return; }
  var ENDPOINT = '/admin/support/unread';
  var SEEN_KEY = 'sf_admin_support_seen_id';
  var MIN_MS = 3500, MAX_MS = 5000;
  var timer = null, inFlight = false, primed = false;
  var seenId = parseInt(sessionStorage.getItem(SEEN_KEY) || '0', 10) || 0;

  function render(total) {
    var badges = document.querySelectorAll('[data-sf-admin-badge]');
    for (var i = 0; i < badges.length; i++) {
      if (total > 0) { badges[i].textContent = total > 99 ? '99+' : String(total); badges[i].hidden = false; }
      else { badges[i].hidden = true; }
    }
  }

  function host() {
    var el = document.getElementById('sfAdminToastWrap');
    if (!el) { el = document.createElement('div'); el.id = 'sfAdminToastWrap'; el.className = 'sf-toast-wrap'; document.body.appendChild(el); }
    return el;
  }

  function popup(latest) {
    var a = document.createElement('a');
    a.className = 'sf-toast';
    a.href = '/admin/support/' + latest.ticket_id;
    a.innerHTML = '<b>' + (latest.company || 'Клиент') + '</b><span>№' + latest.no + ' — новое сообщение</span>';
    host().appendChild(a);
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

  document.addEventListener('visibilitychange', function () { if (!document.hidden) { tick(); } });
  tick();
  schedule();
})();
