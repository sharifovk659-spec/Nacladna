/* SAVFIN public site: scroll reveal, mobile menu, consent and the isolated demo calculator. No network calls. */
(function () {
  'use strict';
  var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!still && 'IntersectionObserver' in window) {
    document.documentElement.classList.add('anim');
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
    }, { rootMargin: '0px 0px -6% 0px' });
    document.querySelectorAll('.reveal').forEach(function (el) { io.observe(el); });
  }

  var menu = document.getElementById('menu');
  if (menu) {
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { menu.checked = false; } });
  }

  document.querySelectorAll('[data-consent]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.cookie = 'site_consent=' + b.dataset.consent + ';path=/;max-age=15552000;samesite=lax';
      location.reload();
    });
  });

  // Lead forms: readable messages, loading state and no double submit. The server validates again.
  document.querySelectorAll('form.lead-form').forEach(function (form) {
    var button = form.querySelector('button[type=submit]');
    var consent = form.elements.consent;
    var say = function (el, text) {
      var box = el === consent ? form.querySelector('.consent-msg') : el.parentNode.querySelector('.field-msg');
      box.textContent = text;
      if (text) { el.setAttribute('aria-invalid', 'true'); } else { el.removeAttribute('aria-invalid'); }
    };
    var idle = function () { delete form.dataset.busy; button.disabled = false; button.classList.remove('loading'); button.removeAttribute('aria-busy'); };
    form.noValidate = true;
    form.addEventListener('input', function (e) { if (e.target.getAttribute('aria-invalid')) { say(e.target, ''); } });
    form.addEventListener('submit', function (e) {
      if (form.dataset.busy) { e.preventDefault(); return; }
      var name = form.querySelector('[name=name]'), bad = [];
      var contact = form.querySelector('[name=contact]');
      [[name, name.value.trim().length < 2, form.dataset.eName], [contact, !contact.value.trim(), form.dataset.eContact], [consent, !consent.checked, form.dataset.eConsent]].forEach(function (c) {
        say(c[0], c[1] ? c[2] : '');
        if (c[1]) { bad.push(c[0]); }
      });
      if (bad.length) { e.preventDefault(); bad[0].focus(); return; }
      form.dataset.busy = '1';
      button.disabled = true;
      button.classList.add('loading');
      button.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', idle);
  });

  var demo = document.getElementById('demo');
  if (!demo) { return; }
  var q = function (s) { return demo.querySelector(s); };
  var lines = demo.querySelectorAll('[data-line]');
  var paid = q('[data-paid-input]');
  // Money is counted in whole dirams so that no floating point error can appear.
  var num = function (el, max) { var v = parseFloat(String(el.value).replace(',', '.')); return isFinite(v) && v > 0 ? Math.min(v, max) : 0; };
  var money = function (d) { return Math.floor(d / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + ('0' + (d % 100)).slice(-2); };
  function update() {
    var total = 0;
    lines.forEach(function (l) {
      var sum = Math.floor(num(l.querySelector('[data-qty]'), 9999)) * Math.round(num(l.querySelector('[data-price]'), 999999) * 100);
      l.querySelector('[data-sum]').textContent = money(sum);
      total += sum;
    });
    var want = Math.round(num(paid, 1e11) * 100);
    var got = Math.min(want, total);
    var warn = q('[data-warn]');
    warn.hidden = want <= total;
    warn.textContent = want > total ? demo.dataset.over : '';
    q('[data-total]').textContent = money(total) + ' с.';
    q('[data-got]').textContent = money(got) + ' с.';
    q('[data-left]').textContent = money(total - got) + ' с.';
    q('[data-bar]').style.width = (total ? Math.round(got * 100 / total) : 0) + '%';
    q('[data-status]').textContent = total === got ? demo.dataset.paid : (got ? demo.dataset.part : demo.dataset.debt);
  }
  demo.addEventListener('input', update);
  q('[data-reset]').addEventListener('click', function () {
    demo.querySelectorAll('input').forEach(function (i) { i.value = i.defaultValue; });
    update();
  });
})();
